<?php

declare(strict_types=1);

namespace Rovexo\CbxSymfony;

/**
 * Makes the classes of CBX known to PHP: the component's own `src/autoload.php`, once per process.
 *
 * It is asked at two moments: while Symfony builds its container (the bundle's classes implement interfaces of CBX,
 * and Symfony reads every service class then) and at each start of the application's kernel.
 *
 * That is one moment too late for an application in debug mode: Symfony looks whether its stored container is still
 * right before any bundle has started, and reads the bundle's classes for that. So the application's own autoloader
 * has to know CBX as well. It does when CBX is installed by Composer (the package rovexo/cbx-lib). An application
 * with CBX in a folder beside it names the file in its composer.json:
 *
 *     "autoload": { "files": ["../cbx/src/autoload.php"] }
 */
class ComponentLoader
{
    protected static bool $loaded = false;

    /**
     * @param string $componentDir The folder of the package rovexo/cbx-lib
     * @return bool false when the folder has no component: the application then works without CBX, and
     *              `bin/console` says what is missing as soon as a command of CBX is asked for
     */
    public static function load(string $componentDir): bool
    {
        if (self::$loaded) {
            return true;
        }

        $file = \rtrim($componentDir, '/') . '/src/autoload.php';

        if (!\is_file($file)) {
            return false;
        }

        require_once $file;

        return self::$loaded = true;
    }

    public static function isLoaded(): bool
    {
        return self::$loaded;
    }
}
