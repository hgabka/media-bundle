<?php

namespace Hgabka\MediaBundle\Tests\Usage;

use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Mapping\ClassMetadata;
use DomainException;
use Hgabka\MediaBundle\Entity\Media;
use Hgabka\MediaBundle\Usage\MediaMerger;
use Hgabka\MediaBundle\Usage\MediaReferenceFinder;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;

/**
 * @coversNothing
 */
class MediaMergerTest extends TestCase
{
    public function testTheMissingAlternativeTextsAreTakenOver(): void
    {
        $em = $this->createStub(EntityManagerInterface::class);
        $em->method('wrapInTransaction')->willReturnCallback(static fn (callable $work): mixed => $work());
        $keep = $this->media(1)->setAlt('Kutya', 'hu');
        $copy = $this->media(2)->setAlt('Eb', 'hu')->setAlt('Dog', 'en');

        $result = new MediaMerger($em, new MediaReferenceFinder($em))->merge($keep, [$copy]);

        $this->assertSame(1, $result['merged']);
        $this->assertSame('Kutya', $keep->getAlt('hu'));
        $this->assertSame('Dog', $keep->getAlt('en'));
        $this->assertTrue($copy->isDeleted());
    }

    public function testTheTokensAndThePathsOfTheDuplicatesAreReplaced(): void
    {
        $value = new ReflectionMethod(MediaMerger::class, 'replace')->invoke(
            $this->merger(),
            ['a' => '<a href="[M2]">x</a> <img src="/media/cache/thumb/uploads/media/2/file.jpg"> [M22] [NT2]', 'b' => ['[en:M2]', 5, null]],
            [2 => $this->media(2)],
            $this->media(1),
        );

        $this->assertSame(
            ['a' => '<a href="[M1]">x</a> <img src="/media/cache/thumb/uploads/media/1/file.jpg"> [M22] [NT2]', 'b' => ['[en:M1]', 5, null]],
            $value,
        );
    }

    /**
     * @return iterable<string, array{string, bool}>
     */
    public static function refused(): iterable
    {
        yield 'another file' => ['def', false];
        yield 'protected and public' => ['abc', true];
    }

    #[DataProvider('refused')]
    public function testOnlyTheSameFileWithTheSameProtectionIsMerged(string $hash, bool $protected): void
    {
        $this->expectException(DomainException::class);

        $this->merger()->merge($this->media(1), [$this->media(2, $hash, $protected)]);
    }

    public function testThereHasToBeSomethingBesideTheKeptOne(): void
    {
        $this->expectException(DomainException::class);

        $keep = $this->media(1);
        $this->merger()->merge($keep, [$keep]);
    }

    private function media(int $id, string $hash = 'abc', bool $protected = false): Media
    {
        return new Media()
            ->setId($id)
            ->setContentHash($hash)
            ->setProtected($protected)
            ->setDeleted(false)
            ->setUrl("/uploads/media/$id/file.jpg");
    }

    private function merger(): MediaMerger
    {
        $em = $this->createStub(EntityManagerInterface::class);
        $em->method('getClassMetadata')->willReturn($this->createStub(ClassMetadata::class));

        return new MediaMerger($em, new MediaReferenceFinder($em));
    }
}
