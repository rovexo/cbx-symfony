<?php

declare(strict_types=1);

namespace Rovexo\CbxSymfony\Command;

use Rovexo\CbxSymfony\Host\HostConfig;
use Rovexo\CbxSymfony\Host\SymfonyHost;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\Filesystem\Filesystem;

/**
 * `cbx:host:link` - makes CBX's folders and links what a browser may fetch into the public folder.
 *
 * Symfony serves `public/` alone, and CBX's files are elsewhere: its scripts and styles in the package, the store's
 * pictures in the data folder. Five links below `public/cbx` lead to them, and to nothing else: the private halves
 * of the data folders, the cache and the logs stay out of reach.
 *
 * Run it once after installing. The link to the customization folder's `assets` is made at once, also before a store
 * has that folder: its styles and scripts are served from the moment they are written. It starts nothing of CBX and
 * needs no database.
 */
#[AsCommand(name: 'cbx:host:link', description: "Makes CBX's folders and links its public files into the public folder")]
class LinkCommand extends Command
{
    /** Links that are made although their folder is not there yet: a store writes it later, and nobody runs this again */
    protected const MAY_COME_LATER = ['customization/assets'];

    public function __construct(protected HostConfig $config, protected SymfonyHost $host, protected Filesystem $files = new Filesystem())
    {
        parent::__construct();
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $data = \rtrim($this->config->dataDir, '/');
        $work = \rtrim($this->config->workDir, '/');

        $this->files->mkdir([
            $work . '/cache',
            $work . '/tmp',
            $work . '/logs',
            $data . '/store/public',
            $data . '/store/private/settings',
            $data . '/customer/public',
            $data . '/customer/private',
        ]);

        $publicDir = \rtrim($this->config->publicDir, '/') . '/' . $this->config->publicPath;
        $rows = [];

        foreach ($this->getLinks() as $name => $target) {
            $link = $publicDir . '/' . $name;

            if (!\is_dir($target) && !\in_array($name, static::MAY_COME_LATER, true)) {
                $rows[] = [$this->config->publicPath . '/' . $name, $target, 'not there yet'];

                continue;
            }

            $this->files->mkdir(\dirname($link));

            // Relative, so that the links hold when the application is moved or mounted under another path
            $relative = \rtrim($this->files->makePathRelative($target, \dirname($link)), '/');

            if (\is_link($link) && \readlink($link) === $relative) {
                $rows[] = [$this->config->publicPath . '/' . $name, $target, 'linked'];

                continue;
            }

            if (\file_exists($link) && !\is_link($link)) {
                $io->error($link . ' exists and is no link. Move it away and run the command again.');

                return Command::FAILURE;
            }

            $this->files->remove($link);
            \symlink($relative, $link);
            $rows[] = [$this->config->publicPath . '/' . $name, $target, \is_dir($target) ? 'linked now' : 'linked now, the folder comes later'];
        }

        $io->table(['In the public folder', 'Leads to', ''], $rows);

        return Command::SUCCESS;
    }

    /**
     * @return array<string, string> The name below the public folder's `cbx` => the folder it leads to
     */
    protected function getLinks(): array
    {
        $data = \rtrim($this->config->dataDir, '/');

        return [
            'assets' => \rtrim($this->config->componentDir, '/') . '/assets',
            // The pictures of the help panel beside CBX's screens: this one folder of the component's docs, no other
            'docs/admin-guide' => \rtrim($this->config->componentDir, '/') . '/docs/admin-guide',
            'store/public' => $data . '/store/public',
            'customer/public' => $data . '/customer/public',
            'customization/assets' => $this->host->getCustomizationDir() . '/assets',
        ];
    }
}
