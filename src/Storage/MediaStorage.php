<?php

namespace Hgabka\MediaBundle\Storage;

use Google\Cloud\Storage\Bucket;
use Google\Cloud\Storage\StorageClient;
use Hgabka\MediaBundle\Entity\Media;
use LogicException;

/**
 * Where the files of the media are: which storage gets the new ones, and the buckets and addresses of Google Cloud
 * Storage. The settings come from the environment, so they are checked when they are used, not when the container is
 * built.
 */
class MediaStorage
{
    private ?StorageClient $client = null;

    public function __construct(
        private readonly ?string $default,
        private readonly ?string $imageCache,
        private readonly ?string $bucketName,
        private readonly ?string $protectedBucketName,
        private readonly ?string $keyFile,
        private readonly ?string $publicUrl,
        private readonly ?string $apiEndpoint,
    ) {
    }

    /**
     * The location of the newly saved files.
     *
     * @throws LogicException
     */
    public function getDefaultLocation(): string
    {
        return $this->location((string) $this->default, 'hgabka_media.storage.default');
    }

    /**
     * The location of the generated image thumbnails, whatever the location of their sources is.
     *
     * @throws LogicException
     */
    public function getImageCacheLocation(): string
    {
        return $this->location((string) $this->imageCache, 'hgabka_media.storage.image_cache');
    }

    public function hasPublicBucket(): bool
    {
        return '' !== (string) $this->bucketName;
    }

    /**
     * The address of the public bucket, without a closing slash.
     *
     * @throws LogicException
     */
    public function getPublicBaseUrl(): string
    {
        if ('' !== (string) $this->publicUrl) {
            return rtrim($this->publicUrl, '/');
        }

        $host = '' !== (string) $this->apiEndpoint ? rtrim($this->apiEndpoint, '/') : 'https://storage.googleapis.com';

        return $host . '/' . $this->getBucketName(false);
    }

    /**
     * @param string $path the path of a file, which is its name in the bucket too
     *
     * @throws LogicException
     */
    public function getPublicUrl(string $path): string
    {
        return $this->getPublicBaseUrl() . '/' . implode('/', array_map('rawurlencode', explode('/', ltrim($path, '/'))));
    }

    /**
     * The path of a file of the public bucket, or null if the address is not one of it.
     */
    public function getPathOfUrl(string $url): ?string
    {
        if (!$this->hasPublicBucket()) {
            return null;
        }

        $base = $this->getPublicBaseUrl() . '/';

        return str_starts_with($url, $base) ? rawurldecode(substr($url, strlen($base))) : null;
    }

    /**
     * @throws LogicException when the bucket is not configured or the library is missing
     */
    public function getBucket(bool $protected = false): Bucket
    {
        return $this->getClient()->bucket($this->getBucketName($protected));
    }

    /**
     * @throws LogicException
     */
    private function getBucketName(bool $protected): string
    {
        $name = (string) ($protected ? $this->protectedBucketName : $this->bucketName);
        if ('' === $name) {
            throw new LogicException(sprintf('"hgabka_media.storage.gcs.%s" is not configured.', $protected ? 'protected_bucket' : 'bucket'));
        }

        // a protected file must never get into the bucket which anybody can read
        if ($protected && $name === (string) $this->bucketName) {
            throw new LogicException('The protected media need a bucket of their own.');
        }

        return $name;
    }

    /**
     * @throws LogicException
     */
    private function getClient(): StorageClient
    {
        if (null === $this->client) {
            if (!class_exists(StorageClient::class)) {
                throw new LogicException('Google Cloud Storage needs the "google/cloud-storage" package.');
            }

            $options = [];
            if ('' !== (string) $this->keyFile) {
                $options['keyFilePath'] = $this->keyFile;
            }
            // an emulator: it asks for no credentials
            if ('' !== (string) $this->apiEndpoint) {
                $options['apiEndpoint'] = $this->apiEndpoint;
            }

            $this->client = new StorageClient($options);
        }

        return $this->client;
    }

    /**
     * @throws LogicException
     */
    private function location(string $value, string $setting): string
    {
        return match ($value) {
            '', Media::LOCATION_LOCAL => Media::LOCATION_LOCAL,
            Media::LOCATION_GCS => Media::LOCATION_GCS,
            default => throw new LogicException(sprintf('"%s" must be "local" or "gcs", "%s" given.', $setting, $value)),
        };
    }
}
