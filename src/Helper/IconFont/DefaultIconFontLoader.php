<?php

namespace Hgabka\MediaBundle\Helper\IconFont;

use Symfony\Component\OptionsResolver\Exception\InvalidOptionsException;
use Symfony\Component\OptionsResolver\Exception\MissingOptionsException;

use function is_string;

use const DIRECTORY_SEPARATOR;
use const PATHINFO_EXTENSION;

/**
 * Reads the icons of an icon font from its css file: every `.class:before { content: ... }` rule is an icon.
 *
 * Loader data: `['css' => 'path/to/font.css']`, relative to the public directory.
 */
class DefaultIconFontLoader extends AbstractIconFontLoader
{
    private ?string $cssPath = null;

    /**
     * @throws MissingOptionsException
     * @throws InvalidOptionsException
     */
    public function setData(array $data): void
    {
        if (!isset($data['css']) || !is_string($data['css'])) {
            throw new MissingOptionsException('Missing required loader_data option: "css"');
        }

        $cssPath = trim($data['css'], '/');
        $extension = pathinfo($cssPath, PATHINFO_EXTENSION);
        if ('css' !== $extension) {
            throw new InvalidOptionsException(sprintf('The loader data requires a valid css file. "%s" given', $extension));
        }

        $absolutePath = realpath($this->publicDir . '/' . $cssPath);
        $publicDir = realpath($this->publicDir);
        if (false === $absolutePath || false === $publicDir) {
            throw new InvalidOptionsException(sprintf('Could not find the css file with this path "%s"', $this->publicDir . '/' . $cssPath));
        }

        // the css has to be inside the public directory ("../" must not lead out of it)
        if (!str_starts_with($absolutePath, $publicDir . DIRECTORY_SEPARATOR)) {
            throw new InvalidOptionsException(sprintf('The css file "%s" is outside of the public directory', $cssPath));
        }

        $this->cssPath = $cssPath;
    }

    /**
     * @throws MissingOptionsException
     */
    public function getCssLink(): string
    {
        return '/' . $this->getCssPath();
    }

    /**
     * @throws MissingOptionsException
     */
    public function getCssClasses(): array
    {
        $contents = file_get_contents($this->publicDir . '/' . $this->getCssPath());
        if (false === $contents) {
            return [];
        }

        preg_match_all('/\.([a-zA-Z0-9_-]+)::?before\s*\{\s*content\s*:/', $contents, $matches);

        return array_values(array_unique($matches[1]));
    }

    /**
     * @throws MissingOptionsException
     */
    private function getCssPath(): string
    {
        if (null === $this->cssPath) {
            throw new MissingOptionsException('The loader data has not been set, call setData() first');
        }

        return $this->cssPath;
    }
}
