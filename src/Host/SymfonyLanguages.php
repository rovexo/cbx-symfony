<?php

declare(strict_types=1);

namespace Rovexo\CbxSymfony\Host;

use Locale;
use Rovexo\CbxCore\Framework\Platform\Languages;
use Rovexo\CbxSymfony\Accounts\AccountStore;
use Rovexo\CbxSymfony\Accounts\SignedIn;
use Rovexo\CbxSymfony\Http\Area;
use Rovexo\CbxSymfony\Routing\CbxRouteLoader;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;

/**
 * The languages of the application that CBX answers in (`cbx.languages`: locale => language tag of CBX).
 *
 * The request's language is its locale, which Symfony reads from the address (`/de/shop`). A request without one in
 * its address (a call to `/cbx-api/...` that another program stored) may name it with `lang`, as a tag (de-DE) or a
 * locale (de). The console and everything else answer in the main language. The back office, whose address names
 * no language, speaks the language of the account that is signed in.
 */
class SymfonyLanguages implements Languages
{
    /** @var array<int, string> The back office's language by account, for this request */
    protected array $backOfficeTags = [];

    protected bool $isAskingForAccount = false;

    /**
     * @param SignedIn     $signedIn Who is signed in: the back office speaks that account's language
     * @param AccountStore $accounts Where the account's language is
     */
    public function __construct(
        protected HostConfig $config,
        protected RequestStack $requestStack,
        protected SignedIn $signedIn,
        protected AccountStore $accounts,
    ) {
    }

    /**
     * Whether the request's address names its language: `/de/shop`, or a route of the application with `_locale`. The
     * bundle's own routes without one (`/shop`, `/cbx-api/...`) have the main language as their default, which is no
     * word of the address, and say so (CbxRouteLoader::LANGUAGE_IN_ADDRESS).
     */
    protected function isLanguageInAddress(Request $request): bool
    {
        return $request->attributes->has('_locale') && $request->attributes->get(CbxRouteLoader::LANGUAGE_IN_ADDRESS, true) !== false;
    }

    public function getLanguageTag(): string
    {
        $request = $this->requestStack->getMainRequest();

        if ($request === null) {
            return $this->config->getLanguageTagOf($this->config->getMainLocale());
        }

        if (!$this->isLanguageInAddress($request)) {
            $asked = $request->query->get('lang', $request->request->get('lang', ''));
            $tag = \is_string($asked) ? $this->findTag($asked) : null;

            if ($tag !== null) {
                return $tag;
            }
        }

        return $this->config->getLanguageTagOf($request->getLocale());
    }

    /**
     * The back office has one address for every language, so it speaks the language of the person's account
     * (`cbx:account:create --language`, or the person's own choice in CBX), where that is one of the site's.
     */
    public function getBackOfficeLanguageTag(): string
    {
        $request = $this->requestStack->getMainRequest();

        // Reading the account may itself ask for a text's language: that one is the website's
        if ($this->isAskingForAccount || $request === null || $request->attributes->get(Area::ATTRIBUTE) !== Area::BACK_OFFICE) {
            return '';
        }

        $this->isAskingForAccount = true;

        try {
            $accountId = $this->signedIn->getAccountId();

            if ($accountId <= 0) {
                return '';
            }

            if (!isset($this->backOfficeTags[$accountId])) {
                $tag = (string) ($this->accounts->find($accountId)['language'] ?? '');
                $this->backOfficeTags[$accountId] = \in_array($tag, $this->getLocales(), true) ? $tag : '';
            }

            return $this->backOfficeTags[$accountId];
        } finally {
            $this->isAskingForAccount = false;
        }
    }

    public function getLanguageUrlCode(?string $languageTag = null): ?string
    {
        $locale = \array_search($languageTag ?? $this->getLanguageTag(), $this->getLocales(), true);

        return ($locale === false) ? null : (string) $locale;
    }

    /**
     * @return array<string, object{tag: string, label: string, urlCode: string}>
     */
    public function getLanguages(): array
    {
        $languages = [];

        foreach ($this->getLocales() as $locale => $tag) {
            $languages[$tag] = (object) ['tag' => $tag, 'label' => $this->getLabel($tag), 'urlCode' => (string) $locale];
        }

        return $languages;
    }

    /**
     * The languages CBX is told about: locale => language tag of CBX, the main language first. The configuration's;
     * an application that keeps its languages elsewhere (a table, a file) answers here.
     *
     * @return array<string, string>
     */
    protected function getLocales(): array
    {
        return $this->config->languages;
    }

    protected function findTag(string $asked): ?string
    {
        foreach ($this->getLocales() as $locale => $tag) {
            if ($asked !== '' && (\strcasecmp($asked, $tag) === 0 || \strcasecmp($asked, (string) $locale) === 0)) {
                return $tag;
            }
        }

        return null;
    }

    /**
     * The language's name in the language itself (Deutsch), as language switchers show it.
     */
    protected function getLabel(string $tag): string
    {
        $label = \class_exists(Locale::class) ? (string) Locale::getDisplayLanguage($tag, $tag) : '';

        return ($label !== '' && $label !== $tag) ? \mb_convert_case($label, MB_CASE_TITLE, 'UTF-8') : $tag;
    }
}
