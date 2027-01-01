<?php

namespace Hgabka\MediaBundle\EventListener;

use Doctrine\ORM\Event\PreUpdateEventArgs;
use Hgabka\MediaBundle\Entity\Folder;
use Hgabka\MediaBundle\Entity\Media;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorageInterface;

/**
 * Records who deleted a media or a folder.
 */
readonly class DeletedByListener
{
    public function __construct(private ?TokenStorageInterface $tokenStorage = null)
    {
    }

    public function preUpdate(PreUpdateEventArgs $args): void
    {
        $entity = $args->getObject();
        if (($entity instanceof Media || $entity instanceof Folder) && $args->hasChangedField('deleted') && $entity->isDeleted()) {
            $entity->setDeletedBy($this->tokenStorage?->getToken()?->getUserIdentifier());
        }
    }
}
