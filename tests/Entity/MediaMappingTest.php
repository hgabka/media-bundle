<?php

namespace Hgabka\MediaBundle\Tests\Entity;

use Doctrine\ORM\Events;
use Doctrine\ORM\Mapping\ClassMetadata;
use Doctrine\ORM\Mapping\Driver\AttributeDriver;
use Doctrine\Persistence\Mapping\RuntimeReflectionService;
use Hgabka\MediaBundle\Entity\Media;
use PHPUnit\Framework\TestCase;

/**
 * @coversNothing
 */
class MediaMappingTest extends TestCase
{
    public function testThePrePersistCallbackIsRegistered(): void
    {
        $metadata = new ClassMetadata(Media::class);
        $metadata->initializeReflection(new RuntimeReflectionService());
        new AttributeDriver([__DIR__ . '/../../src/Entity'], true)->loadMetadataForClass(Media::class, $metadata);

        $this->assertTrue($metadata->hasLifecycleCallbacks(Events::prePersist));
        $this->assertSame(['prePersist'], $metadata->lifecycleCallbacks[Events::prePersist]);
    }
}
