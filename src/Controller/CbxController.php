<?php

declare(strict_types=1);

namespace Rovexo\CbxSymfony\Controller;

use Rovexo\CbxCore\Cbx;
use Rovexo\CbxCore\Customer\HostAccountSync;
use Rovexo\CbxCore\Framework\Http\EndpointAddresses;
use Rovexo\CbxCore\Framework\Http\PageAddresses;
use Rovexo\CbxCore\Framework\Http\Request as CbxRequest;
use Rovexo\CbxCore\Framework\Http\Response as CbxResponse;
use Rovexo\CbxCore\Framework\Http\ResponseDelivery;
use Rovexo\CbxCore\Framework\Kernel;
use Rovexo\CbxCore\Framework\Platform\BackOfficeUsers;
use Rovexo\CbxCore\Framework\Platform\HostUsers;
use Rovexo\CbxCore\Framework\Platform\Languages;
use Rovexo\CbxCore\Framework\Platform\Urls;
use Rovexo\CbxCore\Framework\Texts\Text;
use Rovexo\CbxSymfony\Host\SymfonyDelivery;
use Rovexo\CbxSymfony\Host\SymfonyUrls;
use Rovexo\CbxSymfony\Http\Area;
use Rovexo\CbxSymfony\Http\RequestBridge;
use Rovexo\CbxSymfony\Http\ShopPage;
use Rovexo\CbxSymfony\Security\FormToken;
use Rovexo\CbxSymfony\Start;
use stdClass;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Throwable;

/**
 * Every request for CBX: the routes of the bundle (config/routes.php) lead here, CBX's kernel answers, and the
 * answer goes back as a response of the application.
 *
 * The route says what the address means in the words of CBX. An application that wants addresses of its own for
 * pages of CBX writes a route to page() with the defaults `view` and what the view needs (`prod_id`), or calls
 * embed() from a controller of its own.
 */
class CbxController
{
    /** The screen the back office opens with */
    protected const FIRST_SCREEN = 'admindashboard';

    /** The page the storefront opens with */
    protected const FIRST_PAGE = 'productlist';

    /** What the product list was called before, with its id: an old link still says so, and CBX answers it */
    protected const FORMER_FIRST_PAGE = ['view' => 'productlisting', 'id' => 'listing_id'];

    /** Values of embed() a view takes through a setter: a list of products, a product, a page of the configurator */
    protected const SETTERS = ['list_id' => 'setListId', 'prod_id' => 'setProductId', 'page_id' => 'setPageId'];

    public function __construct(
        protected Start $start,
        protected RequestBridge $requests,
        protected EndpointAddresses $endpoints,
        protected UrlGeneratorInterface $addresses,
        protected ?FormToken $formToken = null,
    ) {
    }

    /**
     * A page or a task of the storefront: `/shop?view=cart`.
     */
    public function page(Request $request): Response
    {
        $this->readFormerFirstPage($request);

        // The product list without a list is the shop's first page, which has an address of its own
        if ($request->isMethod('GET') && !$request->isXmlHttpRequest() && $request->query->get('view') === static::FIRST_PAGE && !$request->query->has('list_id')) {
            return new RedirectResponse($this->getAddressOfFirstPage($request), Response::HTTP_MOVED_PERMANENTLY);
        }

        $readable = $this->getReadableAddress($request);

        if ($readable !== '') {
            return new RedirectResponse($readable, Response::HTTP_MOVED_PERMANENTLY);
        }

        $route = $this->getRouteOfPage($request, static::FIRST_PAGE);

        // The shop's first page is the store's main product list
        if (($route['view'] ?? '') === static::FIRST_PAGE && !isset($route['list_id']) && !$request->query->has('list_id')) {
            $this->start->forRequest();
            $listId = (int) \ConfigboxStorefrontCatalogHelper::getMainListId();

            if ($listId > 0) {
                $route['list_id'] = (string) $listId;
            }
        }

        return $this->answer($request, $route);
    }

    /**
     * An old link to the product list is read as today's: without a list it is the store's main one, like any other
     * link to the list, and it leads on to the list's readable address.
     */
    protected function readFormerFirstPage(Request $request): void
    {
        if (!$request->isMethod('GET') || $request->query->get('view') !== static::FORMER_FIRST_PAGE['view']) {
            return;
        }

        $request->query->set('view', static::FIRST_PAGE);

        if ($request->query->has(static::FORMER_FIRST_PAGE['id']) && !$request->query->has('list_id')) {
            $request->query->set('list_id', $request->query->get(static::FORMER_FIRST_PAGE['id']));
        }

        $request->query->remove(static::FORMER_FIRST_PAGE['id']);
    }

    /**
     * A page of the storefront by its words: `/shop/belt-conveyor/dimensions`, `/de/shop/kasse`. CBX reads the
     * path (the component's PageAddresses): a path nobody has is not found, one that was a page's address before
     * (a former word, another language's word) leads on to the present one, and a record that is not shown any
     * more is gone.
     */
    public function pageByPath(Request $request, string $path): Response
    {
        $cbxRequest = $this->begin($request, []);
        $read = null;

        if (\class_exists(PageAddresses::class) && $this->getUrls()?->isReadable()) {
            $read = Cbx::get(PageAddresses::class)->read($path, Cbx::get(Languages::class)->getLanguageTag());
        }

        if ($read === null || $read->parameters === []) {
            return $this->refuse($request, $cbxRequest, Response::HTTP_NOT_FOUND, new NotFoundHttpException());
        }

        // Only a request that reads is sent on: a form or a payment provider's call would lose its body
        if ($read->movedTo !== null && $request->isMethodSafe()) {
            return new RedirectResponse($this->getAddressOfPath($request, $read->movedTo, $request->query->all()), Response::HTTP_MOVED_PERMANENTLY);
        }

        // For the application's layout: which page this is (Http\ShopPage)
        $request->attributes->set(ShopPage::ATTRIBUTE, $read->parameters);

        $response = $this->answer($request, \array_map(strval(...), $read->parameters));

        if ($read->isGone && $response->getStatusCode() === Response::HTTP_OK) {
            $response->setStatusCode(Response::HTTP_GONE);
        }

        return $response;
    }

    /**
     * Where a page is that was asked by its plain address (/shop?view=cart), when the shop's addresses are made
     * of words: /shop/cart. Links of the application's own menus, old links and those of other programs arrive
     * like this. Only a page that is read: a task, a script's request and a view without words stay where they are.
     *
     * @return string '' when the request stays where it is
     */
    protected function getReadableAddress(Request $request): string
    {
        $query = $request->query->all();

        if (!$request->isMethod('GET') || $request->isXmlHttpRequest() || !\is_string($query['view'] ?? null) || $request->attributes->has('view')) {
            return '';
        }

        $this->start->forRequest();
        unset($query['option']);

        $written = $this->getUrls()?->getReadable($query, '');

        return ($written === null || $written->path === '') ? '' : $this->getAddressOfPath($request, $written->path, $written->query);
    }

    /**
     * @return string The address of the shop's first page in the language of this request, with what else the request asks
     */
    protected function getAddressOfFirstPage(Request $request): string
    {
        $query = $request->query->all();
        unset($query['view'], $query['option'], $query['path'], $query['_locale']);

        return $this->addresses->generate('cbx_page', ['_locale' => $request->getLocale()] + $query);
    }

    /**
     * @param array<array-key, mixed> $query
     * @return string The address of a page by its words, in the language of this request
     */
    protected function getAddressOfPath(Request $request, string $path, array $query): string
    {
        unset($query['path'], $query['_locale']);

        return $this->addresses->generate('cbx_page_by_path', ['_locale' => $request->getLocale(), 'path' => $path] + $query);
    }

    /**
     * @return SymfonyUrls|null null where an application has put addresses of its own behind the contract
     */
    protected function getUrls(): ?SymfonyUrls
    {
        $urls = Cbx::get(Urls::class);

        return ($urls instanceof SymfonyUrls) ? $urls : null;
    }

    /**
     * A screen or a task of the back office: `/cbx-admin?controller=adminproducts`. Only for people who work there
     * (BackOfficeUsers); CBX checks every screen and task once more by its own permissions.
     */
    public function backOffice(Request $request): Response
    {
        $this->start->forRequest();

        if (Cbx::get(BackOfficeUsers::class)->getBackOfficeUserId() === 0) {
            // What a script sent (a form's task, a call for data) gets its answer as one: the sign-in page with a
            // 200 would read as "done" to whoever sent it, and the browser cannot go there with what was posted.
            if ($this->isScriptsRequest($request)) {
                return $this->refuseScript();
            }

            // Nobody signed in: to the sign-in page, and back here after. Signed in, but not as staff: the same page
            // says so, and offers the way back to the shop and the sign-in with another account.
            return new RedirectResponse($this->addresses->generate('cbx_staff_sign_in', ['return' => $request->getRequestUri()]));
        }

        return $this->answer($request, $this->getRouteOfPage($request, static::FIRST_SCREEN));
    }

    /**
     * @return bool Whether a script waits for the answer, not a person in front of a page
     */
    protected function isScriptsRequest(Request $request): bool
    {
        return !$request->isMethodSafe() || $request->isXmlHttpRequest();
    }

    /**
     * The back office's answer to a script of somebody who is not staff (any more): 401 for nobody, 403 for an
     * account that does not work there, in the shape of the back office's answers.
     */
    protected function refuseScript(): Response
    {
        $isSomebody = Cbx::get(HostUsers::class)->isLoggedIn();
        $text = $isSomebody
            ? Text::_('HOST_NO_ACCESS_TITLE', 'This account cannot open the back office')
            : Text::_('COMMERCE2_STORE_NOT_LOGGED_IN', 'Please log in to continue.');

        return new JsonResponse(
            ['success' => false, 'errors' => [(string) $text], 'messages' => [], 'data' => new stdClass()],
            $isSomebody ? Response::HTTP_FORBIDDEN : Response::HTTP_UNAUTHORIZED
        );
    }

    /**
     * What scripts and other programs call: `/cbx-api/<controller>/<task>`, the interfaces below `/cbx-api`, and
     * the documents at the root of the website.
     */
    public function endpoint(Request $request, string $path): Response
    {
        $route = $this->endpoints->read($path);

        if ($route === null) {
            throw new NotFoundHttpException();
        }

        return $this->answer($request, $route);
    }

    /**
     * A view of CBX for a page of the application's own, from one of its controllers:
     *
     *     $list = $cbxController->embed($request, 'productlist', ['list_id' => 3]);
     *     return $this->render('home.html.twig', ['products' => $list->getBody()]);
     *
     * The template prints what CBX wants in the head and at the end of the body itself: it includes `@Cbx/_head.html.twig`
     * and `@Cbx/_body_end.html.twig` with `cbx_page`, CBX's page object (`Cbx::get(StandalonePage::class)`).
     * It never redirects and never ends the request; look at the response's status if the view can refuse.
     *
     * A view is told by a setter which list, product or configurator page it is to show, not by the request: the values
     * in SETTERS are handed over that way, as CBX's own controllers do it.
     *
     * @param array<string, mixed> $values Request values for this view only
     */
    public function embed(Request $request, string $view, array $values = []): CbxResponse
    {
        $this->begin($request, []);

        return Cbx::get(Kernel::class)->renderView($view, $values, fn (object $made) => $this->tellView($made, $values));
    }

    /**
     * Gives a view what it is to show, before it is shown.
     *
     * @param array<string, mixed> $values
     */
    protected function tellView(object $view, array $values): void
    {
        foreach (static::SETTERS as $name => $setter) {
            if (isset($values[$name]) && \is_numeric($values[$name]) && \is_callable([$view, $setter])) {
                $view->$setter((int) $values[$name]);
            }
        }
    }

    /**
     * @return array<string, string>
     */
    protected function getRouteOfPage(Request $request, string $first): array
    {
        // What the route itself says (a route of the application with `view` among its defaults) comes first
        $values = $request->attributes->get('_route_params', []);
        $route = [];

        foreach (\is_array($values) ? $values : [] as $name => $value) {
            $name = (string) $name;

            if (\is_string($value) && $name[0] !== '_') {
                $route[$name] = $value;
            }
        }

        if (!isset($route['view']) && !isset($route['controller']) && !$request->query->has('view') && !$request->query->has('controller') && !$request->request->has('controller')) {
            $route['view'] = $first;
        }

        return $route;
    }

    /**
     * @param array<string, string> $route
     */
    protected function answer(Request $request, array $route): Response
    {
        // The application's token in a form of CBX (Host\SymfonyCsrf): a wrong one is refused before CBX starts
        if ($this->formToken?->refuses($request) === true) {
            throw new AccessDeniedHttpException('The token of the form is not valid any more. Load the page again.');
        }

        $cbxRequest = $this->begin($request, $route);

        try {
            $pageToAskAgain = $this->followAccount($request);

            if ($pageToAskAgain !== null) {
                return new RedirectResponse($pageToAskAgain);
            }

            $delivery = Cbx::get(ResponseDelivery::class);
            $response = Cbx::get(Kernel::class)->handle($cbxRequest);
            $answer = ($delivery instanceof SymfonyDelivery) ? $delivery->toSymfony($response) : $this->deliverByItself($delivery, $response);
        } catch (Throwable $failure) {
            // The code says how a page failed: 404 not there, 403 not allowed. Everything else is a fault, and
            // CBX has written it into its log.
            $status = $this->getRefusalStatus($failure);

            if ($status !== null) {
                return $this->refuse($request, $cbxRequest, $status, $failure);
            }

            throw $failure;
        } finally {
            $this->start->storeSession();
        }

        return $answer;
    }

    /**
     * The status CBX refuses a request with, or null for a fault. CBX says "not there" or "not allowed" with a plain
     * exception whose code is the status. Only its own count: a library's exception that happens to carry a code
     * between 400 and 499 (an HTTP client whose call was answered 404 or 429, a database driver) is a fault of the
     * shop, and neither its status nor its message is for the visitor.
     */
    protected function getRefusalStatus(Throwable $failure): ?int
    {
        $status = (int) $failure->getCode();

        if ($status < 400 || $status > 499) {
            return null;
        }

        $class = $failure::class;

        foreach ($this->getRefusingNamespaces() as $namespace) {
            if (\str_starts_with($class, $namespace)) {
                return $status;
            }
        }

        // PHP's own exception class, as CBX's kernel and its older code throw it
        return ($class === \Exception::class) ? $status : null;
    }

    /**
     * Whose exceptions may refuse a request by their code: CBX's and the store's customization classes.
     *
     * @return list<string>
     */
    protected function getRefusingNamespaces(): array
    {
        return ['Rovexo\\CbxCore\\', 'Rovexo\\CbxSymfony\\', 'CbxCustom\\'];
    }

    /**
     * What CBX refused: a page that is not there or not allowed gets the bundle's page for it, in the
     * application's layout (SymfonyDelivery::refuse()). Everything else (what a script asked for, another status,
     * a delivery of the store's own) stays an exception for the application's error handling.
     */
    protected function refuse(Request $request, CbxRequest $cbxRequest, int $status, Throwable $failure): Response
    {
        $delivery = Cbx::get(ResponseDelivery::class);
        $isPage = \in_array($request->attributes->get('_route'), [...ShopPage::ROUTES, 'cbx_back_office'], true)
            && $cbxRequest->getOutputMode() !== CbxRequest::OUTPUT_ALONE
            && !$request->isXmlHttpRequest();

        if (!$isPage || !$delivery instanceof SymfonyDelivery || !\in_array($status, [Response::HTTP_FORBIDDEN, Response::HTTP_NOT_FOUND, Response::HTTP_GONE], true)) {
            throw new HttpException($status, $failure->getMessage(), $failure);
        }

        try {
            // What a class of Symfony says is for developers; what CBX says is written for the person
            return $delivery->refuse($status, ($failure instanceof HttpException) ? '' : $failure->getMessage());
        } catch (Throwable) {
            throw new HttpException($status, $failure->getMessage(), $failure);
        }
    }

    /**
     * @param array<string, string> $route What the address means, in the words of CBX
     */
    protected function begin(Request $request, array $route): CbxRequest
    {
        $this->start->forRequest();

        $cbxRequest = $this->requests->toCbx($request, ['option' => 'com_configbox'] + $route);
        Cbx::container()->set(CbxRequest::class, $cbxRequest);

        return $cbxRequest;
    }

    /**
     * Lets CBX's session follow who is signed in at the application: a sign-in or a sign-out that happened in the
     * application's own pages (Security, a login form of its own) is taken over, and an account its company
     * suspended is signed out. A CMS does this in its own events; here it is done at the start of every storefront
     * request that brings cookies or has somebody signed in. Any other request has nobody to follow, and begins no
     * session for it.
     *
     * @return string|null The page to ask again, where the visitor was just signed out
     */
    protected function followAccount(Request $request): ?string
    {
        if ($request->attributes->get(Area::ATTRIBUTE) !== Area::STOREFRONT) {
            return null;
        }

        // Somebody can be signed in without a cookie: a token of the application's own firewall
        if ($request->cookies->count() === 0 && !Cbx::get(HostUsers::class)->isLoggedIn()) {
            return null;
        }

        $sync = Cbx::get(HostAccountSync::class);
        $sync->sync();

        return $sync->getPageToAskAgain();
    }

    /**
     * A store that put its own class behind ResponseDelivery sends the response its own way.
     */
    protected function deliverByItself(ResponseDelivery $delivery, CbxResponse $response): Response
    {
        return new \Symfony\Component\HttpFoundation\StreamedResponse(static fn () => $delivery->deliver($response), $response->getStatus());
    }
}
