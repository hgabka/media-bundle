<?php

namespace Hgabka\MediaBundle\Usage;

use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Mapping\ClassMetadata;
use Doctrine\ORM\Query\Parameter;
use Hgabka\MediaBundle\Entity\Folder;
use Hgabka\MediaBundle\Entity\Media;
use Hgabka\MediaBundle\Entity\MediaTranslation;

/**
 * Finds the entities referring to a media: by association, or by its file URL or [M12] link in a text.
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
        foreach ($this->em->getMetadataFactory()->getAllMetadata() as $metadata) {
            if ($metadata->isMappedSuperclass || $metadata->isEmbeddedClass || $this->isIgnored($metadata->getName())) {
                continue;
            }

            yield from $this->findInClass($metadata, $media);
        }
    }

    /**
     * @param ClassMetadata<object> $metadata
     *
     * @return iterable<object>
     */
    private function findInClass(ClassMetadata $metadata, Media $media): iterable
    {
        $conditions = [];
        $parameters = [];

        foreach ($metadata->associationMappings as $field => $mapping) {
            // the inherited ones are found by the query of the parent entity
            if (Media::class !== $mapping->targetEntity || !$mapping->isOwningSide() || null !== $mapping->inherited) {
                continue;
            }

            $conditions[] = $mapping->isToOne() ? "e.$field = :media" : ":media MEMBER OF e.$field";
            $parameters['media'] = $media;
        }

        $needles = array_filter([
            'uuid' => $media->getUuid(),
            'link' => '[M' . $media->getId() . ']',
            'localeLink' => ':M' . $media->getId() . ']',
        ]);

        foreach ($metadata->fieldMappings as $field => $mapping) {
            if (null !== $mapping->inherited || !in_array($mapping->type, self::TEXT_TYPES, true)) {
                continue;
            }

            foreach ($needles as $name => $needle) {
                $conditions[] = "e.$field LIKE :$name";
                $parameters[$name] = "%$needle%";
            }
        }

        if ([] === $conditions) {
            return [];
        }

        return $this->em->createQueryBuilder()
            ->select('e')
            ->from($metadata->getName(), 'e')
            ->where(implode(' OR ', $conditions))
            ->setParameters(new ArrayCollection(array_map(
                static fn (string $name, mixed $value) => new Parameter($name, $value),
                array_keys($parameters),
                $parameters
            )))
            ->getQuery()
            ->getResult();
    }

    private function isIgnored(string $class): bool
    {
        return array_any(
            [...self::IGNORED, ...$this->ignored],
            static fn (string $ignored) => str_ends_with($ignored, '\\') ? str_starts_with($class, $ignored) : $class === $ignored
        );
    }
}
