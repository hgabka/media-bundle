<?php

namespace Hgabka\MediaBundle\Controller;

use Gaufrette\Exception\FileNotFound;
use Hgabka\MediaBundle\Entity\Media;
use InvalidArgumentException;
use Symfony\Component\DependencyInjection\Exception\ParameterNotFoundException;
use Symfony\Component\DependencyInjection\ParameterBag\ParameterBagInterface;
use Symfony\Component\HttpFoundation\HeaderUtils;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;

class PublicController extends BaseMediaController
{
    /**
     * @throws AccessDeniedException
     * @throws ParameterNotFoundException
     * @throws InvalidArgumentException
     * @throws FileNotFound
     */
    #[Route(
        '/download/{media}',
        name: 'HgabkaMediaBundle_media_download_attachment',
    )]
    public function download(Media $media, ParameterBagInterface $params): Response
    {
        return $this->getDownloadResponse($media, $params);
    }

    /**
     * @throws AccessDeniedException
     * @throws ParameterNotFoundException
     * @throws InvalidArgumentException
     * @throws FileNotFound
     */
    #[Route(
        '/download-inline/{media}',
        name: 'HgabkaMediaBundle_media_download_inline',
    )]
    public function inline(Media $media, ParameterBagInterface $params): Response
    {
        return $this->getDownloadResponse($media, $params, HeaderUtils::DISPOSITION_INLINE);
    }
}
