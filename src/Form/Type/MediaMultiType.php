<?php

namespace Hgabka\MediaBundle\Form\Type;

use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\ORM\Exception\ORMException;
use RuntimeException;
use Symfony\Component\DependencyInjection\Exception\ParameterNotFoundException;
use Symfony\Component\DependencyInjection\Exception\ServiceCircularReferenceException;
use Symfony\Component\DependencyInjection\Exception\ServiceNotFoundException;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\Form\FormView;
use Symfony\Component\OptionsResolver\Exception\AccessException;
use Symfony\Component\OptionsResolver\OptionsResolver;

class MediaMultiType extends AbstractUploadMediaFormType
{
    /**
     * Builds the form.
     *
     * This method is called for each type in the hierarchy starting form the
     * top most type. Type extensions can further modify the form.
     *
     * @param FormBuilderInterface $builder The form builder
     *
     * @see FormTypeExtensionInterface::buildForm()
     *
     * @throws ORMException
     * @throws UniqueConstraintViolationException
     * @throws ParameterNotFoundException
     * @throws ServiceCircularReferenceException
     * @throws ServiceNotFoundException
     * @throws RuntimeException
     */
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $folder = $this->resolveFolder($options);
        $this->addUploadFields($builder);

        $builder->addViewTransformer(
            new FileAndIdToMediaTransformer($this->objectManager, $options['current_value_container'], $this->mediaManager, $folder, $options['medianame'], $options['protected']),
            true
        );

        $this->setChooserAttributes($builder, $options);
        $this->setCommonAttributes($builder, $options);
    }

    public function getBlockPrefix(): string
    {
        return 'media_multi';
    }

    /**
     * Sets the default options for this type.
     *
     * @param OptionsResolver $resolver the resolver for the options
     *
     * @throws AccessException
     */
    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults(
            [
                'chooser' => 'HgabkaMediaBundle_chooser',
                'mediatype' => null,
            ] + $this->getCommonDefaults()
        );
    }

    public function buildView(FormView $view, FormInterface $form, array $options): void
    {
        $this->setChooserViewVars($view, $form);
        $this->setCommonViewVars($view, $form);
    }
}
