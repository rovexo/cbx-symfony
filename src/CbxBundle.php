<?php

declare(strict_types=1);

namespace Rovexo\CbxSymfony;

use Rovexo\CbxSymfony\DependencyInjection\CbxCachePoolPass;
use Rovexo\CbxSymfony\DependencyInjection\CbxProfilerPass;
use Rovexo\CbxSymfony\DependencyInjection\CbxCommandLoaderPass;
use Rovexo\CbxSymfony\Doctrine\CbxTablesFilter;
use Rovexo\CbxSymfony\Http\PublicFiles;
use Rovexo\CbxSymfony\Log\CbxLog;
use Rovexo\CbxSymfony\Security\AccountAuthenticator;
use Rovexo\CbxSymfony\Support\Value;
use Symfony\Component\Config\Definition\Configurator\DefinitionConfigurator;
use Symfony\Component\DependencyInjection\Compiler\PassConfig;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\HttpKernel\Bundle\AbstractBundle;
use Symfony\Component\Routing\RequestContext;
use Twig\Environment;

use function Symfony\Component\DependencyInjection\Loader\Configurator\service;
use function Symfony\Component\DependencyInjection\Loader\Configurator\service_locator;
use Rovexo\CbxSymfony\Security\FormToken;
use Rovexo\CbxSymfony\Security\Passwords;

/**
 * CBX inside a Symfony application.
 *
 * The bundle is the host of CBX (`Rovexo\CbxCore\Framework\Platform\Host`): it says where the folders are, writes
 * and reads the addresses, tells who is signed in, sends the mail and puts CBX's pages into the application's
 * layout. CBX itself is the package `rovexo/cbx-lib` and is not changed for it.
 *
 * Configuration: `config/packages/cbx.yaml`, described in docs/configuration.md of this bundle.
 */
class CbxBundle extends AbstractBundle
{
    /** The version of CBX this bundle belongs to: the two are released together */
    public const VERSION = '4.2.1';

    protected string $extensionAlias = 'cbx';

    public function configure(DefinitionConfigurator $definition): void
    {
        $definition->import('../config/definition.php');
    }

    /**
     * @param array<string, mixed> $config
     */
    public function loadExtension(array $config, ContainerConfigurator $container, ContainerBuilder $builder): void
    {
        $componentDir = Value::text($builder->resolveEnvPlaceholders($config['component_dir'], true));

        // The classes of the bundle implement interfaces of CBX, and Symfony reads them while it builds its container
        ComponentLoader::load($componentDir);

        $languages = \is_array($config['languages']) ? $config['languages'] : [];
        $locales = \array_keys($languages);

        $container->parameters()
            // What cbx.database_url is while the application has no DATABASE_URL (config/definition.php)
            ->set('cbx.database_url_missing', '')
            ->set('cbx.component_dir', $config['component_dir'])
            ->set('cbx.storefront_path', '/' . \trim(Value::text($config['storefront_path']), '/'))
            ->set('cbx.back_office_path', '/' . \trim(Value::text($config['back_office_path']), '/'))
            ->set('cbx.locales', $locales)
            ->set('cbx.main_locale', (string) ($locales[0] ?? 'en'))
            // Every language but the first has its code in front of the address: /de/shop
            ->set('cbx.locale_pattern', \implode('|', \array_map(static fn (int|string $locale): string => \preg_quote((string) $locale, '#'), \array_slice($locales, 1)) ?: ['-']))
            ->set('cbx.layout', $config['layout'])
            ->set('cbx.cache_pool', Value::text($config['cache_pool']));

        $container->import('../config/services.php');

        // What the host's classes may ask of Symfony (Host\SymfonyServices): the few services they need, and
        // those of the application's own that cbx.application_services names
        $forHost = [
            RequestStack::class => service('request_stack'),
            RequestContext::class => service('router.request_context'),
            Environment::class => service('twig'),
            CbxLog::class => service('cbx.log'),
            // Only where the application has them
            'security.token_storage' => service('security.token_storage')->ignoreOnInvalid(),
            'mailer' => service('mailer.mailer')->ignoreOnInvalid(),
            // For the addresses of CBX's public files (Host\SymfonyPaths)
            PublicFiles::class => service('cbx.public_files'),
            // For the application's token in CBX's forms (Host\SymfonyCsrf) and the accounts' passwords
            FormToken::class => service('cbx.form_token'),
            Passwords::class => service('cbx.passwords'),
            // For CBX's links (Host\SymfonyUrls)
            'router' => service('router')->ignoreOnInvalid(),
            // For CBX's events (Host\SymfonyHostEvents)
            'event_dispatcher' => service('event_dispatcher')->ignoreOnInvalid(),
        ];

        // CBX's cache in a pool of the application: the pool, and Symfony's locks. A pool that is not there, or
        // locks that are not, stop the container with a message that names the setting (not ignoreOnInvalid).
        $cachePool = Value::text($config['cache_pool']);

        if ($cachePool !== '') {
            $forHost[$cachePool] = service($cachePool);
            $forHost['lock.factory'] = service('lock.factory');
        }

        foreach (\is_array($config['application_services']) ? $config['application_services'] : [] as $id) {
            $forHost[Value::text($id)] ??= service(Value::text($id));
        }

        $container->services()->get('cbx.host')->arg('$symfony', service_locator($forHost));

        // The authenticator belongs to a firewall: Security's classes may be installed (another package brought
        // them) without the application having its bundle, and then there is no token storage to hand it
        $bundles = $builder->hasParameter('kernel.bundles') ? $builder->getParameter('kernel.bundles') : [];

        if (!\is_array($bundles) || !isset($bundles['SecurityBundle'])) {
            $container->services()->remove('cbx.security.account_authenticator');
            $container->services()->remove(AccountAuthenticator::class);
        }

        if ($config['doctrine_schema_filter'] !== true) {
            $container->services()->remove('cbx.doctrine.tables_filter');
            $container->services()->remove(CbxTablesFilter::class);
        }

        $hostConfig = $container->services()->get('cbx.host_config');

        // One by one: args() would take away what config/services.php has set
        foreach ([
            '$componentDir' => $config['component_dir'],
            '$customizationDir' => $config['customization_dir'],
            '$dataDir' => $config['data_dir'],
            '$workDir' => $config['work_dir'],
            '$publicDir' => $config['public_dir'],
            '$publicPath' => \trim(Value::text($config['public_path']), '/'),
            '$storefrontPath' => '/' . \trim(Value::text($config['storefront_path']), '/'),
            '$backOfficePath' => '/' . \trim(Value::text($config['back_office_path']), '/'),
            '$languages' => $languages,
            '$siteName' => $config['site_name'],
            '$databaseUrl' => $config['database_url'],
            '$tablePrefix' => $config['table_prefix'],
            '$layout' => $config['layout'],
            '$services' => $config['services'],
            '$backOfficeLayout' => $config['back_office_layout'],
            '$backOfficeFrame' => $config['back_office_frame'],
            '$accountSecurity' => $config['account_security'],
            '$installationUrl' => Value::text($config['installation_url']),
            '$privacyPolicyRoute' => Value::text($config['privacy_policy_route']),
            '$readableAddresses' => $config['readable_addresses'],
            '$layoutBreadcrumb' => $config['layout_breadcrumb'],
            '$mailFromAddress' => $config['mail_from_address'],
            '$mailFromName' => $config['mail_from_name'],
            '$logFiles' => $config['log_files'],
            '$cachePool' => Value::text($config['cache_pool']),
            '$databaseTls' => $config['database_tls'],
            '$storefrontPaths' => $config['storefront_paths'],
        ] as $name => $value) {
            $hostConfig->arg($name, $value);
        }
    }

    public function boot(): void
    {
        // Makes the classes of CBX known and starts nothing: CBX starts when a page or a command needs it
        ComponentLoader::load(Value::text($this->container?->getParameter('cbx.component_dir')));
    }

    public function build(ContainerBuilder $container): void
    {
        parent::build($container);

        // After the framework's own pass, which makes the console's loader of commands
        $container->addCompilerPass(new CbxCommandLoaderPass(), PassConfig::TYPE_BEFORE_REMOVING, -16);

        // Before the container looks for what is missing: its message would name a service, not the setting
        $container->addCompilerPass(new CbxCachePoolPass(), PassConfig::TYPE_BEFORE_OPTIMIZATION, -32);
        $container->addCompilerPass(new CbxProfilerPass(), PassConfig::TYPE_BEFORE_OPTIMIZATION, -32);
    }
}
