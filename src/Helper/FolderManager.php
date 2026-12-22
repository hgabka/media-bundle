<?php

namespace Hgabka\MediaBundle\Helper;

use Doctrine\ORM\EntityNotFoundException;
use Gedmo\Exception\InvalidArgumentException;
use Hgabka\MediaBundle\Entity\Folder;
use Hgabka\MediaBundle\Repository\FolderRepository;
use Symfony\Bundle\SecurityBundle\Security;

readonly class FolderManager
{
    public function __construct(private FolderRepository $repository, private Security $security)
    {
    }

    /**
     * @throws InvalidArgumentException
     *
     * @return array<int, array<string, mixed>>|string
     */
    public function getFolderHierarchy(Folder $rootFolder): array|string
    {
        return $this->repository->childrenHierarchy($rootFolder);
    }

    /**
     * @throws EntityNotFoundException
     * @throws InvalidArgumentException
     */
    public function getRootFolderFor(Folder $folder): Folder
    {
        $parentIds = $this->getParentIds($folder);

        return $this->repository->getFolder($parentIds[0]);
    }

    /**
     * @throws InvalidArgumentException
     *
     * @return list<int>
     */
    public function getParentIds(Folder $folder): array
    {
        return $this->repository->getParentIds($folder);
    }

    /**
     * @return array<int, Folder>
     */
    public function getParents(Folder $folder): array
    {
        return $this->repository->getPath($folder);
    }

    public function isFolderTraversable(Folder|int|string $folder): bool
    {
        if (!$folder instanceof Folder) {
            $folder = $this->repository->find($folder);
        }

        if (!$folder) {
            return false;
        }

        if ($this->security->isGranted('ROLE_SUPER_ADMIN')) {
            return $folder->getLevel() > 1;
        }

        return !$folder->isInternal();
    }
}
