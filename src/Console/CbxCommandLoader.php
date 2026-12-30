<?php

declare(strict_types=1);

namespace Rovexo\CbxSymfony\Console;

use Rovexo\CbxCore\Cbx;
use Rovexo\CbxCore\Framework\Console\Symfony\SymfonyCommands;
use Rovexo\CbxSymfony\ComponentLoader;
use Rovexo\CbxSymfony\EventListener\ConsoleSiteAddressListener;
use Rovexo\CbxSymfony\Host\SymfonyHost;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\CommandLoader\CommandLoaderInterface;

/**
 * The commands of CBX in `bin/console`, under the names they have on every platform (`configbox:migrate`), next to
 * the application's own.
 *
 * CBX's commands are not services: which ones there are is known when the console runs (the component's, and the
 * customization folder's), not when the container is built. So they are handed to the console through its
 * loader of commands, in front of the application's (CbxCommandLoaderPass puts this class there). Making them
 * reads their descriptions and does not start CBX.
 */
class CbxCommandLoader implements CommandLoaderInterface
{
    /** @var array<string, Command>|null By name and by alias */
    protected ?array $commands = null;

    public function __construct(
        protected CommandLoaderInterface $applicationsCommands,
        protected SymfonyHost $host,
    ) {
    }

    public function get(string $name): Command
    {
        return $this->getCommands()[$name] ?? $this->applicationsCommands->get($name);
    }

    public function has(string $name): bool
    {
        return isset($this->getCommands()[$name]) || $this->applicationsCommands->has($name);
    }

    /**
     * @return list<string>
     */
    public function getNames(): array
    {
        return \array_values(\array_unique([...\array_map('strval', \array_keys($this->getCommands())), ...$this->applicationsCommands->getNames()]));
    }

    /**
     * @return array<string, Command>
     */
    protected function getCommands(): array
    {
        if ($this->commands !== null) {
            return $this->commands;
        }

        $this->commands = [];

        if (!ComponentLoader::isLoaded()) {
            return $this->commands;
        }

        $host = $this->host;
        $commands = new SymfonyCommands($host->getCustomizationDir(), static fn () => Cbx::boot($host), $host->getCommandLine());
        $argv = $_SERVER['argv'] ?? [];

        foreach ($commands->getAllFor(\is_array($argv) ? $argv : []) as $command) {
            // The website's address for one run, as CBX's commands name it on every platform: in their help as well
            ConsoleSiteAddressListener::addOptionTo($command->getDefinition());

            foreach ([$command->getName(), ...$command->getAliases()] as $name) {
                if (\is_string($name) && $name !== '') {
                    $this->commands[$name] = $command;
                }
            }
        }

        return $this->commands;
    }
}
