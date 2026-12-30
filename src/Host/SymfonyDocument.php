<?php

declare(strict_types=1);

namespace Rovexo\CbxSymfony\Host;

use Rovexo\CbxCore\Framework\Http\Request;
use Rovexo\CbxCore\Framework\Platform\Standalone\StandaloneDocument;
use Rovexo\CbxCore\Framework\Platform\Standalone\StandalonePage;
use Rovexo\CbxCore\Framework\Platform\Urls;

/**
 * The page being built: what CBX wants in its head is collected in a page object (StandalonePage of CBX), and the
 * bundle's template `@Cbx/page.html.twig` prints it into the application's layout.
 *
 * CBX writes the import map for its scripts itself. An application that has an import map of its own (AssetMapper)
 * has to merge the two: a page can rely on one only. That is not supported.
 */
class SymfonyDocument extends StandaloneDocument
{
    public function __construct(
        StandalonePage $page,
        Request $request,
        Urls $urls,
        protected HostConfig $config,
        protected PageTrail $trail,
    ) {
        parent::__construct($page, $request, $urls);
    }

    /**
     * With `cbx.layout_breadcrumb` the application's layout shows the way to a page of the storefront: the step is
     * kept for it (`cbx_breadcrumb`), and the view draws no trail of its own. The back office has none.
     */
    public function addToHostBreadcrumb(string $title, string $url = ''): bool
    {
        if (!$this->config->layoutBreadcrumb || $this->urls->isAdminArea()) {
            return false;
        }

        $this->trail->add($title, $url);

        return true;
    }
}
