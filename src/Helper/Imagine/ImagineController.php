<?php

namespace Hgabka\MediaBundle\Helper\Imagine;

use Imagine\Exception\RuntimeException;
use Liip\ImagineBundle\Controller\ImagineController as LiipImagineController;
use Symfony\Component\HttpFoundation\Exception\UnexpectedValueException;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

use const DIRECTORY_SEPARATOR;

/**
 * Maps the path of a converted image (see CacheManager) back to the source image before the Liip controller runs.
 */
class ImagineController extends LiipImagineController
{
    /**
     * {@inheritdoc}
     *
     * @throws UnexpectedValueException
     * @throws NotFoundHttpException
     * @throws RuntimeException
     */
    public function filterAction(Request $request, mixed $path, mixed $filter): RedirectResponse
    {
        return parent::filterAction($request, $this->restoreOriginalExtension($request, $path), $filter);
    }

    /**
     * {@inheritdoc}
     *
     * @throws UnexpectedValueException
     * @throws BadRequestHttpException
     * @throws NotFoundHttpException
     * @throws RuntimeException
     */
    public function filterRuntimeAction(Request $request, mixed $hash, mixed $path, mixed $filter): RedirectResponse
    {
        return parent::filterRuntimeAction($request, $hash, $this->restoreOriginalExtension($request, $path), $filter);
    }

    /**
     * @throws UnexpectedValueException
     */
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
