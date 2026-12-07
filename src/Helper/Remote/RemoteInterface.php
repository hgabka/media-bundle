<?php

namespace Hgabka\MediaBundle\Helper\Remote;

interface RemoteInterface
{
    /**
     * @return string
     */
    public function getName(): ?string;

    /**
     * @param string $name
     *
     * @return mixed
     */
    public function setName($name): void;

    /**
     * @return string
     */
    public function getCopyright(): ?string;

    /**
     * @param string $copyright
     *
     * @return mixed
     */
    public function setCopyright($copyright): void;

    /**
     * @return string
     */
    public function getDescription(): ?string;

    /**
     * @param string $description
     *
     * @return mixed
     */
    public function setDescription($description): void;

    /**
     * @return string|null
     */
    public function getCode(): ?string;

    /**
     * @param string $code
     *
     * @return mixed
     */
    public function setCode($code): static;

    /**
     * @return string
     */
    public function getThumbnailUrl(): ?string;

    /**
     * @param string $url
     *
     * @return mixed
     */
    public function setThumbnailUrl($url): static;

    /**
     * @return string
     */
    public function getType(): ?string;

    /**
     * @param string $type
     *
     * @return mixed
     */
    public function setType($type): static;
}
