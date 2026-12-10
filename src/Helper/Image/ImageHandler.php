<?php

namespace Hgabka\MediaBundle\Helper\Image;

use Hgabka\MediaBundle\Entity\Media;
use Hgabka\MediaBundle\Helper\File\FileHandler;
use Symfony\Component\HttpFoundation\File\File;
use Symfony\Component\Mime\MimeTypes;

/**
 * FileHandler.
 */
class ImageHandler extends FileHandler
{
    protected ?string $aviaryApiKey = null;

    /**
     * @param int         $priority
     * @param null|string $aviaryApiKey The aviary key
     */
    public function __construct($priority, MimeTypes $mimeTypeGuesser, ?string $aviaryApiKey)
    {
        parent::__construct($priority, $mimeTypeGuesser);
        $this->aviaryApiKey = $aviaryApiKey;
    }

    public function getAviaryApiKey(): ?string
    {
        return $this->aviaryApiKey;
    }

    public function getName(): string
    {
        return 'Image Handler';
    }

    public function getType(): string
    {
        return 'image';
    }

    public function canHandle(mixed $media): bool
    {
        if (parent::canHandle($media) && ($media instanceof File || ($media instanceof Media && str_starts_with((string) $media->getContentType(), 'image')))) {
            return true;
        }

        return false;
    }

    /**
     * {@inheritdoc}
     */
    public function getShowTemplate(Media $media): string
    {
        return '@HgabkaMedia/Media/Image/show.html.twig';
    }

    /**
     * @param Media  $media    The media entity
     * @param string $basepath The base path
     */
    public function getImageUrl(Media $media, string $basepath): ?string
    {
        if (!$media->isProtected()) {
            return 'local' === $media->getLocation() ? ($basepath . $media->getUrl()) : $media->getUrl();
        }

        return $this->urlGenerator->generate('HgabkaMediaBundle_admin_download_inline', ['media' => $media->getId()]);
    }

    public function prepareMedia(Media $media): void
    {
        parent::prepareMedia($media);

        if ($media->getContent()) {
            $imageInfo = getimagesize($media->getContent());

            if ($imageInfo) {
                $width = $imageInfo[0];
                $height = $imageInfo[1];

                $media
                    ->setMetadataValue('original_width', $width)
                    ->setMetadataValue('original_height', $height);
            }
        }
    }
}
