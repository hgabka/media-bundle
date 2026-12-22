<?php

namespace Hgabka\MediaBundle\Helper\Imagine;

use Liip\ImagineBundle\Exception\Imagine\Filter\NonExistingFilterException;
use Liip\ImagineBundle\Imagine\Cache\CacheManager as LiipCacheManager;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

use function is_string;

use const DIRECTORY_SEPARATOR;
use const PATHINFO_EXTENSION;
use const PHP_URL_PATH;
use const PHP_URL_QUERY;

/**
 * A filter with a "format" setting converts the image: the cached file gets the extension of the new format.
 * The URLs generated here carry that extension and the original one in the "originalExtension" query parameter,
 * ImagineController maps the path back to the source image.
 */
class CacheManager extends LiipCacheManager
{
    /**
     * {@inheritdoc}
     *
     * @param array<string, mixed> $runtimeConfig
     *
     * @throws NonExistingFilterException
     */
    public function generateUrl(mixed $path, mixed $filter, array $runtimeConfig = [], mixed $resolver = null, mixed $referenceType = UrlGeneratorInterface::ABSOLUTE_URL): string
    {
        $path = $this->changeFileExtension(ltrim($path, '/'), $this->getFilterFormat($filter));

        return parent::generateUrl($path, $filter, $runtimeConfig, $resolver, $referenceType);
    }

    /**
     * {@inheritdoc}
     *
     * @throws NonExistingFilterException
     * @throws NotFoundHttpException
     */
    public function resolve(mixed $path, mixed $filter, mixed $resolver = null): string
    {
        $path = $this->changeFileExtension($path, $this->getFilterFormat($filter));

        return parent::resolve($path, $filter, $resolver);
    }

    /**
     * {@inheritdoc}
     *
     * @param array<string, mixed> $runtimeConfig
     */
    public function getBrowserPath(mixed $path, mixed $filter, array $runtimeConfig = [], mixed $resolver = null, mixed $referenceType = UrlGeneratorInterface::ABSOLUTE_URL): string
    {
        $originalExtension = pathinfo((string) parse_url($path, PHP_URL_PATH), PATHINFO_EXTENSION);
        $url = parent::getBrowserPath($path, $filter, $runtimeConfig, $resolver, $referenceType);
        $newExtension = pathinfo((string) parse_url($url, PHP_URL_PATH), PATHINFO_EXTENSION);

        if ('' !== $originalExtension && $originalExtension !== $newExtension) {
            $query = parse_url($url, PHP_URL_QUERY);
            $url .= ($query ? '&' : '?') . 'originalExtension=' . $originalExtension;
        }

        return $url;
    }

    /**
     * @throws NonExistingFilterException
     */
    private function getFilterFormat(string $filter): ?string
    {
        $format = $this->filterConfig->get($filter)['format'] ?? null;

        return is_string($format) && '' !== $format ? $format : null;
    }

    private function changeFileExtension(string $path, ?string $format): string
    {
        if (null === $format) {
            return $path;
        }

        $info = pathinfo($path);
        $dirname = $info['dirname'] ?? '.';
        $directory = '.' === $dirname ? '' : $dirname . DIRECTORY_SEPARATOR;

        return $directory . $info['filename'] . '.' . $format;
    }
}
