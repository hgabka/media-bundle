<?php

namespace Hgabka\MediaBundle\Helper\Media;

use Hgabka\MediaBundle\Entity\Media;
use Hgabka\UtilsBundle\Helper\HgabkaUtils;

abstract class AbstractMediaHandler
{
    protected ?HgabkaUtils $hgabkaUtils = null;

    private ?int $priority = null;

    /**
     * @param int $priority
     */
    public function __construct($priority = 0)
    {
        $this->priority = $priority;
    }

    public function getPriority(): ?int
    {
        return $this->priority;
    }

    public function setHgabkaUtils(HgabkaUtils $utils): void
    {
        $this->hgabkaUtils = $utils;
    }

    /**
     * Return the default form type options.
     */
    public function getFormTypeOptions(): array
    {
        return [];
    }

    abstract public function getName(): string;

    abstract public function getType(): string;

    abstract public function getFormType(): string;

    abstract public function canHandle($media): bool;

    /**
     * @return mixed
     */
    abstract public function getFormHelper(Media $media): object;

    abstract public function prepareMedia(Media $media): void;

    abstract public function saveMedia(Media $media): void;

    abstract public function updateMedia(Media $media): void;

    abstract public function removeMedia(Media $media): void;

    abstract public function createNew($data): ?Media;

    public function getShowTemplate(Media $media): string
    {
        return '@HgabkaMedia/Media/show.html.twig';
    }

    /**
     * @param Media  $media    The media entity
     * @param string $basepath The base path
     */
    public function getImageUrl(Media $media, string $basepath): ?string
    {
        return null;
    }

    abstract public function getAddFolderActions(): array;
}
