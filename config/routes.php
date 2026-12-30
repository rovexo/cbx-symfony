<?php

declare(strict_types=1);

use Rovexo\CbxSymfony\Routing\CbxRouteLoader;
use Symfony\Component\Routing\Loader\Configurator\RoutingConfigurator;

/*
 * The addresses of CBX. An application imports them once:
 *
 *     # config/routes/cbx.yaml
 *     cbx:
 *         resource: '@CbxBundle/config/routes.php'
 *
 * What the import says about them holds for all: a `prefix`, a `host`, `schemes`. CBX writes its links through
 * the router, so they follow.
 *
 * The routes themselves are made by Routing\CbxRouteLoader, which knows the shop's languages: its class comment
 * has the list.
 */
return static function (RoutingConfigurator $routes): void {
    $routes->import('.', CbxRouteLoader::TYPE);
};
