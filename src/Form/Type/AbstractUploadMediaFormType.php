<?php

namespace Hgabka\MediaBundle\Form\Type;

use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\EntityNotFoundException;
use Doctrine\ORM\Exception\ORMException;
use Hgabka\MediaBundle\Entity\Folder;
use Hgabka\MediaBundle\Helper\MediaManager;
use Hgabka\UtilsBundle\Helper\HgabkaUtils;
use RuntimeException;
use Symfony\Component\DependencyInjection\Exception\ParameterNotFoundException;
use Symfony\Component\DependencyInjection\Exception\ServiceCircularReferenceException;
use Symfony\Component\DependencyInjection\Exception\ServiceNotFoundException;
use Symfony\Component\Form\Extension\Core\Type\FileType;
use Symfony\Component\Form\Extension\Core\Type\HiddenType;
use Symfony\Component\Form\FormBuilderInterface;

/**
 * The common part of the media form types that can upload a file into a folder (it is created when needed).
 */
abstract class AbstractUploadMediaFormType extends AbstractMediaFormType
{
    public function __construct(MediaManager $mediaManager, EntityManagerInterface $objectManager, protected HgabkaUtils $hgabkaUtils)
    {
        parent::__construct($mediaManager, $objectManager);
    }

    /**
     * @return array<string, mixed>
     */
    protected function getCommonDefaults(): array
    {
        return parent::getCommonDefaults() + [
            'compound' => true,
            'foldertitle' => null,
            'medianame' => null,
            'folder' => null,
            'parentfolder' => null,
            'error_bubbling' => false,
        ];
    }

    protected function addUploadFields(FormBuilderInterface $builder): void
    {
        $builder->add('id', HiddenType::class);
        $builder->add('file', FileType::class);
    }

    /**
     * Finds the folder of the uploaded media by the options, creates it when it is asked and does not exist yet.
     *
     * @param array<string, mixed> $options
     *
     * @throws EntityNotFoundException
     * @throws ORMException
     * @throws UniqueConstraintViolationException
     * @throws ParameterNotFoundException
     * @throws ServiceCircularReferenceException
     * @throws ServiceNotFoundException
     * @throws RuntimeException
     */
    protected function resolveFolder(array $options): Folder
    {
        $folder = null;
        $repo = $this->objectManager->getRepository(Folder::class);
        if (!empty($options['folderid'])) {
            $folder = $repo->getFolder($options['folderid']);
            if ($folder->isDeleted()) {
                $folder = null;
            }
        }
        if (!$folder && !empty($options['foldername'])) {
            $folder = $repo->findOneBy(['internalName' => $options['foldername']]);
            if ($folder && $folder->isDeleted()) {
                $folder = null;
            }
        }
        if (!$folder && !empty($options['folder']) && $options['folder'] instanceof Folder) {
            $folder = $options['folder'];
        }

        if (!$folder) {
            if (!empty($options['foldername']) && !empty($options['parentfolder'])) {
                $parentFolder = $options['parentfolder'] instanceof Folder
                    ? $options['parentfolder']
                    : $repo->findOneBy(['internalName' => $options['parentfolder']]);
                if (!$parentFolder) {
                    $parentFolder = $repo->getFirstTopFolder();
                }
                $folder = new Folder();
                $folder
                    ->setParent($parentFolder)
                    ->setInternalName($options['foldername'])
                    ->setCurrentLocale($this->hgabkaUtils->getCurrentLocale())
                    ->setName($options['foldertitle'] ?? $options['foldername'])
                    ->setRel('media')
                ;
                $this->objectManager->persist($folder);
                $this->objectManager->flush();
            } else {
                $folder = $repo->getFirstTopFolder();
            }
        }

        return $folder;
    }
}
