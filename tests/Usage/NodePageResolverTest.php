<?php

namespace Hgabka\MediaBundle\Tests\Usage;

use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\EntityRepository;
use Doctrine\ORM\Mapping\ClassMetadata;
use Hgabka\MediaBundle\Usage\MediaUsage;
use Hgabka\MediaBundle\Usage\Resolver\NodePageResolver;
use Hgabka\NodeBundle\Entity\HasNodeInterface;
use Hgabka\NodeBundle\Entity\Node;
use Hgabka\NodeBundle\Entity\NodeTranslation;
use Hgabka\NodeBundle\Entity\NodeVersion;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

/**
 * @coversNothing
 */
class NodePageResolverTest extends TestCase
{
    public function testThePublicVersionCounts(): void
    {
        $this->assertSame([MediaUsage::LIVE], $this->statuses('public', online: true));
        $this->assertSame([MediaUsage::OFFLINE], $this->statuses('public', online: false));
    }

    public function testTheDraftCounts(): void
    {
        $this->assertSame([MediaUsage::DRAFT], $this->statuses('draft'));
    }

    public function testAnOldVersionAndADeletedPageDoNotCount(): void
    {
        $this->assertSame([], $this->statuses('old'));
        $this->assertSame([], $this->statuses('public', deleted: true));
    }

    /**
     * @return list<?string>
     */
    private function statuses(string $role, bool $online = true, bool $deleted = false): array
    {
        $version = $this->createStub(NodeVersion::class);

        $node = $this->createStub(Node::class);
        $node->method('isDeleted')->willReturn($deleted);
        $node->method('getId')->willReturn(5);

        $translation = $this->createStub(NodeTranslation::class);
        $translation->method('getNode')->willReturn($node);
        $translation->method('isOnline')->willReturn($online);
        $translation->method('getPublicNodeVersion')->willReturn('public' === $role ? $version : null);
        $translation->method('getDraftNodeVersion')->willReturn('draft' === $role ? $version : null);
        $version->method('getNodeTranslation')->willReturn($translation);

        $page = $this->createStub(HasNodeInterface::class);
        $repository = $this->createStub(EntityRepository::class);
        $repository->method('findBy')->willReturn([$version]);
        $metadata = $this->createStub(ClassMetadata::class);
        $metadata->method('getName')->willReturn($page::class);
        $em = $this->createStub(EntityManagerInterface::class);
        $em->method('getRepository')->willReturn($repository);
        $em->method('getClassMetadata')->willReturn($metadata);

        $usages = new NodePageResolver($em, $this->createStub(UrlGeneratorInterface::class))->resolve($page);

        return array_map(static fn (MediaUsage $usage) => $usage->status, iterator_to_array($usages, false));
    }
}
