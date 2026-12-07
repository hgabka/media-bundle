<?php

namespace Hgabka\MediaBundle\Helper\File;

use Gaufrette\Filesystem;
use Hgabka\MediaBundle\Entity\Media;
use Hgabka\MediaBundle\Form\File\FileType;
use Hgabka\MediaBundle\Helper\Media\AbstractMediaHandler;
use Symfony\Component\HttpFoundation\File\File;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\Mime\MimeTypes;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

/**
 * FileHandler.
 */
class FileHandler extends AbstractMediaHandler
{
    /**
     * @var string
     */
    public const TYPE = 'file';

    /**
     * @var string
     */
    public $mediaPath;

    /**
     * @var string
     */
    public $protectedMediaPath;

    /**
     * @var Filesystem
     */
    public $fileSystem;

    /**
     * @var Filesystem
     */
    public $protectedFileSystem;

    /**
     * @var MimeTypeGuesserInterface
     */
    public $mimeTypeGuesser;

    /**
     * @var ExtensionGuesserInterface
     */
    public $extensionGuesser;

    protected ?UrlGeneratorInterface $urlGenerator = null;

    /**
     * Files with a blacklisted extension will be converted to txt.
     *
     * @var array
     */
    protected $blacklistedExtensions = [];

    /** @var int */
    protected $folderDepth;

    /**
     * Constructor.
     *
     * @param int $priority
     */
    public function __construct($priority, MimeTypes $mimeTypeGuesser)
    {
        parent::__construct($priority);
        $this->mimeTypeGuesser = $mimeTypeGuesser;
    }

    public function setFolderDepth(int $depth): void
    {
        $this->folderDepth = $depth;
    }

    public function setUrlGenerator(UrlGeneratorInterface $urlGenerator): static
    {
        $this->urlGenerator = $urlGenerator;

        return $this;
    }

    /**
     * Inject the blacklisted.
     */
    public function setBlacklistedExtensions(array $blacklistedExtensions): void
    {
        $this->blacklistedExtensions = $blacklistedExtensions;
    }

    /**
     * Inject the path used in media urls.
     *
     * @param string $mediaPath
     */
    public function setMediaPath($mediaPath): void
    {
        $this->mediaPath = $mediaPath;
    }

    /**
     * Inject the path used in media urls.
     *
     * @param string $mediaPath
     */
    public function setProtectedMediaPath(?string $mediaPath): void
    {
        $this->protectedMediaPath = $mediaPath;
    }

    public function setProtectedFileSystem(Filesystem $fileSystem): void
    {
        $this->protectedFileSystem = $fileSystem;
    }

    public function setFileSystem(Filesystem $fileSystem): void
    {
        $this->fileSystem = $fileSystem;
    }

    /**
     * @return string
     */
    public function getName(): string
    {
        return 'File Handler';
    }

    /**
     * @return string
     */
    public function getType(): string
    {
        return self::TYPE;
    }

    /**
     * @return string
     */
    public function getFormType(): string
    {
        return FileType::class;
    }

    /**
     * @param mixed $object
     *
     * @return bool
     */
    public function canHandle($object): bool
    {
        if ($object instanceof File ||
            ($object instanceof Media &&
            ((!empty($object->getContent()) && is_file($object->getContent())) || 'local' === $object->getLocation()))
        ) {
            return true;
        }

        return false;
    }

    /**
     * @return FileHelper
     */
    public function getFormHelper(Media $media): FileHelper
    {
        return new FileHelper($media, $this->mediaPath);
    }

    /**
     * @throws \RuntimeException when the file does not exist
     */
    public function prepareMedia(Media $media): void
    {
        if (null === $media->getUuid()) {
            $uuid = uniqid();
            $media->setUuid($uuid);
        }

        $content = $media->getContent();
        if (empty($content)) {
            return;
        }

        if (!$content instanceof File) {
            if (!is_file($content)) {
                throw new \RuntimeException('Invalid file');
            }

            $file = new File($content);
            $media->setContent($file);
        }

        $contentType = $this->mimeTypeGuesser->guessMimeType($content->getPathname());
        if ($content instanceof UploadedFile) {
            $pathInfo = pathinfo($content->getClientOriginalName());

            if (!\array_key_exists('extension', $pathInfo)) {
                $extensions = $this->mimeTypeGuesser()->getExtensions($contentType);
                $pathInfo['extension'] = empty($extensions) ? null : reset($extensions);
            }

            $media->setOriginalFilename($this->hgabkaUtils->slugify($pathInfo['filename']) . '.' . $pathInfo['extension']);
            $name = $media->getName();

            if (empty($name)) {
                $media->setName($media->getOriginalFilename());
            }
        }

        $media->setContentType($contentType);
        $media->setFileSize(filesize($media->getContent()));

        $media->setUrl(($media->isProtected() ? $this->protectedMediaPath : $this->mediaPath) . $this->getFilePath($media));
        $media->setLocation('local');
    }

    public function removeMedia(Media $media): void
    {
        $adapter = $this->getFileSystemForMedia($media)->getAdapter();

        // Remove the file from filesystem
        $fileKey = $this->getFilePath($media);
        if ($adapter->exists($fileKey)) {
            $adapter->delete($fileKey);
        }

        // Remove the files containing folder if there's nothing left
        $folderPath = $this->getFileFolderPath($media);
        if ($adapter->exists($folderPath) && $adapter->isDirectory($folderPath) && !empty($folderPath)) {
            $allMyKeys = $adapter->keys();
            $everythingfromdir = preg_grep('/' . $folderPath, $allMyKeys);

            if (1 === \count($everythingfromdir)) {
                $adapter->delete($folderPath);
            }
        }

        $media->setRemovedFromFileSystem(true);
    }

    /**
     * {@inheritdoc}
     */
    public function updateMedia(Media $media): void
    {
        $this->saveMedia($media);
    }

    public function saveMedia(Media $media): void
    {
        if (!$media->getContent() instanceof File) {
            return;
        }

        $originalFile = $this->getOriginalFile($media);
        $originalFile->setContent(file_get_contents($media->getContent()->getRealPath()));
    }

    /**
     * @return \Gaufrette\File
     */
    public function getOriginalFile(Media $media): \Gaufrette\File
    {
        return $this->getFileSystemForMedia($media)->get($this->getFilePath($media), true);
    }

    public function getProtectedOriginalFile(Media $media, bool $create = false): \Gaufrette\File
    {
        return $this->protectedFileSystem->get($this->getFilePath($media), $create);
    }

    public function getNonProtectedOriginalFile(Media $media, bool $create = false): \Gaufrette\File
    {
        return $this->fileSystem->get($this->getFilePath($media), $create);
    }

    public function convertToProtected(Media $media): bool
    {
        try {
            $original = $this->getNonProtectedOriginalFile($media);
        } catch (\Throwable $e) {
            return false;
        }

        $content = $original->getContent();

        $protected = $this->getProtectedOriginalFile($media, true);
        $protected->setContent($content);
        $media->setUrl($this->protectedMediaPath . $this->getFilePath($media));

        $original->delete();

        return true;
    }

    public function convertToNonProtected(Media $media): bool
    {
        try {
            $original = $this->getProtectedOriginalFile($media);
        } catch (\Throwable $e) {
            return false;
        }

        $content = $original->getContent();

        $protected = $this->getNonProtectedOriginalFile($media, true);
        $protected->setContent($content);
        $media->setUrl($this->mediaPath . $this->getFilePath($media));
        $original->delete();

        return true;
    }

    /**
     * @param mixed $data
     *
     * @return Media|null
     */
    public function createNew($data): ?Media
    {
        if ($data instanceof File) {
            /** @var $data File */
            $media = new Media();
            if (method_exists($data, 'getClientOriginalName')) {
                $media->setOriginalFilename($data->getClientOriginalName());
            } else {
                $media->setOriginalFilename($data->getFilename());
            }
            $media->setContent($data);

            $contentType = $this->mimeTypeGuesser->guessMimeType($media->getContent()->getPathname());
            $media->setContentType($contentType);
            $media->setFileSize($data->getSize());
            $media->setCurrentLocale($this->hgabkaUtils->getCurrentLocale());

            return $media;
        }

        return null;
    }

    /**
     * {@inheritdoc}
     */
    public function getShowTemplate(Media $media): string
    {
        return '@HgabkaMedia/Media/File/show.html.twig';
    }

    /**
     * @return array
     */
    public function getAddFolderActions(): array
    {
        return [
            self::TYPE => [
                'type' => self::TYPE,
                'name' => 'hg_media.file.add',
            ],
        ];
    }

    protected function getFileSystemForMedia(Media $media): Filesystem
    {
        return $media->isProtected() ? $this->protectedFileSystem : $this->fileSystem;
    }

    /**
     * @return string
     */
    protected function getFilePath(Media $media): string
    {
        $filename = $media->getOriginalFilename();
        $filename = str_replace(['/', '\\', '%'], '', $filename);

        if (!empty($this->blacklistedExtensions)) {
            $filename = preg_replace('/\.(' . implode('|', $this->blacklistedExtensions) . ')$/', '.txt', $filename);
        }

        $parts = pathinfo($filename);
        $filename = $this->hgabkaUtils->slugify($parts['filename']);
        if (\array_key_exists('extension', $parts)) {
            $filename .= '.' . strtolower($parts['extension']);
        }

        $uuid = md5($media->getUuid());
        $pattern = '';
        $params = [];

        if ($this->folderDepth <= 0) {
            $pattern = '%s/%s';
            $params = [$media->getUuid(), $filename];
        } else {
            for ($i = 0; $i < min(5, $this->folderDepth); ++$i) {
                $pattern .= '%s/';
                $params[] = $uuid[$i];
            }
            $pattern .= '%s';
            $params[] = $filename;
        }

        return sprintf($pattern, ...$params);
    }

    /**
     * @return string
     */
    protected function getFileFolderPath(Media $media): string
    {
        return substr($this->getFilePath($media), 0, strrpos($this->getFilePath($media), $media->getOriginalFilename()));
    }
}
