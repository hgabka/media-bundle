<?php

namespace Hgabka\MediaBundle\Storage;

use Google\Cloud\Core\Exception\NotFoundException;
use Liip\ImagineBundle\Binary\Loader\LoaderInterface;
use Liip\ImagineBundle\Model\Binary;
use Symfony\Component\Mime\MimeTypesInterface;

use const PATHINFO_EXTENSION;

/**
 * Decorates a data loader of Liip Imagine: the sources of the thumbnails which are not on the server are read from the
 * public bucket.
 */
readonly class BucketDataLoader implements LoaderInterface
{
    public function __construct(
        private LoaderInterface $inner,
        private MediaStorage $storage,
        private MimeTypesInterface $mimeTypes,
        private string $publicDir,
        private string $mediaPath,
    ) {
    }

    public function find(mixed $path)
    {
        $name = ltrim((string) $path, '/');
        if (!$this->storage->hasPublicBucket() || !str_starts_with($name, ltrim($this->mediaPath, '/')) || str_contains($name, '..') || is_file($this->publicDir . '/' . $name)) {
            return $this->inner->find($path);
        }

        try {
            $content = $this->storage->getBucket()->object($name)->downloadAsString();
        } catch (NotFoundException) {
            // the inner loader tells that there is no such image
            return $this->inner->find($path);
        }

        $type = $this->mimeTypes->getMimeTypes(strtolower(pathinfo($name, PATHINFO_EXTENSION)))[0] ?? 'application/octet-stream';

        return new Binary($content, $type, $this->mimeTypes->getExtensions($type)[0] ?? null);
    }
}
