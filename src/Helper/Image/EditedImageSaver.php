<?php

namespace Hgabka\MediaBundle\Helper\Image;

use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\ORM\Exception\ORMException;
use Doctrine\Persistence\ManagerRegistry;
use Hgabka\MediaBundle\Entity\Media;
use Hgabka\MediaBundle\Helper\MediaManager;
use InvalidArgumentException;
use RuntimeException;
use Symfony\Component\HttpFoundation\File\UploadedFile;

use const IMAGETYPE_JPEG;
use const IMAGETYPE_PNG;
use const IMAGETYPE_WEBP;
use const PATHINFO_FILENAME;

/**
 * Saves the picture made by the image editor as a new media next to the original one.
 */
readonly class EditedImageSaver
{
    /** @var array<int, string> */
    private const array EXTENSIONS = [
        IMAGETYPE_JPEG => 'jpg',
        IMAGETYPE_PNG => 'png',
        IMAGETYPE_WEBP => 'webp',
    ];

    private const string SUFFIX = '-edited';

    public function __construct(private MediaManager $mediaManager, private ManagerRegistry $doctrine)
    {
    }

    /**
     * @throws InvalidArgumentException           when the uploaded file is not a JPEG, PNG or WebP picture
     * @throws RuntimeException                   when no media handler accepts the file
     * @throws ORMException
     * @throws UniqueConstraintViolationException
     */
    public function save(Media $original, UploadedFile $image, ?float $focusX = null, ?float $focusY = null): Media
    {
        $info = $image->isValid() ? @getimagesize($image->getPathname()) : false;
        $extension = false === $info ? null : (self::EXTENSIONS[$info[2]] ?? null);
        if (null === $extension) {
            throw new InvalidArgumentException('The uploaded file is not a JPEG, PNG or WebP picture.');
        }

        // The name sent by the browser is not used.
        $baseName = pathinfo((string) $original->getOriginalFilename(), PATHINFO_FILENAME);
        $baseName = str_ends_with($baseName, self::SUFFIX) ? substr($baseName, 0, -strlen(self::SUFFIX)) : $baseName;
        $file = new UploadedFile($image->getPathname(), $baseName . self::SUFFIX . '.' . $extension, null, null, true);

        $media = $this->mediaManager->createNew($file);
        if (null === $media) {
            throw new RuntimeException('No media handler accepts the edited picture.');
        }

        $media->setFolder($original->getFolder());
        $media->setProtected($original->isProtected());
        $media->setFocusPoint($focusX, $focusY);
        foreach ($original->getTranslations() as $translation) {
            $media->translate($translation->getLocale())
                ->setName($translation->getName())
                ->setDescription($translation->getDescription())
                ->setCopyright($translation->getCopyright())
                ->setAlt($translation->getAlt());
        }

        $this->doctrine->getRepository(Media::class)->save($media);

        return $media;
    }
}
