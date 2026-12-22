<?php

namespace Hgabka\MediaBundle\Usage\Resolver;

use Doctrine\ORM\EntityManagerInterface;
use Hgabka\MediaBundle\Usage\MediaUsage;
use Hgabka\MediaBundle\Usage\MediaUsageResolverInterface;
use Hgabka\NodeBundle\Entity\HasNodeInterface;
use Hgabka\NodeBundle\Entity\NodeVersion;
use Symfony\Component\Routing\Exception\InvalidParameterException;
use Symfony\Component\Routing\Exception\MissingMandatoryParametersException;
use Symfony\Component\Routing\Exception\RouteNotFoundException;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

/**
 * A page counts, when it is the public or the draft version of a node translation; the older versions do not.
 * Registered only with the node bundle.
 */
readonly class NodePageResolver implements MediaUsageResolverInterface
{
    public function __construct(
        private EntityManagerInterface $em,
        private UrlGeneratorInterface $urlGenerator,
    ) {
    }

    public function supports(object $entity): bool
    {
        return $entity instanceof HasNodeInterface;
    }

    /**
     * @throws InvalidParameterException
     * @throws MissingMandatoryParametersException
     * @throws RouteNotFoundException
     */
    public function resolve(object $entity): iterable
    {
        if (!$entity instanceof HasNodeInterface) {
            return;
        }

        $versions = $this->em->getRepository(NodeVersion::class)->findBy([
            'refEntityName' => $this->em->getClassMetadata($entity::class)->getName(),
            'refId' => $entity->getId(),
        ]);

        foreach ($versions as $version) {
            $translation = $version->getNodeTranslation();
            $node = $translation?->getNode();
            if (null === $translation || null === $node || $node->isDeleted()) {
                continue;
            }

            // the admin edits the language of its own address
            $parameters = ['id' => $node->getId(), '_locale' => $translation->getLang()];
            if ($translation->getPublicNodeVersion() === $version) {
                $status = $translation->isOnline() ? MediaUsage::LIVE : MediaUsage::OFFLINE;
            } elseif ($translation->getDraftNodeVersion() === $version) {
                $status = MediaUsage::DRAFT;
                $parameters['subaction'] = NodeVersion::DRAFT_VERSION;
            } else {
                continue;
            }

            yield new MediaUsage(
                'Page',
                sprintf('%s (%s)', $translation->getTitle(), $translation->getLang()),
                $this->urlGenerator->generate('HgabkaNodeBundle_nodes_edit', $parameters),
                $status,
            );
        }
    }
}
