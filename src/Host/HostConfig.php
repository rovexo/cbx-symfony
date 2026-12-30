<?php

declare(strict_types=1);

namespace Rovexo\CbxSymfony\Host;

use Symfony\Component\Filesystem\Path;

/**
 * What `config/packages/cbx.yaml` says, with its values resolved (config/definition.php names the defaults).
 */
class HostConfig
{
    public readonly string $componentDir;

    public readonly string $customizationDir;

    public readonly string $dataDir;

    public readonly string $workDir;

    public readonly string $publicDir;

    public readonly string $projectDir;

    /**
     * @param array<string, string> $languages Locale of the application => language tag of CBX; the first is the main language
     * @param array<class-string, class-string> $services Classes of the application behind contracts of CBX
     */
    public function __construct(
        string $componentDir,
        string $customizationDir,
        string $dataDir,
        string $workDir,
        string $publicDir,
        public readonly string $publicPath,
        public readonly string $storefrontPath,
        public readonly string $backOfficePath,
        public readonly array $languages,
        public readonly string $siteName,
        #[\SensitiveParameter]
        public readonly string $databaseUrl,
        public readonly string $tablePrefix,
        public readonly string $layout,
        string $projectDir,
        #[\SensitiveParameter]
        public readonly string $secret,
        public readonly bool $debug,
        public readonly array $services = [],
        public readonly string $backOfficeLayout = '@Cbx/layout.html.twig',
        public readonly string $mailFromAddress = '',
        public readonly string $mailFromName = '',
        public readonly bool $backOfficeFrame = true,
        public readonly bool $accountSecurity = true,
        public readonly string $installationUrl = '',
        public readonly bool $readableAddresses = true,
        public readonly bool $layoutBreadcrumb = false,
        /** Whether CBX writes its own log files beside the application's log */
        public readonly bool $logFiles = true,
        /** The id of a cache pool of the application for CBX's cache; '': CBX's own files */
        public readonly string $cachePool = '',
        /** @var array{enabled?: bool|null, ca_file?: string|null, verify?: bool, certificate_file?: string|null, key_file?: string|null} */
        public readonly array $databaseTls = [],
        /** @var array<string, string> Locale => the shop's address in that language, where it is not the usual one */
        public readonly array $storefrontPaths = [],
        /** The name of the route of the application's own privacy page; '': it names none */
        public readonly string $privacyPolicyRoute = '',
    ) {
        // Without `..` and without a slash at the end: CBX compares folders as texts
        $this->componentDir = Path::canonicalize($componentDir);
        $this->customizationDir = Path::canonicalize($customizationDir);
        $this->dataDir = Path::canonicalize($dataDir);
        $this->workDir = Path::canonicalize($workDir);
        $this->publicDir = Path::canonicalize($publicDir);
        $this->projectDir = Path::canonicalize($projectDir);
    }

    /**
     * @return string The application's locale of the main language (en)
     */
    public function getMainLocale(): string
    {
        return (string) (\array_key_first($this->languages) ?? 'en');
    }

    /**
     * @return string The locale of a language tag of CBX; the main one for a tag the application does not have
     */
    public function getLocaleOf(string $languageTag): string
    {
        $locale = \array_search($languageTag, $this->languages, true);

        return ($locale === false) ? $this->getMainLocale() : (string) $locale;
    }

    /**
     * @return string The language tag of CBX for a locale; the main one for a locale CBX does not answer in
     */
    public function getLanguageTagOf(string $locale): string
    {
        return $this->languages[$locale] ?? $this->languages[\explode('_', $locale)[0]] ?? $this->languages[$this->getMainLocale()] ?? 'en-GB';
    }

    /**
     * @return string The shop's address in that locale: `/shop` for the main language, `/de/shop` for another, or
     *                what `cbx.storefront_paths` names for it
     */
    public function getStorefrontPathOf(string $locale): string
    {
        $own = $this->storefrontPaths[$locale] ?? '';

        return ($own !== '') ? '/' . \trim($own, '/') : $this->getAddressPrefixOf($locale) . $this->storefrontPath;
    }

    /**
     * @return string What stands in front of an address in that locale: '' for the main language, else `/de`
     */
    public function getAddressPrefixOf(string $locale): string
    {
        return ($locale === $this->getMainLocale() || !isset($this->languages[$locale])) ? '' : '/' . $locale;
    }
}
