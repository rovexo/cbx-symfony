<?php

declare(strict_types=1);

namespace Rovexo\CbxSymfony\Search;

use Rovexo\CbxCore\Catalog\Search\CatalogSearch as CbxCatalogSearch;
use Rovexo\CbxCore\Catalog\Search\SearchDocuments;
use Rovexo\CbxCore\Cbx;
use Rovexo\CbxCore\Framework\Platform\Paths;
use Rovexo\CbxCore\Framework\Platform\Urls;
use Rovexo\CbxSymfony\Start;
use Rovexo\CbxSymfony\Support\Value;
use Symfony\Component\HttpFoundation\RequestStack;

/**
 * Finds products of CBX's catalogue by words, for a search page of the application's own.
 *
 *     $products = $search->find('oak table', 'en-GB');
 *     // [['productId' => 12, 'title' => 'Dining table', 'summary' => '...', 'url' => 'https://.../shop/dining-table',
 *     //   'imageUrl' => 'https://.../cbx/store/public/product_images/12.jpg'], ...]
 *
 * CBX is asked twice: its catalogue search names the products, best first (the store's own search engine where it
 * registered one, else CBX's built-in scorer), and its search index says what each of them is in the language
 * asked. What the search names are candidates only: a product that is not published, is gone or has no title in
 * that language is left out. Prices are not part of the answer.
 *
 * Both are CBX's services (Catalog\Search\CatalogSearch, Catalog\Search\SearchDocuments). They are asked in two
 * methods of their own (askForHits(), askForDocument()), so that an application's own class changes one of them
 * alone.
 */
class CatalogSearch
{
    /** No search for more than this many characters: the rest of the words is cut off */
    public const WORDS_MAX_LENGTH = 200;

    /** Never more products than this in one answer, whatever is asked for */
    public const LIMIT_MAX = 100;

    /** A summary longer than this is shortened at a word's end */
    protected const SUMMARY_MAX_LENGTH = 280;

    public function __construct(protected Start $start, protected RequestStack $requestStack)
    {
    }

    /**
     * @param string $words       What the visitor typed
     * @param string $languageTag The language of the titles, summaries and addresses: en-GB
     * @param int    $limit       At most this many products
     * @return list<array{productId: int, title: string, summary: string, url: string, imageUrl: string}> Best
     *         first. `summary` is plain text (escape it as any text), `url` the product's page as a visitor opens
     *         it in that language, `imageUrl` the product's picture or ''. Empty for no words and for no product.
     */
    public function find(string $words, string $languageTag, int $limit = 20): array
    {
        $words = $this->toWords($words);
        $limit = \max(1, \min($limit, static::LIMIT_MAX));

        if ($words === '' || $languageTag === '') {
            return [];
        }

        $this->startCbx();

        $products = [];

        // More than asked for: some of the hits may be left out below
        foreach ($this->askForHits($words, $languageTag, $limit * 2 + 10) as $productId) {
            $document = $this->askForDocument($productId, $languageTag);

            if ($document === null) {
                continue;
            }

            $title = \trim(Value::text($document['title'] ?? ''));
            $url = $this->toPageUrl(Value::text($document['route'] ?? ''), $languageTag);

            // Neither a line without a name nor a name that leads nowhere is a result
            if ($title === '' || $url === '') {
                continue;
            }

            $summary = Value::text($document['summary'] ?? '');

            $products[] = [
                'productId' => $productId,
                'title' => $title,
                'summary' => $this->toSummary(($summary !== '') ? $summary : Value::text($document['body'] ?? '')),
                'url' => $url,
                'imageUrl' => $this->toImageUrl(Value::text($document['imageUrl'] ?? '')),
            ];

            if (\count($products) === $limit) {
                break;
            }
        }

        return $products;
    }

    /**
     * @return string The words as they are searched for: one line, no spaces around it, WORDS_MAX_LENGTH at most
     */
    public function toWords(string $words): string
    {
        // Bytes that are no text would stop every function below
        $words = \mb_scrub($words, 'UTF-8');
        $words = \trim((string) \preg_replace('/[\s\x00-\x1F\x7F]+/u', ' ', $words));

        return \trim(\mb_substr($words, 0, static::WORDS_MAX_LENGTH, 'UTF-8'));
    }

    /**
     * A page asks as any visitor's request does. A command has no request: CBX starts as the console declared it.
     */
    protected function startCbx(): void
    {
        if ($this->requestStack->getMainRequest() !== null) {
            $this->start->forRequest();

            return;
        }

        $this->start->cbx();
    }

    /**
     * CBX's catalogue search: the store's own search engine where one is registered, else the built-in scorer.
     *
     * @return list<int> The ids of the products found, best first, each once
     */
    protected function askForHits(string $words, string $languageTag, int $limit): array
    {
        $answer = Cbx::get(CbxCatalogSearch::class)->search($words, $languageTag, $limit);
        $productIds = [];

        foreach ($answer['hits'] as $hit) {
            $productId = $hit['productId'];

            if ($productId > 0) {
                $productIds[$productId] = $productId;
            }
        }

        return \array_values($productIds);
    }

    /**
     * What CBX's search index says about one product in one language.
     *
     * @return array<array-key, mixed>|null title, summary, body, route, imageUrl; null for a product that is not
     *                                      published, is gone or has no title in that language
     */
    protected function askForDocument(int $productId, string $languageTag): ?array
    {
        // false: a missing translation is logged when the index is built, not at every search
        return Cbx::get(SearchDocuments::class)->get($productId, $languageTag, false);
    }

    /**
     * @param string $route A link as CBX writes it before routing (index.php?option=com_configbox&view=product...),
     *                      or the address of a page of the website's own that the store gave the product
     * @return string The address a visitor opens, in that language; '' where there is none
     */
    protected function toPageUrl(string $route, string $languageTag): string
    {
        if ($route === '') {
            return '';
        }

        $urls = Cbx::get(Urls::class);
        $url = $urls->getStorefrontRoute($route, $languageTag);

        // A host class of the application's own may leave the answer to getRoute(), as the contract allows
        return ($url !== '') ? $url : $urls->getRoute($route, false);
    }

    /**
     * @param string $file The picture as the search index names it: the file's place below the application's
     *                     folder (cbx/data/store/public/product_images/12.jpg), which is no address here
     * @return string The address a browser fetches it at; '' without a picture or for one outside the store's files
     */
    protected function toImageUrl(string $file): string
    {
        if ($file === '') {
            return '';
        }

        $paths = Cbx::get(Paths::class);
        $file = \rtrim(\str_replace('\\', '/', $paths->getRootDirectory()), '/') . '/' . \ltrim($file, '/');
        $folder = \rtrim(\str_replace('\\', '/', $paths->getDirDataStore()), '/') . '/';

        if (!\str_starts_with($file, $folder) || \str_contains($file, '/../')) {
            return '';
        }

        $below = \implode('/', \array_map('rawurlencode', \explode('/', \substr($file, \strlen($folder)))));

        return \rtrim($paths->getUrlDataStore(), '/') . '/' . $below;
    }

    /**
     * @return string The text on one line, SUMMARY_MAX_LENGTH at most, cut at a word's end
     */
    protected function toSummary(string $text): string
    {
        $text = \trim((string) \preg_replace('/\s+/u', ' ', $text));

        if (\mb_strlen($text, 'UTF-8') <= static::SUMMARY_MAX_LENGTH) {
            return $text;
        }

        $cut = \mb_substr($text, 0, static::SUMMARY_MAX_LENGTH, 'UTF-8');
        $space = \mb_strrpos($cut, ' ', 0, 'UTF-8');

        return \rtrim(($space === false) ? $cut : \mb_substr($cut, 0, $space, 'UTF-8'), ' ,;:.-') . ' …';
    }
}
