<?php

namespace Hgabka\MediaBundle\Entity;

use Closure;
use DateTimeImmutable;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\ORM\Mapping as ORM;
use Hgabka\Doctrine\Translatable\Annotation as Hgabka;
use Hgabka\Doctrine\Translatable\TranslatableInterface;
use Hgabka\MediaBundle\Repository\MediaRepository;
use Hgabka\UtilsBundle\Traits\TimestampableEntity;
use Hgabka\UtilsBundle\Traits\TranslatableTrait;
use RuntimeException;

/**
 * @implements TranslatableInterface<MediaTranslation>
 */
#[ORM\Entity(repositoryClass: MediaRepository::class)]
#[ORM\Table(name: 'hg_media_media')]
#[ORM\Index(name: 'idx_media_content_hash', columns: ['content_hash'])]
#[ORM\Index(name: 'idx_media_deleted', columns: ['deleted'])]
#[ORM\HasLifecycleCallbacks]
class Media implements TranslatableInterface
{
    use TimestampableEntity;

    /**
     * @use TranslatableTrait<MediaTranslation>
     */
    use TranslatableTrait;

    /** the file is in the file system of the server */
    public const string LOCATION_LOCAL = 'local';

    /** the file is in Google Cloud Storage */
    public const string LOCATION_GCS = 'gcs';

    public const array FILE_LOCATIONS = [self::LOCATION_LOCAL, self::LOCATION_GCS];

    #[ORM\Id]
    #[ORM\Column(type: 'integer')]
    #[ORM\GeneratedValue(strategy: 'AUTO')]
    protected ?int $id = null;

    #[ORM\Column(type: 'string', unique: true, length: 255)]
    #[ORM\GeneratedValue(strategy: 'AUTO')]
    protected ?string $uuid = null;

    #[ORM\Column(name: 'location', type: 'string', nullable: true)]
    protected ?string $location = null;

    #[ORM\Column(name: 'content_type', type: 'string')]
    protected ?string $contentType = null;

    /** @var null|array<string, mixed> */
    #[ORM\Column(name: 'metadata', type: 'json')]
    protected ?array $metadata = [];

    #[ORM\ManyToOne(targetEntity: Folder::class, inversedBy: 'media')]
    #[ORM\JoinColumn(name: 'folder_id', referencedColumnName: 'id')]
    protected ?Folder $folder = null;

    protected mixed $content = null;

    #[ORM\Column(name: 'filesize', type: 'integer', nullable: true)]
    protected ?int $filesize = null;

    /** sha256 of the file, to recognise the same upload */
    #[ORM\Column(name: 'content_hash', type: 'string', length: 64, nullable: true)]
    protected ?string $contentHash = null;

    #[ORM\Column(name: 'url', type: 'string', nullable: true)]
    protected ?string $url = null;

    #[ORM\Column(name: 'original_filename', type: 'string', nullable: true)]
    protected ?string $originalFilename = null;

    /** the identifier of the user who deleted it */
    #[ORM\Column(name: 'deleted_by', type: 'string', nullable: true)]
    protected ?string $deletedBy = null;

    #[ORM\Column(name: 'deleted', type: 'boolean')]
    protected ?bool $deleted = null;

    /** when it was deleted; the file is kept for a while from this time */
    #[ORM\Column(name: 'deleted_at', type: 'datetime_immutable', nullable: true)]
    protected ?DateTimeImmutable $deletedAt = null;

    #[ORM\Column(name: 'removed_from_file_system', type: 'boolean')]
    protected ?bool $removedFromFileSystem = null;

    #[ORM\Column(name: 'protected', type: 'boolean')]
    protected ?bool $protected = false;

    /**
     * @var Collection<int|string, MediaTranslation>
     *
     * @Hgabka\Translations(targetEntity="Hgabka\MediaBundle\Entity\MediaTranslation")
     */
    #[Hgabka\Translations(targetEntity: MediaTranslation::class)]
    protected Collection $translations;

    /** @var null|Closure(string): string makes the public address of a file of a bucket, set by the bundle */
    private static ?Closure $urlResolver = null;

    /**
     * constructor.
     */
    public function __construct()
    {
        $this->translations = new ArrayCollection();
        $this->deleted = false;
        $this->removedFromFileSystem = false;
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function setId(?int $id): self
    {
        $this->id = $id;

        return $this;
    }

    public function getFileSize(): ?string
    {
        $size = $this->filesize;
        if ($size < 1024) {
            return $size . ' B';
        }
        $help = $size / 1024;
        if ($help < 1024) {
            return round($help, 1) . ' kB';
        }

        return round($help / 1024, 1) . ' MB';
    }

    public function getFileSizeBytes(): ?int
    {
        return $this->filesize;
    }

    public function setFileSize(?int $filesize): self
    {
        $this->filesize = $filesize;

        return $this;
    }

    public function setUuid(?string $uuid): self
    {
        $this->uuid = $uuid;

        return $this;
    }

    public function getUuid(): ?string
    {
        return $this->uuid;
    }

    public function setLocation(?string $location): self
    {
        $this->location = $location;

        return $this;
    }

    /**
     * Get location.
     */
    public function getLocation(): ?string
    {
        return $this->location;
    }

    /**
     * Set contentType.
     */
    public function setContentType(?string $contentType): self
    {
        $this->contentType = $contentType;

        return $this;
    }

    public function getContentType(): ?string
    {
        return $this->contentType;
    }

    public function getContentTypeShort(): ?string
    {
        $contentType = $this->contentType;
        $array = explode('/', $contentType);
        $contentType = end($array);

        return $contentType;
    }

    /**
     * Set metadata.
     *
     * @param null|array<string, mixed> $metadata
     */
    public function setMetadata(?array $metadata): self
    {
        $this->metadata = $metadata;

        return $this;
    }

    /**
     * Get metadata.
     *
     * @return null|array<string, mixed>
     */
    public function getMetadata(): ?array
    {
        return $this->metadata;
    }

    /**
     * Set the specified metadata value.
     */
    public function setMetadataValue(string $key, mixed $value): static
    {
        $this->metadata[$key] = $value;

        return $this;
    }

    /**
     * Get the specified metadata value.
     */
    public function getMetadataValue(string $key): mixed
    {
        return $this->metadata[$key] ?? null;
    }

    /**
     * The important spot of a picture, in percent of its width and height from the top left corner.
     *
     * @return null|array{x: float, y: float}
     */
    public function getFocusPoint(): ?array
    {
        $point = $this->getMetadataValue('focus_point');

        return isset($point['x'], $point['y']) ? ['x' => (float) $point['x'], 'y' => (float) $point['y']] : null;
    }

    /**
     * Sets the focus point in percent, null removes it.
     */
    public function setFocusPoint(?float $x, ?float $y): self
    {
        if (null === $x || null === $y) {
            unset($this->metadata['focus_point']);

            return $this;
        }

        return $this->setMetadataValue('focus_point', [
            'x' => round(max(0.0, min(100.0, $x)), 2),
            'y' => round(max(0.0, min(100.0, $y)), 2),
        ]);
    }

    /**
     * The focus point as a CSS object-position (or background-position) value, the centre without one.
     */
    public function getFocusPosition(): string
    {
        $point = $this->getFocusPoint();

        return null === $point ? '50% 50%' : $point['x'] . '% ' . $point['y'] . '%';
    }

    public function getContentHash(): ?string
    {
        return $this->contentHash;
    }

    public function setContentHash(?string $contentHash): self
    {
        $this->contentHash = $contentHash;

        return $this;
    }

    /**
     * Set content.
     */
    public function setContent(mixed $content): self
    {
        $this->content = $content;
        $this->setUpdatedAt(new DateTimeImmutable());

        return $this;
    }

    /**
     * Get content.
     */
    public function getContent(): mixed
    {
        return $this->content;
    }

    /**
     * Set folder.
     */
    public function setFolder(Folder $folder): self
    {
        $this->folder = $folder;

        return $this;
    }

    /**
     * Get folder.
     */
    public function getFolder(): ?Folder
    {
        return $this->folder;
    }

    public function isDeleted(): bool
    {
        return $this->deleted;
    }

    public function getDeletedAt(): ?DateTimeImmutable
    {
        return $this->deletedAt;
    }

    public function setDeletedAt(?DateTimeImmutable $deletedAt): self
    {
        $this->deletedAt = $deletedAt;

        return $this;
    }

    public function getDeletedBy(): ?string
    {
        return $this->deletedBy;
    }

    public function setDeletedBy(?string $deletedBy): self
    {
        $this->deletedBy = $deletedBy;

        return $this;
    }

    public function setDeleted(bool $deleted): self
    {
        // deleting a deleted media again (e.g. with its folder) does not restart the time
        if (!$deleted) {
            $this->deletedAt = null;
            $this->deletedBy = null;
        } elseif (!$this->deleted) {
            $this->deletedAt = new DateTimeImmutable();
        }

        $this->deleted = $deleted;

        return $this;
    }

    /**
     * @param null|Closure(string): string $urlResolver
     */
    public static function setUrlResolver(?Closure $urlResolver): void
    {
        self::$urlResolver = $urlResolver;
    }

    /**
     * Whether the media has a file which is stored by us (not a remote video or audio).
     */
    public function isStoredFile(): bool
    {
        return in_array($this->location, self::FILE_LOCATIONS, true);
    }

    /**
     * The address of the file. A public file of a bucket has a full one, the others have their path.
     */
    public function getUrl(): ?string
    {
        if (self::LOCATION_GCS === $this->location && !$this->protected && null !== $this->url && null !== self::$urlResolver) {
            return (self::$urlResolver)($this->url);
        }

        return $this->url;
    }

    /**
     * The stored path of the file, which does not depend on its location.
     */
    public function getPath(): ?string
    {
        return $this->url;
    }

    public function setUrl(?string $url): self
    {
        $this->url = $url;

        return $this;
    }

    /**
     * @throws RuntimeException
     */
    public function setCopyright(string $copyright, ?string $locale = null): self
    {
        $this->translate($locale)->setCopyright($copyright);

        return $this;
    }

    /**
     * @throws RuntimeException
     */
    public function getCopyright(?string $locale = null): ?string
    {
        return $this->translate($locale)->getCopyright();
    }

    public function setOriginalFilename(?string $originalFilename): self
    {
        $this->originalFilename = $originalFilename;

        return $this;
    }

    public function getOriginalFilename(): ?string
    {
        return $this->originalFilename;
    }

    public function isRemovedFromFileSystem(): ?bool
    {
        return $this->removedFromFileSystem;
    }

    public function setRemovedFromFileSystem(bool $removedFromFileSystem): self
    {
        $this->removedFromFileSystem = $removedFromFileSystem;

        return $this;
    }

    /**
     * @throws RuntimeException
     */
    #[ORM\PrePersist]
    public function prePersist(): void
    {
        if (empty($this->getName())) {
            $this->setName($this->getOriginalFilename());
        }
    }

    public static function getTranslationEntityClass(): string
    {
        return MediaTranslation::class;
    }

    /**
     * The alternative text in the language; nothing is taken from another one.
     */
    public function getAlt(?string $locale = null): ?string
    {
        $locale ??= $this->currentLocale;

        // read without translate(), which would add an empty translation
        return null === $locale ? null : $this->getTranslations()->get($locale)?->getAlt();
    }

    public function setAlt(?string $alt, ?string $locale = null): self
    {
        $alt = null === $alt ? null : trim($alt);
        $locale ??= $this->currentLocale;
        // no translation is made only to hold nothing
        if ('' === (string) $alt && (null === $locale || !$this->getTranslations()->containsKey($locale))) {
            return $this;
        }

        $this->translate($locale)->setAlt('' === $alt ? null : $alt);

        return $this;
    }

    /**
     * @throws RuntimeException
     */
    public function getName(?string $locale = null): ?string
    {
        return $this->translate($locale)->getName();
    }

    /**
     * @throws RuntimeException
     */
    public function setName(?string $name, ?string $locale = null): self
    {
        $this->translate($locale)->setName($name);

        return $this;
    }

    /**
     * @throws RuntimeException
     */
    public function getDescription(?string $locale = null): ?string
    {
        return $this->translate($locale)->getDescription();
    }

    /**
     * @throws RuntimeException
     */
    public function setDescription(?string $description, ?string $locale = null): self
    {
        $this->translate($locale)->setDescription($description);

        return $this;
    }

    public function isProtected(): ?bool
    {
        return $this->protected;
    }

    public function setProtected(?bool $protected): self
    {
        $this->protected = $protected;

        return $this;
    }
}
