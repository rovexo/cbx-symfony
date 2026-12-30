<?php

declare(strict_types=1);

namespace Rovexo\CbxSymfony\Profiler;

use Composer\InstalledVersions;
use Rovexo\CbxCore\Cbx;
use Rovexo\CbxCore\Framework\Platform\Languages;
use Rovexo\CbxSymfony\Host\HostConfig;
use Rovexo\CbxSymfony\Http\Area;
use Rovexo\CbxSymfony\Http\ShopPage;
use Rovexo\CbxSymfony\Start;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\DataCollector\DataCollector;
use Symfony\Component\HttpKernel\DataCollector\LateDataCollectorInterface;

/**
 * The panel "CBX" in Symfony's profiler and its entry in the debug toolbar: which page or task of CBX a request
 * asked for, the events CBX fired and which of them listeners of the application heard, the lines it logged, its
 * statements to the database, and how the bundle is set up.
 *
 * The template is `@Cbx/profiler/cbx.html.twig`; an application overrides it like every template of the bundle
 * (`templates/bundles/CbxBundle/profiler/cbx.html.twig`). The figures come from RequestFigures.
 *
 * @phpstan-import-type Figures from RequestFigures
 * @phpstan-import-type Caller from RequestFigures
 */
class CbxDataCollector extends DataCollector implements LateDataCollectorInterface
{
    public const NAME = 'cbx';

    public const TEMPLATE = '@Cbx/profiler/cbx.html.twig';

    /** What a request may ask CBX for, in the order the panel shows it */
    public const ASKED = ['view', 'controller', 'task', 'layout', 'output_mode', 'format', 'prod_id', 'page_id', 'cart_position_id', 'id'];

    public function __construct(protected Start $start, protected HostConfig $config, protected RequestFigures $figures)
    {
        $this->reset();
    }

    public function collect(Request $request, Response $response, ?\Throwable $exception = null): void
    {
        $area = $request->attributes->get(Area::ATTRIBUTE);
        $route = $request->attributes->get('_route');
        $started = $this->start->hasStarted();

        $this->data = [
            'started' => $started,
            'area' => \is_string($area) ? $area : '',
            'route' => \is_string($route) ? $route : '',
            'asked' => $this->readAsked($request),
            'language' => $started ? $this->getLanguageTag() : '',
            'figures' => $started ? $this->figures->read() : null,
            'at_end' => false,
            'setup' => $this->readSetup(),
        ];
    }

    /**
     * After the response has gone: the figures with CBX's work after the answer among them, which Start kept
     * before CBX forgot the request.
     */
    public function lateCollect(): void
    {
        $kept = $this->figures->getKept();

        if ($kept !== null && ($this->data['started'] ?? false) === true) {
            $this->data['figures'] = $kept;
            $this->data['at_end'] = true;
        }

        $this->figures->reset();
    }

    public function reset(): void
    {
        $this->data = ['started' => false, 'area' => '', 'route' => '', 'asked' => [], 'language' => '', 'figures' => null, 'at_end' => false, 'setup' => []];
    }

    public function getName(): string
    {
        return static::NAME;
    }

    /**
     * @return bool Whether CBX ran in this request: false on a page of the application that asked nothing of it
     */
    public function hasStarted(): bool
    {
        return $this->getData('started') === true;
    }

    /**
     * @return string storefront, back_office, or '' on a route that is none of CBX's
     */
    public function getArea(): string
    {
        $area = $this->getData('area');

        return \is_string($area) ? $area : '';
    }

    public function getRoute(): string
    {
        $route = $this->getData('route');

        return \is_string($route) ? $route : '';
    }

    /**
     * @return array<string, string> What the request asked CBX for: view, controller, task ...
     */
    public function getAsked(): array
    {
        return $this->getTexts('asked');
    }

    /**
     * @return array<string, string>
     */
    protected function readAsked(Request $request): array
    {
        $parameters = ShopPage::getParameters($request) + $request->request->all();
        $asked = [];

        foreach (static::ASKED as $name) {
            if (isset($parameters[$name]) && \is_scalar($parameters[$name]) && (string) $parameters[$name] !== '') {
                $asked[$name] = (string) $parameters[$name];
            }
        }

        return $asked;
    }

    /**
     * @return string What the toolbar says the request was: "product", "cart::add", or '' for the shop's first page
     */
    public function getSubject(): string
    {
        $asked = $this->getAsked();
        $task = \trim(($asked['controller'] ?? '') . (isset($asked['task']) ? '::' . $asked['task'] : ''), ':');

        return ($task !== '') ? $task : ($asked['view'] ?? '');
    }

    public function getLanguage(): string
    {
        $language = $this->getData('language');

        return \is_string($language) ? $language : '';
    }

    /**
     * @return bool Whether the figures are those of the whole request, CBX's work after the answer among them;
     *              false: as they were when the response was ready
     */
    public function isAtEnd(): bool
    {
        return $this->getData('at_end') === true;
    }

    /**
     * @return list<array{name: string, times: int, heard: int}>
     */
    public function getEvents(): array
    {
        return $this->getFigures()['events'] ?? [];
    }

    public function getEventCount(): int
    {
        return \array_sum(\array_column($this->getEvents(), 'times'));
    }

    public function getHeardCount(): int
    {
        return \array_sum(\array_column($this->getEvents(), 'heard'));
    }

    /**
     * @return list<array{channel: string, level: string, lines: int}>
     */
    public function getLog(): array
    {
        return $this->getFigures()['log'] ?? [];
    }

    public function getLogCount(): int
    {
        return \array_sum(\array_column($this->getLog(), 'lines'));
    }

    public function getQueryCount(): int
    {
        return $this->getFigures()['queries']['count'] ?? 0;
    }

    /**
     * @return float|null Milliseconds; null while the store's profiling is off and CBX keeps no times
     */
    public function getQueryTime(): ?float
    {
        return $this->getFigures()['queries']['time'] ?? null;
    }

    /**
     * @return list<Caller> Who in CBX asked the database, the slowest first; empty while the store's profiling is off
     */
    public function getQueryCallers(): array
    {
        return $this->getFigures()['queries']['callers'] ?? [];
    }

    /**
     * @return int How many of CBX's services the request made
     */
    public function getServiceCount(): int
    {
        return $this->getFigures()['services'] ?? 0;
    }

    public function hasSession(): bool
    {
        return $this->getFigures()['session'] ?? false;
    }

    /**
     * @return string The class behind CBX's cache in this request; '' when the request asked for none
     */
    public function getCacheStore(): string
    {
        return $this->getFigures()['cache'] ?? '';
    }

    /**
     * @return array<string, string> How the bundle is set up: the row's name => its value
     */
    public function getSetup(): array
    {
        return $this->getTexts('setup');
    }

    /**
     * @return array<string, string>
     */
    protected function readSetup(): array
    {
        $languages = [];

        foreach ($this->config->languages as $locale => $tag) {
            $languages[] = $locale . ' (' . $tag . '): ' . $this->config->getStorefrontPathOf((string) $locale);
        }

        return [
            'Bundle' => $this->getVersionOf('rovexo/cbx-symfony'),
            'Component' => $this->getVersionOf('rovexo/cbx-lib'),
            'Component folder' => $this->config->componentDir,
            'Customization folder' => $this->config->customizationDir,
            'Languages and the shop\'s address' => \implode(', ', $languages),
            'Back office' => $this->config->backOfficePath,
            'Addresses made of words' => $this->config->readableAddresses ? 'yes' : 'no',
            'Cache' => ($this->config->cachePool !== '') ? 'pool ' . $this->config->cachePool : 'CBX\'s own files',
            'CBX\'s own log files' => $this->config->logFiles ? 'yes' : 'no',
        ];
    }

    protected function getVersionOf(string $package): string
    {
        return InstalledVersions::isInstalled($package) ? (string) InstalledVersions::getPrettyVersion($package) : 'a checkout, not a Composer package';
    }

    /**
     * Asked while the request is still the current one: afterwards CBX answers with the main language.
     */
    protected function getLanguageTag(): string
    {
        try {
            return Cbx::get(Languages::class)->getLanguageTag();
        } catch (\Throwable) {
            return '';
        }
    }

    /**
     * @return Figures|null
     */
    protected function getFigures(): ?array
    {
        $figures = $this->getData('figures');

        /** @var Figures|null $figures What collect() or lateCollect() put there */
        return \is_array($figures) ? $figures : null;
    }

    /**
     * @return mixed What collect() put under that key; null for a key it has not
     */
    protected function getData(string $key): mixed
    {
        return \is_array($this->data) ? ($this->data[$key] ?? null) : null;
    }

    /**
     * @return array<string, string>
     */
    protected function getTexts(string $key): array
    {
        $texts = [];
        $data = $this->getData($key);

        foreach (\is_array($data) ? $data : [] as $name => $value) {
            if (\is_string($name) && \is_scalar($value)) {
                $texts[$name] = (string) $value;
            }
        }

        return $texts;
    }
}
