<?php

declare(strict_types=1);

namespace Rovexo\CbxSymfony\Host;

use Rovexo\CbxCore\Framework\Cache\CacheStore;
use Rovexo\CbxCore\Framework\Platform\HostEvents;
use Rovexo\CbxCore\Framework\Platform\HostLog;
use Rovexo\CbxSymfony\Cache\SymfonyCacheStore;
use Psr\Container\ContainerInterface;
use Rovexo\CbxCore\Framework\Console\CommandLine;
use Rovexo\CbxCore\Framework\Http\CollectedCookies;
use Rovexo\CbxCore\Framework\Http\CollectedHead;
use Rovexo\CbxCore\Framework\Http\Cookies;
use Rovexo\CbxCore\Framework\Http\ResponseDelivery;
use Rovexo\CbxCore\Framework\Platform\AccountSecurity;
use Rovexo\CbxCore\Framework\Platform\BackOfficeMenu;
use Rovexo\CbxCore\Framework\Platform\BackOfficeUsers;
use Rovexo\CbxCore\Framework\Platform\Csrf;
use Rovexo\CbxCore\Framework\Platform\DatabaseAccess;
use Rovexo\CbxCore\Framework\Platform\Document;
use Rovexo\CbxCore\Framework\Platform\ErrorHandling;
use Rovexo\CbxCore\Framework\Platform\Host;
use Rovexo\CbxCore\Framework\Platform\HostSettings;
use Rovexo\CbxCore\Framework\Platform\HostUsers;
use Rovexo\CbxCore\Framework\Platform\Languages;
use Rovexo\CbxCore\Framework\Platform\Mailer;
use Rovexo\CbxCore\Framework\Platform\Messages;
use Rovexo\CbxCore\Framework\Platform\Paths;
use Rovexo\CbxCore\Framework\Platform\ResponseHead;
use Rovexo\CbxCore\Framework\Platform\StaffRights;
use Rovexo\CbxCore\Framework\Platform\Standalone\StandalonePage;
use Rovexo\CbxCore\Framework\Platform\Standalone\StandaloneSettings;
use Rovexo\CbxCore\Framework\Platform\Urls;
use Rovexo\CbxSymfony\Accounts\AccountEvents;
use Rovexo\CbxSymfony\Accounts\AccountStore;
use Rovexo\CbxSymfony\Accounts\RoleBook;
use Rovexo\CbxSymfony\Accounts\SignedIn;
use Rovexo\CbxSymfony\Log\CbxLog;
use Rovexo\CbxSymfony\Security\Passwords;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\Routing\RequestContext;
use Twig\Environment;

/**
 * Symfony as the host of CBX: who it is, and the class behind each contract.
 *
 * CBX makes the classes named here itself and fills their constructors, so they may ask for contracts of CBX and
 * for each other. What they need of Symfony is handed in under its own name, by a function that asks Symfony's
 * container when it is first needed: the two containers stay apart.
 *
 * A store replaces one of these classes with its own under `CbxCustom\Framework\Platform\<Contract>`.
 */
class SymfonyHost implements Host
{
    /**
     * @param ContainerInterface $symfony What the host's classes need of Symfony, by class name (config/services.php)
     */
    public function __construct(protected HostConfig $config, protected ContainerInterface $symfony)
    {
    }

    public function getName(): string
    {
        return 'symfony';
    }

    public function getContractsVersion(): int
    {
        // As a number: CBX compares it with the version of the contracts it has itself
        return 1;
    }

    public function getCustomizationDir(): string
    {
        return \rtrim($this->config->customizationDir, '/');
    }

    /**
     * CBX's cache in a pool of the application, where `cbx.cache_pool` names one; else CBX keeps its files.
     *
     * @return array<class-string, class-string>
     */
    protected function getCacheServices(): array
    {
        return ($this->config->cachePool === '') ? [] : [CacheStore::class => SymfonyCacheStore::class];
    }

    public function getServices(): array
    {
        // What the application names in `cbx.services` takes the place of the bundle's own class
        return $this->config->services + $this->getCacheServices() + [
            // The host's own, for the classes below
            HostConfig::class => fn (): HostConfig => $this->config,
            StandaloneSettings::class => $this->getSettings(...),
            RequestStack::class => fn (): object => $this->fromSymfony(RequestStack::class),
            RequestContext::class => fn (): object => $this->fromSymfony(RequestContext::class),
            Environment::class => fn (): object => $this->fromSymfony(Environment::class),
            SymfonyServices::class => fn (): SymfonyServices => new SymfonyServices($this->symfony),
            CbxLog::class => fn (): object => $this->fromSymfony(CbxLog::class),
            Passwords::class => fn (): object => $this->fromSymfony(Passwords::class),
            StandalonePage::class => StandalonePage::class,

            // Without these seven CBX does not start
            Paths::class => SymfonyPaths::class,
            Urls::class => SymfonyUrls::class,
            Languages::class => SymfonyLanguages::class,
            HostSettings::class => SymfonyHostSettings::class,
            DatabaseAccess::class => SymfonyDatabaseAccess::class,
            ResponseHead::class => CollectedHead::class,
            ResponseDelivery::class => SymfonyDelivery::class,

            // The application sends the response, so CBX's cookies are collected for it (SymfonyDelivery)
            Cookies::class => CollectedCookies::class,

            // The page around a view, what the next page tells the visitor, errors in CBX's log
            Document::class => SymfonyDocument::class,
            PageTrail::class => PageTrail::class,
            Messages::class => SymfonyMessages::class,
            ErrorHandling::class => SymfonyErrorHandling::class,

            // CBX's events to Symfony's event dispatcher, its log lines to the application's logger
            HostEvents::class => SymfonyHostEvents::class,
            Csrf::class => SymfonyCsrf::class,
            HostLog::class => SymfonyHostLog::class,

            // Accounts, staff and their rights: the bundle's own tables, for an application without accounts
            AccountStore::class => AccountStore::class,
            RoleBook::class => RoleBook::class,
            AccountEvents::class => AccountEvents::class,
            SignedIn::class => SignedIn::class,
            HostUsers::class => SymfonyHostUsers::class,
            BackOfficeUsers::class => SymfonyBackOfficeUsers::class,
            BackOfficeMenu::class => SymfonyBackOfficeMenu::class,
            StaffRights::class => SymfonyStaffRights::class,
            // Second sign-in step, backup codes and passkeys: in CBX's own store
            AccountSecurity::class => SymfonyAccountSecurity::class,
            // Mail goes out through the application's mailer
            Mailer::class => SymfonyMailer::class,
            // How the console is called, in what CBX tells people to type
            CommandLine::class => fn (): CommandLine => $this->getCommandLine(),
        ];
    }

    public function start(): void
    {
    }

    public function getCommandLine(): CommandLine
    {
        return new CommandLine('php bin/console', [PHP_BINARY, $this->config->projectDir . '/bin/console'], $this->config->projectDir);
    }

    /**
     * What the host's classes need of Symfony, by its class name (config/services.php).
     *
     * @template T of object
     * @param class-string<T> $class
     * @return T
     */
    protected function fromSymfony(string $class): object
    {
        $service = $this->symfony->get($class);

        if (!$service instanceof $class) {
            throw new \LogicException('What Symfony has for CBX under ' . $class . ' is not one: ' . \get_debug_type($service) . '.');
        }

        return $service;
    }

    /**
     * For the classes of CBX's own example host that this one still builds on (SymfonyPaths, SymfonyUrls,
     * SymfonyHostSettings, SymfonyDocument extend them).
     */
    protected function getSettings(): StandaloneSettings
    {
        return new StandaloneSettings(
            rootDir: \rtrim($this->config->workDir, '/'),
            componentDir: \rtrim($this->config->componentDir, '/'),
            entryPath: $this->config->storefrontPath,
            siteName: $this->config->siteName,
            customizationDir: $this->getCustomizationDir(),
            secret: $this->config->secret,
            debug: $this->config->debug,
        );
    }
}
