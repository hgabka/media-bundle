<?php

namespace Hgabka\MediaBundle\Helper\RemoteSlide;

use ErrorException;
use Hgabka\MediaBundle\Entity\Media;
use Hgabka\MediaBundle\Form\RemoteSlide\RemoteSlideType;
use Hgabka\MediaBundle\Helper\Media\AbstractMediaHandler;
use RuntimeException;

use function is_string;

/**
 * RemoteSlideStrategy.
 */
class RemoteSlideHandler extends AbstractMediaHandler
{
    /**
     * @var string
     */
    public const string CONTENT_TYPE = 'remote/slide';

    public const string TYPE = 'slide';

    public function getName(): string
    {
        return 'Remote Slide Handler';
    }

    public function getType(): string
    {
        return self::TYPE;
    }

    public function getFormType(): string
    {
        return RemoteSlideType::class;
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

    public function getFormHelper(Media $media): RemoteSlideHelper
    {
        return new RemoteSlideHelper($media);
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
        $slide = new RemoteSlideHelper($media);
        $code = $slide->getCode();
        // update thumbnail
        switch ($slide->getType()) {
            case 'slideshare':
                try {
                    $json = json_decode(
                        file_get_contents(
                            'https://www.slideshare.net/api/oembed/2?url=https://www.slideshare.net/slideshow/embed_code/key/' . $code . '&format=json'
                        )
                    );
                    $slide->setThumbnailUrl($json->thumbnail);
                } catch (ErrorException $e) {
                    // Silent exception - should not bubble up since failure to create a thumbnail is not a fatal error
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

    public function getAddUrlFor(array $params = []): array
    {
        return [
            'slide' => [
                'path' => 'HgabkaMediaBundle_folder_slidecreate',
                'params' => [
                    'folderId' => $params['folderId'],
                ],
            ],
        ];
    }

    public function createNew($data): ?Media
    {
        $result = null;
        if (is_string($data)) {
            if (!str_starts_with($data, 'http')) {
                $data = 'https://' . $data;
            }
            $parsedUrl = parse_url($data);
            switch ($parsedUrl['host']) {
                case 'www.slideshare.net':
                case 'slideshare.net':
                    $result = new Media();
                    $slide = new RemoteSlideHelper($result);
                    $slide->setType('slideshare');
                    $json = json_decode(
                        file_get_contents('https://www.slideshare.net/api/oembed/2?url=' . $data . '&format=json')
                    );
                    $slide->setCode($json->{'slideshow_id'});
                    $result = $slide->getMedia();
                    $result->setName('SlideShare ' . $data);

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
        return '@HgabkaMedia/Media/RemoteSlide/show.html.twig';
    }

    /**
     * @param Media  $media    The media entity
     * @param string $basepath The base path
     */
    public function getImageUrl(Media $media, string $basepath): ?string
    {
        $helper = new RemoteSlideHelper($media);

        return $helper->getThumbnailUrl();
    }

    public function getAddFolderActions(): array
    {
        return [
            self::TYPE => [
                'type' => self::TYPE,
                'name' => 'hg_media.slide.add',
            ],
        ];
    }
}
