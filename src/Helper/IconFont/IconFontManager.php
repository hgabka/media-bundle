<?php

namespace Hgabka\MediaBundle\Helper\IconFont;

use InvalidArgumentException;

class IconFontManager
{
    /** @var array<string, IconFontLoaderInterface> */
    protected array $loaders = [];

    protected ?IconFontLoaderInterface $defaultLoader = null;

    public function addLoader(IconFontLoaderInterface $loader, string $serviceId): void
    {
        $this->loaders[$serviceId] = $loader;
    }

    public function setDefaultLoader(IconFontLoaderInterface $loader): void
    {
        $this->defaultLoader = $loader;
    }

    /**
     * @throws InvalidArgumentException when there is no loader with this service id
     */
    public function getLoader(string $serviceId): IconFontLoaderInterface
    {
        return $this->loaders[$serviceId] ?? throw new InvalidArgumentException(sprintf('Unknown icon font loader "%s"', $serviceId));
    }

    /**
     * @return array<string, IconFontLoaderInterface>
     */
    public function getLoaders(): array
    {
        return $this->loaders;
    }

    public function getDefaultLoader(): ?IconFontLoaderInterface
    {
        return $this->defaultLoader;
    }

    /**
     * The loader with the given service id, or the default one when no id is given.
     *
     * @throws InvalidArgumentException when there is neither a matching nor a default loader
     */
    public function resolveLoader(?string $serviceId): IconFontLoaderInterface
    {
        if (null === $serviceId || '' === $serviceId) {
            return $this->defaultLoader ?? throw new InvalidArgumentException('There is no default icon font loader');
        }

        return $this->getLoader($serviceId);
    }
}
