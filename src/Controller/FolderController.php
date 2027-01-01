<?php

namespace Hgabka\MediaBundle\Controller;

use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\ORM\EntityManager;
use Doctrine\ORM\EntityNotFoundException;
use Doctrine\ORM\Exception\ORMException;
use Exception;
use Hgabka\MediaBundle\Entity\Folder;
use Hgabka\MediaBundle\Entity\Media;
use Hgabka\MediaBundle\Form\SubFolderType;
use Hgabka\MediaBundle\Usage\MediaUsageFinder;
use Hgabka\UtilsBundle\Helper\RequestHelper;
use InvalidArgumentException;
use LogicException;
use Symfony\Component\Form\Exception\RuntimeException;
use Symfony\Component\Form\Extension\Core\Type\CheckboxType;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\HttpFoundation\Exception\BadRequestException;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/**
 * FolderController.
 */
class FolderController extends BaseMediaController
{
    /**
     * @throws EntityNotFoundException
     * @throws InvalidArgumentException
     * @throws LogicException
     * @throws ORMException
     * @throws UniqueConstraintViolationException
     * @throws BadRequestException
     * @throws \RuntimeException
     */
    #[Route(
        '/delete/{folderId}',
        name: 'HgabkaMediaBundle_folder_delete',
        requirements: ['folderId' => '\d+']
    )]
    public function deleteAction(Request $request, int $folderId): RedirectResponse
    {
        $this->getAdmin()->checkAccess('delete');

        /** @var EntityManager $em */
        $em = $this->doctrine->getManager();

        // @var Folder $folder
        $folder = $em->getRepository(Folder::class)->getFolder($folderId);
        $folderName = $folder->getName();
        $parentFolder = $folder->getParent();

        if (null === $parentFolder) {
            $this->addFlash(
                'sonata_flash_error',
                $this->getTranslator()->trans('hg_media.folder.delete.failure.text', [
                    '%folder%' => $folderName,
                ])
            );
        } elseif ($folder->isInternal()) {
            $this->addFlash(
                'sonata_flash_error',
                $this->getTranslator()->trans('hg_media.folder.delete.failure.text', [
                    '%folder%' => $folderName,
                ])
            );
            $folderId = $parentFolder->getId();
        } else {
            $moved = $em->getRepository(Folder::class)->delete($folder);
            $this->addFlash(
                'sonata_flash_success',
                $this->getTranslator()->trans('hg_media.folder.delete.success.text', [
                    '%folder%' => $folderName,
                ])
            );
            $this->addMovedFlashes($moved, $parentFolder);
            $folderId = $parentFolder->getId();
        }
        if (str_contains((string) $request->headers->get('referer'), 'chooser')) {
            $redirect = 'HgabkaMediaBundle_chooser_show_folder';
        } else {
            $redirect = 'admin_hgabka_media_media_list';
        }

        $type = RequestHelper::get($request, 'type');

        return new RedirectResponse(
            $this->generateUrl(
                $redirect,
                [
                    'folderId' => $folderId,
                    'type' => $type,
                ]
            )
        );
    }

    /**
     * The warning of the delete and the empty modals: how many of the files to be deleted are used, and where.
     *
     * @throws BadRequestException
     * @throws EntityNotFoundException
     * @throws LogicException
     */
    #[Route(
        '/usage/{folderId}',
        name: 'HgabkaMediaBundle_folder_usage',
        requirements: ['folderId' => '\d+'],
        methods: ['GET'],
    )]
    public function usageAction(Request $request, int $folderId, MediaUsageFinder $usageFinder): Response
    {
        $this->getAdmin()->checkAccess('delete');

        $em = $this->doctrine->getManager();
        $folders = [$em->getRepository(Folder::class)->getFolder($folderId)];
        // the deletion takes the subfolders too, the emptying only when asked for
        if ($request->query->getBoolean('children')) {
            for ($i = 0; $i < count($folders); ++$i) {
                array_push($folders, ...$folders[$i]->getChildren()->getValues());
            }
        }

        $media = $em->getRepository(Media::class)->findBy(['folder' => $folders, 'deleted' => false]);

        return $this->render('@HgabkaMedia/Folder/_usage_warning.html.twig', $usageFinder->findMany($media) + ['total' => count($media)]);
    }

    /**
     * @throws EntityNotFoundException
     * @throws Exception
     * @throws InvalidArgumentException
     * @throws LogicException
     * @throws \Symfony\Component\Form\Exception\LogicException
     * @throws ORMException
     */
    #[Route(
        '/subcreate/{folderId}',
        name: 'HgabkaMediaBundle_folder_sub_create',
        requirements: ['folderId' => '\d+'],
        methods: ['GET', 'POST']
    )]
    public function subCreateAction(Request $request, int $folderId): Response
    {
        $this->getAdmin()->checkAccess('create');

        /** @var EntityManager $em */
        $em = $this->doctrine->getManager();

        // @var Folder $parent
        $parent = $em->getRepository(Folder::class)->getFolder($folderId);
        $folder = new Folder();
        $folder->setParent($parent);
        $folder->setCurrentLocale($this->getUtils()->getCurrentLocale());
        $form = $this->createForm(SubFolderType::class, $folder);
        if ($request->isMethod('POST')) {
            $form->handleRequest($request);
            if ($form->isSubmitted() && $form->isValid()) {
                $em->getRepository(Folder::class)->save($folder);
                $this->addFlash(
                    'sonata_flash_success',
                    $this->getTranslator()->trans('hg_media.folder.addsub.success.text', [
                        '%folder%' => $folder->getName(),
                    ])
                );
                if (str_contains((string) $request->headers->get('referer'), 'chooser')) {
                    $redirect = 'HgabkaMediaBundle_chooser_show_folder';
                } else {
                    $redirect = 'admin_hgabka_media_media_list';
                }

                $type = RequestHelper::get($request, 'type');

                return new RedirectResponse(
                    $this->generateUrl(
                        $redirect,
                        [
                            'folderId' => $folder->getId(),
                            'type' => $type,
                        ]
                    )
                );
            }
        }

        $galleries = $em->getRepository(Folder::class)->getAllFolders();

        return $this->render(
            '@HgabkaMedia/Folder/addsub-modal.html.twig',
            [
                'subform' => $form->createView(),
                'galleries' => $galleries,
                'folder' => $folder,
                'parent' => $parent,
                'admin' => $this->getAdmin(),
            ]
        );
    }

    /**
     * @throws EntityNotFoundException
     * @throws InvalidArgumentException
     * @throws LogicException
     * @throws RuntimeException
     * @throws \Symfony\Component\Form\Exception\LogicException
     * @throws ORMException
     * @throws UniqueConstraintViolationException
     * @throws \RuntimeException
     */
    #[Route(
        '/empty/{folderId}',
        name: 'HgabkaMediaBundle_folder_empty',
        requirements: ['folderId' => '\d+'],
        methods: ['GET', 'POST']
    )]
    public function emptyAction(Request $request, int $folderId): Response
    {
        $this->getAdmin()->checkAccess('delete');

        /** @var EntityManager $em */
        $em = $this->doctrine->getManager();

        // @var Folder $folder
        $folder = $em->getRepository(Folder::class)->getFolder($folderId);

        $form = $this->createEmptyForm();

        if ($request->isMethod('POST')) {
            $form->handleRequest($request);
            if ($form->isSubmitted() && $form->isValid()) {
                $data = $form->getData();
                $alsoDeleteFolders = $data['checked'];

                $moved = $em->getRepository(Folder::class)->emptyFolder($folder, $alsoDeleteFolders);

                $this->addFlash(
                    'sonata_flash_success',
                    $this->getTranslator()->trans('hg_media.folder.empty.success.text', [
                        '%folder%' => $folder->getName(),
                    ])
                );
                $this->addMovedFlashes($moved, $folder);
                if (str_contains((string) $request->headers->get('referer'), 'chooser')) {
                    $redirect = 'HgabkaMediaBundle_chooser_show_folder';
                } else {
                    $redirect = 'admin_hgabka_media_media_list';
                }

                return new RedirectResponse(
                    $this->generateUrl(
                        $redirect,
                        [
                            'folderId' => $folder->getId(),
                            'folder' => $folder,
                        ]
                    )
                );
            }
        }

        return $this->render(
            '@HgabkaMedia/Folder/empty-modal.html.twig',
            [
                'form' => $form->createView(),
            ]
        );
    }

    /**
     * @throws InvalidArgumentException
     * @throws LogicException
     * @throws \RuntimeException
     */
    #[Route(
        '/reorder',
        name: 'HgabkaMediaBundle_folder_reorder'
    )]
    public function reorderAction(Request $request): Response
    {
        $this->getAdmin()->checkAccess('edit');
        $folders = [];
        $nodeIds = RequestHelper::get($request, 'nodes');
        $changeParents = RequestHelper::get($request, 'parent');

        $em = $this->doctrine->getManager();
        $repository = $em->getRepository(Folder::class);

        foreach ($nodeIds as $id) {
            $folders[] = $repository->find($id);
        }

        if (!empty($changeParents)) {
            foreach ($folders as $folder) {
                $newParentId = $changeParents[$folder->getId()] ?? null;
                if ($newParentId) {
                    $parent = $repository->find($newParentId);
                    if ($parent) {
                        $folder->setParent($parent);
                    }
                }
            }
            $em->flush();
        }

        foreach ($folders as $folder) {
            $repository->moveDown($folder, true);
        }

        $em->flush();

        return new JsonResponse(
            [
                'Success' => 'The node-translations for have got new weight values',
            ]
        );
    }

    private function createEmptyForm(): FormInterface
    {
        $defaultData = ['checked' => false];
        $form = $this->createFormBuilder($defaultData)
            ->add('checked', CheckboxType::class, ['required' => false, 'label' => 'media.folder.empty.modal.checkbox'])
            ->getForm();

        return $form;
    }

    /**
     * @param list<Folder> $folders
     */
    private function addMovedFlashes(array $folders, Folder $target): void
    {
        foreach ($folders as $folder) {
            $this->addFlash(
                'sonata_flash_info',
                $this->getTranslator()->trans('hg_media.internal_folder_moved', [
                    '%folder%' => $folder->getName(),
                    '%parent%' => $target->getName(),
                ])
            );
        }
    }
}
