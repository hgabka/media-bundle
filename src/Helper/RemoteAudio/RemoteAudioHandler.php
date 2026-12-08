<?php

namespace Hgabka\MediaBundle\Helper\RemoteAudio;

use Hgabka\MediaBundle\Entity\Media;
use Hgabka\MediaBundle\Form\RemoteAudio\RemoteAudioType;
use Hgabka\MediaBundle\Helper\Media\AbstractMediaHandler;
use RuntimeException;

use function is_string;

/**
 * RemoteAudioStrategy.
 */
class RemoteAudioHandler extends AbstractMediaHandler
{
    /**
     * @var string
     */
    public const string CONTENT_TYPE = 'remote/audio';

    /**
     * @var string
     */
    public const string TYPE = 'audio';

    private ?string $soundcloudApiKey = null;

    public function __construct($priority, $soundcloudApiKey)
    {
        parent::__construct($priority);
        $this->soundcloudApiKey = $soundcloudApiKey;
    }

    public function getName(): string
    {
        return 'Remote Audio Handler';
    }

    public function getType(): string
    {
        return self::TYPE;
    }

    public function getFormType(): string
    {
        return RemoteAudioType::class;
    }

    /**
     * @return mixed
     */
    public function getSoundcloudApiKey(): ?string
    {
        return $this->soundcloudApiKey;
    }

    public function canHandle($object): bool
    {
        if (
            is_string($object)
            || ($object instanceof Media && self::CONTENT_TYPE === $object->getContentType())
        ) {
            return true;
        }

        return false;
    }

    public function getFormHelper(Media $media): RemoteAudioHelper
    {
        return new RemoteAudioHelper($media);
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
        $audio = new RemoteAudioHelper($media);
        $code = $audio->getCode();
        // update thumbnail
        switch ($audio->getType()) {
            case 'soundcloud':
                $scData = json_decode(
                    file_get_contents(
                        'http://api.soundcloud.com/tracks/' . $code . '.json?client_id=' . $this->getSoundcloudApiKey()
                    )
                );
                $artworkUrl = $scData->artwork_url;
                $artworkUrl = str_replace('large.jpg', 't500x500.jpg', $artworkUrl);
                $audio->setThumbnailUrl($artworkUrl);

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
     * {@inheritdoc}
     */
    public function createNew($data): ?Media
    {
        return null;
    }

    /**
     * {@inheritdoc}
     */
    public function getShowTemplate(Media $media): string
    {
        return '@HgabkaMedia/Media/RemoteAudio/show.html.twig';
    }

    /**
     * @param Media  $media    The media entity
     * @param string $basepath The base path
     */
    public function getImageUrl(Media $media, string $basepath): ?string
    {
        $helper = new RemoteAudioHelper($media);

        return $helper->getThumbnailUrl();
    }

    public function getAddFolderActions(): array
    {
        return [
            self::TYPE => [
                'type' => self::TYPE,
                'name' => 'hg_media.audio.add',
            ],
        ];
    }
}
