<?php

namespace Hgabka\MediaBundle\Command;

use DateTimeImmutable;
use Doctrine\ORM\EntityManagerInterface;
use Hgabka\MediaBundle\Entity\Media;
use Hgabka\MediaBundle\Helper\File\FileHandler;
use Hgabka\MediaBundle\Helper\MediaManager;
use Hgabka\MediaBundle\Repository\MediaRepository;
use Hgabka\UtilsBundle\Attribute\AsCronJob;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Exception\InvalidArgumentException;
use Symfony\Component\Console\Exception\RuntimeException;
use Symfony\Component\Console\Helper\QuestionHelper;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Question\ConfirmationQuestion;
use Throwable;

#[AsCommand(name: 'hgabka:media:clean-deleted-media', description: 'Removes the files of the media deleted longer ago than the retention time', hidden: false)]
#[AsCronJob(schedule: '50 3 * * *', options: '--force', description: 'hg_media.cron.clean_deleted', title: 'hg_media.cron.clean_deleted_title')]
class CleanDeletedMediaCommand extends Command
{
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly MediaManager $mediaManager,
        private readonly int $retentionDays,
    ) {
        parent::__construct();
    }

    /**
     * @throws InvalidArgumentException
     */
    protected function configure(): void
    {
        $this
            ->setHelp(
                'The <info>hgabka:media:clean-deleted-media</info> command removes the files of the media deleted longer ago than <info>hgabka_media.deleted_media_retention_days</info> (0: never).'
            )
            ->addOption(
                'force',
                'f',
                InputOption::VALUE_NONE,
                'If set does not prompt the user if he is certain he wants to remove Media'
            );
    }

    /**
     * @throws InvalidArgumentException
     * @throws RuntimeException
     */
    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        if (0 === $this->retentionDays) {
            $output->writeln('The retention time is 0 (hgabka_media.deleted_media_retention_days), nothing is removed.');

            return Command::SUCCESS;
        }

        if (true !== $input->getOption('force')) {
            $helper = new QuestionHelper();
            $question = new ConfirmationQuestion(sprintf('<question>Are you sure you want to remove the files of the media deleted more than %d days ago?</question> ', $this->retentionDays), false);

            if (!$helper->ask($input, $output, $question)) {
                return Command::SUCCESS;
            }
        }

        /** @var MediaRepository $repository */
        $repository = $this->entityManager->getRepository(Media::class);
        $now = new DateTimeImmutable();
        $limit = $now->modify(sprintf('-%d days', $this->retentionDays));
        $removed = 0;
        $failed = 0;

        foreach ($repository->findAllDeleted() as $media) {
            // deleted before the time was recorded: the time starts now
            if (null === $media->getDeletedAt()) {
                $media->setDeletedAt($now)->setRemovedFromFileSystem(false);

                continue;
            }

            if ($media->getDeletedAt() > $limit) {
                continue;
            }

            try {
                $handler = $this->mediaManager->getHandler($media);
                if ($handler instanceof FileHandler && $repository->isUrlInUse($handler->getFileUrls($media))) {
                    // the file belongs to another media too, it stays
                    $media->setRemovedFromFileSystem(true);

                    continue;
                }

                $this->mediaManager->removeMedia($media);
                ++$removed;
            } catch (Throwable $e) {
                ++$failed;
                $output->writeln(sprintf('<error>Media %d: %s</error>', $media->getId(), $e->getMessage()));
            }
        }

        $this->entityManager->flush();
        $output->writeln(sprintf('Removed the files of %d media, %d failed.', $removed, $failed));

        return 0 === $failed ? Command::SUCCESS : Command::FAILURE;
    }
}
