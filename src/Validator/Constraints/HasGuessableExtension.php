<?php

namespace Hgabka\MediaBundle\Validator\Constraints;

use Symfony\Component\Validator\Attribute\HasNamedArguments;
use Symfony\Component\Validator\Constraint;

/**
 * @Annotation
 */
class HasGuessableExtension extends Constraint
{
    public const string NOT_GUESSABLE_ERROR = 'hg_media_not_guessable_error';

    public ?string $notGuessableErrorMessage = 'The uploaded file has no extension and could not be automatically guessed by the system.';

    /** @var array<string, string> */
    protected static array $errorNames = [
        self::NOT_GUESSABLE_ERROR => 'NOT_GUESSABLE_ERROR',
    ];

    #[HasNamedArguments]
    public function __construct(?array $groups = null, mixed $payload = null)
    {
        parent::__construct(null, $groups, $payload);
    }
}
