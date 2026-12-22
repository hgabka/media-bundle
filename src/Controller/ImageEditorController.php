<?php

namespace Hgabka\MediaBundle\Controller;

use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\ORM\EntityNotFoundException;
use Doctrine\ORM\Exception\ORMException;
use Hgabka\MediaBundle\Entity\Media;
use Hgabka\MediaBundle\Helper\Image\EditedImageSaver;
use Hgabka\MediaBundle\Helper\Image\ImageHandler;
use InvalidArgumentException;
use LogicException;
use RuntimeException;
use Symfony\Component\HttpFoundation\Exception\BadRequestException;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Receives the picture made by the image editor of the media show page.
 */
class ImageEditorController extends BaseMediaController
{
    public const string CSRF_TOKEN_PREFIX = 'hg_media_image_editor';

    /**
     * @throws BadRequestException
     * @throws EntityNotFoundException
     * @throws InvalidArgumentException
     * @throws LogicException
     * @throws RuntimeException
     * @throws ORMException
     * @throws UniqueConstraintViolationException
     */
    #[Route(
        '/image-editor/{mediaId}',
        name: 'HgabkaMediaBundle_image_editor_save',
        requirements: ['mediaId' => '\d+'],
        methods: ['POST'],
    )]
    public function save(Request $request, int $mediaId, EditedImageSaver $saver): JsonResponse
    {
        $this->getAdmin()->checkAccess('create');

        if (!$this->isCsrfTokenValid(self::CSRF_TOKEN_PREFIX . $mediaId, (string) $request->request->get('_token'))) {
            return $this->errorResponse('hg_media.media.image_editor.save_error', 403);
        }

        $original = $this->doctrine->getRepository(Media::class)->getMedia($mediaId);
        $image = $request->files->get('image');
        if (!$image instanceof UploadedFile || !ImageHandler::isEditable($original)) {
            return $this->errorResponse('hg_media.media.image_editor.save_error', 400);
        }

        try {
            $media = $saver->save($original, $image, ...$this->getFocusPoint($request));
        } catch (InvalidArgumentException) {
            return $this->errorResponse('hg_media.media.image_editor.save_error', 400);
        }

        $this->addFlash(
            'sonata_flash_success',
            $this->getTranslator()->trans('hg_media.flash.created', ['%medianame%' => $media->getName()])
        );

        return new JsonResponse(['url' => $this->generateUrl('HgabkaMediaBundle_media_show', ['mediaId' => $media->getId()])]);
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
        '/image-editor/{mediaId}/focus-point',
        name: 'HgabkaMediaBundle_image_editor_focus_point',
        requirements: ['mediaId' => '\d+'],
        methods: ['POST'],
    )]
    public function saveFocusPoint(Request $request, int $mediaId): JsonResponse
    {
        $this->getAdmin()->checkAccess('edit');

        if (!$this->isCsrfTokenValid(self::CSRF_TOKEN_PREFIX . $mediaId, (string) $request->request->get('_token'))) {
            return $this->errorResponse('hg_media.media.image_editor.save_error', 403);
        }

        $repository = $this->doctrine->getRepository(Media::class);
        $media = $repository->getMedia($mediaId);
        if (!ImageHandler::isEditable($media)) {
            return $this->errorResponse('hg_media.media.image_editor.save_error', 400);
        }

        $media->setFocusPoint(...$this->getFocusPoint($request));
        $repository->save($media);

        $this->addFlash('sonata_flash_success', $this->getTranslator()->trans('hg_media.media.image_editor.focus_saved'));

        return new JsonResponse(['url' => $this->generateUrl('HgabkaMediaBundle_media_show', ['mediaId' => $mediaId])]);
    }

    /**
     * @throws BadRequestException
     *
     * @return array{null|float, null|float} the posted focus point, nulls when there is none
     */
    private function getFocusPoint(Request $request): array
    {
        $x = $request->request->get('focusX');
        $y = $request->request->get('focusY');

        return is_numeric($x) && is_numeric($y) ? [(float) $x, (float) $y] : [null, null];
    }

    /**
     * @throws InvalidArgumentException
     */
    private function errorResponse(string $message, int $status): JsonResponse
    {
        return new JsonResponse(['error' => $this->getTranslator()->trans($message)], $status);
    }
}
