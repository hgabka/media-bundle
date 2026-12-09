<?php

namespace Hgabka\MediaBundle\Helper\IconFont;

interface IconFontLoaderInterface
{
    /**
     * @param array<string, mixed> $data the `loader_data` option of the form type
     */
    public function setData(array $data): void;

    /**
     * The URL of the stylesheet that defines the icon font.
     */
    public function getCssLink(): string;

    /**
     * The CSS classes of the icons the font provides.
     *
     * @return list<string>
     */
    public function getCssClasses(): array;
}
