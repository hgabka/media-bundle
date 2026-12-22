<?php

namespace Hgabka\MediaBundle\Form\RemoteVideo;

use Hgabka\MediaBundle\Form\AbstractRemoteType;
use Hgabka\MediaBundle\Helper\RemoteVideo\RemoteVideoHelper;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\Exception\AccessException;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Validator\Constraints\NotBlank;

use function count;

class RemoteVideoType extends AbstractRemoteType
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
     */
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        parent::buildForm($builder, $options);

        $builder
            ->add(
                'type',
                ChoiceType::class,
                [
                    'label' => 'hg_media.form.remote_video.type.label',
                    'choices' => $this->getRemoteVideoChoices($options['configuration']),
                    'constraints' => [new NotBlank()],
                    'required' => true,
                ]
            );
    }

    /**
     * Returns the name of this type.
     *
     * @return string The name of this type
     */
    public function getBlockPrefix(): string
    {
        return 'hgabka_mediabundle_videotype';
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
                'data_class' => RemoteVideoHelper::class,
                'configuration' => [],
            ]
        );
    }

    /**
     * @param array<string, mixed> $configuration
     *
     * @return array<string, string>
     */
    protected function getRemoteVideoChoices(array $configuration): array
    {
        $choices = [];
        if (count($configuration)) {
            foreach ($configuration as $config => $enabled) {
                if (!$enabled) {
                    continue;
                }
                $choices[$config] = $config;
            }
        }

        return $choices;
    }
}
