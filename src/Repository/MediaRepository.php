<?php

namespace Hgabka\MediaBundle\Repository;

use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\ORM\EntityNotFoundException;
use Doctrine\ORM\EntityRepository;
use Doctrine\ORM\Exception\ORMException;
use Hgabka\MediaBundle\Entity\Folder;
use Hgabka\MediaBundle\Entity\Media;
use SortDirection;

/**
 * MediaRepository.
 *
 * @extends EntityRepository<Media>
 */
class MediaRepository extends EntityRepository
{
    /**
     * @throws ORMException
     * @throws UniqueConstraintViolationException
     */
    public function save(Media $media): void
    {
        $em = $this->getEntityManager();
        $em->persist($media);
        $em->flush();
    }

    /**
     * @throws ORMException
     * @throws UniqueConstraintViolationException
     */
    public function delete(Media $media): void
    {
        $em = $this->getEntityManager();
        $media->setDeleted(true);
        $em->persist($media);
        $em->flush();
    }

    /**
     * @throws EntityNotFoundException
     */
    public function getMedia(int $mediaId): Media
    {
        $media = $this->find($mediaId);
        if (!$media) {
            throw new EntityNotFoundException();
        }

        return $media;
    }

    /**
     * Finds all Media  that has their deleted flag set to 1
     * and have their remove_from_file_system flag set to 0.
     *
     * @return list<Media>
     */
    public function findAllDeleted(): array
    {
        return $this->findBy(['deleted' => true, 'removedFromFileSystem' => false]);
    }

    /**
     * @return list<Media>
     */
    public function getMediaForFolder(Folder $folder, ?string $orderByField = null, string $orderDirection = 'ASC', bool $includeDeleted = false): array
    {
        $qb =
            $this
                ->createQueryBuilder('m')
                ->where('m.folder = :folder')
                ->setParameter('folder', $folder)
        ;
        if (null !== $orderByField) {
            $qb->orderBy('m.' . $orderByField, 'DESC' === strtoupper((string) $orderDirection) ? SortDirection::Descending : SortDirection::Ascending);
        }

        if (!$includeDeleted) {
            $qb->andWhere('m.deleted = 0');
        }

        return $qb->getQuery()->getResult();
    }

    /**
     * The other media with the same file, the oldest first.
     *
     * @return list<Media>
     */
    public function findDuplicatesOf(Media $media): array
    {
        if (null === $media->getContentHash()) {
            return [];
        }

        return array_values(array_filter(
            $this->findBy(['contentHash' => $media->getContentHash(), 'deleted' => false], ['id' => 'ASC']),
            static fn (Media $other): bool => $other !== $media,
        ));
    }

    /**
     * The files which are stored more than once.
     *
     * @return list<string> their hashes
     */
    public function findDuplicatedHashes(int $limit, int $offset = 0): array
    {
        $hashes = $this->createQueryBuilder('m')
            ->select('m.contentHash')
            ->where('m.deleted = false AND m.contentHash IS NOT NULL')
            ->groupBy('m.contentHash')
            ->having('COUNT(m.id) > 1')
            ->orderBy('m.contentHash', 'ASC')
            ->setFirstResult($offset)
            ->setMaxResults($limit)
            ->getQuery()
            ->getSingleColumnResult();

        return array_values(array_filter($hashes, is_string(...)));
    }
}
