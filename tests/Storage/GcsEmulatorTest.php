<?php

namespace Hgabka\MediaBundle\Tests\Storage;

use Gaufrette\Adapter\InMemory;
use Gaufrette\Filesystem;
use Hgabka\MediaBundle\Storage\BucketCacheResolver;
use Hgabka\MediaBundle\Storage\BucketDataLoader;
use Hgabka\MediaBundle\Storage\GcsAdapter;
use Hgabka\MediaBundle\Storage\MediaStorage;
use Liip\ImagineBundle\Binary\Loader\LoaderInterface;
use Liip\ImagineBundle\Imagine\Cache\Resolver\ResolverInterface;
use Liip\ImagineBundle\Imagine\Filter\FilterConfiguration;
use Liip\ImagineBundle\Model\Binary;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Cache\Adapter\ArrayAdapter;
use Symfony\Component\Mime\MimeTypes;

/**
 * Against fake-gcs-server, with the buckets "t-media" and "t-protected":
 * HG_GCS_EMULATOR=http://127.0.0.1:4443 vendor/bin/phpunit
 */
class GcsEmulatorTest extends TestCase
{
    private MediaStorage $storage;

    protected function setUp(): void
    {
        $endpoint = (string) getenv('HG_GCS_EMULATOR');
        if ('' === $endpoint) {
            $this->markTestSkipped('HG_GCS_EMULATOR is not set.');
        }

        $this->storage = new MediaStorage('gcs', 'gcs', 't-media', 't-protected', null, null, $endpoint);
    }

    public function testTheAdapterWorksAsAFileSystem(): void
    {
        $files = new Filesystem(new GcsAdapter($this->storage, '/uploads/media/'));
        $key = uniqid() . '/a b.txt';

        $files->get($key, true)->setContent('hello');

        $this->assertTrue($files->has('/' . $key));
        $this->assertSame('hello', $files->read($key));
        $this->assertSame(5, $files->size($key));
        $this->assertContains($key, $files->keys());
        $this->assertSame('hello', $this->storage->getBucket()->object('uploads/media/' . $key)->downloadAsString());

        $files->rename($key, $key . '.new');
        $this->assertFalse($files->has($key));
        $this->assertSame('hello', $files->read($key . '.new'));

        $this->assertTrue($files->delete($key . '.new'));
        $this->assertFalse($files->has($key . '.new'));
    }

    public function testTheSourcesAreReadFromTheBucketAndTheThumbnailsSavedIntoIt(): void
    {
        $name = 'uploads/media/' . uniqid() . '.png';
        $this->storage->getBucket()->upload('picture', ['name' => $name]);
        $inner = $this->createStub(LoaderInterface::class);
        $loader = new BucketDataLoader($inner, $this->storage, new MimeTypes(), __DIR__, '/uploads/media/');

        $binary = $loader->find($name);
        $this->assertSame('picture', $binary->getContent());
        $this->assertSame('image/png', $binary->getMimeType());

        $filters = new FilterConfiguration(['small' => ['format' => 'webp']]);
        $resolver = new BucketCacheResolver($this->createStub(ResolverInterface::class), $this->storage, $filters, new ArrayAdapter(), 'uploads/cache');

        $this->assertFalse($resolver->isStored($name, 'small'));
        $resolver->store(new Binary('thumb', 'image/webp', 'webp'), $name, 'small');
        $this->assertTrue($resolver->isStored($name, 'small'));

        $thumbnail = 'uploads/cache/small/' . substr($name, 0, -3) . 'webp';
        $this->assertTrue($this->storage->getBucket()->object($thumbnail)->exists());
        $this->assertSame($this->storage->getPublicUrl($thumbnail), $resolver->resolve($name, 'small'));

        $resolver->remove([$name], ['small']);
        $this->assertFalse($resolver->isStored($name, 'small'));
        $this->assertFalse($this->storage->getBucket()->object($thumbnail)->exists());
    }
}
