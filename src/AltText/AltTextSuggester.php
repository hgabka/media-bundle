<?php

namespace Hgabka\MediaBundle\AltText;

use GdImage;
use Hgabka\MediaBundle\Entity\Media;
use Hgabka\MediaBundle\Helper\File\FileHandler;
use Hgabka\MediaBundle\Helper\MediaManager;
use RuntimeException;

/**
 * Which pictures a suggestion can be asked for, and the picture sent to the generator. A protected media is never
 * sent anywhere.
 */
readonly class AltTextSuggester
{
    private const array TYPES = ['image/jpeg', 'image/png', 'image/gif', 'image/webp'];

    /** the longer side of the picture sent: enough to see what it shows, and cheaper */
    private const int MAX_SIDE = 1024;

    private const int MAX_BYTES = 3_500_000;

    private const int MAX_LENGTH = 255;

    public function __construct(private MediaManager $mediaManager, private ?AltTextGeneratorInterface $generator = null)
    {
    }

    public function supports(Media $media): bool
    {
        return true === $this->generator?->isAvailable()
            && !$media->isProtected()
            && in_array($media->getContentType(), self::TYPES, true)
            && true === $media->getFolder()?->isImageFolder();
    }

    /**
     * @throws RuntimeException
     */
    public function suggest(Media $media, string $locale): string
    {
        if (!$this->supports($media)) {
            throw new RuntimeException('No alternative text can be suggested for this media.');
        }

        $handler = $this->mediaManager->getHandler($media);
        if (!$handler instanceof FileHandler) {
            throw new RuntimeException('The media has no file to look at.');
        }
        $content = $handler->getOriginalFile($media)->getContent();
        [$image, $mimeType] = $this->shrink((string) $content, (string) $media->getContentType());
        $answer = $this->generator->generate($image, $mimeType, $locale, $media->getName($locale), $media->getDescription($locale));

        return mb_substr(trim($answer, " \t\n\r\"'„”“"), 0, self::MAX_LENGTH);
    }

    /**
     * @return array{string, string} the bytes and the type; a small picture stays as it is
     */
    public function shrink(string $content, string $mimeType): array
    {
        $size = getimagesizefromstring($content);
        if (false === $size) {
            throw new RuntimeException('The file of the media is not a picture.');
        }
        [$width, $height] = $size;
        $scale = min(1, self::MAX_SIDE / max($width, $height));
        if (1 === $scale && strlen($content) <= self::MAX_BYTES) {
            return [$content, $mimeType];
        }

        $source = imagecreatefromstring($content);
        if (!$source instanceof GdImage) {
            throw new RuntimeException('The picture cannot be read.');
        }
        $targetWidth = max(1, (int) round($width * $scale));
        $targetHeight = max(1, (int) round($height * $scale));
        $target = imagecreatetruecolor($targetWidth, $targetHeight);
        // jpeg has no transparency
        imagefill($target, 0, 0, (int) imagecolorallocate($target, 255, 255, 255));
        imagecopyresampled($target, $source, 0, 0, 0, 0, $targetWidth, $targetHeight, $width, $height);

        ob_start();
        imagejpeg($target, null, 85);

        return [(string) ob_get_clean(), 'image/jpeg'];
    }
}
