<?php

namespace Hgabka\MediaBundle\Helper\RemoteVideo;

use Hgabka\MediaBundle\Entity\Media;
use Hgabka\MediaBundle\Form\RemoteVideo\RemoteVideoType;
use Hgabka\MediaBundle\Helper\Media\AbstractMediaHandler;

/**
 * RemoteVideoStrategy.
 */
class RemoteVideoHandler extends AbstractMediaHandler
{
    /**
     * @var string
     */
    public const CONTENT_TYPE = 'remote/video';
    /**
     * @var string
     */
    public const TYPE = 'video';
    /**
     * @var array
     */
    protected $configuration = [];

    /**
     * Constructor. Takes the configuration of the RemoveVideoHandler.
     *
     * @param array $configuration
     * @param mixed $priority
     */
    public function __construct($priority, $configuration = [])
    {
        parent::__construct($priority);
        $this->configuration = $configuration;
    }

    /**
     * @return string
     */
    public function getName(): string
    {
        return 'Remote Video Handler';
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
        return RemoteVideoType::class;
    }

    /**
     * Return the default form type options.
     *
     * @return array
     */
    public function getFormTypeOptions(): array
    {
        return ['configuration' => $this->configuration];
    }

    /**
     * @param mixed $object
     *
     * @return bool
     */
    public function canHandle($object): bool
    {
        if (
            (\is_string($object)) ||
            ($object instanceof Media && self::CONTENT_TYPE === $object->getContentType())
        ) {
            return true;
        }

        return false;
    }

    /**
     * @return RemoteVideoHelper
     */
    public function getFormHelper(Media $media): \Hgabka\MediaBundle\Helper\RemoteVideo\RemoteVideoHelper
    {
        return new RemoteVideoHelper($media);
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
                } catch (\Exception $e) {
                }

                break;
            case 'vimeo':
                try {
                    $xml = simplexml_load_file('https://vimeo.com/api/v2/video/' . $code . '.xml');
                    $video->setThumbnailUrl((string) $xml->video->thumbnail_large);
                } catch (\Exception $e) {
                }

                break;
            case 'dailymotion':
                try {
                    $json = json_decode(
                        file_get_contents('https://api.dailymotion.com/video/' . $code . '?fields=thumbnail_large_url')
                    );
                    $thumbnailUrl = $json->{'thumbnail_large_url'};
                    // dirty hack to fix urls for imagine
                    if (!$this->endsWith($thumbnailUrl, '.jpg') && !$this->endsWith($thumbnailUrl, '.png')) {
                        $thumbnailUrl = $thumbnailUrl . '&ext=.jpg';
                    }
                    $video->setThumbnailUrl($thumbnailUrl);
                } catch (\Exception $e) {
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
     * @return array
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
     * @param mixed $data
     *
     * @return Media|null
     */
    public function createNew($data): ?Media
    {
        $result = null;
        if (\is_string($data)) {
            if (0 !== strpos($data, 'http')) {
                $data = 'http://' . $data;
            }
            $parsedUrl = parse_url($data);
            switch ($parsedUrl['host']) {
                case 'youtu.be':
                    $code = substr($parsedUrl['path'], 1); // remove slash
                    $result = new Media();
                    $result->setCurrentLocale($this->hgabkaUtils->getCurrentLocale());
                    $video = new RemoteVideoHelper($result);
                    $video->setType('youtube');
                    $video->setCode($code);
                    $result = $video->getMedia();
                    $result->setName('Youtube ' . $code);

                    break;
                case 'www.youtube.com':
                case 'youtube.com':
                    parse_str($parsedUrl['query'], $queryFields);
                    $code = $queryFields['v'];
                    $result = new Media();
                    $result->setCurrentLocale($this->hgabkaUtils->getCurrentLocale());
                    $video = new RemoteVideoHelper($result);
                    $video->setType('youtube');
                    $video->setCode($code);
                    $result = $video->getMedia();
                    $result->setName('Youtube ' . $code);

                    break;
                case 'www.vimeo.com':
                case 'vimeo.com':
                    $code = substr($parsedUrl['path'], 1);
                    $result = new Media();
                    $result->setCurrentLocale($this->hgabkaUtils->getCurrentLocale());
                    $video = new RemoteVideoHelper($result);
                    $video->setType('vimeo');
                    $video->setCode($code);
                    $result = $video->getMedia();
                    $result->setName('Vimeo ' . $code);

                    break;
                case 'www.dailymotion.com':
                case 'dailymotion.com':
                    $code = substr($parsedUrl['path'], 7);
                    $result = new Media();
                    $result->setCurrentLocale($this->hgabkaUtils->getCurrentLocale());
                    $video = new RemoteVideoHelper($result);
                    $video->setType('dailymotion');
                    $video->setCode($code);
                    $result = $video->getMedia();
                    $result->setName('Dailymotion ' . $code);

                    break;
            }
            if ($result instanceof Media) {
                $result->setCurrentLocale($this->hgabkaUtils->getCurrentLocale());
            }
        }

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
     *
     * @return string|null
     */
    public function getImageUrl(Media $media, $basepath): ?string
    {
        $helper = new RemoteVideoHelper($media);

        return $helper->getThumbnailUrl();
    }

    /**
     * @return array
     */
    public function getAddFolderActions(): array
    {
        return [
            self::TYPE => [
                'type' => self::TYPE,
                'name' => 'hg_media.video.add',
            ],
        ];
    }

    /**
     * String helper.
     *
     * @param string $str string
     * @param string $sub substring
     *
     * @return bool
     */
    private function endsWith(string $str, string $sub): bool
    {
        return substr($str, \strlen($str) - \strlen($sub)) === $sub;
    }
}
