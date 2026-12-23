<?php

namespace Hgabka\MediaBundle\Form\File;

use A2lix\TranslationFormBundle\Form\Type\TranslationsType;
use Hgabka\MediaBundle\Entity\Folder;
use Hgabka\MediaBundle\Entity\Media;
use Hgabka\MediaBundle\Helper\File\FileHelper;
use Hgabka\MediaBundle\Repository\FolderRepository;
use Hgabka\MediaBundle\Validator\Constraints\HasGuessableExtension;
use Hgabka\UtilsBundle\Helper\HgabkaUtils;
use Symfony\Bridge\Doctrine\Form\Type\EntityType;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\CheckboxType;
use Symfony\Component\Form\Extension\Core\Type\FileType as BaseFileType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\Form\FormEvent;
use Symfony\Component\Form\FormEvents;
use Symfony\Component\OptionsResolver\Exception\AccessException;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Validator\Constraints\File;
use Symfony\Component\Validator\Constraints\Length;
use Symfony\Component\Validator\Constraints\NotBlank;

/**
 * FileType.
 */
class FileType extends AbstractType
{
    public function __construct(protected Security $security, private readonly HgabkaUtils $utils)
    {
    }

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
        $locales = $this->utils->getAvailableLocales();
        $builder->add(
            'name',
            TextType::class,
            [
                'label' => 'hg_media.form.file.name.label',
                'required' => false,
            ]
        );
        $builder->add(
            'file',
            BaseFileType::class,
            [
                'label' => 'hg_media.form.file.file.label',
                'constraints' => [new File(), new HasGuessableExtension()],
                'required' => false,
            ]
        );
        $builder->add(
            'copyright',
            TextType::class,
            [
                'label' => 'hg_media.form.file.copyright.label',
                'required' => false,
            ]
        );
        $builder->add(
            'description',
            TextareaType::class,
            [
                'label' => 'hg_media.form.file.description.label',
                'required' => false,
            ]
        );
        if ($this->security->isGranted('ROLE_SUPER_ADMIN')) {
            $builder
                ->add(
                    'protected',
                    CheckboxType::class,
                    [
                        'label' => 'hg_media.form.file.protected.label',
                        'required' => false,
                    ]
                );
        }

        $builder->addEventListener(
            FormEvents::PRE_SET_DATA,
            static function (FormEvent $event) use ($locales) {
                $helper = $event->getData();
                $form = $event->getForm();

                // Make sure file field is when creating new (not persisted) objects
                if (!$helper || null === $helper->getMedia()->getId()) {
                    $form->add(
                        'file',
                        BaseFileType::class,
                        [
                            'label' => 'hg_media.form.file.file.label',
                            'constraints' => [new NotBlank(), new File(), new HasGuessableExtension()],
                            'required' => true,
                        ]
                    );
                } else {
                    // Display original filename only for persisted objects
                    $form->add(
                        'originalFilename',
                        TextType::class,
                        [
                            'label' => 'hg_media.form.file.originalFilename.label',
                            'required' => false,
                            'attr' => [
                                'readonly' => 'readonly',
                            ],
                        ]
                    );
                    // Allow changing folder on edit
                    $form->add(
                        'folder',
                        EntityType::class,
                        [
                            'label' => 'hg_media.form.file.folder.label',
                            'class' => Folder::class,
                            'choice_label' => 'optionLabel',
                            'query_builder' => static function (FolderRepository $er) {
                                return $er->selectFolderQueryBuilder()
                                    ->andWhere('f.parent IS NOT NULL');
                            },
                            'required' => true,
                        ]
                    );
                }

                // The last field. Only the images of an image folder have an alternative text; the type of a new file is
                // not known yet.
                $media = $helper?->getMedia();
                $isImage = null === $media?->getId() || str_starts_with((string) $media->getContentType(), 'image/');
                if ($isImage && true === $media?->getFolder()?->isImageFolder()) {
                    $form->add('alts', TranslationsType::class, [
                        // one label above the language tabs, none inside them
                        'label' => 'hg_media.form.file.alt.label',
                        'required' => false,
                        'translatable_class' => Media::class,
                        'enabled_locales' => $locales,
                        'required_locales' => [],
                        'children_excluded' => '*',
                        'children' => [
                            'alt' => [
                                'label' => false,
                                'required' => false,
                                'child_type' => TextType::class,
                                'constraints' => [new Length(max: 255)],
                            ],
                        ],
                    ]);
                }
            }
        );
    }

    /**
     * Returns the name of this type.
     *
     * @return string The name of this type
     */
    public function getBlockPrefix(): string
    {
        return 'hgabka_mediabundle_filetype';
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
                'data_class' => FileHelper::class,
            ]
        );
    }
}
