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
}
