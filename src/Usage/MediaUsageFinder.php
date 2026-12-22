<?php

namespace Hgabka\MediaBundle\Usage;

use Doctrine\ORM\EntityManagerInterface;
use Hgabka\MediaBundle\Entity\Media;
use InvalidArgumentException;
use Sonata\AdminBundle\Admin\Pool;
use Sonata\AdminBundle\Exception\AdminClassNotFoundException;
use Sonata\AdminBundle\Exception\TooManyAdminClassException;
use SplObjectStorage;
use Stringable;
use Symfony\Contracts\Translation\TranslatorInterface;
use WeakMap;

/**
 * Tells where a media is used.
 */
class MediaUsageFinder
{
    private const int MAX_DEPTH = 6;

    /** which one to keep, when the same content is found more than once */
    private const array PRIORITY = [MediaUsage::LIVE => 3, MediaUsage::OFFLINE => 2, MediaUsage::DRAFT => 1];

    /** @var null|WeakMap<object, array<object>> */
    private ?WeakMap $owners = null;

    /**
     * @param iterable<MediaUsageResolverInterface> $resolvers
     */
    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly MediaReferenceFinder $references,
        private readonly iterable $resolvers,
        private readonly ?Pool $adminPool = null,
        private readonly ?TranslatorInterface $translator = null,
    ) {
    }

    /**
     * @throws InvalidArgumentException
     *
     * @return list<MediaUsage>
     */
    public function find(Media $media): array
    {
        $this->owners = null;

        return $this->locate($this->references->find($media));
    }

    /**
     * Where the editor finds these entities: the pages of the page parts and so on. Nothing for an entity which is only
     * part of an old page version. Usable for other checks of the content too.
     *
     * @param iterable<object> $entities
     *
     * @throws InvalidArgumentException
     *
     * @return list<MediaUsage>
     */
    public function locate(iterable $entities): array
    {
        $found = [];
        foreach ($entities as $entity) {
            array_push($found, ...$this->resolve($entity, new SplObjectStorage()));
        }

        return $this->unique($found);
    }

    /**
     * Where the files of a list are used, for example before the deletion of a folder.
     *
     * @param list<Media> $media
     *
     * @throws InvalidArgumentException
     *
     * @return array{used: int, usages: list<MediaUsage>} the number of the used media and the places
     */
    public function findMany(array $media): array
    {
        $this->owners = null;
        $found = [];
        $used = [];
        foreach ($this->references->findMany($media) as [$entity, $mediaIds]) {
            $places = iterator_to_array($this->resolve($entity, new SplObjectStorage()), false);
            if ([] === $places) {
                continue;
            }

            array_push($found, ...$places);
            $used += array_fill_keys($mediaIds, true);
        }

        return ['used' => count($used), 'usages' => $this->unique($found)];
    }

    /**
     * The same content is listed once, with its strongest status.
     *
     * @param list<MediaUsage> $found
     *
     * @return list<MediaUsage>
     */
    private function unique(array $found): array
    {
        $usages = [];
        foreach ($found as $usage) {
            // the link of the draft differs from the link of the public version only in the query string
            $key = $usage->type . '|' . $usage->label . '|' . strtok((string) $usage->url, '?');
            if (!isset($usages[$key]) || (self::PRIORITY[$usage->status] ?? 0) > (self::PRIORITY[$usages[$key]->status] ?? 0)) {
                $usages[$key] = $usage;
            }
        }

        usort($usages, static fn (MediaUsage $a, MediaUsage $b) => [$a->type, $a->label] <=> [$b->type, $b->label]);

        return $usages;
    }

    /**
     * @param SplObjectStorage<object, null> $visited
     *
     * @throws InvalidArgumentException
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

        $this->owners ??= new WeakMap();
        $owners = $this->owners[$entity] ??= [...$this->getOwners($entity)];
        foreach ($owners as $owner) {
            yield from $this->resolve($owner, $visited, $depth + 1);
        }
    }

    /**
     * @throws AdminClassNotFoundException
     * @throws InvalidArgumentException
     * @throws TooManyAdminClassException
     *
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

            // an email attachment may belong to a template or to a message: the one which is set counts
            $parents = array_values(array_filter($parents));
            if (1 === count($parents)) {
                return $parents;
            }
        }

        $type = substr((string) strrchr('\\' . $class, '\\'), 1);
        // the name the editor knows from the menu of the admin
        $adminLabel = (string) $admin?->getLabel();
        if (null !== $admin && '' !== $adminLabel) {
            $type = $this->translator?->trans($adminLabel, [], $admin->getTranslationDomain()) ?? $adminLabel;
        }
        $label = $this->getName($entity, $class);

        return [new MediaUsage(
            $type,
            '' !== $label ? mb_strimwidth($label, 0, 100, '…') : '#' . implode('-', $metadata->getIdentifierValues($entity)),
            true === $admin?->hasRoute('edit') && $admin->hasAccess('edit', $entity) ? $admin->generateObjectUrl('edit', $entity) : null,
        )];
    }

    private function getName(object $entity, string $class): string
    {
        // its __toString() is the same for every template: the admin lists them by the comment
        $getters = 'Hgabka\EmailBundle\Entity\EmailTemplate' === $class ? ['getComment'] : [];

        foreach ([...$getters, '__toString', 'getName', 'getTitle'] as $getter) {
            $name = is_callable([$entity, $getter]) ? $entity->$getter() : null;
            if ((is_string($name) || $name instanceof Stringable) && '' !== (string) $name) {
                return (string) $name;
            }
        }

        return '';
    }
}
