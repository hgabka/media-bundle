<?php

namespace Hgabka\MediaBundle\Tests\Restore;

use DateTimeImmutable;
use Doctrine\ORM\EntityManagerInterface;
use Hgabka\MediaBundle\Entity\Folder;
use Hgabka\MediaBundle\Entity\Media;
use Hgabka\MediaBundle\Helper\File\FileHandler;
use Hgabka\MediaBundle\Helper\MediaManager;
use Hgabka\MediaBundle\Restore\MediaRestorer;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * @coversNothing
 */
class MediaRestorerTest extends TestCase
{
    private const string TIME = '2027-01-01 10:00';

    /** @var list<Media> the ones whose file is gone */
    private array $missing = [];

    public function testAMediaComesBackWithTheDeletedFoldersAboveItButNotTheirOtherContent(): void
    {
        $root = new Folder();
        $top = $this->folder($root, self::TIME);
        $inner = $this->folder($top, self::TIME);
        $media = $this->media($inner, self::TIME);
        $other = $this->media($inner, self::TIME);

        $restored = $this->restorer()->restoreMedia($media);

        self::assertSame([$top, $inner], $restored);
        self::assertFalse($media->isDeleted());
        self::assertNull($media->getDeletedAt());
        self::assertFalse($top->isDeleted());
        self::assertTrue($other->isDeleted());
    }

    public function testAMediaCanBeRestoredIntoAnotherFolderLeavingItsOwnDeleted(): void
    {
        $root = new Folder();
        $own = $this->folder($root, self::TIME);
        $media = $this->media($own, self::TIME);

        self::assertSame([], $this->restorer()->restoreMedia($media, $root));
        self::assertSame($root, $media->getFolder());
        self::assertTrue($own->isDeleted());
    }

    public function testADeletedTargetFolderIsRefused(): void
    {
        $deleted = $this->folder(new Folder(), self::TIME);
        $inside = $this->folder($deleted);
        $media = $this->media(new Folder(), self::TIME);

        $this->expectExceptionObject(new RuntimeException('The target folder is deleted.'));
        $this->restorer()->restoreMedia($media, $inside);
    }

    public function testAMediaWhichIsNotDeletedIsRefused(): void
    {
        $this->expectExceptionObject(new RuntimeException('The media is not deleted.'));
        $this->restorer()->restoreMedia($this->media(new Folder()));
    }

    public function testAMediaWithoutItsFileIsRefused(): void
    {
        $media = $this->media(new Folder(), self::TIME);
        $this->missing[] = $media;

        $this->expectExceptionObject(new RuntimeException('The file of the media is already removed.'));
        $this->restorer()->restoreMedia($media);
    }

    public function testAMediaWronglyMarkedAsRemovedComesBackIfItsFileIsThere(): void
    {
        $media = $this->media(new Folder(), self::TIME)->setRemovedFromFileSystem(true);

        $this->restorer()->restoreMedia($media);

        self::assertFalse($media->isRemovedFromFileSystem());
    }

    public function testAFolderComesBackWithWhatWasDeletedTogetherWithIt(): void
    {
        $folder = $this->folder(new Folder(), self::TIME);
        $child = $this->folder($folder, self::TIME);
        $media = $this->media($folder, self::TIME);
        $deep = $this->media($child, self::TIME);
        $earlier = $this->media($folder, '2026-12-01 10:00');
        $earlierChild = $this->folder($folder, '2026-12-01 10:00');
        $gone = $this->media($child, self::TIME);
        $this->missing[] = $gone;

        $result = $this->restorer()->restoreFolder($folder);

        self::assertSame([$folder, $child], $result['folders']);
        self::assertSame([$media, $deep], $result['media']);
        self::assertSame([$gone], $result['lost']);
        self::assertTrue($gone->isDeleted());
        self::assertTrue($earlier->isDeleted());
        self::assertTrue($earlierChild->isDeleted());
    }

    public function testWithAllEverythingDeletedInAnEmptiedFolderComesBack(): void
    {
        $folder = $this->folder(new Folder());
        $media = $this->media($folder, '2026-12-01 10:00');
        $child = $this->folder($folder, self::TIME);

        $result = $this->restorer()->restoreFolder($folder, true);

        self::assertSame([$media], $result['media']);
        self::assertSame([$child], $result['folders']);
    }

    public function testAFolderWhichIsNotDeletedNeedsAll(): void
    {
        $this->expectException(RuntimeException::class);
        $this->restorer()->restoreFolder($this->folder(new Folder()));
    }

    private function folder(Folder $parent, ?string $deletedAt = null): Folder
    {
        $folder = new Folder();
        $parent->addChild($folder);
        if (null !== $deletedAt) {
            $folder->setDeleted(true)->setDeletedAt(new DateTimeImmutable($deletedAt));
        }

        return $folder;
    }

    private function media(Folder $folder, ?string $deletedAt = null): Media
    {
        $media = new Media()->setFolder($folder)->setLocation(Media::LOCATION_LOCAL);
        $folder->addMedia($media);
        if (null !== $deletedAt) {
            $media->setDeleted(true)->setDeletedAt(new DateTimeImmutable($deletedAt));
        }

        return $media;
    }

    private function restorer(): MediaRestorer
    {
        $handler = $this->createStub(FileHandler::class);
        $handler->method('hasFile')->willReturnCallback(fn (Media $media): bool => !in_array($media, $this->missing, true));
        $manager = $this->createStub(MediaManager::class);
        $manager->method('getHandler')->willReturn($handler);

        return new MediaRestorer($this->createStub(EntityManagerInterface::class), $manager);
    }
}
