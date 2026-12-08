<?php

namespace Hgabka\MediaBundle\Validator\Constraints;

use Symfony\Component\Validator\Constraint;

/**
 * @Annotation
 */
class Media extends Constraint
{
    public const int NOT_FOUND_ERROR = 1;
    public const int NOT_READABLE_ERROR = 2;
    public const int EMPTY_ERROR = 3;
    public const int INVALID_MIME_TYPE_ERROR = 5;
    public const int TOO_WIDE_ERROR = 11;
    public const int TOO_NARROW_ERROR = 12;
    public const int TOO_HIGH_ERROR = 13;
    public const int TOO_LOW_ERROR = 14;

    public $minHeight;

    public $maxHeight;

    public $minWidth;

    public $maxWidth;

    public $binaryFormat;

    public ?array $mimeTypes = [];

    public $maxSize;

    public ?string $notFoundMessage = 'hg_media.errors.not_found';

    public ?string $notReadableMessage = 'hg_media.errors.not_readable';

    public ?string $mimeTypesMessage = 'hg_media.errors.mime_type';

    public ?string $disallowEmptyMessage = 'hg_media.errors.empty';

    public ?string $maxWidthMessage = 'The image width is too big ({{ width }}px). Allowed maximum width is {{ max_width }}px.';

    public ?string $minWidthMessage = 'The image width is too small ({{ width }}px). Minimum width expected is {{ min_width }}px.';

    public ?string $maxHeightMessage = 'The image height is too big ({{ height }}px). Allowed maximum height is {{ max_height }}px.';

    public ?string $minHeightMessage = 'The image height is too small ({{ height }}px). Minimum height expected is {{ min_height }}px.';

    public ?string $uploadPartialErrorMessage = 'The file was only partially uploaded.';

    public ?string $uploadNoFileErrorMessage = 'No file was uploaded.';

    public ?string $uploadNoTmpDirErrorMessage = 'No temporary folder was configured in php.ini.';

    public ?string $uploadCantWriteErrorMessage = 'Cannot write temporary file to disk.';

    public ?string $uploadExtensionErrorMessage = 'A PHP extension caused the upload to fail.';

    public ?string $uploadErrorMessage = 'The file could not be uploaded.';

    public ?string $maxSizeErrorMessage = 'hg_media.errors.too_big';

    protected static array $errorNames = [
        self::NOT_FOUND_ERROR => 'NOT_FOUND_ERROR',
        self::NOT_READABLE_ERROR => 'NOT_READABLE_ERROR',
        self::EMPTY_ERROR => 'EMPTY_ERROR',
        self::INVALID_MIME_TYPE_ERROR => 'INVALID_MIME_TYPE_ERROR',
        self::TOO_HIGH_ERROR => 'TOO_HIGH_ERROR',
        self::TOO_LOW_ERROR => 'TOO_LOW_ERROR',
        self::TOO_WIDE_ERROR => 'TOO_WIDE_ERROR',
        self::TOO_NARROW_ERROR => 'TOO_NARROW_ERROR',
    ];

    public function __construct($options = null)
    {
        parent::__construct($options);
    }
}
