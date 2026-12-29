<?php

namespace Hgabka\MediaBundle\Tests\Form;

use Doctrine\ORM\EntityManagerInterface;
use Hgabka\MediaBundle\Entity\Folder;
use Hgabka\MediaBundle\Form\Type\CurrentValueContainer;
use Hgabka\MediaBundle\Form\Type\MediaMultiType;
use Hgabka\MediaBundle\Form\Type\MediaSimpleType;
use Hgabka\MediaBundle\Form\Type\MediaType;
use Hgabka\MediaBundle\Helper\MediaManager;
use Hgabka\MediaBundle\Repository\FolderRepository;
use Hgabka\UtilsBundle\Helper\HgabkaUtils;
use LogicException;
use PHPUnit\Framework\Attributes\AllowMockObjectsWithoutExpectations;
use PHPUnit\Framework\Attributes\DataProvider;
use ReflectionObject;
use Symfony\Component\Form\PreloadedExtension;
use Symfony\Component\Form\Test\TypeTestCase;

/**
 * @coversNothing
 */
#[AllowMockObjectsWithoutExpectations]
class MediaTypesTest extends TypeTestCase
{
    private MediaManager $mediaManager;

    private FolderRepository $folders;

    private EntityManagerInterface $em;

    /** @var list<object> */
    private array $persisted = [];

    protected function setUp(): void
    {
        $this->mediaManager = $this->createStub(MediaManager::class);
        $this->folders = $this->createStub(FolderRepository::class);
        $this->persisted = [];
        $this->em = $this->createStub(EntityManagerInterface::class);
        $this->em->method('getRepository')->willReturn($this->folders);
        $this->em->method('persist')->willReturnCallback(function (object $entity): void {
            $this->persisted[] = $entity;
        });

        parent::setUp();
    }

    /**
     * @return array<string, array{class-string, string, bool, bool}>
     */
    public static function types(): array
    {
        return [
            'media' => [MediaType::class, 'media', false, true],
            'simple' => [MediaSimpleType::class, 'media_simple', true, false],
            'multi' => [MediaMultiType::class, 'media_multi', true, true],
        ];
    }

    /**
     * @return array<string, array{class-string}>
     */
    public static function typeClasses(): array
    {
        return array_map(static fn (array $type): array => [$type[0]], self::types());
    }

    #[DataProvider('types')]
    public function testTheViewCarriesTheFolderAndThumbnailSettings(string $type, string $prefix, bool $uploads, bool $chooser): void
    {
        $this->folders->method('getFirstTopFolder')->willReturn(new Folder());
        $options = ['foldername' => 'gallery', 'folderid' => null, 'editor_filter' => 'big', 'editor_filter_retina' => 'big2x'];
        if ($chooser) {
            $options += ['chooser' => 'my_chooser', 'mediatype' => 'image'];
        }

        $form = $this->factory->create($type, null, $options);
        $view = $form->createView();

        $this->assertSame($prefix, $form->getConfig()->getType()->getBlockPrefix());
        $this->assertSame($this->mediaManager, $view->vars['mediamanager']);
        $this->assertSame('gallery', $view->vars['foldername']);
        $this->assertNull($view->vars['folderid']);
        $this->assertSame('big', $view->vars['editor_filter']);
        $this->assertSame('big2x', $view->vars['editor_filter_retina']);
        $this->assertSame($chooser, array_key_exists('chooser', $view->vars) && 'my_chooser' === $view->vars['chooser']);
        $this->assertSame($chooser, array_key_exists('mediatype', $view->vars) && 'image' === $view->vars['mediatype']);
        $this->assertSame($uploads, $form->has('file'));
        $this->assertSame($uploads, $form->has('id'));
        $this->assertSame($uploads, $form->getConfig()->getCompound());
    }

    #[DataProvider('typeClasses')]
    public function testTheDefaultOptions(string $type): void
    {
        $this->folders->method('getFirstTopFolder')->willReturn(new Folder());

        $options = $this->factory->create($type)->getConfig()->getOptions();

        $this->assertInstanceOf(CurrentValueContainer::class, $options['current_value_container']);
        $this->assertSame('media_list_thumbnail', $options['editor_filter']);
        $this->assertSame('media_list_thumbnail_retina', $options['editor_filter_retina']);
        $this->assertFalse($options['protected']);
        $this->assertNull($options['foldername']);
        $this->assertNull($options['folderid']);
    }

    public function testTheFolderIsFoundById(): void
    {
        $folder = new Folder();
        $this->folders->method('getFolder')->willReturnCallback(static fn (int $id): Folder => 7 === $id ? $folder : throw new LogicException('unexpected folder id'));
        $this->folders->method('getFirstTopFolder')->willThrowException(new LogicException('the top folder is not needed'));

        $this->factory->create(MediaSimpleType::class, null, ['folderid' => 7]);

        $this->addToAssertionCount(1);
    }

    public function testADeletedFolderFallsBackToTheFirstTopFolder(): void
    {
        $deleted = new Folder()->setDeleted(true);
        $top = new Folder();
        $this->folders->method('getFolder')->willReturn($deleted);
        $this->folders->method('getFirstTopFolder')->willReturn($top);

        $form = $this->factory->create(MediaSimpleType::class, null, ['folderid' => 7]);
        $transformer = $form->getConfig()->getViewTransformers()[0];

        $this->assertSame($top, $this->property($transformer, 'folder'));
    }

    public function testAMissingFolderIsCreatedUnderTheParentFolder(): void
    {
        $parent = new Folder();
        $this->folders->method('findOneBy')->willReturn(null);

        $form = $this->factory->create(MediaMultiType::class, null, [
            'foldername' => 'news',
            'foldertitle' => 'News',
            'parentfolder' => $parent,
        ]);
        $transformer = $form->getConfig()->getViewTransformers()[0];

        $this->assertCount(1, $this->persisted);
        /** @var Folder $created */
        $created = $this->persisted[0];
        $this->assertInstanceOf(Folder::class, $created);
        $this->assertSame($created, $this->property($transformer, 'folder'));
        $this->assertSame($parent, $created->getParent());
        $this->assertSame('news', $created->getInternalName());
        $this->assertSame('media', $created->getRel());
        $this->assertSame('News', $created->getName('hu'));
    }

    public function testTheUploadedFileGetsTheNameOfTheOptionAndTheProtectedFlag(): void
    {
        $this->folders->method('getFirstTopFolder')->willReturn(new Folder());

        $form = $this->factory->create(MediaMultiType::class, null, ['medianame' => 'logo', 'protected' => true]);
        $transformer = $form->getConfig()->getViewTransformers()[0];

        $this->assertSame('logo', $this->property($transformer, 'mediaName'));
        $this->assertTrue($this->property($transformer, 'protected'));
    }

    protected function getExtensions(): array
    {
        $utils = $this->createStub(HgabkaUtils::class);
        $utils->method('getCurrentLocale')->willReturn('hu');

        return [new PreloadedExtension([
            new MediaType($this->mediaManager, $this->em),
            new MediaSimpleType($this->mediaManager, $this->em, $utils),
            new MediaMultiType($this->mediaManager, $this->em, $utils),
        ], [])];
    }

    private function property(object $object, string $name): mixed
    {
        $class = new ReflectionObject($object);
        while (!$class->hasProperty($name) && $class->getParentClass()) {
            $class = $class->getParentClass();
        }

        return $class->getProperty($name)->getValue($object);
    }
}
