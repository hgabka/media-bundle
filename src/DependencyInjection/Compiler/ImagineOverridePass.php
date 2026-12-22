<?php

namespace Hgabka\MediaBundle\DependencyInjection\Compiler;

use Hgabka\MediaBundle\Helper\Imagine\CacheManager;
use Hgabka\MediaBundle\Helper\Imagine\ImagineController;
use Liip\ImagineBundle\Controller\ImagineController as LiipImagineController;
use Symfony\Component\DependencyInjection\Compiler\CompilerPassInterface;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Exception\ServiceNotFoundException;

/**
 * Replaces the class of the Liip cache manager and controller services: Liip 2.x defines them with a fixed class,
 * the liip_imagine.*.class parameters of the older versions are not read any more.
 */
readonly class ImagineOverridePass implements CompilerPassInterface
{
    /**
     * @throws ServiceNotFoundException
     */
    public function process(ContainerBuilder $container): void
    {
        if ($container->hasDefinition('liip_imagine.cache.manager')) {
            $container->getDefinition('liip_imagine.cache.manager')->setClass(CacheManager::class);
        }

        if ($container->hasDefinition(LiipImagineController::class)) {
            $container->getDefinition(LiipImagineController::class)->setClass(ImagineController::class);
        }
    }
}
