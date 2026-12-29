<?php

namespace Hgabka\MediaBundle\Tests\Storage;

use Hgabka\MediaBundle\Entity\Media;
use Hgabka\MediaBundle\Storage\MediaStorage;
use Hgabka\MediaBundle\Usage\MediaTextRewriter;
use LogicException;
use PHPUnit\Framework\TestCase;

/**
 * @coversNothing
 */
class MediaStorageTest extends TestCase
{
    protected function tearDown(): void
    {
        Media::setUrlResolver(null);
    }

    public function testOnlyAPublicFileOfABucketGetsAFullAddress(): void
    {
        Media::setUrlResolver($this->storage()->getPublicUrl(...));
        $media = new Media()->setLocation('gcs')->setUrl('/uploads/media/a/my file.png');

        $this->assertSame('https://storage.googleapis.com/open/uploads/media/a/my%20file.png', $media->getUrl());
        $this->assertSame('/uploads/media/a/my file.png', $media->getPath());
        $this->assertSame('/uploads/media/a/my file.png', $media->setProtected(true)->getUrl());
        $this->assertSame('/uploads/media/a/my file.png', $media->setProtected(false)->setLocation('local')->getUrl());
    }

    public function testTheAddressOfTheBucketIsTurnedBackIntoThePath(): void
    {
        $storage = $this->storage(publicUrl: 'https://cdn.example.com/');

        $this->assertSame('uploads/media/a/my file.png', $storage->getPathOfUrl($storage->getPublicUrl('/uploads/media/a/my file.png')));
        $this->assertNull($storage->getPathOfUrl('https://example.com/uploads/media/a.png'));
        $this->assertNull($storage->getPathOfUrl('/uploads/media/a.png'));
    }

    public function testAnEmptySettingMeansLocal(): void
    {
        $this->assertSame('local', $this->storage('')->getDefaultLocation());
        $this->assertSame('gcs', $this->storage()->getDefaultLocation());
    }

    public function testAnUnknownLocationIsRefused(): void
    {
        $this->expectException(LogicException::class);
        $this->storage('s3')->getDefaultLocation();
    }

    public function testTheProtectedFilesNeverGetIntoThePublicBucket(): void
    {
        $this->expectException(LogicException::class);
        $this->storage(protected: 'open')->getBucket(true);
    }

    public function testTheAddressesInATextFollowTheMovedFile(): void
    {
        $path = '/uploads/media/a/x.png';
        $remote = 'https://storage.googleapis.com/open/uploads/media/a/x.png';
        $text = '<img src="/uploads/media/a/x.png"> <img src="/uploads/cache/big/uploads/media/a/x.png"> <a href="https://example.com/uploads/media/a/x.png">';

        $moved = MediaTextRewriter::replaceAddress($text, $path, $path, $remote, $path);

        $this->assertSame('<img src="' . $remote . '"> <img src="/uploads/cache/big/uploads/media/a/x.png"> <a href="https://example.com/uploads/media/a/x.png">', $moved);
        $this->assertSame($moved, MediaTextRewriter::replaceAddress($moved, $path, $path, $remote, $path), 'running it again changes nothing');
        $this->assertSame($text, MediaTextRewriter::replaceAddress($moved, $remote, $path, $path, $path));
    }

    private function storage(?string $default = 'gcs', ?string $protected = 'secret', ?string $publicUrl = null): MediaStorage
    {
        return new MediaStorage($default, 'local', 'open', $protected, null, $publicUrl, null);
    }
}
