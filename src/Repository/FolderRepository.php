<?php

namespace Hgabka\MediaBundle\Repository;

use BadMethodCallException;
use DateTimeImmutable;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\ORM\EntityNotFoundException;
use Doctrine\ORM\Exception\ORMException;
use Doctrine\ORM\Query;
use Doctrine\ORM\QueryBuilder;
use Exception;
use Gedmo\Exception\InvalidArgumentException;
use Gedmo\Translatable\Query\TreeWalker\TranslationWalker;
use Gedmo\Tree\Entity\Repository\NestedTreeRepository;
use Hgabka\MediaBundle\Entity\Folder;
use Hgabka\MediaBundle\Entity\Media;
use RuntimeException;
use SortDirection;

/**
 * FolderRepository.
 *
 * @method FolderRepository persistAsFirstChild(object $node)
 * @method FolderRepository persistAsFirstChildOf(object $node, object $parent)
 * @method FolderRepository persistAsLastChild(object $node)
 * @method FolderRepository persistAsLastChildOf(object $node, object $parent)
 * @method FolderRepository persistAsNextSibling(object $node)
 * @method FolderRepository persistAsNextSiblingOf(object $node, object $sibling)
 * @method FolderRepository persistAsPrevSibling(object $node)
 * @method FolderRepository persistAsPrevSiblingOf(object $node, object $sibling)
 *
 * @extends NestedTreeRepository<Folder>
 */
class FolderRepository extends NestedTreeRepository
{
    /**
     * @throws Exception
     * @throws ORMException
     */
    public function save(Folder $folder): void
    {
        $em = $this->getEntityManager();
        $parent = $folder->getParent();

        $em->beginTransaction();

        try {
            if (null !== $parent) {
                $this->persistInOrderedTree($folder, $parent);
            } else {
                $em->persist($folder);
            }
            $em->commit();
            $em->flush();
        } catch (Exception $e) {
            $em->rollback();

            throw $e;
        }
    }

    /**
     * Deletes the folder with its content. The internal folders below it are not deleted: they are moved beside it,
     * with their content.
     *
     * @throws ORMException
     * @throws UniqueConstraintViolationException
     *
     * @return list<Folder> the moved folders
     */
    public function delete(Folder $folder): array
    {
        $em = $this->getEntityManager();

        return $em->wrapInTransaction(function () use ($em, $folder): array {
            $moved = null === $folder->getParent() ? [] : $this->moveInternalFolders($folder, $folder->getParent());
            $time = new DateTimeImmutable();
            $this->deleteMedia($folder, $time);
            $this->deleteChildren($folder, $time);
            $folder->setDeleted(true)->setDeletedAt($time);
            $em->persist($folder);
            $em->flush();

            return $moved;
        });
    }

    /**
     * Deletes the media of the folder, and the subfolders if asked; the internal folders among them are moved
     * directly below the folder.
     *
     * @throws ORMException
     * @throws UniqueConstraintViolationException
     *
     * @return list<Folder> the moved folders
     */
    public function emptyFolder(Folder $folder, bool $alsoDeleteFolders = false): array
    {
        $em = $this->getEntityManager();

        return $em->wrapInTransaction(function () use ($em, $folder, $alsoDeleteFolders): array {
            $moved = $alsoDeleteFolders ? $this->moveInternalFolders($folder, $folder) : [];
            $time = new DateTimeImmutable();
            $this->deleteMedia($folder, $time);
            if ($alsoDeleteFolders) {
                $this->deleteChildren($folder, $time);
            }
            $em->flush();

            return $moved;
        });
    }

    /**
     * @return list<Folder>
     */
    public function getAllFolders(?int $limit = null): array
    {
        $qb = $this->createQueryBuilder('folder')
            ->select('folder')
            ->where('folder.parent is null AND folder.deleted != true')
            ->orderBy('folder.id');

        if (false === (null === $limit)) {
            $qb->setMaxResults($limit);
        }

        return $qb->getQuery()->getResult();
    }

    /**
     * @throws EntityNotFoundException
     */
    public function getFolder(int $folderId): Folder
    {
        $folder = $this->find($folderId);
        if (!$folder) {
            throw new EntityNotFoundException();
        }

        return $folder;
    }

    /**
     * @throws EntityNotFoundException
     */
    public function getFirstTopFolder(): Folder
    {
        $folder = $this->findOneBy(['parent' => null]);
        if (!$folder) {
            throw new EntityNotFoundException('There is no media folder: create the root folder, for example with the FolderFixtures of the media bundle.');
        }

        return $folder;
    }

    /**
     * @throws InvalidArgumentException
     *
     * @return list<int>
     */
    public function getParentIds(Folder $folder): array
    {
        /** @var QueryBuilder $qb */
        $qb = $this->getPathQueryBuilder($folder)
            ->select('node.id');

        $result = $qb->getQuery()->getScalarResult();

        return array_values(array_map(static fn (array $row): int => (int) current($row), $result));
    }

    /**
     * {@inheritdoc}
     */
    public function getPathQueryBuilder(mixed $node): QueryBuilder
    {
        /** @var QueryBuilder $qb */
        $qb = parent::getPathQueryBuilder($node);
        $qb->andWhere('node.deleted != true');

        return $qb;
    }

    /**
     * {@inheritdoc}
     */
    public function getRootNodesQueryBuilder(mixed $sortByField = null, mixed $direction = 'asc'): QueryBuilder
    {
        $qb = parent::getRootNodesQueryBuilder($sortByField, $direction);
        $qb->andWhere('node.deleted != true');

        return $qb;
    }

    /**
     * {@inheritdoc}
     */
    public function childrenQueryBuilder(
        mixed $node = null,
        mixed $direct = false,
        mixed $sortByField = null,
        mixed $direction = 'ASC',
        mixed $includeNode = false,
    ): QueryBuilder {
        $qb = parent::childrenQueryBuilder($node, $direct, $sortByField, $direction, $includeNode);
        $qb->andWhere('node.deleted != true');

        return $qb;
    }

    /**
     * {@inheritdoc}
     */
    public function getLeafsQueryBuilder(mixed $root = null, mixed $sortByField = null, mixed $direction = 'ASC'): QueryBuilder
    {
        $qb = parent::getLeafsQueryBuilder($root, $sortByField, $direction);
        $qb->andWhere('node.deleted != true');

        return $qb;
    }

    /**
     * {@inheritdoc}
     */
    public function getNextSiblingsQueryBuilder(mixed $node, mixed $includeSelf = false): QueryBuilder
    {
        /** @var QueryBuilder $qb */
        $qb = parent::getNextSiblingsQueryBuilder($node, $includeSelf);
        $qb->andWhere('node.deleted != true');

        return $qb;
    }

    /**
     * {@inheritdoc}
     */
    public function getPrevSiblingsQueryBuilder(mixed $node, mixed $includeSelf = false): QueryBuilder
    {
        /** @var QueryBuilder $qb */
        $qb = parent::getPrevSiblingsQueryBuilder($node, $includeSelf);
        $qb->andWhere('node.deleted != true');

        return $qb;
    }

    /**
     * {@inheritdoc}
     */
    public function getNodesHierarchyQueryBuilder(
        mixed $node = null,
        mixed $direct = false,
        array $options = [],
        mixed $includeNode = false,
    ): QueryBuilder {
        $qb = parent::getNodesHierarchyQueryBuilder($node, $direct, $options, $includeNode);
        $qb->leftJoin($qb->getRootAliases()[0] . '.translations', 'ft');
        $qb->addSelect('ft');
        $qb->andWhere('node.deleted != true');

        return $qb;
    }

    /**
     * {@inheritdoc}
     *
     * It returns the hierarchy as arrays (array hydration), not as entities
     *
     * @return array<int|string, mixed>
     */
    public function getNodesHierarchy(mixed $node = null, mixed $direct = false, array $options = [], mixed $includeNode = false): array
    {
        $query = $this->getNodesHierarchyQuery($node, $direct, $options, $includeNode);
        $query->setHint(
            Query::HINT_CUSTOM_OUTPUT_WALKER,
            TranslationWalker::class
        );

        return $query->getArrayResult();
    }

    /**
     * Rebuild the nested tree.
     *
     * @throws BadMethodCallException
     * @throws ORMException
     * @throws UniqueConstraintViolationException
     * @throws \Doctrine\DBAL\Exception
     */
    public function rebuildTree(): void
    {
        $em = $this->getEntityManager();

        // Reset tree...
        $sql = 'UPDATE hg_media_folders SET lvl=NULL,lft=NULL,rgt=NULL';
        $em->getConnection()->executeStatement($sql);

        $folders =
            $this
                ->createQueryBuilder('f')
                ->leftJoin('f.translations', 'ft')
                ->orderBy('f.parent', SortDirection::Ascending)
                ->addOrderBy('ft.name', SortDirection::Ascending)
                ->where('f.deleted = false')
                ->getQuery()
                ->getResult()
        ;

        $rootFolder = $folders[0];
        $first = true;
        foreach ($folders as $folder) {
            // Force parent load
            $parent = $folder->getParent();
            if (null === $parent) {
                $folder->setLevel(0);
                if ($first) {
                    $this->persistAsFirstChild($folder);
                    $first = false;
                } else {
                    $this->persistAsNextSiblingOf($folder, $rootFolder);
                }
            } else {
                $folder->setLevel($parent->getLevel() + 1);
                $this->persistAsLastChildOf($folder, $parent);
            }
        }
        $em->flush();
    }

    /**
     * @throws \InvalidArgumentException
     */
    public function selectFolderQueryBuilder(?Folder $ignoreSubtree = null): QueryBuilder
    {
        /** @var QueryBuilder $qb */
        $qb = $this->createQueryBuilder('f');
        $qb->where('f.deleted != true')
            ->orderBy('f.lft');

        // Fetch all folders except the current one and its children
        if (null !== $ignoreSubtree && null !== $ignoreSubtree->getId()) {
            $orX = $qb->expr()->orX();
            $orX->add('f.rgt > :right')
                ->add('f.lft < :left');

            $qb->andWhere($orX)
                ->setParameter('left', $ignoreSubtree->getLeft())
                ->setParameter('right', $ignoreSubtree->getRight());
        }

        return $qb;
    }

    /**
     * @throws \InvalidArgumentException
     */
    public function selectParentFolderQueryBuilder(?Folder $parent = null, bool $includeParent = true): QueryBuilder
    {
        if (null === $parent) {
            return $this->selectFolderQueryBuilder();
        }

        $parentFolder = $parent;

        $qb = $this->createQueryBuilder('f');
        $qb->where('f.deleted != true');
        if ($includeParent) {
            $qb
                ->andWhere('f.lft >= :left')
                ->andWhere('f.rgt <= :right')
            ;
        } else {
            $qb
                ->andWhere('f.lft > :left')
                ->andWhere('f.rgt < :right')
            ;
        }
        $qb
            ->orderBy('f.lft')
            ->setParameter('left', $parentFolder->getLeft())
            ->setParameter('right', $parentFolder->getRight())
        ;

        return $qb;
    }

    private function deleteMedia(Folder $folder, DateTimeImmutable $time): void
    {
        $em = $this->getEntityManager();

        /** @var Media $media */
        foreach ($folder->getMedia() as $media) {
            $media->setDeleted(true)->setDeletedAt($time);
            $em->persist($media);
        }
    }

    private function deleteChildren(Folder $folder, DateTimeImmutable $time): void
    {
        $em = $this->getEntityManager();

        /** @var Folder $child */
        foreach ($folder->getChildren() as $child) {
            if ($child->isInternal()) {
                continue;
            }

            $this->deleteMedia($child, $time);
            $this->deleteChildren($child, $time);
            $child->setDeleted(true)->setDeletedAt($time);
            $em->persist($child);
        }
    }

    /**
     * Moves the topmost internal folders below the folder under the target; what is inside them goes with them.
     *
     * @throws ORMException
     * @throws UniqueConstraintViolationException
     *
     * @return list<Folder>
     */
    private function moveInternalFolders(Folder $folder, Folder $target): array
    {
        $moved = [];
        foreach ($this->findInternalFolders($folder) as $internal) {
            $parent = $internal->getParent();
            if ($parent === $target) {
                continue;
            }

            $parent?->getChildren(true)->removeElement($internal);
            $internal->setParent($target);
            $this->persistAsLastChildOf($internal, $target);
            // the tree is recalculated one move at a time
            $this->getEntityManager()->flush();
            $target->getChildren(true)->add($internal);
            $moved[] = $internal;
        }

        return $moved;
    }

    /**
     * @return list<Folder>
     */
    private function findInternalFolders(Folder $folder): array
    {
        $found = [];
        foreach ($folder->getChildren() as $child) {
            array_push($found, ...($child->isInternal() ? [$child] : $this->findInternalFolders($child)));
        }

        return $found;
    }

    /**
     * @throws BadMethodCallException
     * @throws RuntimeException
     */
    private function persistInOrderedTree(Folder $folder, Folder $parent): void
    {
        // Find where to insert the new item
        $children = $parent->getChildren(true);
        if ($children->isEmpty()) {
            // No children yet - insert as first child
            $this->persistAsFirstChildOf($folder, $parent);
        } else {
            $previousChild = null;
            foreach ($children as $child) {
                // Alphabetical sorting - could be nice if we implemented a sorting strategy
                if (strcasecmp($folder->getName(), $child->getName()) < 0) {
                    break;
                }
                $previousChild = $child;
            }
            if (null === $previousChild) {
                $this->persistAsPrevSiblingOf($folder, $children[0]);
            } else {
                $this->persistAsNextSiblingOf($folder, $previousChild);
            }
        }
    }
}
