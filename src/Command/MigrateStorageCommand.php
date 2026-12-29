<?php

namespace Hgabka\MediaBundle\Command;

use Doctrine\ORM\EntityManagerInterface;
use Hgabka\MediaBundle\Entity\Media;
use Hgabka\MediaBundle\Helper\File\FileHandler;
use Hgabka\MediaBundle\Helper\MediaManager;
use Hgabka\MediaBundle\Storage\MediaStorage;
use Hgabka\MediaBundle\Usage\MediaReferenceFinder;
use Hgabka\MediaBundle\Usage\MediaTextRewriter;
use RuntimeException;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;
use Throwable;

#[AsCommand(name: 'hgabka:media:migrate-storage', description: 'Moves the files of the media between the local file system and Google Cloud Storage')]
class MigrateStorageCommand extends Command
{
    private const int CHUNK = 100;

    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly MediaManager $mediaManager,
        private readonly MediaStorage $storage,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addOption('to', null, InputOption::VALUE_REQUIRED, 'The new location: "gcs" or "local"')
            ->addOption('dry-run', null, InputOption::VALUE_NONE, 'Only lists what would be moved')
            ->addOption('delete-source', null, InputOption::VALUE_NONE, 'Deletes the moved files from their old place (they are kept without it)')
            ->addOption('no-rewrite', null, InputOption::VALUE_NONE, 'Leaves the addresses in the texts of the entities as they are')
            ->setHelp('The files are copied, checked, and only then is the location of the media changed. The command can be run again: the media which are at the target already are left out.');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $to = (string) $input->getOption('to');
        if (!in_array($to, Media::FILE_LOCATIONS, true)) {
            $io->error('The --to option must be "gcs" or "local".');

            return Command::INVALID;
        }

        $dryRun = (bool) $input->getOption('dry-run');
        $ids = array_column($this->em->createQueryBuilder()
            ->select('m.id')
            ->from(Media::class, 'm')
            ->where('m.location IN (:locations)')
            ->andWhere('m.removedFromFileSystem = :removed')
            ->setParameter('locations', array_values(array_diff(Media::FILE_LOCATIONS, [$to])))
            ->setParameter('removed', false)
            ->orderBy('m.id')
            ->getQuery()
            ->getScalarResult(), 'id');

        $moved = $failed = $rewritten = 0;
        foreach (array_chunk($ids, self::CHUNK) as $chunk) {
            $addresses = [];
            $sources = [];
            foreach ($this->em->getRepository(Media::class)->findBy(['id' => $chunk]) as $media) {
                $handler = $this->mediaManager->getHandler($media);
                if (!$handler instanceof FileHandler) {
                    continue;
                }

                if ($dryRun) {
                    $io->writeln(sprintf('#%d %s', $media->getId(), $media->getPath()));
                    ++$moved;

                    continue;
                }

                try {
                    $from = $media->getLocation();
                    $source = $handler->getFileSystemOfLocation($from, (bool) $media->isProtected());
                    $key = $this->copy($handler, $media, $to);
                } catch (Throwable $e) {
                    ++$failed;
                    $io->writeln(sprintf('<comment>#%d %s: %s</comment>', $media->getId(), $media->getPath(), $e->getMessage()));

                    continue;
                }

                $oldUrl = (string) $media->getUrl();
                $media->setLocation($to);
                // the address of a protected file and of a deleted one is not written into a text
                if (!$media->isProtected() && !$media->isDeleted()) {
                    $addresses[(int) $media->getId()] = [$media, $oldUrl];
                }
                $sources[] = [$source, $key];
                ++$moved;
            }

            if ($dryRun) {
                continue;
            }

            $this->em->flush();
            if (!$input->getOption('no-rewrite')) {
                $rewritten += $this->rewrite($addresses);
            }

            // only now: the media and the texts point to the new place
            if ($input->getOption('delete-source')) {
                foreach ($sources as [$source, $key]) {
                    $source->delete($key);
                }
            }

            $this->em->clear();
        }

        $io->success($dryRun
            ? sprintf('%d file(s) would be moved to "%s".', $moved, $to)
            : sprintf('%d file(s) moved to "%s", %d text(s) rewritten, %d file(s) failed.', $moved, $to, $rewritten, $failed));

        if ($moved > 0 && !$dryRun && $this->storage->getDefaultLocation() !== $to) {
            $io->note(sprintf('New files are still saved to "%s" (hgabka_media.storage.default).', $this->storage->getDefaultLocation()));
        }

        return $failed > 0 ? Command::FAILURE : Command::SUCCESS;
    }

    /**
     * @throws RuntimeException when the copy differs from the source
     *
     * @return string the name of the file in the file systems
     */
    private function copy(FileHandler $handler, Media $media, string $to): string
    {
        $protected = (bool) $media->isProtected();
        // the stored path, not the one made of the file name: a deleted file has been renamed
        $prefix = $protected ? (string) $handler->protectedMediaPath : (string) $handler->mediaPath;
        $path = (string) $media->getPath();
        $key = str_starts_with($path, $prefix) ? substr($path, strlen($prefix)) : ltrim($path, '/');

        $content = $handler->getFileSystemOfLocation($media->getLocation(), $protected)->read($key);
        $target = $handler->getFileSystemOfLocation($to, $protected);
        $target->write($key, $content, true);

        if ($target->size($key) !== strlen($content)) {
            throw new RuntimeException('The size of the copy differs from the size of the file.');
        }

        return $key;
    }

    /**
     * @param array<int, array{Media, string}> $addresses the media with their old addresses
     *
     * @return int the number of the changed entities
     */
    private function rewrite(array $addresses): int
    {
        if ([] === $addresses) {
            return 0;
        }

        $rewriter = new MediaTextRewriter($this->em);
        $changed = 0;
        foreach (new MediaReferenceFinder($this->em)->findMany(array_column($addresses, 0)) as [$entity, $ids]) {
            $done = $rewriter->rewrite($entity, static function (string $text) use ($addresses, $ids): string {
                foreach ($ids as $id) {
                    [$media, $oldUrl] = $addresses[$id];
                    $path = (string) $media->getPath();
                    $text = MediaTextRewriter::replaceAddress($text, $oldUrl, $path, (string) $media->getUrl(), $path);
                }

                return $text;
            });

            if ($done) {
                $this->em->persist($entity);
                ++$changed;
            }
        }

        $this->em->flush();

        return $changed;
    }
}
