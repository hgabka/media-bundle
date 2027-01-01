<?php

namespace Hgabka\MediaBundle\Command;

use Doctrine\ORM\EntityManagerInterface;
use Hgabka\MediaBundle\Entity\Folder;
use Hgabka\MediaBundle\Restore\MediaRestorer;
use RuntimeException;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

#[AsCommand(name: 'hgabka:media:restore-folder', description: 'Restores a deleted folder with its content; without an id lists the deleted ones')]
class RestoreFolderCommand extends Command
{
    public function __construct(private readonly EntityManagerInterface $entityManager, private readonly MediaRestorer $restorer)
    {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addArgument('id', InputArgument::OPTIONAL, 'Id of the folder')
            ->addOption('all', null, InputOption::VALUE_NONE, 'Restore everything deleted inside it, not only what was deleted together with it');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $repository = $this->entityManager->getRepository(Folder::class);
        $id = $input->getArgument('id');

        if (null === $id) {
            foreach ($repository->findBy(['deleted' => true], ['deletedAt' => 'DESC']) as $folder) {
                $output->writeln(sprintf('%d  %s  parent %d  %s', $folder->getId(), $folder->getDeletedAt()?->format('Y-m-d H:i') ?? '-', $folder->getParent()?->getId(), $folder->getName()));
            }

            return Command::SUCCESS;
        }

        $folder = $repository->find((int) $id);
        if (null === $folder) {
            $output->writeln('<error>No such folder.</error>');

            return Command::FAILURE;
        }

        if (null === $folder->getDeletedAt() && !$input->getOption('all')) {
            $output->writeln('<comment>The time of the deletion is not known: only the folder is restored, use --all for its content.</comment>');
        }

        try {
            $result = $this->restorer->restoreFolder($folder, (bool) $input->getOption('all'));
        } catch (RuntimeException $e) {
            $output->writeln(sprintf('<error>%s</error>', $e->getMessage()));

            return Command::FAILURE;
        }

        $output->writeln(sprintf('Restored %d folders and %d media.', count($result['folders']), count($result['media'])));
        foreach ($result['lost'] as $media) {
            $output->writeln(sprintf('<comment>Not restored, the file is already removed: %d %s</comment>', $media->getId(), $media->getOriginalFilename()));
        }

        return Command::SUCCESS;
    }
}
