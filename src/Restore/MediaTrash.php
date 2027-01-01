<?php

namespace Hgabka\MediaBundle\Restore;

use DateTimeImmutable;
use Doctrine\ORM\EntityManagerInterface;
use Hgabka\MediaBundle\Entity\Folder;
use Hgabka\MediaBundle\Entity\Media;
use Hgabka\MediaBundle\Helper\File\FileHandler;
use Hgabka\MediaBundle\Helper\MediaManager;
use Hgabka\MediaBundle\Repository\MediaRepository;
use Liip\ImagineBundle\Imagine\Cache\CacheManager;

/**
 * The trash of the media library: what is in it, and the permanent deletion. Restoring is the job of MediaRestorer.
 */
class MediaTrash
{
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly MediaManager $mediaManager,
        private readonly ?CacheManager $cacheManager = null,
    ) {
    }

    /**
     * The roots of the deletions: what was deleted together with a folder is not listed, the folder is.
     *
     * @return list<Folder|Media> the latest first
     */
    public function getEntries(): array
    {
        $folders = $this->entityManager->getRepository(Folder::class)->findBy(['deleted' => true, 'purged' => false]);
        $media = $this->entityManager->getRepository(Media::class)->findBy(['deleted' => true, 'removedFromFileSystem' => false]);

        $entries = array_values(array_filter($folders, fn (Folder $folder) => !$this->deletedWith($folder->getDeletedAt(), $folder->getParent())));
        foreach ($media as $item) {
            if (!$this->deletedWith($item->getDeletedAt(), $item->getFolder())) {
                $entries[] = $item;
            }
        }

        usort($entries, static fn (Folder|Media $a, Folder|Media $b) => ($b->getDeletedAt()?->getTimestamp() ?? 0) <=> ($a->getDeletedAt()?->getTimestamp() ?? 0));

        return $entries;
    }

    /**
     * What was deleted together with the folder, without itself.
     *
     * @return array{folders: list<Folder>, media: list<Media>}
     */
    public function getContent(Folder $folder): array
    {
        $content = ['folders' => [], 'media' => []];
        $this->collect($folder, $folder->getDeletedAt(), $content);

        return $content;
    }

    /**
     * Removes the file of a deleted media for good. The row stays: content may refer to it.
     *
     * @return bool false if there was nothing to remove
     */
    public function purgeMedia(Media $media): bool
    {
        if (!$media->isDeleted() || $media->isRemovedFromFileSystem()) {
            return false;
        }

        $handler = $this->mediaManager->getHandler($media);
        if ($handler instanceof FileHandler) {
            /** @var MediaRepository $repository */
            $repository = $this->entityManager->getRepository(Media::class);
            // the file belongs to another media too, it stays
            if ($repository->isUrlInUse($handler->getFileUrls($media))) {
                $media->setRemovedFromFileSystem(true);

                return false;
            }
            // the thumbnails were made of the address of the upload
            if ($media->isStoredFile() && !$media->isProtected()) {
                $this->cacheManager?->remove([$handler->getOriginalUrl($media)]);
            }
        }

        $this->mediaManager->removeMedia($media);
        $media->setRemovedFromFileSystem(true);

        return true;
    }

    /**
     * Removes the files of what was deleted with the folder, and takes the folders out of the trash. What was deleted
     * in it earlier stays in the trash.
     */
    public function purgeFolder(Folder $folder): void
    {
        if (!$folder->isDeleted()) {
            return;
        }

        $content = $this->getContent($folder);
        foreach ($content['media'] as $media) {
            $this->purgeMedia($media);
        }
        foreach ([$folder, ...$content['folders']] as $item) {
            $item->setPurged(true);
        }
    }

    private function deletedWith(?DateTimeImmutable $deletedAt, ?Folder $parent): bool
    {
        return null !== $parent && $parent->isDeleted() && !$parent->isPurged()
            && null !== $deletedAt && $parent->getDeletedAt()?->getTimestamp() === $deletedAt->getTimestamp();
    }

    /**
     * @param array{folders: list<Folder>, media: list<Media>} $content
     */
    private function collect(Folder $folder, ?DateTimeImmutable $time, array &$content): void
    {
        if (null === $time) {
            return;
        }

        foreach ($folder->getMedia(true) as $media) {
            if ($media->isDeleted() && !$media->isRemovedFromFileSystem() && $media->getDeletedAt()?->getTimestamp() === $time->getTimestamp()) {
                $content['media'][] = $media;
            }
        }
        foreach ($folder->getChildren(true) as $child) {
            if ($child->isDeleted() && $child->getDeletedAt()?->getTimestamp() === $time->getTimestamp()) {
                $content['folders'][] = $child;
                $this->collect($child, $time, $content);
            }
        }
    }
}
