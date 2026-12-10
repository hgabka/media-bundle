<?php

namespace Hgabka\MediaBundle\Helper\Media;

use Hgabka\MediaBundle\Entity\Media;
use Hgabka\UtilsBundle\Helper\HgabkaUtils;

abstract class AbstractMediaHandler
{
    protected ?HgabkaUtils $hgabkaUtils = null;

    private ?int $priority = null;

    public function __construct(?int $priority = 0)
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
     *
     * @return array<string, mixed>
     */
    public function getFormTypeOptions(): array
    {
        return [];
    }

    abstract public function getName(): string;

    abstract public function getType(): string;

    abstract public function getFormType(): string;

    abstract public function canHandle(mixed $media): bool;

    abstract public function getFormHelper(Media $media): MediaHelperInterface;

    abstract public function prepareMedia(Media $media): void;

    abstract public function saveMedia(Media $media): void;

    abstract public function updateMedia(Media $media): void;

    abstract public function removeMedia(Media $media): void;

    abstract public function createNew(mixed $data): ?Media;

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

    /**
     * @return array<string, array<string, mixed>>
     */
    abstract public function getAddFolderActions(): array;

    /**
     * Downloads and decodes a JSON document; null when it cannot be fetched or is not a JSON object.
     */
    protected function fetchJson(string $url): ?object
    {
        $content = file_get_contents($url);
        if (false === $content) {
            return null;
        }
        $data = json_decode($content);

        return is_object($data) ? $data : null;
    }
}
