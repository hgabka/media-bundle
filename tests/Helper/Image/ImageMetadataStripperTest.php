<?php

namespace Hgabka\MediaBundle\Tests\Helper\Image;

use Hgabka\MediaBundle\Helper\Image\ImageMetadataStripper;
use PHPUnit\Framework\TestCase;

/**
 * @coversNothing
 */
class ImageMetadataStripperTest extends TestCase
{
    public function testJpegLosesItsMetadataButNotAPixel(): void
    {
        $plain = $this->image('imagejpeg');
        $profile = $this->segment(0xE2, "ICC_PROFILE\0\x01\x01profile");
        $heavy = "\xFF\xD8" . $profile
            . $this->segment(0xE1, "http://ns.adobe.com/xap/1.0/\0" . str_repeat('x', 30000))
            . $this->segment(0xED, 'Photoshop 3.0')
            . $this->segment(0xFE, 'comment')
            . substr($plain, 2);

        $stripped = new ImageMetadataStripper()->strip($heavy);

        self::assertSame("\xFF\xD8" . $profile . substr($plain, 2), $stripped);
        self::assertSame($this->pixels($plain), $this->pixels($stripped));
    }

    public function testJpegKeepsOnlyTheOrientationOfARotatedPicture(): void
    {
        $tiff = "II*\0" . pack('V', 8) . pack('v', 1) . pack('vvVvv', 0x0112, 3, 1, 6, 0) . pack('V', 0);
        $heavy = "\xFF\xD8" . $this->segment(0xE1, "Exif\0\0" . $tiff . str_repeat('x', 5000)) . substr($this->image('imagejpeg'), 2);

        $stripped = new ImageMetadataStripper()->strip($heavy);

        self::assertLessThan(strlen($heavy) - 4000, strlen($stripped));
        $exif = exif_read_data('data://image/jpeg;base64,' . base64_encode($stripped));
        self::assertSame(6, $exif['Orientation']);
    }

    public function testPngLosesItsTextChunks(): void
    {
        $plain = $this->image('imagepng');
        $data = 'Comment' . "\0" . str_repeat('x', 2000);
        $text = pack('N', strlen($data)) . 'tEXt' . $data . pack('N', crc32('tEXt' . $data));
        // after the signature (8 bytes) and the header chunk (25 bytes)
        $heavy = substr($plain, 0, 33) . $text . substr($plain, 33);

        self::assertSame($plain, new ImageMetadataStripper()->strip($heavy));
    }

    public function testOtherAndBrokenContentIsLeftAlone(): void
    {
        $stripper = new ImageMetadataStripper();

        foreach (['', 'plain text', "\xFF\xD8\xFF\xE1\xFF\xFFshort", "\x89PNG\r\n\x1a\nbroken"] as $content) {
            self::assertSame($content, $stripper->strip($content));
        }
    }

    private function image(string $writer): string
    {
        $image = imagecreatetruecolor(8, 8);
        imagefilledrectangle($image, 0, 0, 3, 7, imagecolorallocate($image, 200, 30, 90));

        ob_start();
        $writer($image);
        $content = ob_get_clean();
        // GD signs its JPEGs with a comment, which is metadata too: the expectations are written without it
        $comment = strpos($content, "\xFF\xFE");

        if ('imagejpeg' === $writer && false !== $comment) {
            $size = unpack('n', $content, $comment + 2)[1];
            $content = substr_replace($content, '', $comment, $size + 2);
        }

        return $content;
    }

    private function segment(int $marker, string $data): string
    {
        return "\xFF" . chr($marker) . pack('n', strlen($data) + 2) . $data;
    }

    private function pixels(string $content): array
    {
        $image = imagecreatefromstring($content);
        $pixels = [];

        for ($x = 0; $x < imagesx($image); ++$x) {
            for ($y = 0; $y < imagesy($image); ++$y) {
                $pixels[] = imagecolorat($image, $x, $y);
            }
        }

        return $pixels;
    }
}
