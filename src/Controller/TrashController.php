<?php

namespace Hgabka\MediaBundle\Controller;

use DateTimeImmutable;
use Doctrine\ORM\EntityManagerInterface;
use Hgabka\MediaBundle\Admin\MediaAdmin;
use Hgabka\MediaBundle\Entity\Folder;
use Hgabka\MediaBundle\Entity\Media;
use Hgabka\MediaBundle\Restore\MediaRestorer;
use Hgabka\MediaBundle\Restore\MediaTrash;
use Hgabka\MediaBundle\Usage\MediaUsageFinder;
use RuntimeException;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;
use Symfony\Contracts\EventDispatcher\EventDispatcherInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

use const PHP_INT_MAX;

/**
 * The trash of the media library. Restoring needs the right to delete, the permanent deletion the configured role.
 */
class TrashController extends BaseMediaController
{
    private const int PER_PAGE = 30;

    public function __construct(
        private readonly MediaAdmin $mediaAdmin,
        private readonly EntityManagerInterface $entityManager,
        private readonly MediaTrash $trash,
        private readonly MediaRestorer $restorer,
        private readonly MediaUsageFinder $usageFinder,
        private readonly TranslatorInterface $trashTranslator,
        private readonly EventDispatcherInterface $dispatcher,
        private readonly int $retentionDays,
        private readonly string $purgeRole,
    ) {
    }

    #[Route('/trash', name: 'HgabkaMediaBundle_media_trash', methods: ['GET'])]
    public function indexAction(Request $request): Response
    {
        $this->mediaAdmin->checkAccess('delete');

        $entries = $this->trash->getEntries();
        $pages = max(1, (int) ceil(count($entries) / self::PER_PAGE));
        $page = min($pages, max(1, $request->query->getInt('page', 1)));

        $rows = [];
        foreach (array_slice($entries, ($page - 1) * self::PER_PAGE, self::PER_PAGE) as $entry) {
            $media = $entry instanceof Media ? [$entry] : $this->trash->getContent($entry)['media'];
            $elapsed = $entry->getDeletedAt()?->diff(new DateTimeImmutable())->days;
            $rows[] = [
                'folder' => $entry instanceof Folder ? $entry : null,
                'media' => $entry instanceof Media ? $entry : null,
                'count' => count($media),
                'usage' => $this->usageFinder->findMany($media),
                'daysLeft' => 0 === $this->retentionDays ? null : max(0, $this->retentionDays - (int) $elapsed),
            ];
        }

        return $this->render('@HgabkaMedia/Media/trash.html.twig', [
            'admin' => $this->mediaAdmin,
            'rows' => $rows,
            'page' => $page,
            'pages' => $pages,
            'total' => count($entries),
            'retentionDays' => $this->retentionDays,
            'canPurge' => $this->isGranted($this->purgeRole),
        ]);
    }

    #[Route('/trash', name: 'HgabkaMediaBundle_media_trash_action', methods: ['POST'])]
    public function actionAction(Request $request): RedirectResponse
    {
        $this->mediaAdmin->checkAccess('delete');
        if (!$this->isCsrfTokenValid('hg_media_trash', $request->request->getString('_token'))) {
            throw new AccessDeniedException('Invalid CSRF token.');
        }

        $action = $request->request->getString('action');
        $items = $request->request->all('items');
        $all = $request->request->has('all_elements');
        if ($request->request->has('empty_trash')) {
            [$action, $all] = ['purge', true];
        }
        // the button of a row acts on that row, whatever is ticked
        foreach (['restore', 'purge'] as $rowAction) {
            if ($request->request->has($rowAction . '_item')) {
                $action = $rowAction;
                $all = false;
                $items = [$request->request->getString($rowAction . '_item')];
            }
        }
        if ('restore' !== $action) {
            $this->denyAccessUnlessGranted($this->purgeRole);
        }

        $entries = $all ? $this->trash->getEntries() : $this->findSelected($items);
        if ([] === $entries) {
            $this->addFlash('sonata_flash_info', $this->trashTranslator->trans('flash_batch_empty', [], 'SonataAdminBundle'));
        }
        if ('restore' === $action) {
            $entries = $this->inRestoreOrder($entries);
        }
        $done = 0;
        foreach ($entries as $entry) {
            // an earlier one of the selection may have restored it already
            if ('restore' === $action && !$entry->isDeleted()) {
                continue;
            }

            try {
                if ('restore' === $action) {
                    $this->restore($entry);
                } else {
                    $entry instanceof Folder ? $this->trash->purgeFolder($entry) : $this->trash->purgeMedia($entry);
                    $this->entityManager->flush();
                }
                $this->log('restore' === $action ? 'restore' : 'purge', $entry);
                ++$done;
            } catch (RuntimeException $e) {
                $this->addFlash('sonata_flash_error', sprintf('%s: %s', $this->getName($entry), $e->getMessage()));
            }
        }

        if ($done > 0) {
            $key = 'restore' === $action ? 'hg_media.trash.restored' : 'hg_media.trash.purged';
            $this->addFlash('sonata_flash_success', $this->trashTranslator->trans($key, ['%count%' => $done]));
        }

        return $this->redirectToRoute('HgabkaMediaBundle_media_trash');
    }

    /**
     * The folders first, from the top: restoring a media or a subfolder first would bring back the folder above it
     * without what was deleted together with it.
     *
     * @param list<Folder|Media> $entries
     *
     * @return list<Folder|Media>
     */
    private function inRestoreOrder(array $entries): array
    {
        $rank = static fn (Folder|Media $entry): int => $entry instanceof Folder ? (int) $entry->getLevel() : PHP_INT_MAX;
        usort($entries, static fn (Folder|Media $a, Folder|Media $b) => $rank($a) <=> $rank($b));

        return $entries;
    }

    /**
     * @param array<mixed> $items "media-12", "folder-3"
     *
     * @return list<Folder|Media>
     */
    private function findSelected(array $items): array
    {
        $selected = [];
        foreach ($items as $item) {
            [$type, $id] = explode('-', (string) $item, 2) + [1 => '0'];
            $entity = $this->entityManager->find('folder' === $type ? Folder::class : Media::class, (int) $id);
            if (null !== $entity && $entity->isDeleted()) {
                $selected[] = $entity;
            }
        }

        return $selected;
    }

    /**
     * @throws RuntimeException
     */
    private function restore(Folder|Media $entry): void
    {
        if ($entry instanceof Media) {
            $this->restorer->restoreMedia($entry);

            return;
        }

        foreach ($this->restorer->restoreFolder($entry)['lost'] as $media) {
            $this->addFlash('sonata_flash_info', $this->trashTranslator->trans('hg_media.trash.lost', ['%name%' => $this->getName($media)]));
        }
    }

    private function getName(Folder|Media $entry): string
    {
        return (string) ($entry->getName() ?: ($entry instanceof Media ? $entry->getOriginalFilename() : $entry->getId()));
    }

    /**
     * Into the audit log of the logger bundle, if it is there.
     */
    private function log(string $action, Folder|Media $entry): void
    {
        $class = 'Hgabka\\LoggerBundle\\Event\\LogActionEvent';
        if (!class_exists($class)) {
            return;
        }

        $event = new $class();
        $event
            ->setType('hg_media.audit.' . $action)
            ->setParameters(['%name%' => $this->getName($entry), '%id%' => $entry->getId()])
            ->setObject($entry)
            ->setLogRequestData(false)
        ;
        /** @var object $event the logger bundle is optional */
        $this->dispatcher->dispatch($event, $class::EVENT_LOG);
    }
}
