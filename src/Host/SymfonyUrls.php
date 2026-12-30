<?php

declare(strict_types=1);

namespace Rovexo\CbxSymfony\Host;

use Rovexo\CbxCore\Cbx;
use Rovexo\CbxCore\Framework\Http\PageAddresses;
use Rovexo\CbxCore\Framework\Http\Request;
use Rovexo\CbxCore\Framework\Http\WrittenAddress;
use Rovexo\CbxCore\Framework\Platform\Languages;
use Rovexo\CbxCore\Framework\Platform\Standalone\StandaloneSettings;
use Rovexo\CbxCore\Framework\Platform\Standalone\StandaloneUrls;
use Rovexo\CbxSymfony\Http\Area;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\Routing\Exception\ExceptionInterface as RoutingException;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Routing\RequestContext;

/**
 * The addresses of CBX in a Symfony application.
 *
 * CBX names a page by a link in its own words (`index.php?option=com_configbox&view=cart`); this class writes the
 * address through Symfony's router, from the bundle's routes (Routing\CbxRouteLoader). So a link is what the
 * application made of the routes: with the prefix or the host of its import, with its own address per language.
 *
 * | Link of CBX | Route | Address |
 * |---|---|---|
 * | a page of the storefront | `cbx_page` | `/shop?view=cart`, in another language `/de/shop?view=cart` |
 * | the same where CBX has words for it | `cbx_page_by_path` | `/shop/cart`, `/de/shop/warenkorb` |
 * | a task that scripts and other programs call | `cbx_endpoint` | `/cbx-api/<controller>/<task>` |
 * | a screen or a task of the back office | `cbx_back_office` | `/cbx-admin?controller=adminproducts` |
 *
 * The site's address comes from Symfony's request context: the request on a web page, `DEFAULT_URI` on the console.
 */
class SymfonyUrls extends StandaloneUrls
{
    /** false: not asked for yet */
    protected UrlGeneratorInterface|null|false $router = false;

    public function __construct(
        StandaloneSettings $settings,
        Request $request,
        protected HostConfig $config,
        protected RequestContext $context,
        protected RequestStack $requestStack,
        protected Languages $languages,
    ) {
        parent::__construct($settings, $request);
    }

    public function getUrlBase(): string
    {
        $host = $this->context->getHost();

        if ($host === '') {
            return '';
        }

        $scheme = $this->context->getScheme();
        $port = ($scheme === 'https') ? $this->context->getHttpsPort() : $this->context->getHttpPort();
        $isUsualPort = ($scheme === 'https' && $port === 443) || ($scheme === 'http' && $port === 80);

        // What is in front of the routes when the application is in a folder of the web server's
        $folder = \preg_replace('#/[^/]+\.php$#', '', $this->context->getBaseUrl()) ?? '';

        return $scheme . '://' . $host . ($isUsualPort ? '' : ':' . $port) . \rtrim($folder, '/');
    }

    public function getRoute(string $url, bool $encode = true, ?int $secure = null): string
    {
        [$link, $fragment] = $this->splitFragment($url);
        $values = $this->readLink($link);

        if ($values !== null) {
            $url = ($this->isAdminArea() ? $this->writeForBackOffice($values) : $this->writeForStorefront($values, '')) . $fragment;
        }

        if ($secure === 1 || $secure === 2) {
            $url = \preg_replace('#^https?://#', ($secure === 1) ? 'https://' : 'http://', $url) ?? $url;
        }

        return $encode ? \htmlspecialchars($url, ENT_QUOTES, 'UTF-8', false) : $url;
    }

    public function getStorefrontRoute(string $link, string $languageTag = ''): string
    {
        [$plain, $fragment] = $this->splitFragment($link);
        $values = $this->readLink($plain);

        return ($values === null) ? $link : $this->writeForStorefront($values, $languageTag) . $fragment;
    }

    public function getBackOfficeUrl(string $link): string
    {
        $values = $this->readLink($link);

        return ($values === null) ? $link : $this->writeForBackOffice($values);
    }

    public function getEndpointUrl(string $controllerName, string $taskName, bool $encode = false): string
    {
        return $this->getRoute('index.php?option=com_configbox&controller=' . \rawurlencode($controllerName) . '&task=' . \rawurlencode($taskName) . '&output_mode=view_only', $encode);
    }

    public function requestUsesHttps(): bool
    {
        return $this->context->getScheme() === 'https';
    }

    public function isAdminArea(): bool
    {
        return $this->requestStack->getMainRequest()?->attributes->get(Area::ATTRIBUTE) === Area::BACK_OFFICE;
    }

    public function isSiteArea(): bool
    {
        return !$this->isAdminArea();
    }

    public function getStorefrontHomeUrl(): string
    {
        return $this->getUrlBase() . $this->getLanguagePrefix('') . '/';
    }

    /**
     * The application's own privacy page (`cbx.privacy_policy_route`), in the language of the page where the route
     * has an address per language. CBX offers it under Settings > Data protection ("The site's own privacy page").
     */
    public function getPrivacyPolicyUrl(): string
    {
        $route = $this->config->privacyPolicyRoute;

        if ($route === '') {
            return '';
        }

        return $this->generate($route, [], $this->config->getLocaleOf($this->languages->getLanguageTag())) ?? '';
    }

    /**
     * The one address of the installation, which its licence is issued for (`cbx.installation_url`). Without it
     * the address of the request, as before: then a website with two names is two installations to the licence.
     */
    public function getInstallationUrl(): string
    {
        $own = \rtrim($this->config->installationUrl, '/');

        return ($own !== '') ? $own : parent::getInstallationUrl();
    }

    public function routesEndpointAddresses(): bool
    {
        return true;
    }

    /**
     * @return array<int|string, mixed>|null The values of a link of CBX; null for an address that is none
     */
    protected function readLink(string $url): ?array
    {
        if (\preg_match('#^/?index\.php(?:\?(.*))?$#s', $url, $parts) !== 1) {
            return null;
        }

        \parse_str(\html_entity_decode($parts[1] ?? '', ENT_QUOTES, 'UTF-8'), $values);

        if (($values['option'] ?? '') === 'com_configbox') {
            unset($values['option']);
        }

        return $values;
    }

    /**
     * @param array<int|string, mixed> $values
     * @param string $languageTag '' for the language of this request
     */
    protected function writeForStorefront(array $values, string $languageTag): string
    {
        $locale = $this->config->getLocaleOf(($languageTag !== '') ? $languageTag : $this->languages->getLanguageTag());
        $controller = $values['controller'] ?? '';
        $task = $values['task'] ?? '';
        // What a link of CBX may carry and the routes keep for themselves
        unset($values['_locale']);

        // Only addresses that a script asks for data carry `output_mode`. A link with a controller and a task (put
        // into the cart) stays a page's address.
        if (($values['output_mode'] ?? '') === 'view_only' && \is_string($controller) && \is_string($task) && $controller !== '' && $task !== '') {
            $path = 'cbx-api/' . \rawurlencode($controller) . '/' . \rawurlencode($task);
            unset($values['controller'], $values['task'], $values['output_mode'], $values['format']);

            return $this->generate('cbx_endpoint', ['path' => $path] + $values, $locale)
                ?? $this->getUrlBase() . $this->config->getAddressPrefixOf($locale) . '/' . $path . $this->writeQuery($values);
        }

        // A page by its words, where CBX has words for it: /shop/belt-conveyor/dimensions
        $written = $this->getReadable($values, $languageTag);
        $words = '';

        if ($written !== null) {
            $words = $written->path;
            $values = $written->query;
            unset($values['_locale']);
        }

        $address = ($words === '')
            ? $this->generate('cbx_page', $values, $locale)
            : $this->generate('cbx_page_by_path', ['path' => $words] + $values, $locale);

        return $address ?? $this->getUrlBase() . $this->config->getStorefrontPathOf($locale)
            . (($words === '') ? '' : '/' . \implode('/', \array_map('rawurlencode', \explode('/', $words))))
            . $this->writeQuery($values);
    }

    /**
     * An address from Symfony's router, so that it is what the application made of the bundle's routes: a prefix
     * or a host of the import, an address per language.
     *
     * @param array<int|string, mixed> $parameters The route's own parameters and what goes into the query
     * @param string                   $locale     '' for a route without languages
     * @return string|null The whole address; null where the application has no route of that name (it wrote routes
     *                     of its own to the bundle's controllers) or the router is not at hand: the address is then
     *                     put together from the settings, as before the router wrote it
     */
    protected function generate(string $route, array $parameters, string $locale = ''): ?string
    {
        $router = $this->getRouter();

        if ($router === null) {
            return null;
        }

        try {
            return $router->generate($route, (($locale !== '') ? ['_locale' => $locale] : []) + $parameters, UrlGeneratorInterface::ABSOLUTE_URL);
        } catch (RoutingException) {
            return null;
        }
    }

    /**
     * Asked of CBX's container and not named in the constructor, so that a class of a store's own that extends
     * this one keeps its constructor.
     */
    protected function getRouter(): ?UrlGeneratorInterface
    {
        if ($this->router === false) {
            $symfony = Cbx::get(SymfonyServices::class);
            $router = $symfony->has('router') ? $symfony->get('router') : null;
            $this->router = ($router instanceof UrlGeneratorInterface) ? $router : null;
        }

        return $this->router;
    }

    /**
     * @return bool Whether the storefront's pages have addresses made of words (`cbx.readable_addresses`)
     */
    public function isReadable(): bool
    {
        return $this->config->readableAddresses;
    }

    /**
     * The words of a page's address (`cbx.readable_addresses`), from the component's PageAddresses.
     *
     * @param array<int|string, mixed> $values  The link's parameters
     * @param string               $languageTag '' for the language of this request
     * @return WrittenAddress|null null: the plain address (a task, a view without words, readable addresses off,
     *                             a component from before PageAddresses)
     */
    public function getReadable(array $values, string $languageTag): ?WrittenAddress
    {
        if (!$this->config->readableAddresses || !isset($values['view']) || !\class_exists(PageAddresses::class)) {
            return null;
        }

        $link = 'index.php?' . \http_build_query(['option' => 'com_configbox'] + $values, '', '&', PHP_QUERY_RFC3986);

        return Cbx::get(PageAddresses::class)->write($link, ($languageTag !== '') ? $languageTag : $this->languages->getLanguageTag());
    }

    /**
     * @return array{0: string, 1: string} The link without what stands after a #, and that part with its #
     */
    protected function splitFragment(string $link): array
    {
        $mark = \strpos($link, '#');

        return ($mark === false) ? [$link, ''] : [\substr($link, 0, $mark), \substr($link, $mark)];
    }

    /**
     * The back office has one address, and the language of its texts is not part of it.
     *
     * @param array<int|string, mixed> $values
     */
    protected function writeForBackOffice(array $values): string
    {
        unset($values['_locale']);

        return $this->generate('cbx_back_office', $values)
            ?? $this->getUrlBase() . $this->config->backOfficePath . $this->writeQuery($values);
    }

    /**
     * @param array<int|string, mixed> $values
     */
    protected function writeQuery(array $values): string
    {
        $query = \http_build_query($values, '', '&', PHP_QUERY_RFC3986);

        return ($query === '') ? '' : '?' . $query;
    }

    protected function getLanguagePrefix(string $languageTag): string
    {
        return $this->config->getAddressPrefixOf($this->config->getLocaleOf(($languageTag !== '') ? $languageTag : $this->languages->getLanguageTag()));
    }
}
