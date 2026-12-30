<?php

declare(strict_types=1);

namespace Rovexo\CbxSymfony\Routing;

use Rovexo\CbxCore\Framework\Http\EndpointAddresses;
use Rovexo\CbxSymfony\Controller\StaffSecurityController;
use Rovexo\CbxSymfony\Host\HostConfig;
use Rovexo\CbxSymfony\Http\Area;
use Symfony\Component\Config\Loader\Loader;
use Symfony\Component\Routing\Route;
use Symfony\Component\Routing\RouteCollection;

/**
 * The routes of CBX. An application imports them with `config/routes.php` of the bundle, which asks this loader
 * (type `cbx`): the routes depend on the languages of `cbx.languages`, which a routes file cannot read.
 *
 * One route per area, as CBX has no list of its pages to hand out: the page or the task is in the query, and
 * CBX's own kernel finds it. Firewalls and access rules of the application therefore work per area.
 *
 * The shop's pages and CBX's endpoints are **localized routes**, as Symfony has them: one name, an address per
 * language. `path('cbx_page', {_locale: 'de'})` is `/de/shop`, and the request attribute `_route` is `cbx_page`
 * in every language.
 *
 * | Route | Address | |
 * |---|---|---|
 * | cbx_page | /shop, /de/shop | the storefront; without a language in the address it is the main language's |
 * | cbx_page_by_path | /shop/cart, /de/shop/kasse | a page by its words, which CBX writes and reads |
 * | cbx_endpoint | /cbx-api/..., /de/cbx-api/... | what scripts and other programs call |
 * | cbx_document | /.well-known/..., /llms.txt | what a standard fixes at the root of the website |
 * | cbx_back_office | /cbx-admin | the back office: staff only, the others are sent to the sign-in page |
 * | cbx_staff_sign_in, cbx_staff_sign_out | /cbx-admin/sign-in, /cbx-admin/sign-out | the staff's way in and out |
 * | cbx_staff_sign_in_confirm, _passkey_options, _passkey, _help, _cancel | /cbx-admin/sign-in/... | the second step, the passkey, asking for help, back to the password |
 * | cbx_staff_security, cbx_staff_security_act | /cbx-admin/security | the staff's own page for password, app, backup codes and passkeys |
 */
class CbxRouteLoader extends Loader
{
    public const TYPE = 'cbx';

    /**
     * A default of the shop's routes: false where the address names no language (/shop is the main language's by
     * the route, not by a word of the address), true where it does (/de/shop).
     */
    public const LANGUAGE_IN_ADDRESS = '_cbx_language_in_address';

    /** The routes that have an address per language */
    public const LOCALIZED = ['cbx_page', 'cbx_page_by_path', 'cbx_endpoint'];

    protected const SHOP = ['cbx.controller.shop', 'page'];

    protected const SHOP_BY_PATH = ['cbx.controller.shop', 'pageByPath'];

    protected const ENDPOINT = ['cbx.controller.shop', 'endpoint'];

    public function __construct(protected HostConfig $config, ?string $env = null)
    {
        parent::__construct($env);
    }

    public function supports(mixed $resource, ?string $type = null): bool
    {
        return $type === static::TYPE;
    }

    public function load(mixed $resource, ?string $type = null): RouteCollection
    {
        $routes = new RouteCollection();

        $this->addShop($routes);
        $this->addEndpoints($routes);
        $this->addStaff($routes);

        return $routes;
    }

    /**
     * The storefront: its first page, and a page by its words (`cbx.readable_addresses`).
     */
    protected function addShop(RouteCollection $routes): void
    {
        $this->addPerLanguage(
            $routes,
            'cbx_page',
            fn (string $locale): Route => (new Route($this->config->getStorefrontPathOf($locale)))->setDefault('_controller', static::SHOP)
        );

        $this->addPerLanguage(
            $routes,
            'cbx_page_by_path',
            fn (string $locale): Route => (new Route($this->config->getStorefrontPathOf($locale) . '/{path}'))
                ->setDefault('_controller', static::SHOP_BY_PATH)
                ->setRequirement('path', '.+')
        );
    }

    /**
     * What scripts and other programs call, and the documents a standard fixes at the root of the website.
     */
    protected function addEndpoints(RouteCollection $routes): void
    {
        $this->addPerLanguage(
            $routes,
            'cbx_endpoint',
            fn (string $locale): Route => (new Route($this->config->getAddressPrefixOf($locale) . '/{path}'))
                ->setDefault('_controller', static::ENDPOINT)
                ->setRequirement('path', EndpointAddresses::FIRST_WORD . '/.+')
        );

        $documents = \implode('|', \array_map(
            static fn (string $address): string => \preg_quote($address, '#'),
            (new EndpointAddresses())->getRootDocuments()
        ));

        $routes->add('cbx_document', (new Route('/{path}'))
            ->setDefaults(['_controller' => static::ENDPOINT, Area::ATTRIBUTE => Area::STOREFRONT])
            ->setRequirement('path', $documents));
    }

    /**
     * The staff's sign-in, their own security page, and the back office. Their addresses name no language.
     */
    protected function addStaff(RouteCollection $routes): void
    {
        $base = $this->config->backOfficePath;
        $signIn = 'cbx.controller.staff_sign_in';
        $security = 'cbx.controller.staff_security';

        $add = static function (string $name, string $path, array $controller, array $methods = []) use ($routes): Route {
            $route = (new Route($path))->setDefaults(['_controller' => $controller, Area::ATTRIBUTE => Area::BACK_OFFICE])->setMethods($methods);
            $routes->add($name, $route);

            return $route;
        };

        $add('cbx_staff_sign_in', $base . '/sign-in', [$signIn, 'signIn'], ['GET', 'POST']);
        // After the password: second step, passkey, help, back
        $add('cbx_staff_sign_in_confirm', $base . '/sign-in/confirm', [$signIn, 'confirm'], ['POST']);
        $add('cbx_staff_sign_in_passkey_options', $base . '/sign-in/passkey-options', [$signIn, 'passkeyOptions'], ['POST']);
        $add('cbx_staff_sign_in_passkey', $base . '/sign-in/passkey', [$signIn, 'passkey'], ['POST']);
        $add('cbx_staff_sign_in_help', $base . '/sign-in/help', [$signIn, 'help'], ['GET', 'POST']);
        $add('cbx_staff_sign_in_cancel', $base . '/sign-in/cancel', [$signIn, 'cancel'], ['POST']);
        $add('cbx_staff_sign_out', $base . '/sign-out', [$signIn, 'signOut'], ['POST']);

        // The staff's own page for password, app, backup codes and passkeys
        $add('cbx_staff_security', $base . '/security', [$security, 'show'], ['GET']);
        $add('cbx_staff_security_act', $base . '/security/{action}', [$security, 'act'], ['POST'])
            ->setRequirement('action', \implode('|', \array_keys(StaffSecurityController::ACTIONS)));

        $add('cbx_back_office', $base, ['cbx.controller.shop', 'backOffice']);
    }

    /**
     * One route of the storefront for every language, the way Symfony names localized routes: `<name>.<locale>`
     * with the locale and the name as defaults. After them comes the route under the name itself, with the main
     * language's address: it makes the address for a locale CBX does not speak (an application whose own default
     * locale is none of `cbx.languages`), where Symfony would find no route at all. No request reaches it, as the
     * main language's route has the same address and comes first.
     *
     * @param \Closure(string): Route $make The route for a locale, without what every route of the shop has
     */
    protected function addPerLanguage(RouteCollection $routes, string $name, \Closure $make): void
    {
        $main = $this->config->getMainLocale();

        foreach (\array_keys($this->config->languages) as $locale) {
            $locale = (string) $locale;
            $routes->add($name . '.' . $locale, $make($locale)
                ->addDefaults([
                    Area::ATTRIBUTE => Area::STOREFRONT,
                    '_locale' => $locale,
                    '_canonical_route' => $name,
                    static::LANGUAGE_IN_ADDRESS => $locale !== $main,
                ])
                ->setRequirement('_locale', \preg_quote($locale)));
        }

        $routes->add($name, $make($main)->addDefaults([
            Area::ATTRIBUTE => Area::STOREFRONT,
            '_locale' => $main,
            '_canonical_route' => $name,
            static::LANGUAGE_IN_ADDRESS => false,
        ]));
    }
}
