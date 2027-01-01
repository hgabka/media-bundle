<?php

namespace Hgabka\MediaBundle\Command;

use Doctrine\ORM\EntityManagerInterface;
use Hgabka\MediaBundle\Entity\Folder;
use Hgabka\MediaBundle\Entity\Media;
use Hgabka\MediaBundle\Restore\MediaRestorer;
use RuntimeException;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

#[AsCommand(name: 'hgabka:media:restore', description: 'Restores a deleted media; without an id lists the deleted ones')]
class RestoreMediaCommand extends Command
{
    public function __construct(private readonly EntityManagerInterface $entityManager, private readonly MediaRestorer $restorer)
    {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addArgument('id', InputArgument::OPTIONAL, 'Id of the media')
            ->addOption('folder', null, InputOption::VALUE_REQUIRED, 'Restore into this folder (id) instead of the original one');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $repository = $this->entityManager->getRepository(Media::class);
        $id = $input->getArgument('id');

        if (null === $id) {
            foreach ($repository->findBy(['deleted' => true], ['deletedAt' => 'DESC']) as $media) {
                $output->writeln(sprintf('%d  %s  folder %d  %s', $media->getId(), $media->getDeletedAt()?->format('Y-m-d H:i') ?? '-', $media->getFolder()?->getId(), $media->getOriginalFilename()));
            }

            return Command::SUCCESS;
        }

        $media = $repository->find((int) $id);
        $folderId = $input->getOption('folder');
        $target = null === $folderId ? null : $this->entityManager->getRepository(Folder::class)->find((int) $folderId);
        if (null === $media || (null !== $folderId && null === $target)) {
            $output->writeln('<error>No such media or folder.</error>');

            return Command::FAILURE;
        }

        try {
            $folders = $this->restorer->restoreMedia($media, $target);
        } catch (RuntimeException $e) {
            $output->writeln(sprintf('<error>%s</error>', $e->getMessage()));

            return Command::FAILURE;
        }

        foreach ($folders as $folder) {
            $output->writeln(sprintf('Folder restored: %d', $folder->getId()));
        }
        $output->writeln(sprintf('Restored: %s', $media->getPath()));

        return Command::SUCCESS;
    }
}
