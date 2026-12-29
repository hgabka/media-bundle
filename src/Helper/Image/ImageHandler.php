<?php

namespace Hgabka\MediaBundle\Helper\Image;

use Hgabka\MediaBundle\Entity\Media;
use Hgabka\MediaBundle\Helper\File\FileHandler;
use Symfony\Component\HttpFoundation\File\File;
use Symfony\Component\Routing\Exception\InvalidParameterException;
use Symfony\Component\Routing\Exception\MissingMandatoryParametersException;
use Symfony\Component\Routing\Exception\RouteNotFoundException;

use function in_array;

/**
 * FileHandler.
 */
class ImageHandler extends FileHandler
{
    /**
     * The formats a browser can both show and write. A GIF would lose its animation, an SVG its vectors.
     *
     * @var list<string>
     */
    private const array EDITABLE_CONTENT_TYPES = ['image/jpeg', 'image/png', 'image/webp'];

    public static function isEditable(Media $media): bool
    {
        return $media->isStoredFile() && in_array($media->getContentType(), self::EDITABLE_CONTENT_TYPES, true);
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
     *
     * @throws InvalidParameterException
     * @throws MissingMandatoryParametersException
     * @throws RouteNotFoundException
     */
    public function getImageUrl(Media $media, string $basepath): ?string
    {
        if (!$media->isProtected()) {
            $url = $media->getUrl();

            // the file of a bucket has a full address already
            return $media->isStoredFile() && !preg_match('~^https?://~', (string) $url) ? $basepath . $url : $url;
        }

        return $this->urlGenerator->generate('HgabkaMediaBundle_admin_download_inline', ['media' => $media->getId()]);
    }

    public function prepareMedia(Media $media): void
    {
        parent::prepareMedia($media);

        if ($media->getContent()) {
            // the point of a replaced file means nothing on the new one
            if (null !== $media->getId()) {
                $media->setFocusPoint(null, null);
            }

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
