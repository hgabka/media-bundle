<?php

namespace Hgabka\MediaBundle\Controller;

use Hgabka\MediaBundle\Helper\IconFont\IconFontManager;
use InvalidArgumentException;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Exception\BadRequestException;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\OptionsResolver\Exception\ExceptionInterface as OptionsException;
use Symfony\Component\Routing\Attribute\Route;

use function is_array;

/**
 * Lists the icons of an icon font; shown in the modal of the IconFontType widget.
 */
final class IconFontController extends AbstractController
{
    public function __construct(private readonly IconFontManager $iconFontManager)
    {
    }

    /**
     * @throws BadRequestException
     * @throws NotFoundHttpException
     */
    #[Route(path: '/chooser', name: 'HgabkaMediaBundle_icon_font_chooser')]
    public function iconFontChooserAction(Request $request): Response
    {
        $loaderData = json_decode((string) $request->query->get('loader_data'), true);

        $templates = $this->getParameter('sonata.admin.configuration.templates');
        $baseTemplate = is_array($templates) && is_string($templates['layout'] ?? null) ? $templates['layout'] : '@SonataAdmin/standard_layout.html.twig';

        try {
            $loader = $this->iconFontManager->resolveLoader($request->query->get('loader'));
            $loader->setData(is_array($loaderData) ? $loaderData : []);
            $classes = $loader->getCssClasses();
        } catch (InvalidArgumentException|OptionsException $e) {
            throw $this->createNotFoundException($e->getMessage(), $e);
        }

        return $this->render('@HgabkaMedia/IconFont/iconFontChooser.html.twig', [
            'base_template' => $baseTemplate,
            'loader' => $loader,
            'classes' => $classes,
        ]);
    }
}
