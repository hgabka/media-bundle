<?php

namespace Hgabka\MediaBundle\Tests\AltText;

use Hgabka\MediaBundle\AltText\AltTextGeneratorInterface;
use Hgabka\MediaBundle\AltText\AltTextSuggester;
use Hgabka\MediaBundle\Entity\Folder;
use Hgabka\MediaBundle\Entity\Media;
use Hgabka\MediaBundle\Helper\MediaManager;
use PHPUnit\Framework\TestCase;

/**
 * @coversNothing
 */
class AltTextSuggesterTest extends TestCase
{
    public function testOnlyUnprotectedPicturesOfTheImageFolder(): void
    {
        $suggester = $this->suggester(true);
        $images = new Folder()->setInternalName('imageroot');

        $this->assertTrue($suggester->supports($this->media('image/png', $images)));
        $this->assertFalse($suggester->supports($this->media('image/svg+xml', $images)));
        $this->assertFalse($suggester->supports($this->media('image/png', new Folder()->setInternalName('fileroot'))));
        $this->assertFalse($suggester->supports($this->media('image/png', $images)->setProtected(true)));
    }

    public function testNothingWithoutAnAvailableGenerator(): void
    {
        $media = $this->media('image/png', new Folder()->setInternalName('imageroot'));

        $this->assertFalse($this->suggester(false)->supports($media));
        $this->assertFalse(new AltTextSuggester($this->createStub(MediaManager::class))->supports($media));
    }

    public function testALargePictureIsShrunk(): void
    {
        ob_start();
        imagepng(imagecreatetruecolor(3000, 1500));
        $large = (string) ob_get_clean();

        [$image, $type] = $this->suggester(true)->shrink($large, 'image/png');

        $this->assertSame('image/jpeg', $type);
        $this->assertSame([1024, 512], array_slice((array) getimagesizefromstring($image), 0, 2));
    }

    private function media(string $type, Folder $folder): Media
    {
        return new Media()->setContentType($type)->setFolder($folder);
    }

    private function suggester(bool $available): AltTextSuggester
    {
        $generator = $this->createStub(AltTextGeneratorInterface::class);
        $generator->method('isAvailable')->willReturn($available);

        return new AltTextSuggester($this->createStub(MediaManager::class), $generator);
    }
}
