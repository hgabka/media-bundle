<?php

namespace Hgabka\MediaBundle\Helper\Remote;

interface RemoteInterface
{
    public function getName(): ?string;

    /**
     * @param string $name
     *
     * @return mixed
     */
    public function setName($name): void;

    public function getCopyright(): ?string;

    /**
     * @param string $copyright
     *
     * @return mixed
     */
    public function setCopyright($copyright): void;

    public function getDescription(): ?string;

    /**
     * @param string $description
     *
     * @return mixed
     */
    public function setDescription($description): void;

    public function getCode(): ?string;

    /**
     * @param string $code
     *
     * @return mixed
     */
    public function setCode($code): static;

    public function getThumbnailUrl(): ?string;

    /**
     * @param string $url
     *
     * @return mixed
     */
    public function setThumbnailUrl($url): static;

    public function getType(): ?string;

    /**
     * @param string $type
     *
     * @return mixed
     */
    public function setType($type): static;
}
