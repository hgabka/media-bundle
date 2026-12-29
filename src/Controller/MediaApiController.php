<?php

namespace Hgabka\MediaBundle\Controller;

use Doctrine\ORM\EntityManagerInterface;
use Exception;
use Hgabka\MediaBundle\Entity\Folder;
use Hgabka\MediaBundle\Entity\Media;
use Hgabka\UtilsBundle\Helper\HgabkaUtils;
use InvalidArgumentException;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Attribute\AsController;
use Symfony\Component\HttpKernel\EventListener\AbstractSessionListener;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Routing\Attribute\Route;

use const FILTER_VALIDATE_INT;
use const PHP_INT_MAX;

/**
 * Read-only JSON API of the media of the public folders, e.g. for galleries of headless frontends.
 *
 * Opt-in: import "@HgabkaMediaBundle/Resources/config/routing_api.yaml" with the prefix you want (e.g. /api/v1). Only the
 * folders whose internal name is in hgabka_media.api.folders are given (their subfolders only if named too), and never
 * a protected or deleted media.
 */
#[AsController]
readonly class MediaApiController
{
    private const int CACHE_MAX_AGE = 300;

    private const int DEFAULT_LIMIT = 50;

    private const int MAX_LIMIT = 200;

    public function __construct(
        private EntityManagerInterface $em,
        private HgabkaUtils $utils,
        /** @var list<string> */
        private array $folders = [],
    ) {
    }

    /**
     * The media of a public folder: {folder, locale, total, limit, offset, items}. Query: "limit" (1-200, default 50),
     * "offset".
     *
     * @throws BadRequestHttpException
     * @throws NotFoundHttpException
     * @throws InvalidArgumentException
     * @throws Exception
     */
    #[Route('/media/folders/{name}/{locale}', name: 'hgabka_media_api_folder', options: ['i18n' => false], defaults: ['_format' => 'json'], methods: ['GET'])]
    public function folder(Request $request, string $name, string $locale): JsonResponse
    {
        $this->assertLocale($request, $locale);
        $limit = $this->intParameter($request, 'limit', self::DEFAULT_LIMIT, 1, self::MAX_LIMIT);
        $offset = $this->intParameter($request, 'offset', 0, 0, PHP_INT_MAX);

        $folder = in_array($name, $this->folders, true) ? $this->em->getRepository(Folder::class)->findOneBy(['internalName' => $name]) : null;
        if (null === $folder || $folder->isDeleted()) {
            throw new NotFoundHttpException('No folder: ' . $name);
        }

        $media = array_values(array_filter($folder->getMedia()->toArray(), $this->isPublic(...)));

        return $this->respond($request, [
            'folder' => $name,
            'locale' => $locale,
            'total' => count($media),
            'limit' => $limit,
            'offset' => $offset,
            'items' => array_map(fn (Media $item): array => $this->normalize($item, $locale), array_slice($media, $offset, $limit)),
        ]);
    }

    /**
     * A media of a public folder.
     *
     * @throws NotFoundHttpException
     * @throws InvalidArgumentException
     * @throws Exception
     */
    #[Route('/media/{id}/{locale}', name: 'hgabka_media_api_media', requirements: ['id' => '\\d+'], options: ['i18n' => false], defaults: ['_format' => 'json'], methods: ['GET'])]
    public function media(Request $request, int $id, string $locale): JsonResponse
    {
        $this->assertLocale($request, $locale);

        $media = $this->em->getRepository(Media::class)->find($id);
        $folder = $media?->getFolder();
        // the same 404 for everything: it does not tell what exists
        if (null === $media || null === $folder || $folder->isDeleted() || !in_array($folder->getInternalName(), $this->folders, true) || !$this->isPublic($media)) {
            throw new NotFoundHttpException('No media: ' . $id);
        }

        return $this->respond($request, $this->normalize($media, $locale));
    }

    private function isPublic(Media $media): bool
    {
        return !$media->isDeleted() && !$media->isProtected();
    }

    /**
     * @throws Exception
     *
     * @return array<string, mixed>
     */
    private function normalize(Media $media, string $locale): array
    {
        $width = $media->getMetadataValue('original_width');
        $height = $media->getMetadataValue('original_height');

        return [
            'id' => $media->getId(),
            'name' => $media->getName($locale),
            'alt' => $media->getAlt($locale),
            'description' => $media->getDescription($locale),
            'copyright' => $media->getCopyright($locale),
            'url' => $media->getUrl(),
            'contentType' => $media->getContentType(),
            'width' => null === $width ? null : (int) $width,
            'height' => null === $height ? null : (int) $height,
            'focusPoint' => $media->getFocusPoint(),
        ];
    }

    /**
     * @throws BadRequestHttpException
     */
    private function intParameter(Request $request, string $name, int $default, int $min, int $max): int
    {
        $query = $request->query->all();
        if (!isset($query[$name])) {
            return $default;
        }

        $value = filter_var($query[$name], FILTER_VALIDATE_INT);
        if (false === $value || $value < $min || $value > $max) {
            throw new BadRequestHttpException(sprintf('Invalid %s: it must be an integer between %d and %d', $name, $min, $max));
        }

        return $value;
    }

    /**
     * @throws NotFoundHttpException
     */
    private function assertLocale(Request $request, string $locale): void
    {
        if (!in_array($locale, $this->utils->getAvailableLocales(), true)) {
            throw new NotFoundHttpException('Locale not enabled: ' . $locale);
        }

        $request->setLocale($locale);
    }

    /**
     * Same for everybody and never part of a session: cacheable, validated by the ETag.
     *
     * @param array<string, mixed> $data
     *
     * @throws InvalidArgumentException
     */
    private function respond(Request $request, array $data): JsonResponse
    {
        $response = new JsonResponse($data);
        $response->headers->set(AbstractSessionListener::NO_AUTO_CACHE_CONTROL_HEADER, 'true');
        $response->setPublic();
        $response->setMaxAge(self::CACHE_MAX_AGE);
        $response->setEtag(md5((string) $response->getContent()));
        $response->isNotModified($request);

        return $response;
    }
}
