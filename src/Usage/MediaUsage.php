<?php

namespace Hgabka\MediaBundle\Usage;

/**
 * A place where a media is used.
 */
final readonly class MediaUsage
{
    public const string LIVE = 'live';
    public const string OFFLINE = 'offline';
    public const string DRAFT = 'draft';

    /**
     * @param string      $type   what uses the media (short class name)
     * @param string      $label  the name of the thing which uses it
     * @param null|string $url    the admin page where it can be edited
     * @param null|string $status one of the constants, when the content can be published
     */
    public function __construct(
        public string $type,
        public string $label,
        public ?string $url = null,
        public ?string $status = null,
    ) {
    }
}
