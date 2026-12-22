<?php

namespace Hgabka\MediaBundle\Usage\Resolver;

use Hgabka\Doctrine\Translatable\TranslationInterface;
use Hgabka\MediaBundle\Usage\MediaUsageResolverInterface;

/**
 * A translation is used by its translatable object.
 */
readonly class TranslationResolver implements MediaUsageResolverInterface
{
    public function supports(object $entity): bool
    {
        return $entity instanceof TranslationInterface;
    }

    public function resolve(object $entity): iterable
    {
        return $entity instanceof TranslationInterface ? array_filter([$entity->getTranslatable()]) : [];
    }
}
