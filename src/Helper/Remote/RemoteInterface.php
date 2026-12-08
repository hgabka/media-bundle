<?php

namespace Hgabka\MediaBundle\Helper\Remote;

interface RemoteInterface
{
    public function getName(): ?string;

    /**
     * @return mixed
     */
    public function setName(string $name): void;

    public function getCopyright(): ?string;

    /**
     * @return mixed
     */
    public function setCopyright(string $copyright): void;

    public function getDescription(): ?string;

    /**
     * @return mixed
     */
    public function setDescription(string $description): void;

    public function getCode(): ?string;

    /**
     * @return mixed
     */
    public function setCode(string $code): static;

    public function getThumbnailUrl(): ?string;

    /**
     * @return mixed
     */
    public function setThumbnailUrl(string $url): static;

    public function getType(): ?string;

    /**
     * @return mixed
     */
    public function setType(string $type): static;
}
