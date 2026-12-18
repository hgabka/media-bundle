<?php

namespace Hgabka\MediaBundle\Helper\Imagine;

use Liip\ImagineBundle\Binary\BinaryInterface;
use Liip\ImagineBundle\Imagine\Cache\Resolver\WebPathResolver as LiipWebPathResolver;
use Liip\ImagineBundle\Imagine\Filter\FilterConfiguration;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\Routing\RequestContext;

use const DIRECTORY_SEPARATOR;

class WebPathResolver extends LiipWebPathResolver
{
    public function __construct(
        Filesystem $filesystem,
        RequestContext $requestContext,
        string $webRootDir,
        string $cachePrefix,
        protected FilterConfiguration $filterConfig,
    ) {
        parent::__construct($filesystem, $requestContext, $webRootDir, $cachePrefix);
    }

    /**
     * {@inheritdoc}
     */
    public function resolve(mixed $path, mixed $filter): string
    {
        $path = $this->changeFileExtension($path, $filter);

        return parent::resolve($path, $filter);
    }

    public function isStored(mixed $path, mixed $filter): bool
    {
        $path = $this->changeFileExtension($path, $filter);

        return parent::isStored($path, $filter);
    }

    public function store(BinaryInterface $binary, mixed $path, mixed $filter): void
    {
        $path = $this->changeFileExtension($path, $filter);

        parent::store($binary, $path, $filter);
    }

    private function changeFileExtension(string $path, string $filter): string
    {
        $format = $this->filterConfig->get($filter)['format'] ?? null;
        if (!$format) {
            return $path;
        }

        $info = pathinfo($path);

        return ($info['dirname'] ?? '.') . DIRECTORY_SEPARATOR . $info['filename'] . '.' . $format;
    }
}
