<?php

namespace Hgabka\MediaBundle\Helper\Remote;

use Hgabka\MediaBundle\Entity\Folder;
use Hgabka\MediaBundle\Entity\Media;

/**
 * Hgabka\MediaBundle\Entity\Abstract
 * Class that defines a remote entity in the system.
 */
abstract class AbstractRemoteHelper
{
    /** @var Media */
    protected $media;

    public function __construct(Media $media)
    {
        $this->media = $media;
    }

    /**
     * @return string|null
     */
    public function getName(): ?string
    {
        return $this->media->getName();
    }

    /**
     * @param string $name
     */
    public function setName(?string $name): void
    {
        $this->media->setName($name);
    }

    /**
     * @return string|null
     */
    public function getCopyright(): ?string
    {
        return $this->media->getCopyright();
    }

    /**
     * @param string $copyright
     */
    public function setCopyright(?string $copyright): void
    {
        $this->media->setCopyright($copyright);
    }

    /**
     * @return string|null
     */
    public function getDescription(): ?string
    {
        return $this->media->getDescription();
    }

    /**
     * @param string $description
     */
    public function setDescription(?string $description): void
    {
        $this->media->setDescription($description);
    }

    /**
     * @return Media
     */
    public function getMedia(): Media
    {
        return $this->media;
    }

    /**
     * @return string|null
     */
    public function getCode(): ?string
    {
        return $this->media->getMetadataValue('code');
    }

    /**
     * Set code.
     *
     * @param string $code
     *
     * @return self
     */
    public function setCode(?string $code): static
    {
        $this->media->setMetadataValue('code', $code);

        return $this;
    }

    /**
     * @return null|string
     */
    public function getThumbnailUrl(): ?string
    {
        return $this->media->getMetadataValue('thumbnail_url');
    }

    /**
     * Set thumbnail url.
     *
     * @param string $url
     *
     * @return self
     */
    public function setThumbnailUrl(?string $url): static
    {
        $this->media->setMetadataValue('thumbnail_url', $url);

        return $this;
    }

    /**
     * Get type.
     *
     * @return null|string
     */
    public function getType(): ?string
    {
        return $this->media->getMetadataValue('type');
    }

    /**
     * Set type.
     *
     * @param string $type
     *
     * @return self
     */
    public function setType(?string $type): static
    {
        $this->media->setMetadataValue('type', $type);

        return $this;
    }

    /**
     * @return Folder|null
     */
    public function getFolder(): ?Folder
    {
        return $this->media->getFolder();
    }

    public function setFolder(Folder $folder): void
    {
        $this->media->setFolder($folder);
    }
}
