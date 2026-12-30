<?php

declare(strict_types=1);

namespace Rovexo\CbxSymfony\Host;

use Rovexo\CbxCore\Cbx;
use Rovexo\CbxCore\Framework\Platform\Standalone\StandalonePaths;
use Rovexo\CbxCore\Framework\Platform\Standalone\StandaloneSettings;
use Rovexo\CbxCore\Framework\Platform\Urls;
use Rovexo\CbxSymfony\Http\PublicFiles;

/**
 * Where CBX's folders are in a Symfony application.
 *
 * | What | Folder (default) | A browser reaches it at |
 * |---|---|---|
 * | the component | vendor/rovexo/cbx-lib | /cbx/assets, its assets only |
 * | the store's and the customers' files | cbx/data/store, cbx/data/customer | /cbx/store/public, /cbx/customer/public |
 * | the customization folder | cbx/customization | /cbx/customization/assets |
 * | cache, temporary files, logs | var/cbx | never |
 *
 * Symfony serves `public/` alone, so what a browser may fetch is linked into `public/cbx` (`cbx:host:link`). Where
 * the application's asset package says its public files are elsewhere (a CDN), the addresses follow.
 */
class SymfonyPaths extends StandalonePaths
{
    protected ?string $publicUrl = null;

    public function __construct(StandaloneSettings $settings, Urls $urls, protected HostConfig $config)
    {
        parent::__construct($settings, $urls);
    }

    public function getRootDirectory(): string
    {
        return \rtrim($this->config->projectDir, '/');
    }

    public function getDirCache(): string
    {
        return \rtrim($this->config->workDir, '/') . '/cache';
    }

    public function getTmpPath(): string
    {
        return \rtrim($this->config->workDir, '/') . '/tmp';
    }

    public function getLogPath(): string
    {
        return \rtrim($this->config->workDir, '/') . '/logs';
    }

    public function getDirCustomizationSettings(): string
    {
        return $this->getDirDataStore() . '/private/settings';
    }

    public function getDirDataStore(): string
    {
        return \rtrim($this->config->dataDir, '/') . '/store';
    }

    public function getDirDataCustomer(): string
    {
        return \rtrim($this->config->dataDir, '/') . '/customer';
    }

    protected function getUrlOf(string $folder): string
    {
        // assets, data/store, data/customer, data/customization
        return $this->getPublicUrl() . '/' . \preg_replace('#^data/#', '', $folder);
    }

    /**
     * @return string The address of `public/cbx`, without a slash at its end: on the site, or where the
     *                application's asset package says its public files are (Http\PublicFiles)
     */
    protected function getPublicUrl(): string
    {
        if ($this->publicUrl === null) {
            $files = $this->getPublicFiles();
            $plain = $this->getUrlBaseAssets();

            $this->publicUrl = ($files !== null)
                ? $files->getFolderUrl($this->config->publicPath, $plain)
                : $plain . '/' . \trim($this->config->publicPath, '/');
        }

        return $this->publicUrl;
    }

    /**
     * @return PublicFiles|null What knows the application's asset packages; null where the application gave none
     */
    protected function getPublicFiles(): ?PublicFiles
    {
        $symfony = Cbx::get(SymfonyServices::class);
        $files = $symfony->has(PublicFiles::class) ? $symfony->get(PublicFiles::class) : null;

        return ($files instanceof PublicFiles) ? $files : null;
    }
}
