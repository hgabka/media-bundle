<?php

namespace Hgabka\MediaBundle\Helper\File;

use DOMDocument;
use DOMXPath;
use InvalidArgumentException;
use Symfony\Component\Mime\MimeTypeGuesserInterface;

use function sprintf;

use const LIBXML_ERR_FATAL;
use const LIBXML_ERR_NONE;
use const LIBXML_NOERROR;

/**
 * SVGMimeTypeGuesser.
 *
 * Simple Mime type guesser to detect SVG image files, it will test if the file is an XML file and return SVG mime type
 * if the XML contains a valid SVG namespace...
 */
class SVGMimeTypeGuesser implements MimeTypeGuesserInterface
{
    /** @var array<string, string> */
    private array $_MIMETYPE_NAMESPACES = [
        'http://www.w3.org/2000/svg' => 'image/svg+xml',
    ];

    public function guessMimeType(string $path): ?string
    {
        if (!is_file($path)) {
            throw new InvalidArgumentException(sprintf('The "%s" file does not exist.', $path));
        }

        if (!is_readable($path)) {
            throw new InvalidArgumentException(sprintf('The "%s" file is not readable.', $path));
        }

        if (!$this->isGuesserSupported()) {
            return null;
        }

        $dom = new DOMDocument();
        $xml = $dom->load($path, LIBXML_NOERROR + LIBXML_ERR_FATAL + LIBXML_ERR_NONE);
        if (false === $xml) {
            return null;
        }
        $xpath = new DOMXPath($dom);
        $nodes = $xpath->query('namespace::*');
        foreach (false === $nodes ? [] : $nodes as $node) {
            if (isset($this->_MIMETYPE_NAMESPACES[$node->nodeValue])) {
                return $this->_MIMETYPE_NAMESPACES[$node->nodeValue];
            }
        }

        return null;
    }

    public function isGuesserSupported(): bool
    {
        return class_exists('DOMDocument') && class_exists('DOMXPath');
    }
}
