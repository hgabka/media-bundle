<?php

namespace Hgabka\MediaBundle\Usage\Resolver;

use Doctrine\ORM\EntityManagerInterface;
use Hgabka\MediaBundle\Usage\MediaUsageResolverInterface;

/**
 * Entities attached to another one by class name and id (the SEO settings of a page).
 */
readonly class ReferenceResolver implements MediaUsageResolverInterface
{
    public function __construct(private EntityManagerInterface $em)
    {
    }

    public function supports(object $entity): bool
    {
        return method_exists($entity, 'getRefEntityName') && method_exists($entity, 'getRefId');
    }

    public function resolve(object $entity): iterable
    {
        if (!method_exists($entity, 'getRefEntityName') || !method_exists($entity, 'getRefId')) {
            return [];
        }

        $class = $entity->getRefEntityName();
        $id = $entity->getRefId();

        return null !== $id && null !== $class && class_exists($class) ? array_filter([$this->em->find($class, $id)]) : [];
    }
}
