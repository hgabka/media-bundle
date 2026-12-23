<?php

namespace Hgabka\MediaBundle\Controller;

use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\ORM\EntityNotFoundException;
use Doctrine\ORM\Exception\ORMException;
use DomainException;
use Exception;
use Gaufrette\Exception\FileNotFound;
use Hgabka\MediaBundle\AltText\AltTextSuggester;
use Hgabka\MediaBundle\Entity\Folder;
use Hgabka\MediaBundle\Entity\Media;
use Hgabka\MediaBundle\Form\BulkMoveMediaType;
use Hgabka\MediaBundle\Usage\MediaMerger;
use Hgabka\MediaBundle\Usage\MediaUsageFinder;
use Hgabka\UtilsBundle\FlashMessages\FlashTypes;
use Hgabka\UtilsBundle\Helper\RequestHelper;
use InvalidArgumentException;
use JsonException;
use LogicException;
use Psr\Log\LoggerInterface;
use Symfony\Component\DependencyInjection\Exception\ParameterNotFoundException;
use Symfony\Component\DependencyInjection\Exception\ServiceCircularReferenceException;
use Symfony\Component\DependencyInjection\ParameterBag\ParameterBagInterface;
use Symfony\Component\Form\Exception\RuntimeException;
use Symfony\Component\HttpFoundation\Exception\BadRequestException;
use Symfony\Component\HttpFoundation\File\Exception\FileNotFoundException;
use Symfony\Component\HttpFoundation\File\File;
use Symfony\Component\HttpFoundation\HeaderUtils;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;
use Symfony\Contracts\Service\Attribute\Required;
use Throwable;

use function array_key_exists;
use function count;

use const DIRECTORY_SEPARATOR;
use const JSON_THROW_ON_ERROR;

/**
 * MediaController.
 */
class MediaController extends BaseMediaController
{
    private const int DUPLICATES_PER_PAGE = 20;

    private MediaUsageFinder $usageFinder;

    private AltTextSuggester $altSuggester;

    private MediaMerger $merger;

    private ?LoggerInterface $logger = null;

    #[Required]
    public function setMerger(MediaMerger $merger, ?LoggerInterface $logger = null): void
    {
        $this->merger = $merger;
        $this->logger = $logger;
    }

    #[Required]
    public function setAltSuggester(AltTextSuggester $altSuggester): void
    {
        $this->altSuggester = $altSuggester;
    }

    #[Required]
    public function setUsageFinder(MediaUsageFinder $usageFinder): void
    {
        $this->usageFinder = $usageFinder;
    }

    /**
     * @throws EntityNotFoundException
     * @throws InvalidArgumentException
     * @throws LogicException
     * @throws \Symfony\Component\Form\Exception\LogicException
     * @throws ORMException
     * @throws UniqueConstraintViolationException
     */
    #[Route(
        '/{mediaId}',
        name: 'HgabkaMediaBundle_media_show',
        requirements: ['mediaId' => '\d+']
    )]
    public function show(Request $request, int $mediaId): Response
    {
        $this->getAdmin()->checkAccess('edit');

        $em = $this->doctrine->getManager();

        // @var Media $media
        $media = $em->getRepository(Media::class)->getMedia($mediaId);
        $folder = $media->getFolder();

        // @var MediaManager $mediaManager
        $mediaManager = $this->getManager();
        $handler = $mediaManager->getHandler($media);
        $helper = $handler->getFormHelper($media);

        $form = $this->createForm($handler->getFormType(), $helper, $handler->getFormTypeOptions());

        if ($request->isMethod('POST')) {
            $form->handleRequest($request);
            if ($form->isSubmitted() && $form->isValid()) {
                $media = $helper->getMedia();
                $em->getRepository(Media::class)->save($media);

                return new RedirectResponse($this->generateUrl(
                    'HgabkaMediaBundle_media_show',
                    ['mediaId' => $media->getId()]
                ));
            }
        }
        $showTemplate = $mediaManager->getHandler($media)->getShowTemplate($media);

        return $this->render(
            $showTemplate,
            [
                'handler' => $handler,
                'foldermanager' => $this->getFolderManager(),
                'mediamanager' => $this->getManager(),
                'editform' => $form->createView(),
                'media' => $media,
                'helper' => $helper,
                'folder' => $folder,
                'usages' => $this->usageFinder->find($media),
                'suggestAlt' => $this->altSuggester->supports($media),
                'admin' => $this->getAdmin(),
                'base_template' => $this->getBaseTemplate(),
            ]
        );
    }

    /**
     * The files which are stored more than once.
     *
     * @throws LogicException
     */
    #[Route(
        '/duplicates',
        name: 'HgabkaMediaBundle_media_duplicates',
        methods: ['GET'],
    )]
    public function duplicates(Request $request): Response
    {
        $this->getAdmin()->checkAccess('list');

        $repository = $this->doctrine->getManager()->getRepository(Media::class);
        $page = max(1, $request->query->getInt('page', 1));
        // one more than shown tells whether there is a next page
        $hashes = $repository->findDuplicatedHashes(self::DUPLICATES_PER_PAGE + 1, ($page - 1) * self::DUPLICATES_PER_PAGE);

        $groups = [];
        foreach (array_slice($hashes, 0, self::DUPLICATES_PER_PAGE) as $hash) {
            $group = [];
            foreach ($repository->findBy(['contentHash' => $hash, 'deleted' => false], ['id' => 'ASC']) as $media) {
                $group[] = ['media' => $media, 'usages' => $this->usageFinder->find($media)];
            }
            $groups[] = $group;
        }

        // where the editor came from: the list leads back there
        $folders = $this->doctrine->getManager()->getRepository(Folder::class);
        $folder = $folders->find($request->query->getInt('folderId')) ?? $folders->getFirstTopFolder();

        return $this->render('@HgabkaMedia/Media/duplicates.html.twig', [
            'folder' => $folder,
            'foldermanager' => $this->getFolderManager(),
            'groups' => $groups,
            'page' => $page,
            'hasNext' => count($hashes) > self::DUPLICATES_PER_PAGE,
            'admin' => $this->getAdmin(),
            'base_template' => $this->getBaseTemplate(),
        ]);
    }

    /**
     * Keeps one of the identical files, everything refers to it afterwards.
     *
     * @throws LogicException
     */
    #[Route(
        '/duplicates/merge',
        name: 'HgabkaMediaBundle_media_duplicates_merge',
        methods: ['POST'],
    )]
    public function mergeDuplicates(Request $request): Response
    {
        // it rewrites the content referring to the files and deletes them
        $this->getAdmin()->checkAccess('delete');

        if (!$this->isCsrfTokenValid('hg_media_merge', (string) $request->request->get('_token'))) {
            throw new AccessDeniedException('Invalid CSRF token');
        }

        $repository = $this->doctrine->getManager()->getRepository(Media::class);
        $keep = $repository->find($request->request->getInt('keep'));

        try {
            if (null === $keep || null === $keep->getContentHash()) {
                throw new DomainException('hg_media.duplicates.nothing');
            }

            $result = $this->merger->merge($keep, $repository->findDuplicatesOf($keep));
            $this->addFlash('sonata_flash_success', $this->getTranslator()->trans('hg_media.duplicates.merged', [
                '%count%' => $result['merged'],
                '%changed%' => $result['changed'],
            ]));
            if ($result['left'] > 0) {
                $this->addFlash('sonata_flash_info', $this->getTranslator()->trans('hg_media.duplicates.left', ['%count%' => $result['left']]));
            }
        } catch (DomainException $e) {
            $this->addFlash('sonata_flash_error', $this->getTranslator()->trans($e->getMessage()));
        } catch (Throwable $e) {
            $this->logger?->error('The duplicated media could not be merged', ['exception' => $e]);
            $this->addFlash('sonata_flash_error', $this->getTranslator()->trans('hg_media.duplicates.failed'));
        }

        return new RedirectResponse($this->generateUrl('HgabkaMediaBundle_media_duplicates', [
            'folderId' => $request->request->getInt('folderId') ?: null,
        ]));
    }

    /**
     * A suggestion for the alternative text of a picture: nothing is saved, the editor decides.
     *
     * @throws LogicException
     */
    #[Route(
        '/{mediaId}/alt-suggestion',
        name: 'HgabkaMediaBundle_media_alt_suggestion',
        requirements: ['mediaId' => '\d+'],
        methods: ['POST'],
    )]
    public function suggestAlt(Request $request, int $mediaId): JsonResponse
    {
        $this->getAdmin()->checkAccess('edit');

        if (!$this->isCsrfTokenValid('hg_media_alt', (string) $request->request->get('_token'))) {
            throw new AccessDeniedException('Invalid CSRF token');
        }

        $media = $this->doctrine->getManager()->getRepository(Media::class)->find($mediaId);
        $locale = (string) $request->request->get('locale');
        if (null === $media || !$this->altSuggester->supports($media) || !in_array($locale, $this->getUtils()->getAvailableLocales(), true)) {
            return new JsonResponse(['error' => $this->getTranslator()->trans('hg_media.alt.unavailable')], 400);
        }

        try {
            return new JsonResponse(['alt' => $this->altSuggester->suggest($media, $locale)]);
        } catch (\RuntimeException $e) {
            $this->logger?->error('No alternative text could be suggested', ['exception' => $e]);

            return new JsonResponse(['error' => $this->getTranslator()->trans('hg_media.alt.failed') . ' ' . $e->getMessage()], 502);
        }
    }

    /**
     * The warning of the delete modal: where the media is used.
     *
     * @throws EntityNotFoundException
     * @throws LogicException
     */
    #[Route(
        '/usage/{mediaId}',
        name: 'HgabkaMediaBundle_media_usage',
        requirements: ['mediaId' => '\d+'],
        methods: ['GET'],
    )]
    public function usage(int $mediaId): Response
    {
        $this->getAdmin()->checkAccess('delete');

        $media = $this->doctrine->getManager()->getRepository(Media::class)->getMedia($mediaId);

        return $this->render('@HgabkaMedia/Media/_usage_warning.html.twig', [
            'usages' => $this->usageFinder->find($media),
        ]);
    }

    /**
     * @throws BadRequestException
     * @throws EntityNotFoundException
     * @throws InvalidArgumentException
     * @throws LogicException
     * @throws ORMException
     * @throws UniqueConstraintViolationException
     * @throws \RuntimeException
     */
    #[Route(
        '/delete/{mediaId}',
        name: 'HgabkaMediaBundle_media_delete',
        requirements: ['mediaId' => '\d+'],
    )]
    public function delete(Request $request, int $mediaId): Response
    {
        $this->getAdmin()->checkAccess('delete');

        $em = $this->doctrine->getManager();

        // @var Media $media
        $media = $em->getRepository(Media::class)->getMedia($mediaId);
        $medianame = $media->getName();
        $folder = $media->getFolder();

        $em->getRepository(Media::class)->delete($media);

        $this->addFlash(
            'sonata_flash_success',
            $this->getTranslator()->trans('hg_media.flash.deleted_success.%medianame%', [
                '%medianame%' => $medianame,
            ])
        );

        // If the redirect url is passed via the url we use it
        $redirectUrl = $request->query->get('redirectUrl');
        if (empty($redirectUrl) || (!str_starts_with($redirectUrl, $request->getSchemeAndHttpHost()) && !str_starts_with($redirectUrl, '/'))) {
            $redirectUrl = $this->generateUrl(
                'admin_hgabka_media_media_list',
                ['folderId' => $folder->getId()]
            );
        }

        return new RedirectResponse($redirectUrl);
    }

    /**
     * @throws EntityNotFoundException
     * @throws LogicException
     */
    #[Route(
        'bulkupload/{folderId}',
        name: 'HgabkaMediaBundle_media_bulk_upload',
        requirements: ['folderId' => '\d+'],
    )]
    public function bulkUpload(int $folderId): Response
    {
        $this->getAdmin()->checkAccess('create');

        $em = $this->doctrine->getManager();

        // @var Folder $folder
        $folder = $em->getRepository(Folder::class)->getFolder($folderId);

        return $this->render('@HgabkaMedia/Media/bulkUpload.html.twig', [
            'folder' => $folder,
            'base_template' => $this->getBaseTemplate(),
            'foldermanager' => $this->getFolderManager(),
            'admin' => $this->getAdmin(),
        ]);
    }

    /**
     * @throws EntityNotFoundException
     * @throws FileNotFoundException
     * @throws InvalidArgumentException
     * @throws LogicException
     * @throws ORMException
     */
    #[Route(
        'bulkuploadsubmit/{folderId}',
        name: 'HgabkaMediaBundle_media_bulk_upload_submit',
        requirements: ['folderId' => '\d+'],
    )]
    public function bulkUploadSubmit(int $folderId): Response
    {
        $this->getAdmin()->checkAccess('create');

        // Make sure file is not cached (as it happens for example on iOS devices)
        header('Expires: Mon, 26 Jul 1997 05:00:00 GMT');
        header('Last-Modified: ' . gmdate('D, d M Y H:i:s') . ' GMT');
        header('Cache-Control: no-store, no-cache, must-revalidate');
        header('Cache-Control: post-check=0, pre-check=0', false);
        header('Pragma: no-cache');

        // Settings
        if (ini_get('upload_tmp_dir')) {
            $tempDir = ini_get('upload_tmp_dir');
        } else {
            $tempDir = sys_get_temp_dir();
        }
        $targetDir = rtrim($tempDir, '/') . DIRECTORY_SEPARATOR . 'plupload';
        $maxFileAge = 5 * 60 * 60; // Temp file age in seconds

        // Create target dir
        if (!file_exists($targetDir)) {
            @mkdir($targetDir);
        }

        // Get a file name
        if (array_key_exists('name', $_REQUEST)) {
            $fileName = $_REQUEST['name'];
        } elseif (0 !== count($_FILES)) {
            $fileName = $_FILES['file']['name'];
        } else {
            $fileName = uniqid('file_', false);
        }
        $filePath = $targetDir . DIRECTORY_SEPARATOR . $fileName;

        $chunk = 0;
        $chunks = 0;
        // Chunking might be enabled
        if (array_key_exists('chunk', $_REQUEST)) {
            $chunk = (int) $_REQUEST['chunk'];
        }
        if (array_key_exists('chunks', $_REQUEST)) {
            $chunks = (int) $_REQUEST['chunks'];
        }

        // Remove old temp files
        if (!is_dir($targetDir) || !$dir = opendir($targetDir)) {
            return $this->returnJsonError('100', 'Failed to open temp directory.');
        }

        while (false !== ($file = readdir($dir))) {
            $tmpFilePath = $targetDir . DIRECTORY_SEPARATOR . $file;

            // If temp file is current file proceed to the next
            if ($tmpFilePath === "$filePath.part") {
                continue;
            }

            // Remove temp file if it is older than the max age and is not the current file
            if (preg_match('/\.part$/', $file) && (filemtime($tmpFilePath) < time() - $maxFileAge)) {
                $success = @unlink($tmpFilePath);
                if (true !== $success) {
                    return $this->returnJsonError('106', 'Could not remove temp file: ' . $filePath);
                }
            }
        }
        closedir($dir);

        // Open temp file
        if (!$out = @fopen("$filePath.part", $chunks ? 'ab' : 'wb')) {
            return $this->returnJsonError('102', 'Failed to open output stream.');
        }

        if (0 !== count($_FILES)) {
            if ($_FILES['file']['error'] || !is_uploaded_file($_FILES['file']['tmp_name'])) {
                return $this->returnJsonError('103', 'Failed to move uploaded file.');
            }

            // Read binary input stream and append it to temp file
            if (!$input = @fopen($_FILES['file']['tmp_name'], 'r')) {
                return $this->returnJsonError('101', 'Failed to open input stream.');
            }
        } else {
            if (!$input = @fopen('php://input', 'r')) {
                return $this->returnJsonError('101', 'Failed to open input stream.');
            }
        }

        while ($buff = fread($input, 4096)) {
            fwrite($out, $buff);
        }

        @fclose($out);
        @fclose($input);

        // Check if file has been uploaded
        if (!$chunks || $chunk === $chunks - 1) {
            // Strip the temp .part suffix off
            rename("$filePath.part", $filePath);
        }

        $em = $this->doctrine->getManager();
        // @var Folder $folder
        $folder = $em->getRepository(Folder::class)->getFolder($folderId);
        $file = new File($filePath);

        try {
            $handler = $this->getManager()->getHandler($file);
            $handler->setHgabkaUtils($this->getUtils());
            // @var Media $media
            $media = $this->getManager()->getHandler($file)->createNew($file);
            $media->setFolder($folder);
            $em->getRepository(Media::class)->save($media);
        } catch (Exception $e) {
            return $this->returnJsonError('104', 'Failed performing save on media-manager' . $e->getMessage());
        }

        $success = unlink($filePath);
        if (true !== $success) {
            return $this->returnJsonError('105', 'Could not remove temp file: ' . $filePath);
        }

        // Return Success JSON-RPC response
        return new JsonResponse([
            'jsonrpc' => '2.0',
            'result' => '',
            'id' => 'id',
            'duplicate' => $this->duplicateWarning($media),
        ]);
    }

    /**
     * @throws EntityNotFoundException
     * @throws InvalidArgumentException
     * @throws JsonException
     * @throws LogicException
     * @throws ORMException
     * @throws UniqueConstraintViolationException
     * @throws BadRequestException
     */
    #[Route(
        'drop/{folderId}',
        name: 'HgabkaMediaBundle_media_drop_upload',
        requirements: ['folderId' => '\d+'],
        methods: ['GET', 'POST'],
    )]
    public function drop(Request $request, int $folderId): Response
    {
        $this->getAdmin()->checkAccess('create');

        $em = $this->doctrine->getManager();

        // @var Folder $folder
        $folder = $em->getRepository(Folder::class)->getFolder($folderId);

        if (array_key_exists('files', $_FILES) && 0 === $_FILES['files']['error']) {
            $drop = $request->files->get('files');
        } elseif ($request->files->get('file')) {
            $drop = $request->files->get('file');
        } else {
            $drop = RequestHelper::get($request, 'text');
        }
        $media = $this->getManager()->createNew($drop);
        if ($media) {
            $media->setFolder($folder);
            $em->getRepository(Media::class)->save($media);
            $this->flashDuplicate($media);

            return new Response(json_encode(['status' => $this->getTranslator()->trans('kuma_admin.media.flash.drop_success')], JSON_THROW_ON_ERROR));
        }

        $this->addFlash(
            FlashTypes::DANGER,
            $this->getTranslator()->trans('kuma_admin.media.flash.drop_unrecognized')
        );

        return new Response(json_encode(['status' => $this->getTranslator()->trans('kuma_admin.media.flash.drop_unrecognized')], JSON_THROW_ON_ERROR));
    }

    /**
     * @throws LogicException
     * @throws EntityNotFoundException
     * @throws ORMException
     * @throws UniqueConstraintViolationException
     * @throws ServiceCircularReferenceException
     * @throws \RuntimeException
     */
    #[Route(
        'create/{folderId}/{type}',
        name: 'HgabkaMediaBundle_media_create',
        requirements: ['folderId' => '\d+', 'type' => '.+'],
        methods: ['GET', 'POST'],
    )]
    public function create(Request $request, int $folderId, string $type): Response
    {
        $this->getAdmin()->checkAccess('create');

        $params = $this->createAndRedirect($request, $folderId, $type, 'admin_hgabka_media_media_list');
        if ($params instanceof Response) {
            return $params;
        }

        $params['base_template'] = $this->getBaseTemplate();
        $params['foldermanager'] = $this->getFolderManager();
        $params['admin'] = $this->getAdmin();

        return $this->render('@HgabkaMedia/Media/create.html.twig', $params);
    }

    /**
     * @throws LogicException
     * @throws NotFoundHttpException
     * @throws EntityNotFoundException
     * @throws ORMException
     * @throws UniqueConstraintViolationException
     * @throws BadRequestException
     * @throws ServiceCircularReferenceException
     * @throws \RuntimeException
     */
    #[Route(
        'create/modal/{folderId}/{type}',
        name: 'HgabkaMediaBundle_media_modal_create',
        requirements: ['folderId' => '\d+', 'type' => '.+'],
        methods: ['GET', 'POST'],
    )]
    public function createModal(Request $request, int $folderId, string $type): Response
    {
        $this->getAdmin()->checkAccess('create');

        $cKEditorFuncNum = RequestHelper::get($request, 'CKEditorFuncNum');
        $linkChooser = RequestHelper::get($request, 'linkChooser');

        $extraParams = [];
        if (null !== $cKEditorFuncNum) {
            $extraParams['CKEditorFuncNum'] = $cKEditorFuncNum;
        }
        if (!empty($linkChooser)) {
            $extraParams['linkChooser'] = $linkChooser;
        }

        $params = $this->createAndRedirect(
            $request,
            $folderId,
            $type,
            'HgabkaMediaBundle_chooser_show_folder',
            $extraParams,
            true
        );

        if ($params instanceof Response) {
            return $params;
        }

        throw $this->createNotFoundException('Error');
    }

    /**
     * @throws BadRequestException
     * @throws EntityNotFoundException
     * @throws InvalidArgumentException
     * @throws LogicException
     * @throws ORMException
     * @throws UniqueConstraintViolationException
     */
    #[Route(
        'move/',
        name: 'HgabkaMediaBundle_media_move',
        methods: ['POST'],
    )]
    public function moveMedia(Request $request): Response
    {
        $this->getAdmin()->checkAccess('edit');

        $mediaId = $request->request->getInt('mediaId');
        $folderId = $request->request->getInt('folderId');

        if (empty($mediaId) || empty($folderId)) {
            return new JsonResponse(['error' => ['title' => 'Missing media id or folder id']], 400);
        }

        $em = $this->doctrine->getManager();
        $mediaRepo = $em->getRepository(Media::class);

        $media = $mediaRepo->getMedia($mediaId);
        $folder = $em->getRepository(Folder::class)->getFolder($folderId);

        $media->setFolder($folder);
        $mediaRepo->save($media);

        return new JsonResponse();
    }

    /**
     * @throws InvalidArgumentException
     * @throws LogicException
     * @throws RuntimeException
     * @throws \Symfony\Component\Form\Exception\LogicException
     */
    #[Route(
        '/bulk-move',
        name: 'HgabkaMediaBundle_media_bulk_move',
    )]
    public function bulkMove(Request $request): Response
    {
        $this->getAdmin()->checkAccess('edit');

        $em = $this->doctrine->getManager();
        $mediaRepo = $em->getRepository(Media::class);
        $form = $this->createForm(BulkMoveMediaType::class);

        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            /** @var Folder $folder */
            $folder = $form->getData()['folder'];
            $mediaIds = explode(',', $form->getData()['media']);

            $mediaRepo->createQueryBuilder('m')
                      ->update()
                      ->set('m.folder', $folder->getId())
                      ->where('m.id in (:mediaIds)')
                      ->setParameter('mediaIds', $mediaIds)
                      ->getQuery()
                      ->execute();

            $this->addFlash('sonata_flash_success', $this->getTranslator()->trans('hg_media.folder.bulk_move.success.text'));

            return new JsonResponse(
                [
                    'Success' => 'The media is moved',
                ]
            );
        }

        return $this->render(
            '@HgabkaMedia/Folder/bulk-move-modal_form.html.twig',
            [
                'form' => $form->createView(),
            ]
        );
    }

    /**
     * @throws AccessDeniedException
     * @throws ParameterNotFoundException
     * @throws InvalidArgumentException
     * @throws FileNotFound
     */
    #[Route(
        '/download/{media}',
        name: 'HgabkaMediaBundle_admin_download_attachment',
    )]
    public function download(Media $media, ParameterBagInterface $params): Response
    {
        return $this->getDownloadResponse($media, $params);
    }

    /**
     * @throws AccessDeniedException
     * @throws ParameterNotFoundException
     * @throws InvalidArgumentException
     * @throws FileNotFound
     */
    #[Route(
        '/download-inline/{media}',
        name: 'HgabkaMediaBundle_admin_download_inline',
    )]
    public function inline(Media $media, ParameterBagInterface $params): Response
    {
        return $this->getDownloadResponse($media, $params, HeaderUtils::DISPOSITION_INLINE);
    }

    /**
     * @throws InvalidArgumentException
     */
    private function returnJsonError(?string $code, ?string $message): JsonResponse
    {
        return new JsonResponse([
            'jsonrpc' => '2.0',
            'error' => [
                'code' => $code,
                'message' => $message,
            ],
            'id' => 'id',
        ]);
    }

    /**
     * @param string               $redirectUrl The url where we want to redirect to on success
     * @param array<string, mixed> $extraParams The extra parameters that will be passed wen redirecting
     *
     * @throws EntityNotFoundException
     * @throws InvalidArgumentException
     * @throws LogicException
     * @throws \Symfony\Component\Form\Exception\LogicException
     * @throws ORMException
     * @throws UniqueConstraintViolationException
     * @throws ServiceCircularReferenceException
     * @throws \RuntimeException
     *
     * @return array<string, mixed>|Response
     */
    private function createAndRedirect(Request $request, int $folderId, string $type, string $redirectUrl, array $extraParams = [], bool $isInModal = false): array|Response
    {
        $em = $this->doctrine->getManager();

        // @var Folder $folder
        $folder = $em->getRepository(Folder::class)->getFolder($folderId);

        // @var MediaManager $mediaManager
        $mediaManager = $this->getManager();
        $handler = $mediaManager->getHandlerForType($type);
        $media = new Media();
        $media->setCurrentLocale($this->getUtils()->getCurrentLocale());
        // the fields of the form depend on the folder
        $media->setFolder($folder);
        $helper = $handler->getFormHelper($media);

        $form = $this->createForm($handler->getFormType(), $helper, $handler->getFormTypeOptions());

        if ($request->isMethod('POST')) {
            $params = ['folderId' => $folder->getId()];
            $params = array_merge($params, $extraParams);

            $form->handleRequest($request);

            if ($form->isSubmitted() && $form->isValid()) {
                $media = $helper->getMedia();
                $media->setFolder($folder);
                $em->getRepository(Media::class)->save($media);

                $this->addFlash(
                    'sonata_flash_success',
                    $this->getTranslator()->trans('hg_media.flash.created', [
                        '%medianame%' => $media->getName(),
                    ])
                );
                $this->flashDuplicate($media);

                return new RedirectResponse($this->generateUrl($redirectUrl, $params));
            }

            if ($isInModal) {
                $this->addFlash(
                    'sonata_flash_error',
                    $this->getTranslator()->trans('hg_media.flash.not_created', [
                        '%mediaerrors%' => $form->getErrors(true, true),
                    ])
                );

                return new RedirectResponse($this->generateUrl($redirectUrl, $params));
            }
        }

        return [
            'type' => $type,
            'form' => $form->createView(),
            'folder' => $folder,
            'admin' => $this->getAdmin(),
        ];
    }

    /**
     * The upload is kept, the editor is only told that the file was there already. The message is HTML.
     */
    private function duplicateWarning(Media $media): ?string
    {
        $duplicates = $this->doctrine->getManager()->getRepository(Media::class)->findDuplicatesOf($media);
        if ([] === $duplicates) {
            return null;
        }

        $links = array_map(fn (Media $other): string => sprintf(
            '<a href="%s">%s</a>',
            htmlspecialchars($this->generateUrl('HgabkaMediaBundle_media_show', ['mediaId' => $other->getId()])),
            htmlspecialchars(($other->getName() ?: $other->getOriginalFilename()) . ' (' . $other->getFolder()?->getName() . ')'),
        ), array_slice($duplicates, 0, 3));

        return $this->getTranslator()->trans('hg_media.duplicates.warning', [
            '%medianame%' => htmlspecialchars((string) ($media->getName() ?: $media->getOriginalFilename())),
            '%existing%' => implode(', ', $links),
        ]);
    }

    private function flashDuplicate(Media $media): void
    {
        $warning = $this->duplicateWarning($media);
        if (null !== $warning) {
            $this->addFlash('sonata_flash_info', $warning);
        }
    }
}
