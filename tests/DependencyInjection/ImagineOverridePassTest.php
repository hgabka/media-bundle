<?php

namespace Hgabka\MediaBundle\Tests\DependencyInjection;

use Hgabka\MediaBundle\DependencyInjection\Compiler\ImagineOverridePass;
use Hgabka\MediaBundle\Helper\Imagine\CacheManager;
use Hgabka\MediaBundle\Helper\Imagine\ImagineController;
use Liip\ImagineBundle\Controller\ImagineController as LiipImagineController;
use Liip\ImagineBundle\Imagine\Cache\CacheManager as LiipCacheManager;
use PHPUnit\Framework\TestCase;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Definition;

/**
 * @coversNothing
 */
class ImagineOverridePassTest extends TestCase
{
    public function testTheLiipServicesGetTheClassesOfTheBundle(): void
    {
        $container = new ContainerBuilder();
        $container->setDefinition('liip_imagine.cache.manager', new Definition(LiipCacheManager::class, ['a']));
        $container->setDefinition(LiipImagineController::class, new Definition(LiipImagineController::class, ['b']));

        new ImagineOverridePass()->process($container);

        $this->assertSame(CacheManager::class, $container->getDefinition('liip_imagine.cache.manager')->getClass());
        $this->assertSame(['a'], $container->getDefinition('liip_imagine.cache.manager')->getArguments());
        $this->assertSame(ImagineController::class, $container->getDefinition(LiipImagineController::class)->getClass());
    }

    public function testItIsHarmlessWithoutLiip(): void
    {
        $container = new ContainerBuilder();

        new ImagineOverridePass()->process($container);

        $this->assertCount(1, $container->getDefinitions());
    }
}
