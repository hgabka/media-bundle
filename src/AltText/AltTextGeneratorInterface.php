<?php

namespace Hgabka\MediaBundle\AltText;

use RuntimeException;

/**
 * Suggests the alternative text of a picture. The bundle has no implementation of its own: without one there is no
 * suggestion button (hgabka/auto-translation-bundle gives one with a language model).
 */
interface AltTextGeneratorInterface
{
    /**
     * Whether it can be asked at all, e.g. it has its API key.
     */
    public function isAvailable(): bool;

    /**
     * @param string  $image       the bytes of the picture, a jpeg, png, gif or webp
     * @param ?string $name        the name the editor gave to the media, a hint of what it shows
     * @param ?string $description its description in the language
     *
     * @throws RuntimeException if there is no answer; the message is shown to the editor
     */
    public function generate(string $image, string $mimeType, string $locale, ?string $name = null, ?string $description = null): string;
}
