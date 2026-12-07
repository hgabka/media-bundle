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
    protected $aviaryApiKey;

    /**
     * @param int    $priority
     * @param string $aviaryApiKey The aviary key
     */
    public function __construct($priority, MimeTypes $mimeTypeGuesser, $aviaryApiKey)
    {
        parent::__construct($priority, $mimeTypeGuesser);
        $this->aviaryApiKey = $aviaryApiKey;
    }

    /**
     * @return string|null
     */
    public function getAviaryApiKey(): ?string
    {
        return $this->aviaryApiKey;
    }

    /**
     * @return string
     */
    public function getName(): string
    {
        return 'Image Handler';
    }

    /**
     * @return string
     */
    public function getType(): string
    {
        return 'image';
    }

    /**
     * @param mixed $object
     *
     * @return bool
     */
    public function canHandle($object): bool
    {
        if (parent::canHandle($object) && ($object instanceof File || 0 === strpos($object->getContentType(), 'image'))) {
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
     *
     * @return string|null
     */
    public function getImageUrl(Media $media, $basepath): ?string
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
