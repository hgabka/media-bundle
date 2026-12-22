<?php

namespace Hgabka\MediaBundle\Controller;

use Doctrine\ORM\EntityNotFoundException;
use Doctrine\Persistence\ManagerRegistry;
use Hgabka\MediaBundle\Entity\Folder;
use Hgabka\MediaBundle\Entity\Media;
use Hgabka\MediaBundle\Form\SubFolderType;
use Hgabka\MediaBundle\Helper\MediaManager;
use Hgabka\UtilsBundle\Helper\RequestHelper;
use LogicException;
use Symfony\Component\DependencyInjection\Exception\ParameterNotFoundException;
use Symfony\Component\DependencyInjection\Exception\ServiceCircularReferenceException;
use Symfony\Component\DependencyInjection\Exception\ServiceNotFoundException;
use Symfony\Component\Form\FormView;
use Symfony\Component\HttpFoundation\Exception\BadRequestException;
use Symfony\Component\HttpFoundation\Exception\SessionNotFoundException;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;

use function is_int;

/**
 * ChooserController.
 */
class ChooserController extends BaseMediaController
{
    /**
     * @throws LogicException
     * @throws SessionNotFoundException
     * @throws EntityNotFoundException
     * @throws BadRequestException
     */
    #[Route(
        '/chooser',
        name: 'HgabkaMediaBundle_chooser'
    )]
    public function chooserIndexAction(Request $request, ManagerRegistry $doctrine): Response
    {
        $this->getAdmin()->checkAccess('list');

        $em = $doctrine->getManager();
        $session = $request->getSession();

        $type = RequestHelper::get($request, 'type', 'all');
        $cKEditorFuncNum = RequestHelper::get($request, 'CKEditorFuncNum');
        $linkChooser = RequestHelper::get($request, 'linkChooser');

        $folderName = RequestHelper::get($request, 'foldername');

        $folderId = false;

        if (!empty($folderName)) {
            $folder = $em->getRepository(Folder::class)->findOneBy(['internalName' => $folderName]);
            if ($folder) {
                $folderId = $folder->getId();
            }
        }

        $fid = RequestHelper::get($request, 'folderid');
        if (empty($folderId) && !empty($fid)) {
            $folder = $em->getRepository(Folder::class)->find($fid);
            if ($folder) {
                $folderId = $fid;
            }
        }

        // Go to the last visited folder
        if (empty($folderId) && $session->get('last-media-folder')) {
            try {
                $em->getRepository(Folder::class)->getFolder($session->get('last-media-folder'));
                $folderId = $session->get('last-media-folder');
            } catch (EntityNotFoundException) {
                // the last visited folder does not exist any more: the default one is used
            }
        }

        if (!$folderId) {
            $folderConfig = (array) $this->getParameter('hgabka_media.default_ckeditor_folders');
            $defaultFolder = 'image' === $type ? ($folderConfig['images'] ?? null) : ($folderConfig['files'] ?? null);

            $repo = $em->getRepository(Folder::class);
            if (!empty($defaultFolder)) {
                if (is_int($defaultFolder)) {
                    $folder = $repo->find($defaultFolder);
                } else {
                    $folder = $repo->findOneBy(['internalName' => $defaultFolder]);
                }

                $folderId = $folder ? $folder->getId() : null;
            }

            if (empty($folderId)) {
                // Redirect to the first top folder
                // @var Folder $firstFolder
                $firstFolder = $repo->getFirstTopFolder();
                $folderId = $firstFolder->getId();
            }
        }

        $params = [
            'folderId' => $folderId,
            'type' => $type,
            'CKEditorFuncNum' => $cKEditorFuncNum,
            'linkChooser' => $linkChooser,
            'admin' => $this->getAdmin(),
        ];

        return $this->redirectToRoute('HgabkaMediaBundle_chooser_show_folder', $params);
    }

    /**
     * @throws BadRequestException
     * @throws EntityNotFoundException
     * @throws LogicException
     * @throws SessionNotFoundException
     * @throws AccessDeniedException
     * @throws ServiceCircularReferenceException
     */
    #[Route(
        '/chooser/{folderId}',
        name: 'HgabkaMediaBundle_chooser_show_folder',
        requirements: ['folderId' => '\d+']
    )]
    public function chooserShowFolderAction(Request $request, ManagerRegistry $doctrine, int $folderId): Response
    {
        $this->getAdmin()->checkAccess('list');
        $session = $request->getSession();

        $type = RequestHelper::get($request, 'type');
        $cKEditorFuncNum = RequestHelper::get($request, 'CKEditorFuncNum');
        $linkChooser = RequestHelper::get($request, 'linkChooser');

        // Remember the last visited folder in the session
        $session->set('last-media-folder', $folderId);

        // Check when user switches between thumb -and list view
        $viewMode = $request->query->get('viewMode');
        if ('list-view' === $viewMode) {
            $session->set('media-list-view', true);
        } elseif ('thumb-view' === $viewMode) {
            $session->remove('media-list-view');
        }

        // @var MediaManager $mediaHandler
        $mediaHandler = $this->getManager();

        $repo = $doctrine->getRepository(Folder::class);

        // @var Folder $folder
        $folder = empty($folderId) ? $repo->getFirstTopFolder() : $repo->getFolder($folderId);

        $handler = $type ? $mediaHandler->getHandlerForType($type) : null;

        $mediaManager = $this->getManager();

        $sub = new Folder();
        $sub->setParent($folder);
        $sub->setCurrentLocale($this->getUtils()->getCurrentLocale());
        $subForm = $this->createForm(SubFolderType::class, $sub, ['folder' => $sub]);

        $linkChooserLink = null;
        if (!empty($linkChooser)) {
            $params = [];
            if (null !== $cKEditorFuncNum) {
                $params['CKEditorFuncNum'] = $cKEditorFuncNum;
                $routeName = 'HgabkaNodeBundle_ckselecturl';
            } else {
                $routeName = 'HgabkaNodeBundle_selecturl';
            }
            $linkChooserLink = $this->generateUrl($routeName, $params);
        }
        $orderBy = $request->query->get('orderBy', 'updatedAt');
        $orderDirection = $request->query->get('orderDirection', 'DESC');

        $this->buildFilters();
        $this->getFilterBuilder()->bindRequest($request);

        $viewVariabels = [
            'cKEditorFuncNum' => $cKEditorFuncNum,
            'linkChooser' => $linkChooser,
            'linkChooserLink' => $linkChooserLink,
            'mediamanager' => $mediaManager,
            'foldermanager' => $this->getFolderManager(),
            'handler' => $handler,
            'type' => $type,
            'folder' => $folder,
            'pagerfanta' => $this->getPager($request, $folder),
            'orderByFields' => ['name', 'contentType', 'updatedAt', 'filesize'],
            'base_template' => $this->getBaseTemplate(),
            'orderBy' => $orderBy,
            'orderDirection' => $orderDirection,
            'subform' => $subForm->createView(),
            'admin' => $this->getAdmin(),
            'filter' => $this->getFilterBuilder(),
        ];

        // generate all forms
        $forms = [];

        foreach ($mediaManager->getFolderAddActions() as $addAction) {
            $forms[$addAction['type']] = $this->createTypeFormView($mediaHandler, $addAction['type']);
        }

        $viewVariabels['forms'] = $forms;

        return $this->render('@HgabkaMedia/Chooser/chooserShowFolder.html.twig', $viewVariabels);
    }

    /**
     * @throws ParameterNotFoundException
     * @throws ServiceCircularReferenceException
     * @throws ServiceNotFoundException
     */
    private function createTypeFormView(MediaManager $mediaManager, string $type): FormView
    {
        $handler = $mediaManager->getHandlerForType($type);
        $media = new Media();
        $media->setCurrentLocale($this->getUtils()->getCurrentLocale());
        $helper = $handler->getFormHelper($media);

        return $this->createForm($handler->getFormType(), $helper, $handler->getFormTypeOptions())->createView();
    }
}
