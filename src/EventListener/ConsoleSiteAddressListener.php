<?php

declare(strict_types=1);

namespace Rovexo\CbxSymfony\EventListener;

use Symfony\Component\Console\Event\ConsoleCommandEvent;
use Symfony\Component\Console\Exception\ExceptionInterface;
use Symfony\Component\Console\Exception\InvalidOptionException;
use Symfony\Component\Console\Input\InputDefinition;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Routing\RequestContext;

/**
 * `--live-site=https://www.example.com` on the console: the website's address for this one run.
 *
 * The console has no request to read the address from. It is `DEFAULT_URI` of the application as a rule; CBX's
 * commands and their messages name this option on every platform (a link in a mail of `cbx:signin:reset`, the
 * API's description for another address), so it works here as well and counts before `DEFAULT_URI`.
 */
class ConsoleSiteAddressListener
{
    public const OPTION = 'live-site';

    public function __construct(protected RequestContext $context)
    {
    }

    /**
     * Every command takes the option: CBX's commands have it from the start (CbxCommandLoader), so their help names
     * it; the application's get it when they run (onCommand()).
     */
    public static function addOptionTo(InputDefinition $definition): void
    {
        if (!$definition->hasOption(static::OPTION)) {
            $definition->addOption(new InputOption(
                static::OPTION,
                null,
                InputOption::VALUE_REQUIRED,
                "CBX: the website's address for this run (https://www.example.com), in place of DEFAULT_URI"
            ));
        }
    }

    public function onCommand(ConsoleCommandEvent $event): void
    {
        $input = $event->getInput();
        $command = $event->getCommand();

        // The console has bound the input before this event and left what it did not know for the listeners
        if ($command !== null && !$command->getNativeDefinition()->hasOption(static::OPTION)) {
            // Into the command's own definition: the one it runs with is put together anew from that and the console's
            static::addOptionTo($command->getNativeDefinition());

            try {
                $command->mergeApplicationDefinition();
                $input->bind($command->getDefinition());
            } catch (ExceptionInterface) {
                // What else is wrong with the input, the command says itself when it runs
            }
        }

        $address = $input->hasOption(static::OPTION) ? $input->getOption(static::OPTION) : null;

        if (!\is_string($address) || $address === '') {
            return;
        }

        $parts = \parse_url($address);
        $scheme = \strtolower((string) ($parts['scheme'] ?? ''));
        $host = (string) ($parts['host'] ?? '');

        if ($parts === false || !\in_array($scheme, ['http', 'https'], true) || $host === '') {
            throw new InvalidOptionException('--' . static::OPTION . ' needs an address like https://www.example.com, got "' . $address . '".');
        }

        $this->context->setScheme($scheme);
        $this->context->setHost($host);
        $this->context->setBaseUrl(\rtrim((string) ($parts['path'] ?? ''), '/'));

        if (isset($parts['port'])) {
            ($scheme === 'https') ? $this->context->setHttpsPort($parts['port']) : $this->context->setHttpPort($parts['port']);
        }
    }
}
