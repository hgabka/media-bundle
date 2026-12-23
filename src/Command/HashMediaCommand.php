<?php

namespace Hgabka\MediaBundle\Command;

use Doctrine\ORM\EntityManagerInterface;
use Hgabka\MediaBundle\Entity\Media;
use Hgabka\MediaBundle\Helper\File\FileHandler;
use Hgabka\MediaBundle\Helper\MediaManager;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Exception\InvalidArgumentException;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Throwable;

#[AsCommand(name: 'hgabka:media:hash', description: 'Stores the content hash of the files which do not have one yet, to find duplicates')]
class HashMediaCommand extends Command
{
    public function __construct(private readonly EntityManagerInterface $em, private readonly MediaManager $mediaManager)
    {
        parent::__construct();
    }

    /**
     * @throws InvalidArgumentException
     */
    protected function configure(): void
    {
        $this->addOption('all', null, InputOption::VALUE_NONE, 'Recalculate the existing hashes too');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $where = 'm.deleted = false' . ($input->getOption('all') ? '' : ' AND m.contentHash IS NULL');
        $ids = $this->em->createQuery('SELECT m.id FROM ' . Media::class . ' m WHERE ' . $where . ' ORDER BY m.id')->getSingleColumnResult();

        // written by a query: saving the entity would change its modification date
        $update = $this->em->createQuery('UPDATE ' . Media::class . ' m SET m.contentHash = :hash WHERE m.id = :id');

        $done = 0;
        $missing = 0;
        foreach ($ids as $id) {
            $media = $this->em->find(Media::class, $id);
            $handler = null === $media ? null : $this->mediaManager->getHandler($media);
            // remote videos and the like have no file
            if (!$handler instanceof FileHandler) {
                continue;
            }

            try {
                $content = $handler->getOriginalFile($media)->getContent();
                $update->execute(['hash' => hash('sha256', $content), 'id' => $id]);
                ++$done;
            } catch (Throwable $e) {
                ++$missing;
                $output->writeln(sprintf('<comment>#%d %s: %s</comment>', $id, $media->getOriginalFilename(), $e->getMessage()), OutputInterface::VERBOSITY_VERBOSE);
            }

            unset($content);
            $this->em->clear();
        }

        $output->writeln(sprintf('<info>%d file(s) hashed.</info>', $done));
        if ($missing > 0) {
            $output->writeln(sprintf('<comment>%d file(s) could not be read (-v lists them).</comment>', $missing));
        }

        return Command::SUCCESS;
    }
}
