<?php

namespace Hgabka\MediaBundle\Tests\Admin;

use Doctrine\Bundle\DoctrineBundle\Registry;
use Doctrine\ORM\EntityNotFoundException;
use Hgabka\MediaBundle\Admin\MediaAdmin;
use Hgabka\MediaBundle\Admin\Menu\AdminMenuListener;
use Hgabka\MediaBundle\Repository\FolderRepository;
use Knp\Menu\MenuFactory;
use PHPUnit\Framework\TestCase;
use Sonata\AdminBundle\Event\ConfigureMenuEvent;
use Sonata\AdminBundle\Security\Handler\SecurityHandlerInterface;

/**
 * @coversNothing
 */
class AdminMenuListenerTest extends TestCase
{
    public function testTheMenuOfANewInstallationWithoutFolders(): void
    {
        $repository = $this->createStub(FolderRepository::class);
        $repository->method('getFirstTopFolder')->willThrowException(new EntityNotFoundException());
        $doctrine = $this->createStub(Registry::class);
        $doctrine->method('getRepository')->willReturn($repository);
        // hasAccess() is final: a real admin which is allowed everything
        $security = $this->createStub(SecurityHandlerInterface::class);
        $security->method('isGranted')->willReturn(true);
        $admin = new MediaAdmin();
        $admin->setSecurityHandler($security);

        $factory = new MenuFactory();
        $menu = $factory->createItem('root');
        $menu->addChild('hg_media.group')->addChild('list');

        new AdminMenuListener($admin, $doctrine)->addMenuItems(new ConfigureMenuEvent($factory, $menu));

        $this->assertCount(0, $menu->getChild('hg_media.group')?->getChildren() ?? []);
    }
}
