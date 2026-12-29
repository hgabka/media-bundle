<?php

namespace Hgabka\MediaBundle\Tests\Usage;

use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Mapping\ClassMetadata;
use Doctrine\ORM\Mapping\ManyToOneAssociationMapping;
use Hgabka\MediaBundle\Entity\Media;
use Hgabka\MediaBundle\Usage\MediaReferenceFinder;
use Hgabka\MediaBundle\Usage\MediaUsage;
use Hgabka\MediaBundle\Usage\MediaUsageFinder;
use Hgabka\MediaBundle\Usage\MediaUsageResolverInterface;
use PHPUnit\Framework\TestCase;
use Sonata\AdminBundle\Admin\AdminInterface;
use Sonata\AdminBundle\Admin\Pool;
use stdClass;
use Symfony\Component\DependencyInjection\Container;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * @coversNothing
 */
class MediaUsageFinderTest extends TestCase
{
    public function testAPageFoundMoreThanOnceIsListedOnceWithItsStrongestStatus(): void
    {
        $references = $this->createStub(MediaReferenceFinder::class);
        $references->method('find')->willReturn([
            (object) ['status' => MediaUsage::DRAFT, 'url' => '/edit/1?subaction=draft'],
            (object) ['status' => MediaUsage::LIVE, 'url' => '/edit/1'],
        ]);
        $resolver = new class implements MediaUsageResolverInterface {
            public function supports(object $entity): bool
            {
                return $entity instanceof stdClass;
            }

            public function resolve(object $entity): iterable
            {
                return $entity instanceof stdClass ? [new MediaUsage('Page', 'About', $entity->url, $entity->status)] : [];
            }
        };

        $usages = new MediaUsageFinder($this->createStub(EntityManagerInterface::class), $references, [$resolver])
            ->find(new Media());

        $this->assertThat($usages, $this->equalTo([new MediaUsage('Page', 'About', '/edit/1', MediaUsage::LIVE)]));
    }

    public function testAnItemWithoutAdminIsListedAsItsOnlySetParentWithTheAdminLabel(): void
    {
        $parent = new class {
            public function __toString(): string
            {
                return 'Welcome';
            }
        };
        $item = new stdClass();

        $metadata = $this->createStub(ClassMetadata::class);
        $metadata->method('getName')->willReturn(stdClass::class);
        $metadata->method('getFieldValue')->willReturnCallback(static fn (object $entity, string $field) => 'template' === $field ? $parent : null);
        $metadata->associationMappings = [
            'template' => new ManyToOneAssociationMapping('template', stdClass::class, $parent::class),
            'message' => new ManyToOneAssociationMapping('message', stdClass::class, stdClass::class),
        ];
        $parentMetadata = $this->createStub(ClassMetadata::class);
        $parentMetadata->method('getName')->willReturn($parent::class);
        $parentMetadata->associationMappings = [];

        $em = $this->createStub(EntityManagerInterface::class);
        $em->method('getClassMetadata')->willReturnCallback(static fn (string $class) => stdClass::class === $class ? $metadata : $parentMetadata);

        $admin = $this->createStub(AdminInterface::class);
        $admin->method('getLabel')->willReturn('email.template');
        $admin->method('getTranslationDomain')->willReturn('messages');
        $container = new Container();
        $container->set('admin.template', $admin);
        $pool = new Pool($container, ['admin.template'], [], [$parent::class => ['admin.template']]);

        $translator = $this->createStub(TranslatorInterface::class);
        $translator->method('trans')->willReturn('Email templates');

        $references = $this->createStub(MediaReferenceFinder::class);
        $references->method('find')->willReturn([$item]);

        $usages = new MediaUsageFinder($em, $references, [], $pool, $translator)->find(new Media());

        $this->assertThat($usages, $this->equalTo([new MediaUsage('Email templates', 'Welcome')]));
    }

    public function testHowManyOfTheMediaAreUsedAndWhere(): void
    {
        $page = (object) ['title' => 'About'];
        $old = new stdClass();
        $references = $this->createStub(MediaReferenceFinder::class);
        $references->method('findMany')->willReturn([[$page, [1, 2]], [$old, [3]]]);
        $resolver = new class implements MediaUsageResolverInterface {
            public function supports(object $entity): bool
            {
                return true;
            }

            public function resolve(object $entity): iterable
            {
                // an old version counts nowhere
                return isset($entity->title) ? [new MediaUsage('Page', $entity->title)] : [];
            }
        };

        $result = new MediaUsageFinder($this->createStub(EntityManagerInterface::class), $references, [$resolver])
            ->findMany([new Media(), new Media(), new Media()]);

        $this->assertSame(2, $result['used']);
        $this->assertThat($result['usages'], $this->equalTo([new MediaUsage('Page', 'About')]));
    }
}
