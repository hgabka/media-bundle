<?php

namespace Hgabka\MediaBundle\Tests\Helper;

use DateTimeImmutable;
use Doctrine\ORM\EntityManagerInterface;
use Hgabka\MediaBundle\Command\CleanDeletedMediaCommand;
use Hgabka\MediaBundle\Entity\Media;
use Hgabka\MediaBundle\Repository\MediaRepository;
use Hgabka\MediaBundle\Restore\MediaTrash;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Tester\CommandTester;

/**
 * @coversNothing
 */
class CleanDeletedMediaCommandTest extends TestCase
{
    public function testOnlyTheMediaDeletedLongAgoAreRemoved(): void
    {
        $old = $this->deleted('-31 days');
        $fresh = $this->deleted('-29 days');
        // deleted before the time was recorded, marked as removed by the faulty command
        $legacy = new Media()->setDeleted(true)->setDeletedAt(null)->setRemovedFromFileSystem(true);
        $removed = [];

        $this->run30([$old, $fresh, $legacy], 30, $removed);

        $this->assertSame([$old], $removed);
        $this->assertNotNull($legacy->getDeletedAt());
        $this->assertFalse($legacy->isRemovedFromFileSystem());
    }

    public function testZeroNeverRemoves(): void
    {
        $removed = [];

        $this->run30([$this->deleted('-1000 days')], 0, $removed);

        $this->assertSame([], $removed);
    }

    public function testTheTimeOfTheDeletion(): void
    {
        $media = new Media()->setDeleted(true);
        $time = $media->getDeletedAt();

        $this->assertNotNull($time);
        $this->assertSame($time, $media->setDeleted(true)->getDeletedAt());
        $this->assertNull($media->setDeleted(false)->getDeletedAt());
    }

    private function deleted(string $ago): Media
    {
        return new Media()->setDeleted(true)->setDeletedAt(new DateTimeImmutable($ago));
    }

    /**
     * @param list<Media> $media
     * @param list<Media> $removed
     */
    private function run30(array $media, int $days, array &$removed): void
    {
        $repository = $this->createStub(MediaRepository::class);
        $repository->method('findAllDeleted')->willReturn($media);
        $entityManager = $this->createStub(EntityManagerInterface::class);
        $entityManager->method('getRepository')->willReturn($repository);
        $trash = $this->createStub(MediaTrash::class);
        $trash->method('purgeMedia')->willReturnCallback(static function (Media $item) use (&$removed): bool {
            $removed[] = $item;

            return true;
        });

        $tester = new CommandTester(new CleanDeletedMediaCommand($entityManager, $trash, $days));
        $tester->execute(['--force' => true], ['interactive' => false]);
        $tester->assertCommandIsSuccessful();
    }
}
