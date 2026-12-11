<?php

namespace Hgabka\MediaBundle\Form\Type;

use Doctrine\ORM\EntityManagerInterface;
use Hgabka\MediaBundle\Helper\MediaManager;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\FormType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\Form\FormView;

/**
 * The common part of the media form types: the options of the folder and of the thumbnails of the chosen media.
 */
abstract class AbstractMediaFormType extends AbstractType
{
    /**
     * @param MediaManager           $mediaManager  The media manager
     * @param EntityManagerInterface $objectManager The entity manager
     */
    public function __construct(
        protected ?MediaManager $mediaManager,
        protected EntityManagerInterface $objectManager,
    ) {
    }

    public function getParent(): ?string
    {
        return FormType::class;
    }

    /**
     * @return array<string, mixed> the default values of the options that every media type has
     */
    protected function getCommonDefaults(): array
    {
        return [
            'current_value_container' => new CurrentValueContainer(),
            'foldername' => null,
            'folderid' => null,
            'editor_filter' => 'media_list_thumbnail',
            'editor_filter_retina' => 'media_list_thumbnail_retina',
            'protected' => false,
        ];
    }

    /**
     * @param array<string, mixed> $options
     */
    protected function setCommonAttributes(FormBuilderInterface $builder, array $options): void
    {
        $builder->setAttribute('foldername', $options['foldername']);
        $builder->setAttribute('folderid', $options['folderid']);
        $builder->setAttribute('editor_filter', $options['editor_filter']);
        $builder->setAttribute('editor_filter_retina', $options['editor_filter_retina']);
    }

    /**
     * @param array<string, mixed> $options
     */
    protected function setChooserAttributes(FormBuilderInterface $builder, array $options): void
    {
        $builder->setAttribute('chooser', $options['chooser']);
        $builder->setAttribute('mediatype', $options['mediatype']);
    }

    protected function setCommonViewVars(FormView $view, FormInterface $form): void
    {
        $view->vars['mediamanager'] = $this->mediaManager;
        $view->vars['foldername'] = $form->getConfig()->getAttribute('foldername');
        $view->vars['folderid'] = $form->getConfig()->getAttribute('folderid');
        $view->vars['editor_filter'] = $form->getConfig()->getAttribute('editor_filter');
        $view->vars['editor_filter_retina'] = $form->getConfig()->getAttribute('editor_filter_retina');
    }

    protected function setChooserViewVars(FormView $view, FormInterface $form): void
    {
        $view->vars['chooser'] = $form->getConfig()->getAttribute('chooser');
        $view->vars['mediatype'] = $form->getConfig()->getAttribute('mediatype');
    }
}
