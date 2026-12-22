<?php

namespace Hgabka\MediaBundle\Controller;

use Doctrine\ORM\EntityNotFoundException;
use Doctrine\ORM\Exception\ORMException;
use Exception;
use Hgabka\MediaBundle\Entity\Folder;
use Hgabka\MediaBundle\Entity\Media;
use Hgabka\MediaBundle\Form\FolderType;
use Hgabka\MediaBundle\Form\SubFolderType;
use Hgabka\MediaBundle\Helper\FolderManager;
use Hgabka\MediaBundle\Traits\MediaControllerTrait;
use InvalidArgumentException;
use Sonata\AdminBundle\Controller\CRUDController;
use Symfony\Component\Form\Exception\LogicException;
use Symfony\Component\Form\Extension\Core\Type\CheckboxType;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\HttpFoundation\Exception\BadRequestException;
use Symfony\Component\HttpFoundation\Exception\SessionNotFoundException;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Contracts\Service\Attribute\Required;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * @extends CRUDController<Media>
 */
class MediaAdminController extends CRUDController
{
    use MediaControllerTrait;

    #[Required]
    public function setFolderManager(FolderManager $folderManager): void
    {
        $this->folderManager = $folderManager;
    }

    #[Required]
    public function setTranslator(TranslatorInterface $translator): self
    {
        $this->translator = $translator;

        return $this;
    }

    /**
     * @throws BadRequestException
     * @throws EntityNotFoundException
     * @throws Exception
     * @throws InvalidArgumentException
     * @throws LogicException
     * @throws SessionNotFoundException
     * @throws \LogicException
     * @throws ORMException
     */
    public function listAction(Request $request): Response
    {
        $this->admin->checkAccess('list');

        $preResponse = $this->preList($request);
        if (null !== $preResponse) {
            return $preResponse;
        }

        $session = $request->getSession();

        // Check when user switches between thumb -and list view
        $viewMode = $request->query->get('viewMode');
        if ('list-view' === $viewMode) {
            $session->set('media-list-view', true);
        } elseif ('thumb-view' === $viewMode) {
            $session->remove('media-list-view');
        }

        $mediaManager = $this->manager;

        $em = $this->doctrine;
        $repo = $em->getRepository(Folder::class);

        $folderId = $request->query->getInt('folderId');
        $folder = empty($folderId) ? $repo->getFirstTopFolder() : $repo->getFolder($folderId);

        $sub = new Folder();
        $sub->setParent($folder);
        $subForm = $this->createForm(SubFolderType::class, $sub, ['folder' => $sub]);

        $emptyForm = $this->createEmptyForm();

        $editForm = $this->createForm(FolderType::class, $folder, ['folder' => $folder]);

        if ($request->isMethod('POST')) {
            $editForm->handleRequest($request);
            if ($editForm->isValid()) {
                $repo->save($folder);

                $this->addFlash(
                    'sonata_flash_success',
                    $this->translator->trans('hg_media.folder.show.success.text', [
                        '%folder%' => $folder->getName(),
                    ])
                );

                return new RedirectResponse(
                    $this->generateUrl(
                        'admin_hgabka_media_media_list',
                        ['folderId' => $folderId]
                    )
                );
            }
        }
        $orderBy = $request->query->get('orderBy', 'updatedAt');
        $orderDirection = $request->query->get('orderDirection', 'DESC');

        $this->buildFilters();
        $this->getFilterBuilder()->bindRequest($request);

        $params = [
            'foldermanager' => $this->folderManager,
            'mediamanager' => $mediaManager,
            'subform' => $subForm->createView(),
            'emptyform' => $emptyForm->createView(),
            'editform' => $editForm->createView(),
            'folder' => $folder,
            'type' => null,
            'pagerfanta' => $this->getPager($request, $folder),
            'orderByFields' => ['name', 'contentType', 'updatedAt', 'filesize'],
            'base_template' => $this->getBaseTemplate(),
            'orderBy' => $orderBy,
            'orderDirection' => $orderDirection,
            'filter' => $this->getFilterBuilder(),
            'admin' => $this->getAdmin(),
        ];

        return $this->render('@HgabkaMedia/Folder/show.html.twig', $params);
    }

    private function createEmptyForm(): FormInterface
    {
        $defaultData = ['checked' => false];
        $form = $this->createFormBuilder($defaultData)
                     ->add('checked', CheckboxType::class, ['required' => false, 'label' => 'hg_media.folder.empty.modal.checkbox'])
                     ->getForm();

        return $form;
    }
}
