<?php

namespace Hgabka\MediaBundle\Helper\Image;

/**
 * Removes the metadata (XMP, Photoshop, EXIF, comments) from JPEG and PNG files without
 * re-encoding them: the compressed picture is copied byte by byte, so no pixel changes.
 * The colour profile is kept, and so is the orientation of a rotated picture.
 */
class ImageMetadataStripper
{
    private const string PNG_SIGNATURE = "\x89PNG\r\n\x1a\n";
    private const array PNG_METADATA_CHUNKS = ['tEXt', 'zTXt', 'iTXt', 'tIME'];

    /**
     * @return string the stripped file, or the given content when there is nothing to remove or it cannot be read
     */
    public function strip(string $content): string
    {
        if (str_starts_with($content, "\xFF\xD8")) {
            $stripped = $this->stripJpeg($content);
        } elseif (str_starts_with($content, self::PNG_SIGNATURE)) {
            $stripped = $this->stripPng($content);
        } else {
            return $content;
        }

        return null !== $stripped && strlen($stripped) < strlen($content) ? $stripped : $content;
    }

    private function stripJpeg(string $content): ?string
    {
        $length = strlen($content);
        $position = 2;
        $orientation = 1;
        $header = '';
        $rest = '';

        while ($position + 4 <= $length && "\xFF" === $content[$position]) {
            $marker = ord($content[$position + 1]);

            // start of scan: everything from here is the picture itself
            if (0xDA === $marker) {
                $rest = substr($content, $position);

                break;
            }

            $size = (ord($content[$position + 2]) << 8) + ord($content[$position + 3]);

            if ($size < 2 || $position + 2 + $size > $length) {
                return null;
            }

            $segment = substr($content, $position, $size + 2);
            $data = substr($segment, 4);
            $position += $size + 2;

            if (0xE1 === $marker && str_starts_with($data, "Exif\0\0")) {
                $orientation = $this->readOrientation(substr($data, 6));
            }

            // APP1-APP15 and comments, except the colour profile (APP2) and the Adobe colour transform (APP14)
            $isMetadata = 0xFE === $marker || ($marker >= 0xE1 && $marker <= 0xEF && 0xEE !== $marker);

            if (!$isMetadata || (0xE2 === $marker && str_starts_with($data, 'ICC_PROFILE'))) {
                $header .= $segment;
            }
        }

        if ('' === $rest) {
            return null;
        }

        return "\xFF\xD8" . (1 === $orientation ? '' : $this->orientationSegment($orientation)) . $header . $rest;
    }

    private function readOrientation(string $tiff): int
    {
        if (strlen($tiff) < 8) {
            return 1;
        }

        $bigEndian = str_starts_with($tiff, 'MM');
        $short = fn (int $offset): int => $offset + 2 <= strlen($tiff)
            ? $this->number($bigEndian ? 'n' : 'v', $tiff, $offset)
            : 0;

        $directory = $this->number($bigEndian ? 'N' : 'V', $tiff, 4);
        $count = $short($directory);

        for ($i = 0; $i < $count; ++$i) {
            $entry = $directory + 2 + 12 * $i;

            if (0x0112 === $short($entry)) {
                $orientation = $short($entry + 8);

                return $orientation >= 1 && $orientation <= 8 ? $orientation : 1;
            }
        }

        return 1;
    }

    /**
     * An EXIF segment holding nothing but the orientation.
     */
    private function orientationSegment(int $orientation): string
    {
        $data = "Exif\0\0MM\0*" . pack('N', 8) . pack('n', 1) . pack('nnNnn', 0x0112, 3, 1, $orientation, 0) . pack('N', 0);

        return "\xFF\xE1" . pack('n', strlen($data) + 2) . $data;
    }

    private function stripPng(string $content): ?string
    {
        $length = strlen($content);
        $position = strlen(self::PNG_SIGNATURE);
        $result = self::PNG_SIGNATURE;

        while ($position + 12 <= $length) {
            $size = $this->number('N', $content, $position);
            $type = substr($content, $position + 4, 4);

            if ($position + 12 + $size > $length) {
                return null;
            }

            if (!in_array($type, self::PNG_METADATA_CHUNKS, true)) {
                $result .= substr($content, $position, $size + 12);
            }

            $position += $size + 12;

            if ('IEND' === $type) {
                return $result;
            }
        }

        return null;
    }

    /**
     * The number at the offset, 0 if the data ends before it.
     */
    private function number(string $format, string $data, int $offset): int
    {
        $values = $offset + ('n' === $format || 'v' === $format ? 2 : 4) <= strlen($data) ? unpack($format, $data, $offset) : false;

        return false === $values ? 0 : (int) $values[1];
    }
}
