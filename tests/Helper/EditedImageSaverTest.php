<?php

namespace Hgabka\MediaBundle\Tests\Helper;

use Doctrine\Persistence\ManagerRegistry;
use Hgabka\MediaBundle\Entity\Folder;
use Hgabka\MediaBundle\Entity\Media;
use Hgabka\MediaBundle\Helper\Image\EditedImageSaver;
use Hgabka\MediaBundle\Helper\Image\ImageHandler;
use Hgabka\MediaBundle\Helper\MediaManager;
use Hgabka\MediaBundle\Repository\MediaRepository;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\File\UploadedFile;

/**
 * @coversNothing
 */
class EditedImageSaverTest extends TestCase
{
    private const string PNG = 'iVBORw0KGgoAAAANSUhEUgAAAAIAAAADCAYAAAC56t6BAAAAEElEQVR4nGNgYGD4z4AGAAARAgEAf2cmSgAAAABJRU5ErkJggg==';

    private string $path;

    protected function setUp(): void
    {
        $this->path = (string) tempnam(sys_get_temp_dir(), 'hg_edit_');
    }

    protected function tearDown(): void
    {
        unlink($this->path);
    }

    public function testTheEditedPictureBecomesANewMediaLikeTheOriginal(): void
    {
        $original = $this->original();

        $media = $this->saver($saved)->save($original, $this->upload(base64_decode(self::PNG, true)));

        self::assertSame($media, $saved);
        self::assertNotSame($original, $media);
        // the extension follows the content, the name sent by the browser is ignored
        self::assertSame('photo-edited.png', $media->getOriginalFilename());
        self::assertSame($original->getFolder(), $media->getFolder());
        self::assertTrue($media->isProtected());
        self::assertSame('Kép', $media->getName('hu'));
        self::assertSame('Leírás', $media->getDescription('hu'));
        self::assertSame('Picture', $media->getName('en'));
        self::assertNotSame($original->translate('hu'), $media->translate('hu'));
    }

    public function testTheNewMediaGetsTheFocusPointOfTheEditedPicture(): void
    {
        $original = $this->original()->setFocusPoint(10, 10);

        $media = $this->saver($saved)->save($original, $this->upload(base64_decode(self::PNG, true)), 25.555, 140);

        self::assertSame(['x' => 25.56, 'y' => 100.0], $media->getFocusPoint());
        self::assertSame(['x' => 10.0, 'y' => 10.0], $original->getFocusPoint());
    }

    public function testTheFocusPoint(): void
    {
        $media = new Media();
        self::assertNull($media->getFocusPoint());
        self::assertSame('50% 50%', $media->getFocusPosition());

        $media->setMetadataValue('original_width', 10)->setFocusPoint(30, 70.5);
        self::assertSame('30% 70.5%', $media->getFocusPosition());

        $media->setFocusPoint(null, null);
        self::assertNull($media->getFocusPoint());
        self::assertSame(['original_width' => 10], $media->getMetadata());
    }

    public function testTheSuffixIsNotRepeated(): void
    {
        $media = $this->saver($saved)->save($this->original('photo-edited.png'), $this->upload(base64_decode(self::PNG, true)));

        self::assertSame('photo-edited.png', $media->getOriginalFilename());
    }

    public function testOnlyPicturesAreAccepted(): void
    {
        $this->expectException(InvalidArgumentException::class);

        $this->saver($saved, 0)->save($this->original(), $this->upload('<?php echo 1;'));
    }

    /** @return iterable<string, array{string, string, bool}> */
    public static function editableProvider(): iterable
    {
        yield 'jpeg' => ['local', 'image/jpeg', true];
        yield 'png' => ['local', 'image/png', true];
        yield 'webp' => ['local', 'image/webp', true];
        yield 'gif would lose its animation' => ['local', 'image/gif', false];
        yield 'svg' => ['local', 'image/svg+xml', false];
        yield 'remote' => ['remote', 'image/jpeg', false];
    }

    #[DataProvider('editableProvider')]
    public function testEditableMedia(string $location, string $contentType, bool $editable): void
    {
        self::assertSame($editable, ImageHandler::isEditable(new Media()->setLocation($location)->setContentType($contentType)));
    }

    private function upload(string $content): UploadedFile
    {
        file_put_contents($this->path, $content);

        return new UploadedFile($this->path, '../evil.php', null, null, true);
    }

    private function original(string $filename = 'photo.jpg'): Media
    {
        $media = new Media()->setOriginalFilename($filename)->setProtected(true)->setFolder(new Folder());
        $media->setName('Kép', 'hu')->setDescription('Leírás', 'hu');
        $media->setName('Picture', 'en');

        return $media;
    }

    private function saver(?Media &$saved, int $saves = 1): EditedImageSaver
    {
        $manager = $this->createStub(MediaManager::class);
        $manager->method('createNew')->willReturnCallback(static function (UploadedFile $file): Media {
            $media = new Media()->setOriginalFilename($file->getClientOriginalName());
            $media->setContent($file);

            return $media;
        });

        $repository = $this->createMock(MediaRepository::class);
        $repository->expects($this->exactly($saves))->method('save')->willReturnCallback(static function (Media $media) use (&$saved): void {
            $saved = $media;
        });
        $doctrine = $this->createStub(ManagerRegistry::class);
        $doctrine->method('getRepository')->willReturn($repository);

        return new EditedImageSaver($manager, $doctrine);
    }
}
