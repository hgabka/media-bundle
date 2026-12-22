<?php

namespace Hgabka\MediaBundle\Helper\Services;

use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\EntityNotFoundException;
use Doctrine\ORM\Exception\ORMException;
use Doctrine\Persistence\ManagerRegistry;
use Hgabka\MediaBundle\Entity\Folder;
use Hgabka\MediaBundle\Entity\Media;
use Hgabka\MediaBundle\Helper\File\FileHandler;
use Hgabka\MediaBundle\Repository\FolderRepository;
use LogicException;
use RuntimeException;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\DependencyInjection\Exception\ServiceCircularReferenceException;
use Symfony\Component\HttpFoundation\File\Exception\FileNotFoundException;
use Symfony\Component\HttpFoundation\File\File;

/**
 * Service to easily add a media file to an existing media folder.
 * This is especially useful in migrations or places where you want to automate the uploading of media.
 *
 * Class MediaCreatorService
 */
readonly class MediaCreatorService
{
    protected EntityManagerInterface $em;

    protected FolderRepository $folderRepository;

    /**
     * Constructor.
     *
     * @throws LogicException                    when the container does not provide the ORM entity manager
     * @throws ServiceCircularReferenceException
     */
    public function __construct(protected ContainerInterface $container)
    {
        $registry = $container->get('doctrine');
        $em = $registry instanceof ManagerRegistry ? $registry->getManager() : null;
        if (!$em instanceof EntityManagerInterface) {
            throw new LogicException('The media creator needs the ORM entity manager');
        }
        $this->em = $em;

        $this->folderRepository = $this->em->getRepository(Folder::class);
    }

    /**
     * @param string     $filePath The full filepath of the asset you want to upload. The filetype will be automatically detected.
     * @param Folder|int $folderId For now you still have to manually pass the correct folder ID
     *
     * @throws LogicException                     when the file handler cannot create a media from the file
     * @throws EntityNotFoundException
     * @throws FileNotFoundException
     * @throws ORMException
     * @throws RuntimeException
     * @throws ServiceCircularReferenceException
     * @throws UniqueConstraintViolationException
     */
    public function createFile(string $filePath, Folder|int $folderId, bool $andFlush = true): Media
    {
        $fileHandler = $this->container->get('hgabka_media.media_handlers.file');
        if (!$fileHandler instanceof FileHandler) {
            throw new LogicException('The "hgabka_media.media_handlers.file" service must be a FileHandler');
        }

        // Get file from FilePath.
        $data = new File($filePath, true);

        $media = $fileHandler->createNew($data);
        if (null === $media) {
            throw new LogicException(sprintf('The file "%s" cannot be handled', $filePath));
        }

        if ($folderId instanceof Folder) {
            $folder = $folderId;
        } else {
            $folder = $this->folderRepository->getFolder((int) $folderId);
        }
        $media->setFolder($folder);

        $fileHandler->prepareMedia($media);
        $fileHandler->updateMedia($media);
        $fileHandler->saveMedia($media);

        $this->em->persist($media);
        if ($andFlush) {
            $this->em->flush();
        }

        return $media;
    }
}
