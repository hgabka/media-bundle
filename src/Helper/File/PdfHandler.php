<?php

namespace Hgabka\MediaBundle\Helper\File;

use Hgabka\MediaBundle\Entity\Media;
use Hgabka\MediaBundle\Helper\Transformer\PreviewTransformerInterface;

/**
 * Custom handler for PDF files (display thumbnails if imagemagick is enabled and has PDF support).
 */
class PdfHandler extends FileHandler
{
    public const TYPE = 'pdf';

    /** @var string */
    protected $webPath;

    /** @var PreviewTransformerInterface */
    protected $pdfTransformer;

    /**
     * Inject the root dir so we know the full path where we need to store the file.
     *
     * @param string $kernelRootDir
     * @param mixed  $kernelProjectDir
     */
    public function setMediaPath($kernelProjectDir): void
    {
        parent::setMediaPath($kernelProjectDir);

        $this->setWebPath(realpath(str_replace('/', \DIRECTORY_SEPARATOR, $kernelProjectDir . '/public/')) . \DIRECTORY_SEPARATOR);
    }

    /**
     * @param string $webPath
     */
    public function setWebPath(?string $webPath): void
    {
        $this->webPath = $webPath;
    }

    public function setPdfTransformer(PreviewTransformerInterface $pdfTransformer): void
    {
        $this->pdfTransformer = $pdfTransformer;
    }

    /**
     * @return string
     */
    public function getType(): string
    {
        return self::TYPE;
    }

    /**
     * @param mixed $object
     *
     * @return bool
     */
    public function canHandle($object): bool
    {
        if (parent::canHandle($object) &&
            ($object instanceof Media && 'application/pdf' === $object->getContentType())
        ) {
            return true;
        }

        return false;
    }

    public function saveMedia(Media $media): void
    {
        parent::saveMedia($media);

        try {
            // Generate preview for PDF
            $this->pdfTransformer->apply($this->webPath . $media->getUrl());
        } catch (\ImagickException $e) {
            // Fail silently ()
        }
    }

    /**
     * @param Media  $media    The media entity
     * @param string $basepath The base path
     *
     * @return string|null
     */
    public function getImageUrl(Media $media, $basepath): ?string
    {
        $filename = $this->pdfTransformer->getPreviewFilename($basepath . $media->getUrl());
        if (!file_exists($this->webPath . $filename)) {
            return null;
        }

        return $filename;
    }
}
