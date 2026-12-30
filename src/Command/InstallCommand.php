<?php

declare(strict_types=1);

namespace Rovexo\CbxSymfony\Command;

use Rovexo\CbxCore\Cbx;
use Rovexo\CbxCore\Framework\Runtime;
use Rovexo\CbxSymfony\Accounts\AccountStore;
use Rovexo\CbxSymfony\Host\HostConfig;
use Rovexo\CbxSymfony\Install\ConfigFiles;
use Rovexo\CbxSymfony\Start;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\ArrayInput;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\Routing\RouterInterface;

/**
 * `cbx:host:install` - everything CBX needs in this application, in the order it needs it:
 *
 *   0. in an application that has no route of CBX yet: `config/routes/cbx.yaml` and `config/packages/cbx.yaml`,
 *      where they are missing (Install\ConfigFiles; Symfony Flex writes the same two from the bundle's recipe)
 *   1. its folders, and its public files below the public folder (`cbx:host:link`)
 *   2. the bundle's own styles and scripts below `public/bundles/cbx`, where they are missing (Symfony's
 *      `assets:install`, which Composer runs in an application made from Symfony's skeleton - not in every one)
 *   3. the bundle's own tables for accounts and roles (CBX's updates ask for roles, so these come first)
 *   4. CBX's tables (`configbox:migrate`)
 *   5. the check whether the application gives CBX what it needs (`configbox:platform:check`)
 *
 * Changes nothing that is there already, so it can run with every deployment. The same command with the same
 * steps exists in CBX for Laravel.
 *
 * An application that names its own classes behind HostUsers, BackOfficeUsers and StaffRights does not need the
 * tables of step 3: `--no-accounts`.
 */
#[AsCommand(name: 'cbx:host:install', description: 'Sets CBX up in this application: folders, public files, tables, and the check')]
class InstallCommand extends Command
{
    /** A route every application with CBX has, whatever addresses it gave the shop */
    public const KNOWN_ROUTE = 'cbx_page';

    /**
     * @param string               $defaultLocale The application's own default locale (framework.default_locale), for the note
     * @param ConfigFiles|null     $configFiles   Writes the two config files; null: none are written
     * @param RouterInterface|null $router        Tells whether the application knows CBX's routes already
     */
    public function __construct(
        protected Start $start,
        protected HostConfig $config,
        protected string $defaultLocale = '',
        protected ?ConfigFiles $configFiles = null,
        protected ?RouterInterface $router = null,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->addOption('no-migrate', null, InputOption::VALUE_NONE, "Leaves CBX's tables as they are (run configbox:migrate yourself)");
        $this->addOption('no-accounts', null, InputOption::VALUE_NONE, "Makes no tables for accounts and roles: the application has its own");
        $this->addOption('no-config', null, InputOption::VALUE_NONE, 'Writes no files into the config folder of an application that has no route of CBX yet');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);

        if (!$input->getOption('no-config') && ($written = $this->writeConfigFiles()) !== []) {
            $io->success('Written into the config folder: ' . \implode(', ', $written) . '.');
            $io->note("The application reads them with its next start. In production: bin/console cache:clear, then this command again.");
        }

        if ($this->runCommand('cbx:host:link', [], $output) !== Command::SUCCESS) {
            return Command::FAILURE;
        }

        if (!$this->hasPublicFiles() && $this->runCommand('assets:install', ['target' => $this->config->publicDir], $output) !== Command::SUCCESS) {
            $io->warning("The bundle's styles and scripts are not below the public folder. Run bin/console assets:install.");
        }

        if (!$input->getOption('no-accounts')) {
            Runtime::applyUpdatesAtBoot(false);
            $this->start->cbx();

            $made = Cbx::get(AccountStore::class)->install();
            $io->success(($made === []) ? 'The tables for accounts and roles are there already.' : 'Made or renamed: ' . \implode(', ', $made) . '.');
        }

        if (!$input->getOption('no-migrate') && $this->runCommand('configbox:migrate', ['--no-interaction' => true], $output) !== Command::SUCCESS) {
            $io->error("CBX's tables are not up to date. See the message above, then run the command again.");

            return Command::FAILURE;
        }

        if ($this->runCommand('configbox:platform:check', [], $output) !== Command::SUCCESS) {
            return Command::FAILURE;
        }

        if (($note = $this->getLanguageNote()) !== '') {
            $io->note($note);
        }

        $io->writeln('Next: <info>bin/console cbx:account:create you@example.org --administrator</info>');

        return Command::SUCCESS;
    }

    /**
     * What an application is told whose own default locale is not the shop's main language. Nothing is wrong then:
     * a page of the shop without a language in its address is in the shop's main language (the routes say so), a
     * page of the application in the application's default. Most applications want the two to be the same.
     */
    public function getLanguageNote(): string
    {
        $main = $this->config->getMainLocale();

        if ($this->defaultLocale === '' || $this->defaultLocale === $main) {
            return '';
        }

        return \sprintf(
            "The application's default locale is '%s' (framework.default_locale), the shop's main language is '%s' (the first under cbx.languages). "
            . "Pages of the shop without a language in their address are in '%s', your own pages in '%s'. Set both to the same language unless you want it so.",
            $this->defaultLocale,
            $main,
            $main,
            $this->defaultLocale,
        );
    }

    /**
     * The two config files, for an application in which nothing of CBX is set up yet: one that knows a route of
     * CBX has its files, wherever and in whatever form it keeps them, and gets none.
     *
     * @return list<string> What was written, as paths below the config folder
     */
    protected function writeConfigFiles(): array
    {
        if ($this->configFiles === null || $this->router === null || $this->router->getRouteCollection()->get(static::KNOWN_ROUTE) !== null) {
            return [];
        }

        return $this->configFiles->writeMissing();
    }

    /**
     * Whether the bundle's own public files are where the pages ask for them (Twig's cbx_asset()).
     */
    protected function hasPublicFiles(): bool
    {
        return \is_file(\rtrim($this->config->publicDir, '/') . '/bundles/cbx/back-office.css');
    }

    /**
     * @param array<string, mixed> $arguments
     */
    protected function runCommand(string $name, array $arguments, OutputInterface $output): int
    {
        $command = $this->getApplication()?->find($name);

        if ($command === null) {
            return Command::FAILURE;
        }

        $input = new ArrayInput($arguments);
        $input->setInteractive(false);

        return $command->run($input, $output);
    }
}
