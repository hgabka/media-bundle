<?php

namespace Hgabka\MediaBundle\Storage;

use Gaufrette\Adapter;
use Gaufrette\Adapter\MimeTypeProvider;
use Gaufrette\Adapter\SizeCalculator;
use Google\Cloud\Core\Exception\NotFoundException;
use Google\Cloud\Storage\StorageObject;
use LogicException;
use Symfony\Component\Mime\MimeTypes;

use const PATHINFO_EXTENSION;

/**
 * A directory of a media bucket as a Gaufrette adapter.
 */
readonly class GcsAdapter implements Adapter, SizeCalculator, MimeTypeProvider
{
    private string $directory;

    /**
     * @param string $directory the path of the media in the bucket, the same as the one of the local files
     */
    public function __construct(private MediaStorage $storage, string $directory, private bool $protected = false)
    {
        $directory = trim($directory, '/');
        $this->directory = '' === $directory ? '' : $directory . '/';
    }

    public function read($key): string|bool
    {
        try {
            return $this->object($key)->downloadAsString();
        } catch (NotFoundException) {
            return false;
        }
    }

    public function write($key, $content): int
    {
        $name = $this->name($key);
        $type = MimeTypes::getDefault()->getMimeTypes(strtolower(pathinfo($name, PATHINFO_EXTENSION)))[0] ?? 'application/octet-stream';

        $this->storage->getBucket($this->protected)->upload($content, [
            'name' => $name,
            'metadata' => [
                'contentType' => $type,
                // a replaced or deleted file should not live long in the caches
                'cacheControl' => $this->protected ? 'private, no-store' : 'public, max-age=3600',
            ],
        ]);

        return strlen((string) $content);
    }

    public function exists($key): bool
    {
        return $this->object($key)->exists();
    }

    /**
     * @return list<string>
     */
    public function keys(): array
    {
        $keys = [];
        foreach ($this->storage->getBucket($this->protected)->objects(['prefix' => $this->directory]) as $object) {
            $keys[] = substr($object->name(), strlen($this->directory));
        }

        return $keys;
    }

    public function mtime($key): int|bool
    {
        try {
            $updated = $this->object($key)->info()['updated'] ?? null;
        } catch (NotFoundException) {
            return false;
        }

        return null === $updated ? false : (int) strtotime($updated);
    }

    public function delete($key): bool
    {
        try {
            $this->object($key)->delete();
        } catch (NotFoundException) {
            return false;
        }

        return true;
    }

    public function rename($sourceKey, $targetKey): bool
    {
        $source = $this->object($sourceKey);

        try {
            $source->copy($this->storage->getBucket($this->protected), ['name' => $this->name($targetKey)]);
            $source->delete();
        } catch (NotFoundException) {
            return false;
        }

        return true;
    }

    /**
     * A bucket has no directories: there is nothing to remove when the last file of one is gone.
     *
     * @param mixed $key
     */
    public function isDirectory($key): bool
    {
        return false;
    }

    public function size($key): int
    {
        return (int) ($this->object($key)->info()['size'] ?? 0);
    }

    public function mimeType($key): string|bool
    {
        return $this->object($key)->info()['contentType'] ?? false;
    }

    /**
     * @throws LogicException
     */
    private function object(string $key): StorageObject
    {
        return $this->storage->getBucket($this->protected)->object($this->name($key));
    }

    private function name(string $key): string
    {
        return $this->directory . ltrim($key, '/');
    }
}
