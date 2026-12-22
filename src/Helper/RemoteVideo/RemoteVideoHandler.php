<?php

namespace Hgabka\MediaBundle\Helper\RemoteVideo;

use Exception;
use Hgabka\MediaBundle\Entity\Media;
use Hgabka\MediaBundle\Form\RemoteVideo\RemoteVideoType;
use Hgabka\MediaBundle\Helper\Media\AbstractMediaHandler;
use RuntimeException;
use Symfony\Component\DependencyInjection\Exception\ParameterNotFoundException;
use Symfony\Component\DependencyInjection\Exception\ServiceCircularReferenceException;
use Symfony\Component\DependencyInjection\Exception\ServiceNotFoundException;

use function is_string;

/**
 * RemoteVideoStrategy.
 */
class RemoteVideoHandler extends AbstractMediaHandler
{
    /**
     * @var string
     */
    public const string CONTENT_TYPE = 'remote/video';
    /**
     * @var string
     */
    public const string TYPE = 'video';

    /** @var array<string, mixed> */
    protected array $configuration = [];

    /**
     * Constructor. Takes the configuration of the RemoveVideoHandler.
     *
     * @param array<string, mixed> $configuration
     */
    public function __construct(?int $priority, array $configuration = [])
    {
        parent::__construct($priority);
        $this->configuration = $configuration;
    }

    public function getName(): string
    {
        return 'Remote Video Handler';
    }

    public function getType(): string
    {
        return self::TYPE;
    }

    public function getFormType(): string
    {
        return RemoteVideoType::class;
    }

    /**
     * Return the default form type options.
     *
     * @return array<string, mixed>
     */
    public function getFormTypeOptions(): array
    {
        return ['configuration' => $this->configuration];
    }

    public function canHandle(mixed $media): bool
    {
        if (
            is_string($media)
            || ($media instanceof Media && self::CONTENT_TYPE === $media->getContentType())
        ) {
            return true;
        }

        return false;
    }

    public function getFormHelper(Media $media): RemoteVideoHelper
    {
        return new RemoteVideoHelper($media);
    }

    /**
     * @throws RuntimeException when the file does not exist
     */
    public function prepareMedia(Media $media): void
    {
        if (null === $media->getUuid()) {
            $uuid = uniqid();
            $media->setUuid($uuid);
        }
        $video = new RemoteVideoHelper($media);
        $code = $video->getCode();
        // update thumbnail
        switch ($video->getType()) {
            case 'youtube':
                try {
                    if (false === @fopen('https://img.youtube.com/vi/' . $code . '/maxresdefault.jpg', 'r')) {
                        $video->setThumbnailUrl('https://img.youtube.com/vi/' . $code . '/0.jpg');
                    } else {
                        $video->setThumbnailUrl('https://img.youtube.com/vi/' . $code . '/maxresdefault.jpg');
                    }
                } catch (Exception) {
                }

                break;
            case 'vimeo':
                try {
                    $xml = simplexml_load_file('https://vimeo.com/api/v2/video/' . $code . '.xml');
                    if (false !== $xml) {
                        $video->setThumbnailUrl((string) $xml->video->thumbnail_large);
                    }
                } catch (Exception) {
                }

                break;
            case 'dailymotion':
                try {
                    $json = $this->fetchJson('https://api.dailymotion.com/video/' . $code . '?fields=thumbnail_large_url');
                    $thumbnailUrl = $json->thumbnail_large_url ?? null;
                    if (is_string($thumbnailUrl)) {
                        // dirty hack to fix urls for imagine
                        if (!str_ends_with($thumbnailUrl, '.jpg') && !str_ends_with($thumbnailUrl, '.png')) {
                            $thumbnailUrl .= '&ext=.jpg';
                        }
                        $video->setThumbnailUrl($thumbnailUrl);
                    }
                } catch (Exception) {
                }

                break;
        }
    }

    public function saveMedia(Media $media): void
    {
    }

    public function removeMedia(Media $media): void
    {
    }

    /**
     * {@inheritdoc}
     */
    public function updateMedia(Media $media): void
    {
    }

    /**
     * @param array<string, mixed> $params
     *
     * @return array<string, array{path: string, params: array<string, mixed>}>
     */
    public function getAddUrlFor(array $params = []): array
    {
        return [
            'video' => [
                'path' => 'HgabkaMediaBundle_folder_videocreate',
                'params' => [
                    'folderId' => $params['folderId'],
                ],
            ],
        ];
    }

    /**
     * @throws ParameterNotFoundException
     * @throws ServiceCircularReferenceException
     * @throws ServiceNotFoundException
     * @throws RuntimeException
     */
    public function createNew(mixed $data): ?Media
    {
        if (!is_string($data)) {
            return null;
        }

        if (!str_starts_with($data, 'http')) {
            $data = 'http://' . $data;
        }
        $parsedUrl = parse_url($data);
        $path = $parsedUrl['path'] ?? '';
        $code = null;

        switch ($parsedUrl['host'] ?? null) {
            case 'youtu.be':
                $type = 'youtube';
                $code = substr($path, 1); // remove slash

                break;
            case 'www.youtube.com':
            case 'youtube.com':
                $type = 'youtube';
                parse_str($parsedUrl['query'] ?? '', $queryFields);
                $code = $queryFields['v'] ?? null;

                break;
            case 'www.vimeo.com':
            case 'vimeo.com':
                $type = 'vimeo';
                $code = substr($path, 1);

                break;
            case 'www.dailymotion.com':
            case 'dailymotion.com':
                $type = 'dailymotion';
                $code = substr($path, 7);

                break;
            default:
                return null;
        }

        if (!is_string($code) || '' === $code) {
            return null;
        }

        $result = new Media();
        $result->setCurrentLocale($this->hgabkaUtils->getCurrentLocale());
        $video = new RemoteVideoHelper($result);
        $video->setType($type);
        $video->setCode($code);
        $result = $video->getMedia();
        $result->setName(ucfirst($type) . ' ' . $code);

        return $result;
    }

    /**
     * {@inheritdoc}
     */
    public function getShowTemplate(Media $media): string
    {
        return '@HgabkaMedia/Media/RemoteVideo/show.html.twig';
    }

    /**
     * @param Media  $media    The media entity
     * @param string $basepath The base path
     */
    public function getImageUrl(Media $media, string $basepath): ?string
    {
        $helper = new RemoteVideoHelper($media);

        return $helper->getThumbnailUrl();
    }

    public function getAddFolderActions(): array
    {
        return [
            self::TYPE => [
                'type' => self::TYPE,
                'name' => 'hg_media.video.add',
            ],
        ];
    }
}
