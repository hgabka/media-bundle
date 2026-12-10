<?php

namespace Hgabka\MediaBundle\Validator\Constraints;

use Symfony\Component\Validator\Attribute\HasNamedArguments;
use Symfony\Component\Validator\Constraint;

/**
 * @Annotation
 */
class Media extends Constraint
{
    public const string NOT_FOUND_ERROR = 'hg_media_not_found_error';
    public const string NOT_READABLE_ERROR = 'hg_media_not_readable_error';
    public const string EMPTY_ERROR = 'hg_media_empty_error';
    public const string TOO_LARGE_ERROR = 'hg_media_too_large_error';
    public const string INVALID_MIME_TYPE_ERROR = 'hg_media_invalid_mime_type_error';
    public const string TOO_WIDE_ERROR = 'hg_media_too_wide_error';
    public const string TOO_NARROW_ERROR = 'hg_media_too_narrow_error';
    public const string TOO_HIGH_ERROR = 'hg_media_too_high_error';
    public const string TOO_LOW_ERROR = 'hg_media_too_low_error';

    public ?int $minHeight = null;

    public ?int $maxHeight = null;

    public ?int $minWidth = null;

    public ?int $maxWidth = null;

    public ?bool $binaryFormat = null;

    /** @var null|list<string> */
    public ?array $mimeTypes = [];

    public ?int $maxSize = null;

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

    /** @var array<string, string> */
    protected static array $errorNames = [
        self::NOT_FOUND_ERROR => 'NOT_FOUND_ERROR',
        self::NOT_READABLE_ERROR => 'NOT_READABLE_ERROR',
        self::EMPTY_ERROR => 'EMPTY_ERROR',
        self::TOO_LARGE_ERROR => 'TOO_LARGE_ERROR',
        self::INVALID_MIME_TYPE_ERROR => 'INVALID_MIME_TYPE_ERROR',
        self::TOO_HIGH_ERROR => 'TOO_HIGH_ERROR',
        self::TOO_LOW_ERROR => 'TOO_LOW_ERROR',
        self::TOO_WIDE_ERROR => 'TOO_WIDE_ERROR',
        self::TOO_NARROW_ERROR => 'TOO_NARROW_ERROR',
    ];

    /**
     * Since Symfony 8 the options of a constraint are named arguments (an options array is ignored).
     */
    /**
     * @param null|list<string> $mimeTypes
     */
    #[HasNamedArguments]
    public function __construct(
        ?array $mimeTypes = null,
        ?int $maxSize = null,
        ?int $minWidth = null,
        ?int $maxWidth = null,
        ?int $minHeight = null,
        ?int $maxHeight = null,
        ?bool $binaryFormat = null,
        ?array $groups = null,
        mixed $payload = null,
    ) {
        parent::__construct(null, $groups, $payload);

        $this->mimeTypes = $mimeTypes ?? $this->mimeTypes;
        $this->maxSize = $maxSize ?? $this->maxSize;
        $this->minWidth = $minWidth ?? $this->minWidth;
        $this->maxWidth = $maxWidth ?? $this->maxWidth;
        $this->minHeight = $minHeight ?? $this->minHeight;
        $this->maxHeight = $maxHeight ?? $this->maxHeight;
        $this->binaryFormat = $binaryFormat ?? $this->binaryFormat;
    }
}
