<?php

declare(strict_types=1);

namespace Rovexo\CbxSymfony\Host;

use Composer\InstalledVersions;
use Rovexo\CbxCore\Framework\Platform\Standalone\StandaloneHostSettings;
use Rovexo\CbxSymfony\CbxBundle;
use Symfony\Component\HttpKernel\Kernel;

/**
 * What CBX asks about the application: its own version and Symfony's, the debug switch, the secret (`kernel.secret`), the
 * time zone of PHP and the website's name (`cbx.site_name`).
 */
class SymfonyHostSettings extends StandaloneHostSettings
{
    /**
     * The version of CBX: the installed package's, or the bundle's own where the component is no package (a
     * checkout beside the application).
     */
    public function getApplicationVersion(): string
    {
        $version = InstalledVersions::isInstalled('rovexo/cbx-lib') ? (string) InstalledVersions::getPrettyVersion('rovexo/cbx-lib') : '';

        return (\preg_match('/^v?(\d+\.\d+(\.\d+)*)/', $version, $parts) === 1) ? $parts[1] : CbxBundle::VERSION;
    }

    public function getVersionShort(): string
    {
        return Kernel::MAJOR_VERSION . '.' . Kernel::MINOR_VERSION;
    }
}
