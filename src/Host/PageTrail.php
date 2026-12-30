<?php

declare(strict_types=1);

namespace Rovexo\CbxSymfony\Host;

/**
 * The way to the page being built, as CBX names it: a product list, a product, a legal page.
 *
 * With `cbx.layout_breadcrumb` the application's layout shows the trail, and CBX's views hand their part to it
 * instead of drawing one of their own (SymfonyDocument::addToHostBreadcrumb()). The layout gets the steps as
 * `cbx_breadcrumb` and puts its own beginning in front of them (the home page, the shop).
 */
class PageTrail
{
    /** @var list<array{title: string, url: string}> */
    protected array $steps = [];

    /**
     * @param string $url '' for the page itself, which is not linked
     */
    public function add(string $title, string $url = ''): void
    {
        $this->steps[] = ['title' => $title, 'url' => $url];
    }

    /**
     * @return list<array{title: string, url: string}> In the order CBX named them; the last one is the page itself
     */
    public function getSteps(): array
    {
        return $this->steps;
    }

    public function clear(): void
    {
        $this->steps = [];
    }
}
