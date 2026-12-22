<?php

namespace Hgabka\MediaBundle\Helper;

use Gaufrette\Exception\FileNotFound;
use Hgabka\MediaBundle\Entity\Media;
use Hgabka\MediaBundle\Helper\File\FileHandler;
use Hgabka\MediaBundle\Helper\Media\AbstractMediaHandler;
use Hgabka\UtilsBundle\Helper\HgabkaUtils;
use InvalidArgumentException;
use RuntimeException;
use SplFileInfo;
use Symfony\Component\HttpFoundation\HeaderUtils;
use Symfony\Component\HttpFoundation\Response;

use const PATHINFO_EXTENSION;

/**
 * MediaManager.
 */
class MediaManager
{
    /**
     * @var AbstractMediaHandler[]
     */
    protected array $handlers = [];

    protected ?AbstractMediaHandler $defaultHandler = null;

    /**
     * MediaManager constructor.
     */
    public function __construct(protected HgabkaUtils $utils, protected string $projectDir, protected string $mediaPath, protected string $protectedMediaPath)
    {
    }

    /**
     * @param AbstractMediaHandler $handler Media handler
     */
    public function addHandler(AbstractMediaHandler $handler): static
    {
        $handler->setHgabkaUtils($this->utils);
        $this->handlers[$handler->getName()] = $handler;

        return $this;
    }

    /**
     * @param AbstractMediaHandler $handler Media handler
     */
    public function setDefaultHandler(AbstractMediaHandler $handler): static
    {
        $this->defaultHandler = $handler;

        return $this;
    }

    /**
     * Returns handler with the highest priority to handle the Media item which can handle the item. If no handler is found, it returns FileHandler.
     *
     * @param mixed $media
     */
    public function getHandler(mixed $media): AbstractMediaHandler
    {
        $bestHandler = $this->defaultHandler;
        foreach ($this->handlers as $handler) {
            if ($handler->canHandle($media) && $handler->getPriority() > $bestHandler->getPriority()) {
                $bestHandler = $handler;
            }
        }

        return $bestHandler;
    }

    /**
     * Returns handler with the highest priority to handle the Media item based on the Type. If no handler is found, it returns FileHandler.
     */
    public function getHandlerForType(string $type): AbstractMediaHandler
    {
        $bestHandler = $this->defaultHandler;
        foreach ($this->handlers as $handler) {
            if ($handler->getType() === $type && $handler->getPriority() > $bestHandler->getPriority()) {
                $bestHandler = $handler;
            }
        }

        return $bestHandler;
    }

    /**
     * @return AbstractMediaHandler[]
     */
    public function getHandlers(): array
    {
        return $this->handlers;
    }

    public function prepareMedia(Media $media): static
    {
        $handler = $this->getHandler($media);
        $handler->prepareMedia($media);

        return $this;
    }

    public function saveMedia(Media $media, bool $new = false): void
    {
        $handler = $this->getHandler($media);

        if ($new) {
            $handler->saveMedia($media);
        } else {
            $handler->updateMedia($media);
        }
    }

    public function removeMedia(Media $media): void
    {
        $handler = $this->getHandler($media);
        $handler->removeMedia($media);
    }

    public function createNew(mixed $data): ?Media
    {
        foreach ($this->handlers as $handler) {
            $result = $handler->createNew($data);
            if ($result) {
                return $result;
            }
        }

        return null;
    }

    /**
     * @return array<string, array<string, mixed>>
     */
    public function getFolderAddActions(): array
    {
        $result = [];
        foreach ($this->handlers as $handler) {
            $actions = $handler->getAddFolderActions();
            if ($actions) {
                $result = array_merge($actions, $result);
            }
        }

        return $result;
    }

    /**
     * @throws FileNotFound
     * @throws InvalidArgumentException
     */
    public function getMediaContent(Media $media): ?string
    {
        // only the file handlers keep the original file (a remote video or audio has none)
        $handler = $this->getHandler($media);

        return $handler instanceof FileHandler ? $handler->getOriginalFile($media)->getContent() : null;
    }

    /**
     * @throws RuntimeException
     * @throws InvalidArgumentException
     */
    public function convertToProtected(Media $media): void
    {
        $handler = $this->getHandler($media);

        if ($handler instanceof FileHandler) {
            $handler->convertToProtected($media);
        }
    }

    /**
     * @throws RuntimeException
     * @throws InvalidArgumentException
     */
    public function convertToNonProtected(Media $media): void
    {
        $handler = $this->getHandler($media);

        if ($handler instanceof FileHandler) {
            $handler->convertToNonProtected($media);
        }
    }

    /**
     * @throws FileNotFound
     * @throws InvalidArgumentException
     */
    public function getMediaSize(Media $media): int|false
    {
        $handler = $this->getHandler($media);

        return $handler instanceof FileHandler ? $handler->getOriginalFile($media)->getSize() : 0;
    }

    public function getMediaPath(Media $media): string
    {
        // the url of a protected media already starts with the protected media path
        if ($media->isProtected()) {
            return $this->projectDir . '/' . ltrim((string) $media->getUrl(), '/');
        }

        return $this->projectDir . '/public' . $media->getUrl();
    }

    /**
     * @throws FileNotFound
     * @throws InvalidArgumentException
     *
     * @return array<string, mixed>
     */
    public function getMediaInfo(Media $media): array
    {
        $handler = $this->getHandler($media);
        $file = $handler instanceof FileHandler ? $handler->getOriginalFile($media) : null;

        if (null === $file || !$file->exists()) {
            return [
                'imageinfo' => null,
                'extrainfo' => null,
                'fileinfo' => null,
                'width' => null,
                'height' => null,
                'type' => null,
                'attr' => null,
            ];
        }
        $filePath = $this->getMediaPath($media);
        $fileInfo = new SplFileInfo($filePath);

        // false for a file that is not an image
        $info = @getimagesize($filePath, $additionalInfo) ?: null;

        return [
            'imageinfo' => $info,
            'extrainfo' => $additionalInfo,
            'fileinfo' => $fileInfo,
            'width' => $info[0] ?? null,
            'height' => $info[1] ?? null,
            'type' => $info[2] ?? null,
            'attr' => $info[3] ?? null,
        ];
    }

    /**
     * @throws InvalidArgumentException
     * @throws FileNotFound
     */
    public function getDownloadResponse(Media $media, string $disposition = HeaderUtils::DISPOSITION_ATTACHMENT, ?string $fileName = null, bool $addOriginalExtension = true): Response
    {
        $fileContent = $this->getMediaContent($media);

        $response = new Response($fileContent ?? '');

        if (null === $fileName) {
            $fileName = $media->getOriginalFilename();
        } elseif ($addOriginalExtension) {
            $extension = pathinfo($media->getOriginalFilename(), PATHINFO_EXTENSION);
            $fileName .= ('.' . $extension);
        }

        $disposition = HeaderUtils::makeDisposition(
            $disposition,
            $fileName
        );

        $response->headers->set('Content-Type', $media->getContentType());
        $response->headers->set('Content-Length', (string) strlen((string) $fileContent));

        $response->headers->set('Content-Disposition', $disposition);

        return $response;
    }
}
