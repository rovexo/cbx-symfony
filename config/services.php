<?php

declare(strict_types=1);

use Rovexo\CbxCore\Framework\Http\EndpointAddresses;
use Rovexo\CbxSymfony\Cache\CbxCacheClearer;
use Rovexo\CbxSymfony\Command\AccountCreateCommand;
use Rovexo\CbxSymfony\Command\InstallCommand;
use Rovexo\CbxSymfony\Command\LinkCommand;
use Rovexo\CbxSymfony\Command\ScheduledRunCommand;
use Rovexo\CbxSymfony\Controller\CbxController;
use Rovexo\CbxSymfony\Controller\StaffSecurityController;
use Rovexo\CbxSymfony\Controller\StaffSignInController;
use Rovexo\CbxSymfony\Doctrine\CbxTablesFilter;
use Rovexo\CbxSymfony\EventListener\ConsoleSiteAddressListener;
use Rovexo\CbxSymfony\EventListener\RequestEndListener;
use Rovexo\CbxSymfony\EventListener\SentAnswerListener;
use Rovexo\CbxSymfony\Host\HostConfig;
use Rovexo\CbxSymfony\Http\PublicFiles;
use Rovexo\CbxSymfony\Install\ConfigFiles;
use Rovexo\CbxSymfony\Profiler\CbxDataCollector;
use Rovexo\CbxSymfony\Profiler\RequestFigures;
use Rovexo\CbxSymfony\Routing\CbxRouteLoader;
use Rovexo\CbxSymfony\Host\SymfonyHost;
use Rovexo\CbxSymfony\Http\RequestBridge;
use Rovexo\CbxSymfony\Log\CbxLog;
use Rovexo\CbxSymfony\Search\CatalogSearch;
use Rovexo\CbxSymfony\Security\AccountAuthenticator;
use Rovexo\CbxSymfony\Security\AccountUserProvider;
use Rovexo\CbxSymfony\Security\SecondStepChecker;
use Rovexo\CbxSymfony\Start;
use Rovexo\CbxSymfony\Scheduler\CbxSchedule;
use Rovexo\CbxSymfony\Scheduler\RunScheduledWork;
use Rovexo\CbxSymfony\Scheduler\RunScheduledWorkHandler;
use Rovexo\CbxSymfony\Twig\CbxExtension;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\HttpKernel\KernelEvents;
use Symfony\Component\Messenger\MessageBusInterface;
use Symfony\Component\Process\Process;
use Symfony\Component\Routing\RequestContext;
use Symfony\Component\Scheduler\ScheduleProviderInterface;
use Symfony\Component\Security\Core\User\UserProviderInterface;
use Symfony\Component\Security\Http\Authenticator\AuthenticatorInterface;
use Symfony\Component\Security\Http\Event\LogoutEvent;
use Twig\Environment;

use function Symfony\Component\DependencyInjection\Loader\Configurator\param;
use function Symfony\Component\DependencyInjection\Loader\Configurator\service;
use Rovexo\CbxSymfony\Security\FormToken;
use Rovexo\CbxSymfony\Security\Passwords;

/*
 * The bundle's services in Symfony's container. The classes behind CBX's contracts (src/Host) are not among them:
 * CBX makes those itself, see SymfonyHost::getServices().
 *
 * As Symfony asks of a bundle: every service is written out with its arguments and tags (no autowiring, no
 * autoconfiguration), its id begins with `cbx.`, and it is private unless something has to fetch it from the
 * container. Each has an alias under its class name, so an application's own services get one by naming the class
 * in a constructor. To change one, an application sets the class of the id or decorates it (docs/extending.md).
 */
return static function (ContainerConfigurator $container): void {
    $services = $container->services();

    // The configured values are filled in by CbxBundle::loadExtension()
    $services->set('cbx.host_config', HostConfig::class)
        ->arg('$projectDir', '%kernel.project_dir%')
        ->arg('$secret', '%kernel.secret%')
        ->arg('$debug', '%kernel.debug%');

    // The application's log, channel "cbx"; PHP's error log where the application has no logger
    $services->set('cbx.log', CbxLog::class)
        ->args([service('logger')->nullOnInvalid()])
        ->tag('monolog.logger', ['channel' => 'cbx']);

    // Public: the console asks for it before any command of the application is made.
    // Its second argument, what the host's classes get of Symfony, is filled in by CbxBundle::loadExtension().
    $services->set('cbx.host', SymfonyHost::class)->public()
        ->arg('$config', service('cbx.host_config'));

    // Public: a script of the store's own asks the container for it (Start::inScript())
    $services->set('cbx.start', Start::class)->public()
        ->args([service('cbx.host'), service('cbx.profiler.figures')->nullOnInvalid()]);

    // The panel in Symfony's profiler. Both are removed where the application has no profiler (CbxProfilerPass)
    $services->set('cbx.profiler.figures', RequestFigures::class)
        ->tag('kernel.reset', ['method' => 'reset']);

    $services->set('cbx.profiler.collector', CbxDataCollector::class)
        ->args([service('cbx.start'), service('cbx.host_config'), service('cbx.profiler.figures')])
        ->tag('data_collector', ['template' => CbxDataCollector::TEMPLATE, 'id' => CbxDataCollector::NAME, 'priority' => 200]);

    $services->set('cbx.request_bridge', RequestBridge::class);

    // The bundle's routes, which config/routes.php imports with the type "cbx"
    $services->set('cbx.routing.loader', CbxRouteLoader::class)
        ->args([service('cbx.host_config'), param('kernel.environment')])
        ->tag('routing.loader');
    $services->set('cbx.endpoint_addresses', EndpointAddresses::class);

    // The token of the bundle's own forms: Symfony's CSRF token manager, where the application has it
    $services->set('cbx.form_token', FormToken::class)
        ->args([service('request_stack'), service('security.csrf.token_manager')->nullOnInvalid()]);

    // The accounts' passwords: the application's password hasher for them, or PHP's own
    $services->set('cbx.passwords', Passwords::class)
        ->args([service('security.password_hasher_factory')->nullOnInvalid()]);

    // Where a browser finds CBX's public files: the application's asset package, where it has the Asset component
    $services->set('cbx.public_files', PublicFiles::class)
        ->args([service('request_stack'), service('assets.packages')->nullOnInvalid()]);

    $services->set('cbx.twig_extension', CbxExtension::class)
        ->args([service('cbx.start'), service('request_stack'), service('cbx.public_files')])
        ->tag('twig.extension');

    // For a search page of the application's own (docs/extending.md)
    $services->set('cbx.catalog_search', CatalogSearch::class)
        ->args([service('cbx.start'), service('request_stack')]);

    // Controllers are public: the framework fetches them from the container by the id their routes name
    $services->set('cbx.controller.shop', CbxController::class)->public()
        ->args([service('cbx.start'), service('cbx.request_bridge'), service('cbx.endpoint_addresses'), service('router'), service('cbx.form_token')])
        ->tag('controller.service_arguments');

    $services->set('cbx.controller.staff_sign_in', StaffSignInController::class)->public()
        ->args([service('cbx.start'), service('cbx.host_config'), service('twig'), service('router'), service('cbx.form_token'), service('cbx.passwords')])
        ->tag('controller.service_arguments');

    $services->set('cbx.controller.staff_security', StaffSecurityController::class)->public()
        ->args([service('cbx.start'), service('cbx.request_bridge'), service('cbx.endpoint_addresses'), service('router'), service('cbx.host_config'), service('twig'), service('cbx.form_token')])
        ->tag('controller.service_arguments');

    $services->set('cbx.listener.request_end', RequestEndListener::class)
        ->args([service('cbx.start')])
        ->tag('kernel.event_listener', ['event' => KernelEvents::TERMINATE, 'method' => 'onTerminate'])
        ->tag('kernel.reset', ['method' => 'reset']);

    // --live-site on the console: the website's address for one run
    $services->set('cbx.listener.console_site_address', ConsoleSiteAddressListener::class)
        ->args([service('router.request_context')])
        ->tag('kernel.event_listener', ['event' => 'console.command', 'method' => 'onCommand']);

    // An answer CBX has sent itself: the session is stored before Symfony's listener would write its cookie again
    $services->set('cbx.listener.sent_answer', SentAnswerListener::class)
        ->tag('kernel.event_listener', ['event' => 'kernel.response', 'method' => 'onResponse', 'priority' => SentAnswerListener::PRIORITY]);

    $services->set('cbx.command.link', LinkCommand::class)
        ->args([service('cbx.host_config'), service('cbx.host')])
        ->tag('console.command');
    $services->set('cbx.command.install', InstallCommand::class)
        ->args([service('cbx.start'), service('cbx.host_config'), param('kernel.default_locale'), service('cbx.install.config_files'), service('router')])
        ->tag('console.command');
    // The application's config folder is where Symfony's own kernel has it
    $services->set('cbx.install.config_files', ConfigFiles::class)
        ->args(['%kernel.project_dir%/config']);
    $services->set('cbx.command.account_create', AccountCreateCommand::class)
        ->args([service('cbx.start'), service('cbx.passwords')])
        ->tag('console.command');
    $services->set('cbx.command.scheduled_run', ScheduledRunCommand::class)
        ->args([service('cbx.start'), service('cbx.host_config')])
        ->tag('console.command');

    // cache:clear empties CBX's own caches too
    $services->set('cbx.cache_clearer', CbxCacheClearer::class)
        ->args([service('cbx.start'), service('cbx.log')])
        ->tag('kernel.cache_clearer');

    $classes = [
        'cbx.host_config' => HostConfig::class,
        'cbx.log' => CbxLog::class,
        'cbx.host' => SymfonyHost::class,
        'cbx.start' => Start::class,
        'cbx.request_bridge' => RequestBridge::class,
        'cbx.routing.loader' => CbxRouteLoader::class,
        'cbx.public_files' => PublicFiles::class,
        'cbx.form_token' => FormToken::class,
        'cbx.passwords' => Passwords::class,
        'cbx.profiler.figures' => RequestFigures::class,
        'cbx.profiler.collector' => CbxDataCollector::class,
        'cbx.catalog_search' => CatalogSearch::class,
        'cbx.twig_extension' => CbxExtension::class,
        'cbx.controller.shop' => CbxController::class,
        'cbx.controller.staff_sign_in' => StaffSignInController::class,
        'cbx.controller.staff_security' => StaffSecurityController::class,
        'cbx.endpoint_addresses' => EndpointAddresses::class,
        'cbx.listener.request_end' => RequestEndListener::class,
        'cbx.listener.console_site_address' => ConsoleSiteAddressListener::class,
        'cbx.listener.sent_answer' => SentAnswerListener::class,
        'cbx.command.link' => LinkCommand::class,
        'cbx.command.install' => InstallCommand::class,
        'cbx.install.config_files' => ConfigFiles::class,
        'cbx.command.account_create' => AccountCreateCommand::class,
        'cbx.command.scheduled_run' => ScheduledRunCommand::class,
        'cbx.cache_clearer' => CbxCacheClearer::class,
        'cbx.doctrine.tables_filter' => CbxTablesFilter::class,
    ];

    // For a firewall of the application that signs the bundle's accounts in; only with Symfony's Security
    if (\interface_exists(UserProviderInterface::class)) {
        $services->set('cbx.security.user_provider', AccountUserProvider::class)->args([service('cbx.start')]);
        $services->set('cbx.security.second_step_checker', SecondStepChecker::class)->args([service('cbx.start')]);
        $classes += ['cbx.security.user_provider' => AccountUserProvider::class, 'cbx.security.second_step_checker' => SecondStepChecker::class];
    }

    // A sign-in on the bundle's own pages as a sign-in at a firewall of the application (custom_authenticators)
    if (\interface_exists(AuthenticatorInterface::class)) {
        $services->set('cbx.security.account_authenticator', AccountAuthenticator::class)
            ->args([service('cbx.security.user_provider'), service('security.token_storage'), service('cbx.start')])
            ->tag('kernel.event_listener', ['event' => KernelEvents::REQUEST, 'method' => 'onRequest', 'priority' => AccountAuthenticator::REQUEST_PRIORITY])
            ->tag('kernel.event_listener', ['event' => LogoutEvent::class, 'method' => 'onLogout']);
        $classes += ['cbx.security.account_authenticator' => AccountAuthenticator::class];
    }

    // The same tick from Symfony's Scheduler, where the application has it with Messenger and Process
    if (\interface_exists(ScheduleProviderInterface::class) && \class_exists(Process::class) && \interface_exists(MessageBusInterface::class)) {
        $services->set('cbx.scheduler.schedule', CbxSchedule::class)
            ->args([service('lock.factory')->nullOnInvalid()])
            ->tag('scheduler.schedule_provider', ['name' => CbxSchedule::NAME]);
        $services->set('cbx.scheduler.handler', RunScheduledWorkHandler::class)
            ->args([param('kernel.project_dir'), param('kernel.environment'), param('kernel.debug'), service('cbx.log')])
            ->tag('messenger.message_handler', ['handles' => RunScheduledWork::class]);
        $classes += ['cbx.scheduler.schedule' => CbxSchedule::class, 'cbx.scheduler.handler' => RunScheduledWorkHandler::class];
    }

    // The tables of CBX are not Doctrine's to change. Without Doctrine nobody asks for the tag.
    // (cbx.doctrine_schema_filter: false takes it out, CbxBundle::loadExtension())
    $services->set('cbx.doctrine.tables_filter', CbxTablesFilter::class)
        ->args([service('cbx.host_config')])
        ->tag('doctrine.dbal.schema_filter');

    // By class name, for constructors of the application's own services
    foreach ($classes as $id => $class) {
        $alias = $services->alias($class, $id);

        // Start::inScript() and code from before the ids ask the container for the first two by class. A route of the
        // application names a controller by its class, and the framework fetches it from the container by that name.
        if (\in_array($id, ['cbx.start', 'cbx.host'], true) || \str_starts_with($id, 'cbx.controller.')) {
            $alias->public();
        }
    }
};
