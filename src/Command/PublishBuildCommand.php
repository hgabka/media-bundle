<?php

namespace Hgabka\MediaBundle\Command;

use FilesystemIterator;
use Hgabka\MediaBundle\Storage\MediaStorage;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use SplFileInfo;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\Mime\MimeTypes;

#[AsCommand(name: 'hgabka:media:publish-build', description: 'Uploads the compiled assets (public/build) into the public bucket')]
class PublishBuildCommand extends Command
{
    /** read by the application from the disk, not by the browsers */
    private const array LOCAL_ONLY = ['manifest.json', 'entrypoints.json'];

    /** the types a browser is strict about, which cannot be told from the content */
    private const array TYPES = ['js' => 'text/javascript', 'mjs' => 'text/javascript', 'css' => 'text/css', 'json' => 'application/json', 'map' => 'application/json', 'svg' => 'image/svg+xml', 'woff' => 'font/woff', 'woff2' => 'font/woff2'];

    public function __construct(private readonly MediaStorage $storage, private readonly string $publicDir)
    {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addArgument('directory', InputArgument::OPTIONAL, 'Directory under public/', 'build')
            ->setHelp('The files need versioned names (Encore.enableVersioning()): they are cached for a year, and the ones which are in the bucket already are not uploaded again. Nothing is deleted, so the pages of the previous release keep working.');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $directory = trim((string) $input->getArgument('directory'), '/');
        $path = $this->publicDir . '/' . $directory;
        if (!is_dir($path)) {
            $io->error(sprintf('There is no "%s" directory.', $path));

            return Command::FAILURE;
        }

        $bucket = $this->storage->getBucket();
        // one listing instead of a request for every file
        $existing = [];
        foreach ($bucket->objects(['prefix' => $directory . '/']) as $object) {
            $existing[$object->name()] = $object->info()['md5Hash'] ?? null;
        }

        $uploaded = $skipped = 0;
        /** @var SplFileInfo $file */
        foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($path, FilesystemIterator::SKIP_DOTS)) as $file) {
            if (!$file->isFile() || in_array($file->getFilename(), self::LOCAL_ONLY, true)) {
                continue;
            }

            $name = $directory . str_replace('\\', '/', substr($file->getPathname(), strlen($path)));
            if (($existing[$name] ?? null) === base64_encode((string) md5_file($file->getPathname(), true))) {
                ++$skipped;

                continue;
            }

            $extension = strtolower($file->getExtension());
            $bucket->upload((string) file_get_contents($file->getPathname()), [
                'name' => $name,
                'metadata' => [
                    'contentType' => self::TYPES[$extension] ?? MimeTypes::getDefault()->getMimeTypes($extension)[0] ?? 'application/octet-stream',
                    'cacheControl' => 'public, max-age=31536000',
                ],
            ]);
            ++$uploaded;
        }

        $io->success(sprintf('%d file(s) uploaded to %s/%s, %d unchanged.', $uploaded, $this->storage->getPublicBaseUrl(), $directory, $skipped));

        return Command::SUCCESS;
    }
}
