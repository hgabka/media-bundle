<?php

namespace Hgabka\MediaBundle\Usage;

use Doctrine\Common\Collections\Collection;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Mapping\ClassMetadata;
use DomainException;
use Hgabka\MediaBundle\Entity\Media;

/**
 * Merges files which are stored more than once: whatever refers to a duplicate refers to the kept one afterwards,
 * and the duplicates are deleted as any media: the file is kept under a random name, so its old address is gone.
 */
readonly class MediaMerger
{
    private const array TEXT_TYPES = ['string', 'text', 'json', 'simple_array'];

    public function __construct(private EntityManagerInterface $em, private MediaReferenceFinder $references)
    {
    }

    /**
     * @param list<Media> $duplicates the kept one may be among them
     *
     * @throws DomainException when the files cannot be merged; nothing is changed then
     *
     * @return array{merged: int, changed: int, left: int} the deleted files, the rewritten entities and the duplicates
     *                                                     which are still referred to, so they were not deleted
     */
    public function merge(Media $keep, array $duplicates): array
    {
        $duplicates = array_values(array_filter($duplicates, static fn (Media $media): bool => $media->getId() !== $keep->getId()));
        $this->assertMergeable($keep, $duplicates);

        $byId = [];
        foreach ($duplicates as $media) {
            $byId[(int) $media->getId()] = $media;
        }

        $changed = $this->em->wrapInTransaction(function () use ($byId, $duplicates, $keep): int {
            $changed = 0;
            foreach ($this->references->findMany($duplicates) as [$entity, $ids]) {
                $this->rewrite($entity, array_intersect_key($byId, array_flip($ids)), $keep);
                // some entities are saved only when asked to
                $this->em->persist($entity);
                ++$changed;
            }
            $this->em->flush();

            return $changed;
        });

        // Deleted only after the references are saved: deleting renames the file on the disk, which a rollback could
        // not undo. A reference which could not be rewritten keeps its file.
        $left = [];
        foreach ($this->references->findMany($duplicates) as [, $ids]) {
            $left += array_fill_keys($ids, true);
        }

        foreach (array_diff_key($byId, $left) as $media) {
            $this->takeOverAlts($keep, $media);
            $media->setDeleted(true);
            $this->em->persist($media);
        }
        $this->em->flush();

        return ['merged' => count($byId) - count($left), 'changed' => $changed, 'left' => count($left)];
    }

    /**
     * The alternative texts the kept one does not have are not lost with the copy.
     */
    private function takeOverAlts(Media $keep, Media $duplicate): void
    {
        foreach ($duplicate->getTranslations() as $translation) {
            $locale = (string) $translation->getLocale();
            if (null === $keep->getAlt($locale) && null !== $translation->getAlt()) {
                $keep->setAlt($translation->getAlt(), $locale);
                $this->em->persist($keep);
            }
        }
    }

    /**
     * @param list<Media> $duplicates
     *
     * @throws DomainException
     */
    private function assertMergeable(Media $keep, array $duplicates): void
    {
        if ([] === $duplicates || null === $keep->getContentHash() || $keep->isDeleted()) {
            throw new DomainException('hg_media.duplicates.nothing');
        }

        foreach ($duplicates as $media) {
            if ($media->isDeleted() || $media->getContentHash() !== $keep->getContentHash()) {
                throw new DomainException('hg_media.duplicates.nothing');
            }

            // a public page must not get a protected file, and a protected file must not become public
            if ($media->isProtected() !== $keep->isProtected()) {
                throw new DomainException('hg_media.duplicates.protected');
            }
        }
    }

    /**
     * @param array<int, Media> $duplicates the ones the entity refers to
     */
    private function rewrite(object $entity, array $duplicates, Media $keep): void
    {
        /** @var ClassMetadata<object> $metadata */
        $metadata = $this->em->getClassMetadata($entity::class);

        foreach ($metadata->associationMappings as $field => $mapping) {
            if (Media::class !== $mapping->targetEntity || !$mapping->isOwningSide()) {
                continue;
            }

            $value = $metadata->getFieldValue($entity, $field);
            if ($mapping->isToOne()) {
                if ($value instanceof Media && isset($duplicates[(int) $value->getId()])) {
                    $metadata->setFieldValue($entity, $field, $keep);
                }
            } elseif ($value instanceof Collection) {
                foreach ($duplicates as $media) {
                    if ($value->removeElement($media) && !$value->contains($keep)) {
                        $value->add($keep);
                    }
                }
            }
        }

        foreach ($metadata->fieldMappings as $field => $mapping) {
            if (!in_array($mapping->type, self::TEXT_TYPES, true)) {
                continue;
            }

            $value = $metadata->getFieldValue($entity, $field);
            $new = $this->replace($value, $duplicates, $keep);
            if ($new !== $value) {
                $metadata->setFieldValue($entity, $field, $new);
            }
        }
    }

    /**
     * The [M12] links and the paths of the files in a text.
     *
     * @param array<int, Media> $duplicates
     */
    private function replace(mixed $value, array $duplicates, Media $keep): mixed
    {
        if (is_array($value)) {
            return array_map(fn (mixed $item): mixed => $this->replace($item, $duplicates, $keep), $value);
        }

        if (!is_string($value) || '' === $value) {
            return $value;
        }

        foreach ($duplicates as $id => $media) {
            $value = (string) preg_replace('/\[((?:[a-z_A-Z]+:)?)M' . $id . '\]/', '[${1}M' . $keep->getId() . ']', $value);
            $path = ltrim((string) $media->getUrl(), '/');
            if ('' !== $path) {
                $value = str_replace($path, ltrim((string) $keep->getUrl(), '/'), $value);
            }
        }

        return $value;
    }
}
