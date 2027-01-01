<?php

namespace Hgabka\MediaBundle\DependencyInjection;

use Symfony\Component\Config\Definition\Builder\TreeBuilder;
use Symfony\Component\Config\Definition\ConfigurationInterface;

/**
 * This is the class that validates and merges configuration from your app/config files.
 *
 * To learn more see {@link http://symfony.com/doc/current/cookbook/bundles/extension.html#cookbook-bundles-extension-config-class}
 */
readonly class Configuration implements ConfigurationInterface
{
    /**
     * Generates the configuration tree.
     */
    public function getConfigTreeBuilder(): TreeBuilder
    {
        $treeBuilder = new TreeBuilder('hgabka_media');
        $rootNode = $treeBuilder->getRootNode();

        $rootNode
            ->children()
                ->arrayNode('api')
                    ->info('The headless JSON API (the routes are opt-in: Resources/config/routing_api.yaml)')
                    ->addDefaultsIfNotSet()
                    ->children()
                        ->arrayNode('folders')
                            ->info('Internal names of the folders anybody may read')
                            ->scalarPrototype()->end()
                            ->defaultValue([])
                        ->end()
                    ->end()
                ->end()
                ->arrayNode('storage')
                    ->info('Where the files are saved. The files saved earlier stay where they are and are read from there.')
                    ->addDefaultsIfNotSet()
                    ->children()
                        ->scalarNode('default')->info('"local" or "gcs": the location of the new files')->defaultValue('local')->end()
                        ->scalarNode('image_cache')->info('"local" or "gcs": the location of the thumbnails')->defaultValue('local')->end()
                        ->arrayNode('gcs')
                            ->addDefaultsIfNotSet()
                            ->children()
                                ->scalarNode('bucket')->info('Anybody can read it')->defaultNull()->end()
                                ->scalarNode('protected_bucket')->info('Only the application can read it')->defaultNull()->end()
                                ->scalarNode('key_file')->info('JSON key of a service account; without it the default credentials are used')->defaultNull()->end()
                                ->scalarNode('public_url')->info('Address of the public bucket (CDN, own domain); https://storage.googleapis.com/<bucket> without it')->defaultNull()->end()
                                ->scalarNode('api_endpoint')->info('Only for an emulator')->defaultNull()->end()
                            ->end()
                        ->end()
                    ->end()
                ->end()
                ->integerNode('deleted_media_retention_days')
                    ->info('The files of the deleted media are removed after this many days; 0 never removes them')
                    ->min(0)
                    ->defaultValue(30)
                ->end()
                ->scalarNode('trash_purge_role')
                    ->info('The role which may delete permanently from the trash')
                    ->cannotBeEmpty()
                    ->defaultValue('ROLE_SUPER_ADMIN')
                ->end()
                ->booleanNode('strip_metadata')
                    ->info('Removes the XMP, Photoshop, EXIF and comment data of the uploaded JPEG and PNG files without re-encoding them')
                    ->defaultFalse()
                ->end()
                ->scalarNode('liip_imagine_cache_prefix')->defaultValue('uploads/cache')->end()
                ->scalarNode('liip_imagine_web_root_dir')->defaultValue('%kernel.project_dir%/public')->end()
                ->scalarNode('soundcloud_api_key')->defaultValue('YOUR_CLIENT_ID')->end()
                ->arrayNode('remote_video')
                    ->addDefaultsIfNotSet()
                    ->children()
                        ->booleanNode('vimeo')->defaultTrue()->end()
                        ->booleanNode('youtube')->defaultTrue()->end()
                        ->booleanNode('dailymotion')->defaultTrue()->end()
                    ->end()
                ->end()
                ->booleanNode('enable_pdf_preview')->setDeprecated('hgabka/media-bundle', '8.4.0', 'The PDF preview was removed (it could not be loaded with the current Liip Imagine), the option does nothing.')->defaultFalse()->end()
                ->arrayNode('blacklisted_extensions')
                    ->defaultValue(['php', 'htaccess'])
                    ->prototype('scalar')->end()
                ->end()
                ->integerNode('folder_depth')->defaultValue(4)->end()
                ->scalarNode('protected_media_download_role')->defaultValue('ROLE_MEDIA_ADMIN')->end()
                ->arrayNode('default_ckeditor_folders')
                    ->addDefaultsIfNotSet()
                    ->children()
                        ->scalarNode('images')->defaultValue('imageroot')->end()
                        ->scalarNode('files')->defaultValue('fileroot')->end()
                    ->end()
                ->end()
                ->arrayNode('usage_ignored_entities')
                    ->info('class names or namespace prefixes (with a closing backslash) not searched for the usage of a media')
                    ->scalarPrototype()->end()
                ->end()
            ->end();

        return $treeBuilder;
    }
}
