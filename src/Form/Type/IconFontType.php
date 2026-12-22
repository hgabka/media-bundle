<?php

namespace Hgabka\MediaBundle\Form\Type;

use Hgabka\MediaBundle\Helper\IconFont\IconFontManager;
use InvalidArgumentException;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\Form\FormView;
use Symfony\Component\OptionsResolver\Exception\AccessException;
use Symfony\Component\OptionsResolver\Exception\UndefinedOptionsException;
use Symfony\Component\OptionsResolver\OptionsResolver;

/**
 * Chooses an icon of an icon font; the value is the css class of the icon.
 *
 * Options: `loader` (service id of the loader, the default loader when empty), `loader_data` (passed to the loader,
 * for the default loader `['css' => 'path/to/font.css']`).
 */
class IconFontType extends AbstractType
{
    public function __construct(private readonly IconFontManager $iconFontManager)
    {
    }

    public function getParent(): string
    {
        return TextType::class;
    }

    public function getBlockPrefix(): string
    {
        return 'iconfont';
    }

    /**
     * @throws AccessException
     * @throws UndefinedOptionsException
     */
    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'loader' => null,
            'loader_data' => [],
        ]);
        $resolver->setAllowedTypes('loader', ['null', 'string']);
        $resolver->setAllowedTypes('loader_data', 'array');
    }

    /**
     * @throws InvalidArgumentException
     */
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $loader = $this->iconFontManager->resolveLoader($options['loader']);
        $loader->setData($options['loader_data']);

        $builder->setAttribute('loader', $options['loader']);
        $builder->setAttribute('loader_object', $loader);
        $builder->setAttribute('loader_data', $options['loader_data']);
    }

    public function buildView(FormView $view, FormInterface $form, array $options): void
    {
        $view->vars['loader'] = $form->getConfig()->getAttribute('loader');
        $view->vars['loader_object'] = $form->getConfig()->getAttribute('loader_object');
        $view->vars['loader_data'] = json_encode($form->getConfig()->getAttribute('loader_data'));
    }
}
