<?php

namespace Hgabka\MediaBundle\DependencyInjection;

use RuntimeException;
use Symfony\Component\Config\FileLocator;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Extension\Extension;
use Symfony\Component\DependencyInjection\Extension\PrependExtensionInterface;
use Symfony\Component\DependencyInjection\Loader;
use Symfony\Component\Yaml\Yaml;

/**
 * This is the class that loads and manages your bundle configuration.
 *
 * To learn more see {@link http://symfony.com/doc/current/cookbook/bundles/extension.html}
 */
class HgabkaMediaExtension extends Extension implements PrependExtensionInterface
{
    /**
     * Loads configuration.
     *
     * @param array<int, array<string, mixed>> $configs Configuration
     */
    public function load(array $configs, ContainerBuilder $container): void
    {
        $configuration = new Configuration();
        $config = $this->processConfiguration($configuration, $configs);

        $loader = new Loader\YamlFileLoader($container, new FileLocator(__DIR__ . '/../Resources/config'));

        $formResources = $container->getParameter('twig.form.resources');
        $container->setParameter(
            'twig.form.resources',
            array_merge(
                is_array($formResources) ? $formResources : [],
                ['@HgabkaMedia/Form/formWidgets.html.twig']
            )
        );
        $container->setParameter('hgabka_media.soundcloud_api_key', $config['soundcloud_api_key']);
        $container->setParameter('hgabka_media.remote_video', $config['remote_video']);
        $container->setParameter('hgabka_media.default_ckeditor_folders', $config['default_ckeditor_folders']);
        $container->setParameter('hgabka_media.blacklisted_extensions', $config['blacklisted_extensions']);
        $container->setParameter('hgabka_media.folder_depth', $config['folder_depth']);
        $container->setParameter('hgabka_media.protected_media_download_role', $config['protected_media_download_role']);
        $container->setParameter('hgabka_media.liip_imagine.cache_prefix', $config['liip_imagine_cache_prefix']);
        $container->setParameter('hgabka_media.liip_imagine.web_root_dir', $config['liip_imagine_web_root_dir']);

        $loader->load('services.yaml');
        $loader->load('handlers.yaml');

        $container->setParameter('liip_imagine.cache.resolver.web_path.class', 'Hgabka\MediaBundle\Helper\Imagine\WebPathResolver');

        $loader = new Loader\YamlFileLoader($container, new FileLocator(__DIR__ . '/../Resources/config'));
        $loader->load('imagine.yaml');
    }

    /**
     * @throws RuntimeException when the bundled imagine filter configuration cannot be read
     */
    public function prepend(ContainerBuilder $container): void
    {
        if (!$container->hasParameter('hgabka_media.upload_dir')) {
            $container->setParameter('hgabka_media.upload_dir', '/uploads/media/');
        }

        $twigConfig = [];
        $twigConfig['globals']['upload_dir'] = $container->getParameter('hgabka_media.upload_dir');
        $twigConfig['globals']['mediabundleisactive'] = true;
        $twigConfig['globals']['mediamanager'] = '@hgabka_media.media_manager';
        $container->prependExtensionConfig('twig', $twigConfig);

        $filtersFile = __DIR__ . '/../Resources/config/imagine_filters.yaml';
        $filtersYaml = file_get_contents($filtersFile);
        if (false === $filtersYaml) {
            throw new RuntimeException(sprintf('The imagine filter configuration "%s" cannot be read.', $filtersFile));
        }
        $liipConfig = Yaml::parse($filtersYaml);
        $container->prependExtensionConfig('liip_imagine', $liipConfig['liip_imagine']);

        $configs = $container->getExtensionConfig($this->getAlias());
        $this->processConfiguration(new Configuration(), $configs);
    }

    public function getAlias(): string
    {
        return 'hgabka_media';
    }
}
