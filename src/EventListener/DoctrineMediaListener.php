<?php

namespace Hgabka\MediaBundle\EventListener;

use Doctrine\Common\Util\ClassUtils;
use Doctrine\ORM\Event\PostPersistEventArgs;
use Doctrine\ORM\Event\PostUpdateEventArgs;
use Doctrine\ORM\Event\PrePersistEventArgs;
use Doctrine\ORM\Event\PreRemoveEventArgs;
use Doctrine\ORM\Event\PreUpdateEventArgs;
use Doctrine\ORM\ORMInvalidArgumentException;
use Hgabka\MediaBundle\Entity\Media;
use Hgabka\MediaBundle\Helper\File\FileHandler;
use Hgabka\MediaBundle\Helper\MediaManager;
use InvalidArgumentException;
use RuntimeException;

use function dirname;

use const PATHINFO_EXTENSION;

/**
 * DoctrineMediaListener.
 */
class DoctrineMediaListener
{
    /** @var array<string, string> */
    private array $fileUrlMap = [];

    public function __construct(private readonly MediaManager $mediaManager)
    {
    }

    public function prePersist(PrePersistEventArgs $eventArgs): void
    {
        $entity = $eventArgs->getObject();
        if ($entity instanceof Media) {
            $this->prepareMedia($entity);
        }
    }

    /**
     * @throws ORMInvalidArgumentException
     * @throws RuntimeException
     * @throws InvalidArgumentException
     */
    public function preUpdate(PreUpdateEventArgs $eventArgs): void
    {
        $entity = $eventArgs->getObject();
        if ($entity instanceof Media && $this->prepareMedia($entity)) {
            // Hack ? Don't know, that's the behaviour Doctrine 2 seems to want
            // See : http://www.doctrine-project.org/jira/browse/DDC-1020
            $em = $eventArgs->getObjectManager();
            $uow = $em->getUnitOfWork();
            $uow->recomputeSingleEntityChangeSet(
                $em->getClassMetadata(ClassUtils::getClass($entity)),
                $eventArgs->getObject(),
            );

            // local media is soft-deleted or soft-delete is reverted
            $changeSet = $eventArgs->getEntityChangeSet();
            if (isset($changeSet['deleted']) && $entity->isStoredFile()) {
                $deleted = (!$changeSet['deleted'][0] && $changeSet['deleted'][1]);
                $reverted = ($changeSet['deleted'][0] && !$changeSet['deleted'][1]);
                if ($deleted || $reverted) {
                    $oldFileUrl = $entity->getPath();
                    $newFileName = ($reverted ? $entity->getOriginalFilename() : uniqid());
                    $newFileUrl = dirname($oldFileUrl) . '/' . $newFileName . '.' . pathinfo($oldFileUrl, PATHINFO_EXTENSION);
                    $entity->setUrl($newFileUrl);
                    $this->fileUrlMap[$newFileUrl] = $oldFileUrl;
                }
            }

            if (isset($changeSet['protected'])) {
                $protected = (!$changeSet['protected'][0] && $changeSet['protected'][1]);

                if ($protected) {
                    $this->mediaManager->convertToProtected($entity);
                }
                $nonProtected = ($changeSet['protected'][0] && !$changeSet['protected'][1]);

                if ($nonProtected) {
                    $this->mediaManager->convertToNonProtected($entity);
                }
            }
        }
    }

    /**
     * @throws InvalidArgumentException
     * @throws RuntimeException
     */
    public function postPersist(PostPersistEventArgs $eventArgs): void
    {
        $this->saveMedia($eventArgs->getObject(), true);
    }

    /**
     * @throws InvalidArgumentException
     * @throws RuntimeException
     */
    public function postUpdate(PostUpdateEventArgs $eventArgs): void
    {
        $this->saveMedia($eventArgs->getObject());
    }

    public function preRemove(PreRemoveEventArgs $eventArgs): void
    {
    }

    private function prepareMedia(Media $entity): bool
    {
        $this->mediaManager->prepareMedia($entity);

        return true;
    }

    /**
     * @throws InvalidArgumentException
     * @throws RuntimeException
     */
    private function saveMedia(object $entity, bool $new = false): void
    {
        if (!$entity instanceof Media) {
            return;
        }

        $this->mediaManager->saveMedia($entity, $new);
        $url = $entity->getPath();
        $handler = $this->mediaManager->getHandler($entity);
        if (isset($this->fileUrlMap[$url]) && $handler instanceof FileHandler) {
            $regex = '~^' . preg_quote($handler->mediaPath, '~') . '~';
            $originalFileName = preg_replace($regex, '/', $this->fileUrlMap[$url]);
            // Check if file exists on filesystem.
            $fileSystem = $handler->getFileSystemOfLocation($entity->getLocation());
            if ($fileSystem->has($originalFileName)) {
                $fileSystem->rename(
                    $originalFileName,
                    preg_replace($regex, '/', $url),
                );
            }
            unset($this->fileUrlMap[$url]);
        }
    }
}
