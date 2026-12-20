<?php

namespace Hgabka\MediaBundle\Usage;

/**
 * Leads from an entity referring to a media to something the editor knows. The services implementing it are tagged with
 * "hgabka_media.usage_resolver" (automatically, when autoconfigured).
 */
interface MediaUsageResolverInterface
{
    public function supports(object $entity): bool;

    /**
     * @return iterable<object> MediaUsage objects, or the owner entities to resolve further; nothing, when the reference
     *                          does not count (old version, orphan)
     */
    public function resolve(object $entity): iterable;
}
