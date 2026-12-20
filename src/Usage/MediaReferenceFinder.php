<?php

namespace Hgabka\MediaBundle\Usage;

use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Mapping\ClassMetadata;
use Hgabka\MediaBundle\Entity\Folder;
use Hgabka\MediaBundle\Entity\Media;
use Hgabka\MediaBundle\Entity\MediaTranslation;

/**
 * Finds the entities referring to media: by association, or by the path of the file or an [M12] link in a text.
 */
class MediaReferenceFinder
{
    private const array TEXT_TYPES = ['string', 'text', 'json', 'simple_array'];

    /** class names or namespace prefixes: they record what happened, they do not use the media */
    private const array IGNORED = [
        Media::class,
        MediaTranslation::class,
        Folder::class,
        // the sent and the queued emails: the template or the message they come from is listed
        'Hgabka\EmailBundle\Entity\EmailLog',
        'Hgabka\EmailBundle\Entity\EmailQueue',
        'Hgabka\EmailBundle\Entity\MessageQueue',
        'Hgabka\LoggerBundle\\',
        'Hgabka\NodeBundle\Entity\NodeVersion',
        'Hgabka\SettingsBundle\Entity\NotFound',
    ];

    /** up to this many media the database filters by their file names, above it only by the folders of their addresses */
    private const int SPECIFIC_SEARCH_LIMIT = 20;

    /**
     * @param list<string> $ignored further class names or namespace prefixes
     */
    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly array $ignored = [],
    ) {
    }

    /**
     * @return iterable<object>
     */
    public function find(Media $media): iterable
    {
        foreach ($this->findMany([$media]) as [$entity]) {
            yield $entity;
        }
    }

    /**
     * The same search for many media: the number of the queries depends on the entities, not on the number of the media.
     *
     * @param list<Media> $media
     *
     * @return iterable<array{object, list<int>}> the referring entities with the ids of the media they refer to
     */
    public function findMany(array $media): iterable
    {
        $paths = [];
        $ids = [];
        foreach ($media as $item) {
            $ids[(int) $item->getId()] = true;
            // without the leading slash: thumbnails and relative addresses contain it too
            $path = ltrim((string) $item->getUrl(), '/');
            if ('' !== $path) {
                $paths[(int) $item->getId()] = $path;
            }
        }

        if ([] === $ids) {
            return;
        }

        $patterns = $this->textPatterns($ids, $paths);

        foreach ($this->em->getMetadataFactory()->getAllMetadata() as $metadata) {
            if ($metadata->isMappedSuperclass || $metadata->isEmbeddedClass || $this->isIgnored($metadata->getName())) {
                continue;
            }

            yield from $this->group([
                ...$this->findByAssociation($metadata, $media, $ids),
                ...$this->findByText($metadata, $patterns, $ids, $paths),
            ]);
        }
    }

    /**
     * @param list<array{object, int}> $references an entity and the id of one media it refers to
     *
     * @return list<array{object, list<int>}> each entity once, with all of its media
     */
    private function group(array $references): array
    {
        $grouped = [];
        foreach ($references as [$entity, $mediaId]) {
            $key = spl_object_id($entity);
            $grouped[$key] ??= [$entity, []];
            $grouped[$key][1][$mediaId] = true;
        }

        return array_values(array_map(static fn (array $group) => [$group[0], array_keys($group[1])], $grouped));
    }

    /**
     * @param array<int, true>   $ids
     * @param array<int, string> $paths
     *
     * @return list<string> the LIKE patterns of the texts which can refer to the media
     */
    private function textPatterns(array $ids, array $paths): array
    {
        $patterns = [];
        if (count($ids) <= self::SPECIFIC_SEARCH_LIMIT) {
            foreach (array_keys($ids) as $id) {
                array_push($patterns, "%[M$id]%", "%:M$id]%");
            }
            // the file name has no slash, so it looks the same in a JSON field
            foreach ($paths as $path) {
                $patterns[] = '%' . basename($path) . '%';
            }
        } else {
            array_push($patterns, '%[M%', '%:M%');
            foreach ($paths as $path) {
                $patterns[] = '%' . explode('/', $path)[0] . '%';
            }
        }

        return array_values(array_unique($patterns));
    }

    /**
     * @param ClassMetadata<object> $metadata
     * @param list<Media>           $media
     * @param array<int, true>      $ids
     *
     * @return list<array{object, int}>
     */
    private function findByAssociation(ClassMetadata $metadata, array $media, array $ids): array
    {
        $found = [];
        foreach ($metadata->associationMappings as $field => $mapping) {
            // the inherited ones are found by the query of the parent entity
            if (Media::class !== $mapping->targetEntity || !$mapping->isOwningSide() || null !== $mapping->inherited) {
                continue;
            }

            $query = $this->em->createQueryBuilder()->select('e')->from($metadata->getName(), 'e');
            if ($mapping->isToOne()) {
                $query->where("e.$field IN (:media)");
            } else {
                $query->distinct()->join("e.$field", 'm')->where('m IN (:media)');
            }

            foreach ($query->setParameter('media', $media)->getQuery()->getResult() as $entity) {
                $value = $metadata->getFieldValue($entity, $field);
                foreach ($mapping->isToOne() ? [$value] : $value as $item) {
                    if ($item instanceof Media && isset($ids[(int) $item->getId()])) {
                        $found[] = [$entity, (int) $item->getId()];
                    }
                }
            }
        }

        return $found;
    }

    /**
     * @param ClassMetadata<object> $metadata
     * @param list<string>          $patterns
     * @param array<int, true>      $ids
     * @param array<int, string>    $paths
     *
     * @return list<array{object, int}>
     */
    private function findByText(ClassMetadata $metadata, array $patterns, array $ids, array $paths): array
    {
        $fields = [];
        $conditions = [];
        foreach ($metadata->fieldMappings as $field => $mapping) {
            if (null !== $mapping->inherited || !in_array($mapping->type, self::TEXT_TYPES, true)) {
                continue;
            }

            $fields[] = $field;
            foreach (array_keys($patterns) as $i) {
                $conditions[] = "e.$field LIKE :p$i";
            }
        }

        if ([] === $fields) {
            return [];
        }

        $query = $this->em->createQueryBuilder()
            ->select('e')
            ->from($metadata->getName(), 'e')
            ->where(implode(' OR ', $conditions));
        foreach ($patterns as $i => $pattern) {
            $query->setParameter("p$i", $pattern);
        }

        $found = [];
        foreach ($query->getQuery()->getResult() as $entity) {
            foreach ($fields as $field) {
                foreach ($this->mediaIdsIn($metadata->getFieldValue($entity, $field), $ids, $paths) as $id) {
                    $found[] = [$entity, $id];
                }
            }
        }

        return $found;
    }

    /**
     * @param array<int, true>   $ids
     * @param array<int, string> $paths
     *
     * @return list<int>
     */
    private function mediaIdsIn(mixed $value, array $ids, array $paths): array
    {
        if (is_array($value)) {
            return array_merge([], ...array_map(fn (mixed $item) => $this->mediaIdsIn($item, $ids, $paths), array_values($value)));
        }

        if (!is_string($value) || '' === $value) {
            return [];
        }

        $result = [];
        preg_match_all('/\[(?:[a-z_A-Z]+:)?M(\d+)\]/', $value, $tokens);
        foreach ($tokens[1] as $id) {
            if (isset($ids[(int) $id])) {
                $result[] = (int) $id;
            }
        }
        foreach ($paths as $id => $path) {
            if (str_contains($value, $path)) {
                $result[] = $id;
            }
        }

        return $result;
    }

    private function isIgnored(string $class): bool
    {
        return array_any(
            [...self::IGNORED, ...$this->ignored],
            static fn (string $ignored) => str_ends_with($ignored, '\\') ? str_starts_with($class, $ignored) : $class === $ignored
        );
    }
}
