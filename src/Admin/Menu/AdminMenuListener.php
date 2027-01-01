<?php

namespace Hgabka\MediaBundle\Admin\Menu;

use Doctrine\Bundle\DoctrineBundle\Registry;
use Doctrine\ORM\EntityNotFoundException;
use Hgabka\MediaBundle\Admin\MediaAdmin;
use Hgabka\MediaBundle\Entity\Folder;
use InvalidArgumentException;
use RuntimeException;
use Sonata\AdminBundle\Event\ConfigureMenuEvent;

readonly class AdminMenuListener
{
    public const array ICONS = [
        'default' => 'fa fa-file-o',
        'offline' => 'fa fa-chain-broken',
        'folder' => 'fa fa-folder-o',
        'image' => 'fa fa-picture-o',
        'files' => 'fa fa-files-o',
        'slideshow' => 'fa fa-desktop',
        'video' => 'fa fa-film',
        'media' => 'fa fa-folder-o',
    ];

    /**
     * AdminMenuListener constructor.
     */
    public function __construct(protected MediaAdmin $mediaAdmin, protected Registry $doctrine)
    {
    }

    /**
     * @throws InvalidArgumentException
     * @throws RuntimeException
     */
    public function addMenuItems(ConfigureMenuEvent $event): void
    {
        if ($this->mediaAdmin->hasAccess('list')) {
            $menu = $event->getMenu();
            $group = $menu->getChild('hg_media.group');

            if ($group) {
                foreach ($group->getChildren() as $key => $child) {
                    $group->removeChild($key);
                }

                $repo = $this->doctrine->getRepository(Folder::class);

                try {
                    $root = $repo->getFirstTopFolder();
                } catch (EntityNotFoundException) {
                    // a new installation: the menu is on every page of the admin, it must not break them
                    return;
                }
                foreach ($root->getChildren() as $folder) {
                    $iconClass = static::ICONS[$folder->getRel()] ?? static::ICONS['default'];
                    $group->addChild($folder->getName() ?? 'No name', [
                        'route' => 'admin_hgabka_media_media_list',
                        'routeParameters' => ['folderId' => $folder->getId()],
                        'label' => $folder->getName(),
                    ])->setExtra('icon', '<i class="' . $iconClass . '"></i>')
                    ;
                }

                if ($this->mediaAdmin->hasAccess('delete')) {
                    $group->addChild('trash', [
                        'route' => 'HgabkaMediaBundle_media_trash',
                        'label' => 'hg_media.trash.title',
                    ])
                        ->setExtra('translation_domain', 'messages')
                        ->setExtra('icon', '<i class="fa fa-trash"></i>')
                    ;
                }
            }
        }
    }
}
