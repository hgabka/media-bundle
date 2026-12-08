<?php

namespace Hgabka\MediaBundle\Helper\Remote;

interface RemoteInterface
{
    public function getName(): ?string;

    public function setName(string $name): void;

    public function getCopyright(): ?string;

    public function setCopyright(string $copyright): void;

    public function getDescription(): ?string;

    public function setDescription(string $description): void;

    public function getCode(): ?string;

    public function setCode(string $code): static;

    public function getThumbnailUrl(): ?string;

    public function setThumbnailUrl(string $url): static;

    public function getType(): ?string;

    public function setType(string $type): static;
}
