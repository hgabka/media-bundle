<?php

namespace Hgabka\MediaBundle\Tests\Form;

use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\EntityRepository;
use Hgabka\MediaBundle\Entity\Media;
use Hgabka\MediaBundle\Form\Type\CurrentValueContainer;
use Hgabka\MediaBundle\Form\Type\FileAndIdToMediaTransformer;
use Hgabka\MediaBundle\Form\Type\IdToMediaTransformer;
use Hgabka\MediaBundle\Helper\MediaManager;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Form\Exception\TransformationFailedException;

/**
 * @coversNothing
 */
class MediaTransformersTest extends TestCase
{
    public function testAnEmptyValueIsNoMedia(): void
    {
        $this->assertNull(new IdToMediaTransformer($this->em(), new CurrentValueContainer())->reverseTransform(''));
        $this->assertNull($this->fileAndId()->reverseTransform(['id' => '']));
    }

    public function testAnUnknownMediaIdIsReportedWithTheId(): void
    {
        $this->expectException(TransformationFailedException::class);
        $this->expectExceptionMessage('The entity with key "42" could not be found');

        $this->fileAndId()->reverseTransform(['id' => '42']);
    }

    public function testACollectionIsRefused(): void
    {
        $this->expectException(InvalidArgumentException::class);

        $this->fileAndId()->transform(new ArrayCollection());
    }

    public function testAMediaIsTransformedToItsIdAndBack(): void
    {
        $media = $this->createStub(Media::class);
        $media->method('getId')->willReturn(7);

        $transformer = new IdToMediaTransformer($this->em($media), new CurrentValueContainer());

        $this->assertSame(['ent' => $media, 'id' => 7], $transformer->transform($media));
        $this->assertSame($media, $transformer->reverseTransform('7'));
    }

    private function em(?Media $found = null): EntityManagerInterface
    {
        $repository = $this->createStub(EntityRepository::class);
        $repository->method('find')->willReturn($found);
        $em = $this->createStub(EntityManagerInterface::class);
        $em->method('getRepository')->willReturn($repository);

        return $em;
    }

    private function fileAndId(?Media $found = null): FileAndIdToMediaTransformer
    {
        return new FileAndIdToMediaTransformer($this->em($found), new CurrentValueContainer(), $this->createStub(MediaManager::class));
    }
}
