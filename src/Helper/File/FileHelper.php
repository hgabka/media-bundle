<?php

namespace Hgabka\MediaBundle\Helper\File;

use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Hgabka\MediaBundle\Entity\Folder;
use Hgabka\MediaBundle\Entity\Media;
use Hgabka\MediaBundle\Entity\MediaTranslation;
use Hgabka\MediaBundle\Helper\Media\MediaHelperInterface;
use RuntimeException;
use Symfony\Component\HttpFoundation\File\Exception\AccessDeniedException;
use Symfony\Component\HttpFoundation\File\File;
use Symfony\Component\HttpFoundation\File\UploadedFile;

use const CURLINFO_EFFECTIVE_URL;
use const CURLOPT_FILE;
use const CURLOPT_FOLLOWLOCATION;
use const PHP_URL_PATH;

/**
 * FileHelper.
 */
class FileHelper implements MediaHelperInterface
{
    protected ?File $file = null;

    protected ?string $path = null;

    public function __construct(protected Media $media, protected string $mediaPath)
    {
    }

    /**
     * __destruct.
     */
    public function __destruct()
    {
        if (null !== $this->path) {
            unlink($this->path);
        }
    }

    /**
     * @throws RuntimeException
     */
    public function getName(): ?string
    {
        return $this->media->getName();
    }

    /**
     * @throws RuntimeException
     */
    public function setName(?string $name): void
    {
        $this->media->setName($name);
    }

    public function getFolder(): ?Folder
    {
        return $this->media->getFolder();
    }

    public function setFolder(Folder $folder): void
    {
        $this->media->setFolder($folder);
    }

    /**
     * @throws RuntimeException
     */
    public function getCopyright(): ?string
    {
        return $this->media->getCopyright();
    }

    /**
     * @throws RuntimeException
     */
    public function setCopyright(?string $copyright): void
    {
        $this->media->setCopyright($copyright);
    }

    /**
     * @throws RuntimeException
     */
    public function getDescription(): ?string
    {
        return $this->media->getDescription();
    }

    /**
     * @throws RuntimeException
     */
    public function setDescription(?string $description): void
    {
        $this->media->setDescription($description);
    }

    /**
     * The alternative texts for the language tabs of the form, as copies: the form cannot replace a translation which
     * holds the name of the media too.
     *
     * @return Collection<string, MediaTranslation>
     */
    public function getAlts(): Collection
    {
        $alts = new ArrayCollection();
        foreach ($this->media->getTranslations() as $translation) {
            if (null !== $translation->getAlt()) {
                $locale = (string) $translation->getLocale();
                $alts->set($locale, new MediaTranslation()->setLocale($locale)->setAlt($translation->getAlt()));
            }
        }

        return $alts;
    }

    /**
     * @param Collection<string, MediaTranslation> $alts a language which is not in it has no alternative text
     */
    public function setAlts(Collection $alts): void
    {
        foreach ($this->media->getTranslations() as $translation) {
            $locale = (string) $translation->getLocale();
            if (!$alts->containsKey($locale)) {
                $translation->setAlt(null);
            }
        }
        foreach ($alts as $locale => $translation) {
            $this->media->setAlt($translation->getAlt(), (string) $locale);
        }
    }

    public function isProtected(): ?bool
    {
        return $this->media->isProtected();
    }

    public function setProtected(?bool $protected): void
    {
        $this->media->setProtected($protected);
    }

    public function getOriginalFilename(): ?string
    {
        return $this->media->getOriginalFilename();
    }

    public function setOriginalFilename(?string $name): void
    {
        $this->media->setOriginalFilename($name);
    }

    public function getFile(): ?File
    {
        return $this->file;
    }

    public function setFile(File $file): void
    {
        $this->file = $file;
        if ('' !== $file->getPathname()) {
            $this->media->setContent($file);
            $this->media->setContentType($file->getMimeType());
            $this->media->setUrl(
                $this->mediaPath . $this->media->getUuid() . '.' . $this->media->getContent()->getExtension(),
            );
        }
    }

    /**
     * @throws AccessDeniedException
     * @throws RuntimeException      when the temporary file cannot be created
     */
    public function getMediaFromUrl(string $mediaUrl): void
    {
        $path = tempnam(sys_get_temp_dir(), 'kuma_');
        $saveFile = false === $path ? false : fopen($path, 'w');
        if (false === $path || false === $saveFile) {
            throw new RuntimeException('The temporary file for the download cannot be created.');
        }
        $this->path = $path;

        $ch = curl_init($mediaUrl);
        curl_setopt($ch, CURLOPT_FOLLOWLOCATION, true);
        curl_setopt($ch, CURLOPT_FILE, $saveFile);
        curl_exec($ch);
        $effectiveUrl = curl_getinfo($ch, CURLINFO_EFFECTIVE_URL);
        fclose($saveFile);
        chmod($path, 0o777);

        $info = pathinfo((string) parse_url((string) $effectiveUrl, PHP_URL_PATH));
        $filename = $info['filename'] . (isset($info['extension']) ? '.' . $info['extension'] : '');

        $upload = new UploadedFile($path, $filename);
        $this->getMedia()->setContent($upload);
    }

    public function getMedia(): Media
    {
        return $this->media;
    }
}
