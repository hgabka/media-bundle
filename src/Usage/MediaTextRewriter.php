<?php

namespace Hgabka\MediaBundle\Usage;

use Closure;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Mapping\ClassMetadata;

/**
 * Changes the references to media files in the textual fields of an entity.
 */
readonly class MediaTextRewriter
{
    private const array TEXT_TYPES = ['string', 'text', 'json', 'simple_array'];

    public function __construct(private EntityManagerInterface $em)
    {
    }

    /**
     * @param Closure(string): string $replace
     *
     * @return bool whether something has changed
     */
    public function rewrite(object $entity, Closure $replace): bool
    {
        /** @var ClassMetadata<object> $metadata */
        $metadata = $this->em->getClassMetadata($entity::class);
        $changed = false;

        foreach ($metadata->fieldMappings as $field => $mapping) {
            if (!in_array($mapping->type, self::TEXT_TYPES, true)) {
                continue;
            }

            $value = $metadata->getFieldValue($entity, $field);
            $new = $this->walk($value, $replace);
            if ($new !== $value) {
                $metadata->setFieldValue($entity, $field, $new);
                $changed = true;
            }
        }

        return $changed;
    }

    /**
     * The new address of a moved file in a text.
     *
     * A root relative address (/uploads/media/...) is replaced by the full one when the file gets into a bucket; a
     * relative one keeps matching inside longer addresses, as the ones of the thumbnails contain the path too.
     */
    public static function replaceAddress(string $text, string $fromUrl, string $fromPath, string $toUrl, string $toPath): string
    {
        $remote = static fn (string $url): bool => (bool) preg_match('~^https?://~', $url);
        $fromPath = ltrim($fromPath, '/');
        $toPath = ltrim($toPath, '/');

        if ($remote($fromUrl)) {
            // out of the way while the relative addresses are replaced: the new address may contain the old path
            $text = str_replace($fromUrl, "\0", $text);
        }

        if ('' !== $fromPath) {
            $text = $remote($toUrl)
                ? (string) preg_replace('~(?<![^"\'\s(=,>\]])/' . preg_quote($fromPath, '~') . '~', addcslashes($toUrl, '\\$'), $text)
                : str_replace($fromPath, $toPath, $text);
        }

        return str_replace("\0", $toUrl, $text);
    }

    private function walk(mixed $value, Closure $replace): mixed
    {
        if (is_array($value)) {
            return array_map(fn (mixed $item): mixed => $this->walk($item, $replace), $value);
        }

        return is_string($value) && '' !== $value ? $replace($value) : $value;
    }
}
