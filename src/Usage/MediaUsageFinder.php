<?php

namespace Hgabka\MediaBundle\Usage;

use Doctrine\ORM\EntityManagerInterface;
use Hgabka\MediaBundle\Entity\Media;
use Sonata\AdminBundle\Admin\Pool;
use SplObjectStorage;
use Stringable;

/**
 * Tells where a media is used.
 */
class MediaUsageFinder
{
    private const int MAX_DEPTH = 6;

    /** which one to keep, when the same content is found more than once */
    private const array PRIORITY = [MediaUsage::LIVE => 3, MediaUsage::OFFLINE => 2, MediaUsage::DRAFT => 1];

    /**
     * @param iterable<MediaUsageResolverInterface> $resolvers
     */
    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly MediaReferenceFinder $references,
        private readonly iterable $resolvers,
        private readonly ?Pool $adminPool = null,
    ) {
    }

    /**
     * @return list<MediaUsage>
     */
    public function find(Media $media): array
    {
        /** @var SplObjectStorage<object, null> $visited */
        $visited = new SplObjectStorage();
        $usages = [];

        foreach ($this->references->find($media) as $entity) {
            foreach ($this->resolve($entity, $visited) as $usage) {
                // the link of the draft differs from the link of the public version only in the query string
                $key = $usage->type . '|' . $usage->label . '|' . strtok((string) $usage->url, '?');
                if (!isset($usages[$key]) || (self::PRIORITY[$usage->status] ?? 0) > (self::PRIORITY[$usages[$key]->status] ?? 0)) {
                    $usages[$key] = $usage;
                }
            }
        }

        usort($usages, static fn (MediaUsage $a, MediaUsage $b) => [$a->type, $a->label] <=> [$b->type, $b->label]);

        return $usages;
    }

    /**
     * @param SplObjectStorage<object, null> $visited
     *
     * @return iterable<MediaUsage>
     */
    private function resolve(object $entity, SplObjectStorage $visited, int $depth = 0): iterable
    {
        if ($entity instanceof MediaUsage) {
            yield $entity;

            return;
        }

        if ($depth > self::MAX_DEPTH || $visited->offsetExists($entity)) {
            return;
        }
        $visited->offsetSet($entity);

        foreach ($this->getOwners($entity) as $owner) {
            yield from $this->resolve($owner, $visited, $depth + 1);
        }
    }

    /**
     * @return iterable<object>
     */
    private function getOwners(object $entity): iterable
    {
        foreach ($this->resolvers as $resolver) {
            if ($resolver->supports($entity)) {
                return $resolver->resolve($entity);
            }
        }

        $metadata = $this->em->getClassMetadata($entity::class);
        $class = $metadata->getName();
        $admin = true === $this->adminPool?->hasAdminByClass($class) ? $this->adminPool->getAdminByClass($class) : null;

        // an item without an admin of its own (gallery image and such) belongs to its only parent
        if (null === $admin) {
            $parents = [];
            foreach ($metadata->associationMappings as $field => $mapping) {
                if ($mapping->isToOne() && $mapping->isOwningSide() && Media::class !== $mapping->targetEntity) {
                    $parents[] = $metadata->getFieldValue($entity, $field);
                }
            }

            if (1 === count($parents) && null !== $parents[0]) {
                return $parents;
            }
        }

        $type = substr((string) strrchr('\\' . $class, '\\'), 1);
        $label = $entity instanceof Stringable ? (string) $entity : '';

        return [new MediaUsage(
            $type,
            '' !== $label ? $label : '#' . implode('-', $metadata->getIdentifierValues($entity)),
            true === $admin?->hasRoute('edit') && $admin->hasAccess('edit', $entity) ? $admin->generateObjectUrl('edit', $entity) : null,
        )];
    }
}
