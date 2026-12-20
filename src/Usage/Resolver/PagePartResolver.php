<?php

namespace Hgabka\MediaBundle\Usage\Resolver;

use Doctrine\ORM\EntityManagerInterface;
use Hgabka\MediaBundle\Usage\MediaUsageResolverInterface;
use Hgabka\PagePartBundle\Entity\PagePartRef;
use Hgabka\PagePartBundle\Helper\PagePartInterface;

/**
 * A page part is used by the pages it is placed on. Registered only with the pagepart bundle.
 */
class PagePartResolver implements MediaUsageResolverInterface
{
    public function __construct(private readonly EntityManagerInterface $em)
    {
    }

    public function supports(object $entity): bool
    {
        return $entity instanceof PagePartInterface;
    }

    public function resolve(object $entity): iterable
    {
        if (!$entity instanceof PagePartInterface) {
            return;
        }

        $refs = $this->em->getRepository(PagePartRef::class)->findBy([
            'pagePartEntityname' => $this->em->getClassMetadata($entity::class)->getName(),
            'pagePartId' => $entity->getId(),
        ]);

        foreach ($refs as $ref) {
            $class = $ref->getPageEntityname();
            if (null !== $class && class_exists($class) && null !== $page = $this->em->find($class, $ref->getPageId())) {
                yield $page;
            }
        }
    }
}
