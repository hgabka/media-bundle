<?php

namespace Hgabka\MediaBundle\Controller;

use Hgabka\MediaBundle\Entity\Media;
use Hgabka\MediaBundle\Helper\Image\EditedImageSaver;
use Hgabka\MediaBundle\Helper\Image\ImageHandler;
use InvalidArgumentException;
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
            $media = $saver->save($original, $image);
        } catch (InvalidArgumentException) {
            return $this->errorResponse('hg_media.media.image_editor.save_error', 400);
        }

        $this->addFlash(
            'sonata_flash_success',
            $this->getTranslator()->trans('hg_media.flash.created', ['%medianame%' => $media->getName()])
        );

        return new JsonResponse(['url' => $this->generateUrl('HgabkaMediaBundle_media_show', ['mediaId' => $media->getId()])]);
    }

    private function errorResponse(string $message, int $status): JsonResponse
    {
        return new JsonResponse(['error' => $this->getTranslator()->trans($message)], $status);
    }
}
