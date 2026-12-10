<?php

namespace Hgabka\MediaBundle\Admin;

use Hgabka\MediaBundle\Entity\Media;
use Sonata\AdminBundle\Admin\AbstractAdmin;

/**
 * @extends AbstractAdmin<Media>
 */
class MediaAdmin extends AbstractAdmin
{
    public function generateBaseRoutePattern(bool $isChildAdmin = false): string
    {
        return 'mediatar';
    }

    protected function configureBatchActions(array $actions): array
    {
        return [];
    }

    /**
     * Get the list of actions that can be accessed directly from the dashboard.
     */
    protected function configureDashboardActions(array $actions): array
    {
        $actions = [];

        if ($this->hasAccess('list')) {
            $actions['list'] = [
                'label' => 'hg_media.admin.list',
                'translation_domain' => 'messages',
                'url' => $this->generateUrl('list'),
                'icon' => 'fas fa-list',
            ];
        }

        return $actions;
    }
}
