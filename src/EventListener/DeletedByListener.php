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
            $entity->setDeletedBy($this->getUserName());
        }
    }

    /**
     * The name of the user, or the identifier without one. Kept as it was: it remains readable if the user is removed.
     */
    private function getUserName(): ?string
    {
        $user = $this->tokenStorage?->getToken()?->getUser();
        if (null === $user) {
            return null;
        }

        $name = method_exists($user, 'getName') ? trim((string) $user->getName()) : '';

        return '' !== $name ? $name : $user->getUserIdentifier();
    }
}
