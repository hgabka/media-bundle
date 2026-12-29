<?php

namespace Hgabka\MediaBundle\Tests\Controller;

use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\EntityRepository;
use Hgabka\MediaBundle\Controller\MediaApiController;
use Hgabka\MediaBundle\Entity\Folder;
use Hgabka\MediaBundle\Entity\Media;
use Hgabka\UtilsBundle\Helper\HgabkaUtils;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * @coversNothing
 */
class MediaApiControllerTest extends TestCase
{
    public function testProtectedAndDeletedMediaAreNotListed(): void
    {
        $data = json_decode((string) $this->controller('gallery')->folder(Request::create('/'), 'gallery', 'hu')->getContent(), true);

        $this->assertSame(1, $data['total']);
        $this->assertSame([1], array_column($data['items'], 'id'));
    }

    public function testAFolderThatIsNotPublicIsA404(): void
    {
        $this->expectException(NotFoundHttpException::class);

        $this->controller('private')->folder(Request::create('/'), 'private', 'hu');
    }

    public function testAMediaOfAFolderThatIsNotPublicIsA404(): void
    {
        $this->expectException(NotFoundHttpException::class);

        $this->controller('private')->media(Request::create('/'), 1, 'hu');
    }

    /** the public folder is "gallery", the folder of the media has the given internal name */
    private function controller(string $internalName): MediaApiController
    {
        $folder = $this->createStub(Folder::class);
        $items = [$this->media(1, $folder), $this->media(2, $folder, protected: true), $this->media(3, $folder, deleted: true)];
        $folder->method('getInternalName')->willReturn($internalName);
        $folder->method('getMedia')->willReturn(new ArrayCollection($items));

        $repository = $this->createStub(EntityRepository::class);
        $repository->method('findOneBy')->willReturn($folder);
        $repository->method('find')->willReturn($items[0]);
        $em = $this->createStub(EntityManagerInterface::class);
        $em->method('getRepository')->willReturn($repository);

        return new MediaApiController($em, $this->utils(), ['gallery']);
    }

    private function media(int $id, Folder $folder, bool $protected = false, bool $deleted = false): Media
    {
        $media = $this->createStub(Media::class);
        $media->method('getId')->willReturn($id);
        $media->method('getFolder')->willReturn($folder);
        $media->method('isProtected')->willReturn($protected);
        $media->method('isDeleted')->willReturn($deleted);

        return $media;
    }

    private function utils(): HgabkaUtils
    {
        $utils = $this->createStub(HgabkaUtils::class);
        $utils->method('getAvailableLocales')->willReturn(['hu', 'en']);
        $utils->method('getDefaultLocale')->willReturn('hu');

        return $utils;
    }
}
