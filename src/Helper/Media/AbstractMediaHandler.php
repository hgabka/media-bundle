<?php

namespace Hgabka\MediaBundle\Helper\Media;

use Hgabka\MediaBundle\Entity\Media;
use Hgabka\UtilsBundle\Helper\HgabkaUtils;

abstract class AbstractMediaHandler
{
    /** @var HgabkaUtils */
    protected $hgabkaUtils;
    private $priority;

    /**
     * @param int $priority
     */
    public function __construct($priority = 0)
    {
        $this->priority = $priority;
    }

    /**
     * @return int|null
     */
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
     *
     * @return array
     */
    public function getFormTypeOptions(): array
    {
        return [];
    }

    /**
     * @return string
     */
    abstract public function getName(): string;

    /**
     * @return string
     */
    abstract public function getType(): string;

    /**
     * @return string
     */
    abstract public function getFormType(): string;

    /**
     * @param mixed $media
     */
    abstract public function canHandle($media): bool;

    /**
     * @return mixed
     */
    abstract public function getFormHelper(Media $media): object;

    abstract public function prepareMedia(Media $media): void;

    abstract public function saveMedia(Media $media): void;

    abstract public function updateMedia(Media $media): void;

    abstract public function removeMedia(Media $media): void;

    /**
     * @param mixed $data
     *
     * @return Media|null
     */
    abstract public function createNew($data): ?Media;

    public function getShowTemplate(Media $media): string
    {
        return '@HgabkaMedia/Media/show.html.twig';
    }

    /**
     * @param Media  $media    The media entity
     * @param string $basepath The base path
     *
     * @return string|null
     */
    public function getImageUrl(Media $media, $basepath): ?string
    {
        return null;
    }

    /**
     * @return array
     */
    abstract public function getAddFolderActions(): array;
}
