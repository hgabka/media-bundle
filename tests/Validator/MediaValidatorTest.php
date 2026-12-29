<?php

namespace Hgabka\MediaBundle\Tests\Validator;

use Hgabka\MediaBundle\Entity\Media as MediaEntity;
use Hgabka\MediaBundle\Validator\Constraints\Media;
use Hgabka\MediaBundle\Validator\Constraints\MediaValidator;
use Symfony\Component\Validator\ConstraintValidatorInterface;
use Symfony\Component\Validator\Test\ConstraintValidatorTestCase;

/**
 * The validator once imported the Media entity under the name of its own constraint: every validation threw an
 * UnexpectedTypeException.
 *
 * @coversNothing
 */
class MediaValidatorTest extends ConstraintValidatorTestCase
{
    public function testAMediaOfAnAllowedTypeIsValid(): void
    {
        $this->validator->validate($this->media('application/pdf'), new Media(mimeTypes: ['application/pdf']));

        $this->assertNoViolation();
    }

    public function testAMediaOfAnotherTypeIsRejected(): void
    {
        $constraint = new Media(mimeTypes: ['application/pdf']);

        $this->validator->validate($this->media('text/plain'), $constraint);

        $this->buildViolation($constraint->mimeTypesMessage)
            ->setParameter('{{ type }}', '"text/plain"')
            ->setParameter('{{ types }}', '"application/pdf"')
            ->setCode(Media::INVALID_MIME_TYPE_ERROR)
            ->assertRaised();
    }

    public function testATooLargeMediaGetsItsOwnErrorCode(): void
    {
        $constraint = new Media(maxSize: 1024);
        $media = $this->createStub(MediaEntity::class);
        $media->method('getContentType')->willReturn('application/pdf');
        $media->method('getFileSizeBytes')->willReturn(5000);
        $media->method('getFileSize')->willReturn('4.9 kB');

        $this->validator->validate($media, $constraint);

        $this->buildViolation($constraint->maxSizeErrorMessage)
            ->setParameter('{{ size }}', '4.9 kB')
            ->setParameter('{{ maxSize }}', '1 kB')
            ->setCode(Media::TOO_LARGE_ERROR)
            ->assertRaised();
    }

    public function testNothingIsCheckedForANonMediaValue(): void
    {
        $this->validator->validate('not a media', new Media(mimeTypes: ['application/pdf']));

        $this->assertNoViolation();
    }

    protected function createValidator(): ConstraintValidatorInterface
    {
        return new MediaValidator();
    }

    private function media(string $contentType, int $size = 100): MediaEntity
    {
        return new MediaEntity()->setContentType($contentType)->setFileSize($size);
    }
}
