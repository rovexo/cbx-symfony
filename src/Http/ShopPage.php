<?php

declare(strict_types=1);

namespace Rovexo\CbxSymfony\Http;

use Symfony\Component\HttpFoundation\Request;

/**
 * The page of the shop a request shows, for the application's own layout (a menu's current entry, the same page
 * in another language): an address made of words (/shop/cart) has no `view` in its query, so the query alone
 * does not say.
 */
class ShopPage
{
    /** The request attribute CbxController keeps the parameters of a readable address in */
    public const ATTRIBUTE = '_cbx_page';

    /** The routes of the storefront's pages, plain and by words, in every language (Routing\CbxRouteLoader) */
    public const ROUTES = ['cbx_page', 'cbx_page_by_path'];

    /**
     * @return array<array-key, mixed> What the request asks the shop for: view, prod_id, tab ... - the words of a
     *                                 readable address first, then the query
     */
    public static function getParameters(Request $request): array
    {
        $read = $request->attributes->get(static::ATTRIBUTE);

        return (\is_array($read) ? $read : []) + $request->query->all();
    }

    /**
     * @return string The view the request asks for in small letters; '' for none (the shop's first page)
     */
    public static function getView(Request $request): string
    {
        // A route of the application's own may name the view among its defaults
        $view = $request->attributes->get('view') ?? (static::getParameters($request)['view'] ?? '');

        return \is_string($view) ? \strtolower($view) : '';
    }

    public static function isShop(Request $request): bool
    {
        return \in_array($request->attributes->get('_route'), static::ROUTES, true);
    }
}
