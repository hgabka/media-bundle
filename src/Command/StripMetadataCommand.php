<?php

namespace Hgabka\MediaBundle\Command;

use Doctrine\ORM\EntityManagerInterface;
use Hgabka\MediaBundle\Entity\Media;
use Hgabka\MediaBundle\Helper\File\FileHandler;
use Hgabka\MediaBundle\Helper\Image\ImageMetadataStripper;
use Hgabka\MediaBundle\Helper\MediaManager;
use RuntimeException;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;
use Throwable;

#[AsCommand(name: 'hgabka:media:strip-metadata', description: 'Removes the metadata of the stored images without changing their pixels')]
class StripMetadataCommand extends Command
{
    private const int CHUNK = 100;

    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly MediaManager $mediaManager,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addOption('force', null, InputOption::VALUE_NONE, 'Rewrites the files; without it they are only counted')
            ->addOption('backup-dir', null, InputOption::VALUE_REQUIRED, 'A local directory for the originals of the rewritten files (required with --force)')
            ->addOption('min-bytes', null, InputOption::VALUE_REQUIRED, 'Leaves a file alone if it would shrink by less than this', '1024')
            ->setHelp('The JPEG and PNG files of the media are read and written through their storage, local or Google Cloud Storage. The colour profile and the orientation are kept. The size and the content hash of the media are updated.');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $force = (bool) $input->getOption('force');
        $backupDir = rtrim((string) $input->getOption('backup-dir'), '/');
        $minBytes = max(1, (int) $input->getOption('min-bytes'));
        if ($force && '' === $backupDir) {
            $io->error('--force needs --backup-dir.');

            return Command::INVALID;
        }

        $ids = array_column($this->em->createQueryBuilder()
            ->select('m.id')
            ->from(Media::class, 'm')
            ->where('m.contentType IN (:types)')
            ->andWhere('m.location IN (:locations)')
            ->andWhere('m.removedFromFileSystem = :removed')
            ->setParameter('types', ['image/jpeg', 'image/pjpeg', 'image/png'])
            ->setParameter('locations', Media::FILE_LOCATIONS)
            ->setParameter('removed', false)
            ->orderBy('m.id')
            ->getQuery()
            ->getScalarResult(), 'id');

        $checked = $changed = $saved = $failed = 0;
        foreach (array_chunk($ids, self::CHUNK) as $chunk) {
            foreach ($this->em->getRepository(Media::class)->findBy(['id' => $chunk]) as $media) {
                $handler = $this->mediaManager->getHandler($media);
                if (!$handler instanceof FileHandler) {
                    continue;
                }

                ++$checked;

                try {
                    $gain = $this->stripMedia($handler, $media, $force ? $backupDir : null, $minBytes);
                    if ($gain > 0) {
                        ++$changed;
                        $saved += $gain;
                    }
                } catch (Throwable $e) {
                    ++$failed;
                    $io->writeln(sprintf('<comment>#%d %s: %s</comment>', $media->getId(), $media->getPath(), $e->getMessage()));
                }
            }

            if ($force) {
                $this->em->flush();
            }
            $this->em->clear();
        }

        $io->success(sprintf(
            '%d image(s) checked, %d %s, %.1f MB %s, %d failed.',
            $checked,
            $changed,
            $force ? 'rewritten' : 'would be rewritten',
            $saved / 1048576,
            $force ? 'saved' : 'to save',
            $failed,
        ));

        return $failed > 0 ? Command::FAILURE : Command::SUCCESS;
    }

    /**
     * @param ?string $backupDir without it nothing is written, the gain is only measured
     *
     * @throws RuntimeException when the original cannot be saved
     *
     * @return int the number of the saved bytes, 0 if the file is left alone
     */
    private function stripMedia(FileHandler $handler, Media $media, ?string $backupDir, int $minBytes): int
    {
        $protected = (bool) $media->isProtected();
        // the stored path, not the one made of the file name: a deleted file has been renamed
        $prefix = $protected ? (string) $handler->protectedMediaPath : (string) $handler->mediaPath;
        $path = (string) $media->getPath();
        $key = str_starts_with($path, $prefix) ? substr($path, strlen($prefix)) : ltrim($path, '/');
        $fileSystem = $handler->getFileSystemOfLocation($media->getLocation(), $protected);

        $content = $fileSystem->read($key);
        $stripped = new ImageMetadataStripper()->strip($content);
        $gain = strlen($content) - strlen($stripped);
        if ($gain < $minBytes) {
            return 0;
        }

        if (null !== $backupDir) {
            $this->backUp($backupDir . '/' . $media->getLocation() . '/' . ($protected ? 'protected' : 'public') . '/' . $key, $content);
            $fileSystem->write($key, $stripped, true);
            $media->setFileSize(strlen($stripped));
            $media->setContentHash(hash('sha256', $stripped));
        }

        return $gain;
    }

    /**
     * @throws RuntimeException when the original cannot be saved
     */
    private function backUp(string $file, string $content): void
    {
        if (!is_dir(dirname($file)) && !@mkdir(dirname($file), 0o775, true)) {
            throw new RuntimeException('The backup directory cannot be created.');
        }

        // an earlier backup is the real original: it is never overwritten
        if (!is_file($file) && strlen($content) !== @file_put_contents($file, $content)) {
            throw new RuntimeException('The original cannot be backed up.');
        }
    }
}
