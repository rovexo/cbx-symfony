<?php

declare(strict_types=1);

namespace Rovexo\CbxSymfony\Http;

/**
 * Which part of CBX a route of the application leads to. The bundle's routes say it with the request attribute
 * `_cbx_area`; an application that writes routes of its own for CBX says the same.
 */
class Area
{
    public const ATTRIBUTE = '_cbx_area';

    public const STOREFRONT = 'storefront';

    public const BACK_OFFICE = 'back_office';
}
