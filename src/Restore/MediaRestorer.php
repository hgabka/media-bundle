<?php

namespace Hgabka\MediaBundle\Restore;

use DateTimeImmutable;
use Doctrine\ORM\EntityManagerInterface;
use Hgabka\MediaBundle\Entity\Folder;
use Hgabka\MediaBundle\Entity\Media;
use Hgabka\MediaBundle\Helper\File\FileHandler;
use Hgabka\MediaBundle\Helper\MediaManager;
use RuntimeException;

/**
 * Restores the deleted media and folders, as long as their files are not removed.
 */
class MediaRestorer
{
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly MediaManager $mediaManager,
    ) {
    }

    /**
     * Without a target the media gets back to its folder, and the deleted folders on the way are restored too
     * (their other content stays deleted).
     *
     * @throws RuntimeException when the media cannot be restored
     *
     * @return list<Folder> the restored folders
     */
    public function restoreMedia(Media $media, ?Folder $target = null): array
    {
        if (!$media->isDeleted()) {
            throw new RuntimeException('The media is not deleted.');
        }
        if (null !== $target && $this->isInDeletedFolder($target)) {
            throw new RuntimeException('The target folder is deleted.');
        }
        if (!$this->hasFile($media)) {
            throw new RuntimeException('The file of the media is already removed.');
        }

        $folders = [];
        if (null !== $target) {
            $media->setFolder($target);
        } else {
            $folders = $this->restorePath($media->getFolder());
        }
        $this->undelete($media);
        $this->entityManager->flush();

        return $folders;
    }

    /**
     * Restores the folder with what was deleted together with it, and the deleted folders above it. With $all
     * everything deleted inside it is restored, also if the folder itself is not deleted (e.g. it was emptied).
     *
     * @throws RuntimeException when there is nothing to restore
     *
     * @return array{folders: list<Folder>, media: list<Media>, lost: list<Media>} lost: their file is already removed
     */
    public function restoreFolder(Folder $folder, bool $all = false): array
    {
        if (!$folder->isDeleted() && !$all) {
            throw new RuntimeException('The folder is not deleted (to restore the deleted content of it use --all).');
        }

        $time = $folder->getDeletedAt();
        $result = ['folders' => $this->restorePath($folder), 'media' => [], 'lost' => []];
        $this->restoreContent($folder, $time, $all, $result);
        $this->entityManager->flush();

        return $result;
    }

    private function isInDeletedFolder(?Folder $folder): bool
    {
        for (; null !== $folder; $folder = $folder->getParent()) {
            if ($folder->isDeleted()) {
                return true;
            }
        }

        return false;
    }

    /**
     * @return list<Folder>
     */
    private function restorePath(?Folder $folder): array
    {
        $restored = [];
        for (; null !== $folder; $folder = $folder->getParent()) {
            if ($folder->isDeleted()) {
                $folder->setDeleted(false);
                array_unshift($restored, $folder);
            }
        }

        return $restored;
    }

    /**
     * @param array{folders: list<Folder>, media: list<Media>, lost: list<Media>} $result
     */
    private function restoreContent(Folder $folder, ?DateTimeImmutable $time, bool $all, array &$result): void
    {
        // without the time of the deletion it cannot be told what was deleted together
        $together = static fn (?DateTimeImmutable $deletedAt): bool => $all
            || (null !== $time && $deletedAt?->getTimestamp() === $time->getTimestamp());

        foreach ($folder->getMedia(true) as $media) {
            if (!$media->isDeleted() || !$together($media->getDeletedAt())) {
                continue;
            }

            if ($this->hasFile($media)) {
                $this->undelete($media);
                $result['media'][] = $media;
            } else {
                $result['lost'][] = $media;
            }
        }

        foreach ($folder->getChildren(true) as $child) {
            if ($child->isDeleted()) {
                if (!$together($child->getDeletedAt())) {
                    continue;
                }
                $child->setDeleted(false);
                $result['folders'][] = $child;
            }
            $this->restoreContent($child, $time, $all, $result);
        }
    }

    private function hasFile(Media $media): bool
    {
        $handler = $this->mediaManager->getHandler($media);

        // not only the flag: the faulty command marked media whose file is still there
        return !$handler instanceof FileHandler || !$media->isStoredFile() || $handler->hasFile($media);
    }

    private function undelete(Media $media): void
    {
        $media->setDeleted(false)->setRemovedFromFileSystem(false);
    }
}
