<?php

namespace Hgabka\MediaBundle\Tests\Usage;

use Doctrine\ORM\EntityManagerInterface;
use Hgabka\MediaBundle\Entity\Media;
use Hgabka\MediaBundle\Usage\MediaReferenceFinder;
use Hgabka\MediaBundle\Usage\MediaUsage;
use Hgabka\MediaBundle\Usage\MediaUsageFinder;
use Hgabka\MediaBundle\Usage\MediaUsageResolverInterface;
use PHPUnit\Framework\TestCase;
use stdClass;

class MediaUsageFinderTest extends TestCase
{
    public function testAPageFoundMoreThanOnceIsListedOnceWithItsStrongestStatus(): void
    {
        $references = $this->createStub(MediaReferenceFinder::class);
        $references->method('find')->willReturn([
            (object) ['status' => MediaUsage::DRAFT, 'url' => '/edit/1?subaction=draft'],
            (object) ['status' => MediaUsage::LIVE, 'url' => '/edit/1'],
        ]);
        $resolver = new class implements MediaUsageResolverInterface {
            public function supports(object $entity): bool
            {
                return $entity instanceof stdClass;
            }

            public function resolve(object $entity): iterable
            {
                return $entity instanceof stdClass ? [new MediaUsage('Page', 'About', $entity->url, $entity->status)] : [];
            }
        };

        $usages = new MediaUsageFinder($this->createStub(EntityManagerInterface::class), $references, [$resolver])
            ->find(new Media());

        $this->assertEquals([new MediaUsage('Page', 'About', '/edit/1', MediaUsage::LIVE)], $usages);
    }
}
