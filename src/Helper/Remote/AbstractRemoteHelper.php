<?php

namespace Hgabka\MediaBundle\Helper\Remote;

use Hgabka\MediaBundle\Entity\Folder;
use Hgabka\MediaBundle\Entity\Media;
use Hgabka\MediaBundle\Helper\Media\MediaHelperInterface;
use RuntimeException;

/**
 * Hgabka\MediaBundle\Entity\Abstract
 * Class that defines a remote entity in the system.
 */
abstract class AbstractRemoteHelper implements MediaHelperInterface
{
    public function __construct(protected Media $media)
    {
    }

    /**
     * @throws RuntimeException
     */
    public function getName(): ?string
    {
        return $this->media->getName();
    }

    /**
     * @throws RuntimeException
     */
    public function setName(string $name): void
    {
        $this->media->setName($name);
    }

    /**
     * @throws RuntimeException
     */
    public function getCopyright(): ?string
    {
        return $this->media->getCopyright();
    }

    /**
     * @throws RuntimeException
     */
    public function setCopyright(string $copyright): void
    {
        $this->media->setCopyright($copyright);
    }

    /**
     * @throws RuntimeException
     */
    public function getDescription(): ?string
    {
        return $this->media->getDescription();
    }

    /**
     * @throws RuntimeException
     */
    public function setDescription(string $description): void
    {
        $this->media->setDescription($description);
    }

    public function getMedia(): Media
    {
        return $this->media;
    }

    public function getCode(): ?string
    {
        return $this->media->getMetadataValue('code');
    }

    /**
     * Set code.
     */
    public function setCode(string $code): static
    {
        $this->media->setMetadataValue('code', $code);

        return $this;
    }

    public function getThumbnailUrl(): ?string
    {
        return $this->media->getMetadataValue('thumbnail_url');
    }

    /**
     * Set thumbnail url.
     */
    public function setThumbnailUrl(string $url): static
    {
        $this->media->setMetadataValue('thumbnail_url', $url);

        return $this;
    }

    /**
     * Get type.
     */
    public function getType(): ?string
    {
        return $this->media->getMetadataValue('type');
    }

    /**
     * Set type.
     */
    public function setType(string $type): static
    {
        $this->media->setMetadataValue('type', $type);

        return $this;
    }

    public function getFolder(): ?Folder
    {
        return $this->media->getFolder();
    }

    public function setFolder(Folder $folder): void
    {
        $this->media->setFolder($folder);
    }
}
