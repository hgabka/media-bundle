<?php

namespace Hgabka\MediaBundle\DependencyInjection\Compiler;

use Hgabka\MediaBundle\Helper\Imagine\CacheManager;
use Hgabka\MediaBundle\Helper\Imagine\ImagineController;
use Hgabka\MediaBundle\Storage\BucketCacheResolver;
use Hgabka\MediaBundle\Storage\BucketDataLoader;
use Liip\ImagineBundle\Controller\ImagineController as LiipImagineController;
use Symfony\Component\DependencyInjection\Compiler\CompilerPassInterface;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Exception\ServiceNotFoundException;
use Symfony\Component\DependencyInjection\Reference;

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
            $manager = $container->getDefinition('liip_imagine.cache.manager')->setClass(CacheManager::class);
            if ($container->has('hgabka_media.storage')) {
                $manager->addMethodCall('setMediaStorage', [new Reference('hgabka_media.storage')]);
            }
        }

        if ($container->has('hgabka_media.storage')) {
            $this->decorateImagine($container);
        }

        if ($container->hasDefinition(LiipImagineController::class)) {
            $container->getDefinition(LiipImagineController::class)->setClass(ImagineController::class);
        }
    }

    /**
     * The loaders and resolvers in use are decorated, so the projects need no change in their Liip configuration.
     */
    private function decorateImagine(ContainerBuilder $container): void
    {
        foreach (array_keys($container->findTaggedServiceIds('liip_imagine.binary.loader')) as $id) {
            if ('liip_imagine.binary.loader.default' === $id) {
                $container->register($id . '.hg_media_bucket', BucketDataLoader::class)
                    ->setDecoratedService($id)
                    ->setArguments([
                        new Reference($id . '.hg_media_bucket.inner'),
                        new Reference('hgabka_media.storage'),
                        new Reference('mime_types'),
                        '%kernel.project_dir%/public',
                        '%hgabka_media.media_path%',
                    ]);
            }
        }

        foreach (['liip_imagine.cache.resolver.default', 'Hgabka\\MediaBundle\\Helper\\Imagine\\WebPathResolver'] as $id) {
            if ($container->hasDefinition($id)) {
                $container->register($id . '.hg_media_bucket', BucketCacheResolver::class)
                    ->setDecoratedService($id)
                    ->setArguments([
                        new Reference($id . '.hg_media_bucket.inner'),
                        new Reference('hgabka_media.storage'),
                        new Reference('liip_imagine.filter.configuration'),
                        new Reference('cache.app'),
                        '%hgabka_media.liip_imagine.cache_prefix%',
                    ]);
            }
        }
    }
}
