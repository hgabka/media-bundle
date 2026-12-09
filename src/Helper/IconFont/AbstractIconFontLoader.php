<?php

namespace Hgabka\MediaBundle\Helper\IconFont;

abstract class AbstractIconFontLoader implements IconFontLoaderInterface
{
    /**
     * @param string $publicDir absolute path of the web root (the icon font css files live under it)
     */
    public function __construct(protected string $publicDir)
    {
    }
}
