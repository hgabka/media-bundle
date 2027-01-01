<?php

namespace Hgabka\MediaBundle\Tests\Restore;

use DateTimeImmutable;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\EntityRepository;
use Hgabka\MediaBundle\Controller\TrashController;
use Hgabka\MediaBundle\Entity\Folder;
use Hgabka\MediaBundle\Entity\Media;
use Hgabka\MediaBundle\Helper\MediaManager;
use Hgabka\MediaBundle\Restore\MediaTrash;
use PHPUnit\Framework\TestCase;
use ReflectionClass;
use ReflectionMethod;
use ReflectionProperty;

/**
 * @coversNothing
 */
class MediaTrashTest extends TestCase
{
    public function testWhatWasDeletedWithAFolderIsNotAnEntryOfItsOwn(): void
    {
        $folder = $this->folder(new Folder(), '2027-01-01 10:00');
        $child = $this->folder($folder, '2027-01-01 10:00');
        $together = $this->media($folder, '2027-01-01 10:00');
        $earlier = $this->media($folder, '2026-12-01 10:00');

        $trash = $this->trash([$folder, $child], [$together, $earlier]);

        self::assertSame([$folder, $earlier], $trash->getEntries());
        self::assertSame(['folders' => [$child], 'media' => [$together]], $trash->getContent($folder));
    }

    /**
     * Restoring a media first would bring back its folder without the rest of what was deleted with it.
     */
    public function testFoldersAreRestoredFirstFromTheTop(): void
    {
        $top = $this->level(1);
        $deeper = $this->level(2);
        $media = new Media();
        $controller = new ReflectionClass(TrashController::class)->newInstanceWithoutConstructor();

        $ordered = new ReflectionMethod($controller, 'inRestoreOrder')->invoke($controller, [$media, $deeper, $top]);

        self::assertSame([$top, $deeper, $media], $ordered);
    }

    private function level(int $level): Folder
    {
        $folder = new Folder();
        new ReflectionProperty(Folder::class, 'lvl')->setValue($folder, $level);

        return $folder;
    }

    private function folder(Folder $parent, string $deletedAt): Folder
    {
        $folder = new Folder();
        $parent->addChild($folder);

        return $folder->setDeleted(true)->setDeletedAt(new DateTimeImmutable($deletedAt));
    }

    private function media(Folder $folder, string $deletedAt): Media
    {
        $media = new Media()->setFolder($folder)->setDeleted(true)->setDeletedAt(new DateTimeImmutable($deletedAt));
        $folder->addMedia($media);

        return $media;
    }

    /**
     * @param list<Folder> $folders
     * @param list<Media>  $media
     */
    private function trash(array $folders, array $media): MediaTrash
    {
        $em = $this->createStub(EntityManagerInterface::class);
        $em->method('getRepository')->willReturnCallback(function (string $class) use ($folders, $media): EntityRepository {
            $repository = $this->createStub(EntityRepository::class);
            $repository->method('findBy')->willReturn(Folder::class === $class ? $folders : $media);

            return $repository;
        });

        return new MediaTrash($em, $this->createStub(MediaManager::class));
    }
}
