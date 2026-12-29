<?php

namespace Hgabka\MediaBundle;

use Hgabka\MediaBundle\DependencyInjection\Compiler\ImagineOverridePass;
use Hgabka\MediaBundle\DependencyInjection\Compiler\MediaHandlerCompilerPass;
use Hgabka\MediaBundle\Entity\Media;
use Hgabka\MediaBundle\Storage\MediaStorage;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\HttpKernel\Bundle\Bundle;

/**
 * KunstmaanMediaBundle.
 */
class HgabkaMediaBundle extends Bundle
{
    public function boot(): void
    {
        $container = $this->container;
        // the storage is made only when an address of a file of a bucket is asked for
        Media::setUrlResolver(static function (string $path) use ($container): string {
            $storage = $container->get('hgabka_media.storage');

            return $storage instanceof MediaStorage ? $storage->getPublicUrl($path) : $path;
        });
    }

    /**
     * @param ContainerBuilder $container A ContainerBuilder instance
     */
    public function build(ContainerBuilder $container): void
    {
        parent::build($container);

        $container->addCompilerPass(new MediaHandlerCompilerPass());
        $container->addCompilerPass(new ImagineOverridePass());
    }
}
