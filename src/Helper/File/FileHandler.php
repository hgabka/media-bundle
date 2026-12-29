<?php

namespace Hgabka\MediaBundle\Helper\File;

use Gaufrette\Exception\FileNotFound;
use Gaufrette\File as GaufretteFile;
use Gaufrette\Filesystem;
use Hgabka\MediaBundle\Entity\Media;
use Hgabka\MediaBundle\Form\File\FileType;
use Hgabka\MediaBundle\Helper\Image\ImageMetadataStripper;
use Hgabka\MediaBundle\Helper\Media\AbstractMediaHandler;
use Hgabka\MediaBundle\Storage\MediaStorage;
use InvalidArgumentException;
use LogicException;
use RuntimeException;
use Symfony\Component\HttpFoundation\File\File;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\Mime\MimeTypes;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Throwable;

use function array_key_exists;
use function count;

/**
 * FileHandler.
 */
class FileHandler extends AbstractMediaHandler
{
    /**
     * @var string
     */
    public const string TYPE = 'file';

    public ?string $mediaPath = null;

    public ?string $protectedMediaPath = null;

    public ?Filesystem $fileSystem = null;

    public ?Filesystem $protectedFileSystem = null;

    public ?Filesystem $remoteFileSystem = null;

    public ?Filesystem $remoteProtectedFileSystem = null;

    protected ?MediaStorage $storage = null;

    protected ?UrlGeneratorInterface $urlGenerator = null;

    /**
     * Files with a blacklisted extension will be converted to txt.
     */
    /** @var list<string> */
    protected array $blacklistedExtensions = [];

    protected ?int $folderDepth = null;

    protected bool $stripMetadata = false;

    /**
     * Constructor.
     *
     * @param int $priority
     */
    public function __construct(mixed $priority, public MimeTypes $mimeTypeGuesser)
    {
        parent::__construct($priority);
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
     * Whether the metadata of the images is removed before they are stored.
     */
    public function setStripMetadata(bool $stripMetadata): void
    {
        $this->stripMetadata = $stripMetadata;
    }

    /**
     * Inject the blacklisted.
     *
     * @param list<string> $blacklistedExtensions
     */
    public function setBlacklistedExtensions(array $blacklistedExtensions): void
    {
        $this->blacklistedExtensions = $blacklistedExtensions;
    }

    /**
     * Inject the path used in media urls.
     */
    public function setMediaPath(string $mediaPath): void
    {
        $this->mediaPath = $mediaPath;
    }

    /**
     * Inject the path used in media urls.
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

    public function setRemoteFileSystems(Filesystem $fileSystem, Filesystem $protectedFileSystem): void
    {
        $this->remoteFileSystem = $fileSystem;
        $this->remoteProtectedFileSystem = $protectedFileSystem;
    }

    public function setStorage(MediaStorage $storage): void
    {
        $this->storage = $storage;
    }

    /**
     * @throws LogicException when the storage of the location is not set
     */
    public function getFileSystemOfLocation(?string $location, bool $protected = false): Filesystem
    {
        $remote = Media::LOCATION_GCS === $location;
        $fileSystem = match (true) {
            $remote && $protected => $this->remoteProtectedFileSystem,
            $remote => $this->remoteFileSystem,
            $protected => $this->protectedFileSystem,
            default => $this->fileSystem,
        };

        return $fileSystem ?? throw new LogicException(sprintf('No file system for the media at "%s".', $location));
    }

    public function getName(): string
    {
        return 'File Handler';
    }

    public function getType(): string
    {
        return self::TYPE;
    }

    public function getFormType(): string
    {
        return FileType::class;
    }

    public function canHandle(mixed $media): bool
    {
        if ($media instanceof File
            || ($media instanceof Media
            && ((!empty($media->getContent()) && is_file($media->getContent())) || $media->isStoredFile()))
        ) {
            return true;
        }

        return false;
    }

    public function getFormHelper(Media $media): FileHelper
    {
        return new FileHelper($media, $this->mediaPath);
    }

    /**
     * @throws RuntimeException when the file does not exist
     * @throws LogicException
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
                throw new RuntimeException('Invalid file');
            }

            $file = new File($content);
            $media->setContent($file);
        }

        $contentType = $this->mimeTypeGuesser->guessMimeType($content->getPathname());
        if ($content instanceof UploadedFile) {
            $pathInfo = pathinfo($content->getClientOriginalName());

            if (!array_key_exists('extension', $pathInfo)) {
                $extensions = $this->mimeTypeGuesser->getExtensions($contentType);
                $pathInfo['extension'] = empty($extensions) ? null : reset($extensions);
            }

            $media->setOriginalFilename($this->hgabkaUtils->slugify($pathInfo['filename']) . '.' . $pathInfo['extension']);
            $name = $media->getName();

            if (empty($name)) {
                $media->setName($media->getOriginalFilename());
            }
        }

        $media->setContentType($contentType);
        // the size and the hash of what will be stored
        // only the images are read into the memory, a video can be large
        if ($this->stripMetadata && in_array($contentType, ['image/jpeg', 'image/pjpeg', 'image/png'], true)) {
            $stored = $this->readContent($media);
            $media->setFileSize(strlen($stored));
            $media->setContentHash(hash('sha256', $stored));
        } else {
            $size = filesize($media->getContent());
            $media->setFileSize(false === $size ? null : $size);
            $hash = hash_file('sha256', $media->getContent()->getPathname());
            $media->setContentHash(false === $hash ? null : $hash);
        }

        $media->setUrl(($media->isProtected() ? $this->protectedMediaPath : $this->mediaPath) . $this->getFilePath($media));
        $media->setLocation($this->storage?->getDefaultLocation() ?? Media::LOCATION_LOCAL);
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
        $folderPath = rtrim($this->getFileFolderPath($media), '/');
        if ('' !== $folderPath && $adapter->isDirectory($folderPath)) {
            $inFolder = preg_grep('/^' . preg_quote($folderPath, '/') . '(\/|$)/', $adapter->keys());

            if (is_array($inFolder) && 1 === count($inFolder)) {
                $adapter->delete($folderPath);
            }
        }

        $media->setRemovedFromFileSystem(true);
    }

    /**
     * {@inheritdoc}
     *
     * @throws RuntimeException
     * @throws InvalidArgumentException
     */
    public function updateMedia(Media $media): void
    {
        $this->saveMedia($media);
    }

    /**
     * @throws RuntimeException         when the uploaded file cannot be read
     * @throws InvalidArgumentException
     */
    public function saveMedia(Media $media): void
    {
        if (!$media->getContent() instanceof File) {
            return;
        }

        $originalFile = $this->getOriginalFile($media);
        $originalFile->setContent($this->readContent($media));
    }

    /**
     * @throws FileNotFound
     * @throws InvalidArgumentException
     */
    public function getOriginalFile(Media $media): GaufretteFile
    {
        return $this->getFileSystemForMedia($media)->get($this->getFilePath($media), true);
    }

    /**
     * @throws FileNotFound
     * @throws InvalidArgumentException
     */
    public function getProtectedOriginalFile(Media $media, bool $create = false): GaufretteFile
    {
        return $this->getFileSystemOfLocation($media->getLocation(), true)->get($this->getFilePath($media), $create);
    }

    /**
     * @throws FileNotFound
     * @throws InvalidArgumentException
     */
    public function getNonProtectedOriginalFile(Media $media, bool $create = false): GaufretteFile
    {
        return $this->getFileSystemOfLocation($media->getLocation())->get($this->getFilePath($media), $create);
    }

    /**
     * @throws FileNotFound
     * @throws RuntimeException
     * @throws InvalidArgumentException
     */
    public function convertToProtected(Media $media): bool
    {
        try {
            $original = $this->getNonProtectedOriginalFile($media);
        } catch (Throwable) {
            return false;
        }

        $content = $original->getContent();

        $protected = $this->getProtectedOriginalFile($media, true);
        $protected->setContent($content);
        $media->setUrl($this->protectedMediaPath . $this->getFilePath($media));

        $original->delete();

        return true;
    }

    /**
     * @throws FileNotFound
     * @throws RuntimeException
     * @throws InvalidArgumentException
     */
    public function convertToNonProtected(Media $media): bool
    {
        try {
            $original = $this->getProtectedOriginalFile($media);
        } catch (Throwable) {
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
     * @throws LogicException
     * @throws RuntimeException
     */
    public function createNew(mixed $data): ?Media
    {
        if ($data instanceof File) {
            /** @var File $data */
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
        return $this->getFileSystemOfLocation($media->getLocation(), (bool) $media->isProtected());
    }

    protected function getFilePath(Media $media): string
    {
        $filename = $media->getOriginalFilename();
        $filename = str_replace(['/', '\\', '%'], '', $filename);

        if (!empty($this->blacklistedExtensions)) {
            $filename = preg_replace('/\.(' . implode('|', $this->blacklistedExtensions) . ')$/', '.txt', $filename);
        }

        $parts = pathinfo($filename);
        $filename = $this->hgabkaUtils->slugify($parts['filename']);
        if (array_key_exists('extension', $parts)) {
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

    protected function getFileFolderPath(Media $media): string
    {
        $path = $this->getFilePath($media);
        $position = strrpos($path, (string) $media->getOriginalFilename());

        return false === $position ? '' : substr($path, 0, $position);
    }

    /**
     * The content to store: the uploaded file, without its metadata if the stripping is on.
     * The source file is not modified.
     *
     * @throws RuntimeException when the uploaded file cannot be read
     */
    private function readContent(Media $media): string
    {
        $content = @file_get_contents((string) $media->getContent()->getRealPath());
        if (false === $content) {
            throw new RuntimeException(sprintf('The content of the media "%s" cannot be read.', $media->getOriginalFilename()));
        }

        return $this->stripMetadata ? new ImageMetadataStripper()->strip($content) : $content;
    }
}
