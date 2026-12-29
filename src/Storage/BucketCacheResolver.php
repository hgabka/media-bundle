<?php

namespace Hgabka\MediaBundle\Storage;

use Google\Cloud\Core\Exception\NotFoundException;
use Liip\ImagineBundle\Binary\BinaryInterface;
use Liip\ImagineBundle\Imagine\Cache\Resolver\ResolverInterface;
use Liip\ImagineBundle\Imagine\Filter\FilterConfiguration;
use Psr\Cache\CacheItemPoolInterface;
use UnexpectedValueException;

/**
 * Decorates a cache resolver of Liip Imagine: with "hgabka_media.storage.image_cache: gcs" the thumbnails are saved
 * into the public bucket, wherever their sources are.
 *
 * Asking the bucket whether a thumbnail exists is a request (and a paid operation) for every image of every page, so
 * the existing ones are remembered in the cache of the application.
 */
readonly class BucketCacheResolver implements ResolverInterface
{
    public function __construct(
        private ResolverInterface $inner,
        private MediaStorage $storage,
        private FilterConfiguration $filters,
        private CacheItemPoolInterface $cache,
        private string $cachePrefix,
    ) {
    }

    public function isStored($path, $filter)
    {
        if (!$this->isRemote()) {
            return $this->inner->isStored($path, $filter);
        }

        $name = $this->name((string) $path, (string) $filter);
        $item = $this->cache->getItem($this->key($name));
        if ($item->isHit()) {
            return true;
        }

        if (!$this->storage->getBucket()->object($name)->exists()) {
            return false;
        }

        $this->cache->save($item->set(true));

        return true;
    }

    public function resolve($path, $filter)
    {
        if (!$this->isRemote()) {
            return $this->inner->resolve($path, $filter);
        }

        return $this->storage->getPublicUrl($this->name((string) $path, (string) $filter));
    }

    public function store(BinaryInterface $binary, $path, $filter): void
    {
        if (!$this->isRemote()) {
            $this->inner->store($binary, $path, $filter);

            return;
        }

        $name = $this->name((string) $path, (string) $filter);
        $content = $binary->getContent();
        if (!is_string($content)) {
            throw new UnexpectedValueException(sprintf('The thumbnail of "%s" has no content.', $path));
        }

        $this->storage->getBucket()->upload($content, [
            'name' => $name,
            'metadata' => ['contentType' => $binary->getMimeType(), 'cacheControl' => 'public, max-age=86400'],
        ]);
        $this->cache->save($this->cache->getItem($this->key($name))->set(true));
    }

    public function remove(array $paths, array $filters): void
    {
        if (!$this->isRemote()) {
            $this->inner->remove($paths, $filters);

            return;
        }

        foreach ($filters as $filter) {
            if ([] === $paths) {
                foreach ($this->storage->getBucket()->objects(['prefix' => $this->prefix() . $filter . '/']) as $object) {
                    $this->delete($object->name());
                }

                continue;
            }

            foreach ($paths as $path) {
                $this->delete($this->name((string) $path, (string) $filter));
            }
        }
    }

    private function delete(string $name): void
    {
        try {
            $this->storage->getBucket()->object($name)->delete();
        } catch (NotFoundException) {
        }

        $this->cache->deleteItem($this->key($name));
    }

    private function isRemote(): bool
    {
        return 'gcs' === $this->storage->getImageCacheLocation();
    }

    private function key(string $name): string
    {
        return 'hg_media_thumbnail_' . hash('sha256', $this->storage->getPublicBaseUrl() . '/' . $name);
    }

    private function prefix(): string
    {
        $prefix = trim($this->cachePrefix, '/');

        return '' === $prefix ? '' : $prefix . '/';
    }

    /**
     * The same layout as the one of the local cache, with the extension of the format of the filter.
     */
    private function name(string $path, string $filter): string
    {
        $path = ltrim($path, '/');
        $format = $this->filters->get($filter)['format'] ?? null;
        if ($format) {
            $info = pathinfo($path);
            $directory = $info['dirname'] ?? '.';
            $path = ('.' === $directory ? '' : $directory . '/') . $info['filename'] . '.' . $format;
        }

        return $this->prefix() . $filter . '/' . str_replace('://', '---', $path);
    }
}
