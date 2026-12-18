<?php

namespace Hgabka\MediaBundle\Helper\Imagine;

use Liip\ImagineBundle\Controller\ImagineController as LiipImagineController;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;

use const DIRECTORY_SEPARATOR;

/**
 * Maps the path of a converted image (see CacheManager) back to the source image before the Liip controller runs.
 */
class ImagineController extends LiipImagineController
{
    /**
     * {@inheritdoc}
     */
    public function filterAction(Request $request, mixed $path, mixed $filter): RedirectResponse
    {
        return parent::filterAction($request, $this->restoreOriginalExtension($request, $path), $filter);
    }

    /**
     * {@inheritdoc}
     */
    public function filterRuntimeAction(Request $request, mixed $hash, mixed $path, mixed $filter): RedirectResponse
    {
        return parent::filterRuntimeAction($request, $hash, $this->restoreOriginalExtension($request, $path), $filter);
    }

    private function restoreOriginalExtension(Request $request, string $path): string
    {
        $extension = $request->query->has('originalExtension') ? $request->query->getAlpha('originalExtension') : '';
        if ('' === $extension) {
            return $path;
        }

        $info = pathinfo($path);
        $dirname = $info['dirname'] ?? '.';
        $directory = '.' === $dirname ? '' : $dirname . DIRECTORY_SEPARATOR;

        return $directory . $info['filename'] . '.' . $extension;
    }
}
