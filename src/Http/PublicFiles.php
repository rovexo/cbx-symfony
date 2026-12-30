<?php

declare(strict_types=1);

namespace Rovexo\CbxSymfony\Http;

use Symfony\Component\Asset\Exception\ExceptionInterface as AssetException;
use Symfony\Component\Asset\PackageInterface;
use Symfony\Component\Asset\Packages;
use Symfony\Component\HttpFoundation\RequestStack;

/**
 * Where a browser finds what CBX has below the application's `public/` folder: `public/cbx` (the component's
 * assets, the store's and the customers' public files, the customization folder's assets) and `public/bundles/cbx`
 * (the bundle's own scripts and stylesheets).
 *
 * With Symfony's Asset component in the application, the address is the component's: the asset package named `cbx`
 * (`framework.assets.packages.cbx`) where the application has one, else the default package. So a `base_urls` (a
 * CDN) or a `base_path` of the application holds for CBX's files as for its own. Without the Asset component the
 * files are at the site's own address.
 *
 * CBX asks for folders and puts the file's name and its own version behind them, so for a folder only the
 * package's base counts and a version the package would add is left out. The bundle's own files are asked one by
 * one and get the package's version.
 */
class PublicFiles
{
    /** The asset package for CBX's files, where the application has one of that name */
    public const PACKAGE = 'cbx';

    /** A file name no package's manifest has, to find where a folder's address ends */
    protected const MARKER = 'cbx-where-this-folder-is';

    public function __construct(protected RequestStack $requestStack, protected ?Packages $packages = null)
    {
    }

    /**
     * @param string $folder  Below `public/`: cbx, bundles/cbx
     * @param string $siteUrl The site's address with the folder the application is in, without a slash at its end
     * @return string The folder's whole address, without a slash at its end
     */
    public function getFolderUrl(string $folder, string $siteUrl): string
    {
        $folder = \trim($folder, '/');
        $plain = $siteUrl . '/' . $folder;
        $package = $this->getPackage();

        if ($package === null) {
            return $plain;
        }

        try {
            $url = $package->getUrl($folder . '/' . static::MARKER);
        } catch (AssetException) {
            // A manifest that knows every file by name has none for a folder
            return $plain;
        }

        $end = \strpos($url, '/' . static::MARKER);

        if ($end === false) {
            return $plain;
        }

        return $this->toWholeAddress(\substr($url, 0, $end), $siteUrl);
    }

    /**
     * @param string   $file    Below `public/`: bundles/cbx/back-office.css
     * @param int|null $changed When the file changed last, for a version where the application's package adds none
     * @return string The file's address as a page links to it: a path on the site, or a whole address on a CDN
     */
    public function getFileUrl(string $file, ?int $changed = null): string
    {
        $file = \ltrim($file, '/');
        $own = ($changed === null) ? '' : '?v=' . $changed;
        $package = $this->getPackage();

        if ($package === null) {
            return ($this->requestStack->getMainRequest()?->getBasePath() ?? '') . '/' . $file . $own;
        }

        try {
            return $package->getUrl($file) . (($package->getVersion($file) === '') ? $own : '');
        } catch (AssetException) {
            return ($this->requestStack->getMainRequest()?->getBasePath() ?? '') . '/' . $file . $own;
        }
    }

    /**
     * @return PackageInterface|null null without the Asset component
     */
    protected function getPackage(): ?PackageInterface
    {
        if ($this->packages === null) {
            return null;
        }

        try {
            return $this->packages->getPackage(static::PACKAGE);
        } catch (AssetException) {
            return $this->packages->getPackage();
        }
    }

    /**
     * A package without `base_urls` answers with a path, which begins with the folder the request came through;
     * CBX needs whole addresses (its mails and documents link to its files).
     */
    protected function toWholeAddress(string $url, string $siteUrl): string
    {
        if (\str_starts_with($url, '//')) {
            $scheme = \parse_url($siteUrl, PHP_URL_SCHEME);

            return (\is_string($scheme) ? $scheme : 'https') . ':' . $url;
        }

        if (\preg_match('#^[a-z][a-z0-9+.-]*://#i', $url) === 1) {
            return $url;
        }

        // $siteUrl has the application's folder already
        $folder = $this->requestStack->getMainRequest()?->getBasePath() ?? '';

        if ($folder !== '' && \str_starts_with($url, $folder . '/')) {
            $url = \substr($url, \strlen($folder));
        }

        return $siteUrl . '/' . \ltrim($url, '/');
    }
}
