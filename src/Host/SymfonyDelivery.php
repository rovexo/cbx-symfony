<?php

declare(strict_types=1);

namespace Rovexo\CbxSymfony\Host;

use Rovexo\CbxCore\Framework\Events\Observers;
use Rovexo\CbxCore\Cbx;
use Rovexo\CbxCore\Framework\Http\CapturedResponse;
use Rovexo\CbxCore\Framework\Http\CollectedCookies;
use Rovexo\CbxCore\Framework\Http\CollectedHead;
use Rovexo\CbxCore\Framework\Http\Cookies;
use Rovexo\CbxCore\Framework\Http\EmptyResponse;
use Rovexo\CbxCore\Framework\Http\FailureResponse;
use Rovexo\CbxCore\Framework\Http\FileResponse;
use Rovexo\CbxCore\Framework\Http\RedirectResponse;
use Rovexo\CbxCore\Framework\Http\Request;
use Rovexo\CbxCore\Framework\Http\Response;
use Rovexo\CbxCore\Framework\Http\ResponseDelivery;
use Rovexo\CbxCore\Framework\Mvc\View;
use Rovexo\CbxCore\Framework\Platform\HostUsers;
use Rovexo\CbxCore\Framework\Platform\Languages;
use Rovexo\CbxCore\Framework\Platform\Messages;
use Rovexo\CbxCore\Framework\Platform\Paths;
use Rovexo\CbxCore\Framework\Platform\ResponseHead;
use Rovexo\CbxCore\Framework\Platform\Standalone\StandalonePage;
use Rovexo\CbxCore\Framework\Texts\Text;
use Rovexo\CbxCore\Framework\Platform\Urls;
use Rovexo\CbxCore\Framework\Session\Session;
use Rovexo\CbxCore\Pricing\Currency\CurrencyChoices;
use Rovexo\CbxCore\Pricing\Views\BlockCurrenciesView;
use Rovexo\CbxCore\Store\Views\Admin\MainMenuView;
use Rovexo\CbxSymfony\Accounts\SignedIn;
use Rovexo\CbxSymfony\Http\ResponseBridge;
use Symfony\Component\HttpFoundation;
use Symfony\Component\HttpKernel\EventListener\AbstractSessionListener;
use Twig\Environment;

/**
 * The last step of a request: CBX's response becomes the application's.
 *
 * A page goes into the application's layout (`cbx.layout`), with what CBX collected for its head. A page that asks
 * for a bare document (a dialog's content in a frame) gets `@Cbx/document.html.twig`, without the website around it.
 * Everything else - data, a file, a redirect - goes out as it is.
 *
 * A page of the back office gets the bundle's frame around it (`cbx.back_office_frame`): the side bar with CBX's own
 * menu and the bar with the store's and the person's menus. What the menu holds is CBX's alone: its menu view is
 * printed there as it is, so that an entry a store adds (onConfigboxGetAdminMenu) is in it too.
 *
 * The bundle's controller takes toSymfony(), so that listeners and tests of the application see a normal response.
 */
class SymfonyDelivery implements ResponseDelivery
{
    public function __construct(
        protected Request $request,
        protected StandalonePage $page,
        protected Languages $languages,
        protected Urls $urls,
        protected Messages $messages,
        protected HostConfig $config,
        protected ResponseHead $head,
        protected Cookies $cookies,
        protected Environment $twig,
        protected HostUsers $users,
        protected SignedIn $signedIn,
        protected Paths $paths,
        protected PageTrail $trail,
    ) {
    }

    /**
     * For code of CBX that delivers by itself.
     */
    public function deliver(Response $response): void
    {
        $this->toSymfony($response)->send();
    }

    public function toSymfony(Response $response): HttpFoundation\Response
    {
        if ($response instanceof RedirectResponse && $response->getMessage() !== '') {
            $this->messages->sendSystemMessage($response->getMessage(), $response->getMessageType());
        }

        // A page and a task's own output (JSON, a fragment) pass the stores' observers first: they change pages there
        if (!$this->goesOutAsItIs($response)) {
            $body = $response->getBody();
            Observers::triggerEvent('onBeforeRender', [&$body]);
            $response->setBody($this->isPage($response) ? $this->getPage((string) $body, $response->isPublic()) : (string) $body);
        }

        // Before the answer goes out: the browser's next request may come before this one has ended, and has to
        // find the session as this request left it. Storing may set the session's cookie, so the cookies come last.
        $session = Cbx::container()->getSharedReference()[Session::class] ?? null;

        if ($session instanceof Session) {
            $session->store();
        }

        // What code of CBX said about the answer without a response in its hands (a status, "this is private"):
        // the response's own values win, and each header goes out once
        if ($this->head instanceof CollectedHead) {
            $this->head->applyTo($response);
        }

        $answer = (new ResponseBridge())->toHttpFoundation($response, ($this->cookies instanceof CollectedCookies) ? $this->cookies->take() : []);

        // Symfony makes every answer private when the request looked into the session, and asking "who is signed
        // in" does. CBX knows better which of its answers are the same for everyone (a discovery document, a page
        // for caches): those keep what CBX said, unless a cookie goes out with them.
        if ($this->isForEveryone($answer)) {
            $answer->headers->set(AbstractSessionListener::NO_AUTO_CACHE_CONTROL_HEADER, 'true');
        }

        return $answer;
    }

    /**
     * The page for what CBX refused: a screen that is not part of this shop (an add-on it has not, a record that is
     * gone) or that the person may not open. In the application's layout, with the way on, and with the status
     * CBX gave. The content is `@Cbx/unavailable.html.twig`.
     *
     * @param int $status 403, 404 or 410
     * @param string $reason What CBX said about it, for the person ("This record was not found among your sales
     *                       partners."); empty when it said nothing
     */
    public function refuse(int $status, string $reason = ''): HttpFoundation\Response
    {
        $isForbidden = $status === HttpFoundation\Response::HTTP_FORBIDDEN;
        $title = $isForbidden ? Text::_('HOST_FORBIDDEN_TITLE', 'You cannot open this page') : Text::_('HOST_UNAVAILABLE_TITLE', 'This page is not available');

        $this->page->title = $title;

        $body = $this->twig->render('@Cbx/unavailable.html.twig', [
            'cbx_status' => $status,
            'cbx_title' => $title,
            'cbx_reason' => \trim($reason),
            'cbx_is_back_office' => $this->urls->isAdminArea(),
            'cbx_is_signed_in' => $this->users->isLoggedIn(),
            'cbx_sign_in_url' => $this->urls->isAdminArea() ? '' : (string) \ConfigboxLoginHelper::getLoginUrl(),
        ]);

        return $this->toSymfony((new Response($body, $status, ['Cache-Control' => 'no-store']))->setIndexable(false));
    }

    /**
     * For the frame of the back office: CBX's menu as CBX prints it. Made before the page's template is, because
     * the menu's views name styles and scripts for the head.
     *
     * @param array{name: string, token: string}|null $staff
     * @return array{menu: string}|null Null where there is no frame: the storefront, a dialog's content, nobody
     *         signed in, and an application that draws its own (`cbx.back_office_frame: false`)
     */
    protected function getFrame(?array $staff): ?array
    {
        if ($staff === null || !$this->config->backOfficeFrame) {
            return null;
        }

        return [
            'menu' => (string) View::getView(MainMenuView::class)->getHtml(),
            // CBX's own logo for a dark ground, from the component's assets: the same file in the light and the dark scheme
            'logo' => \rtrim($this->paths->getUrlAssets(), '/') . '/images/cbx-logo-on-dark.svg',
        ];
    }

    /**
     * For the frame or the bar of the back office: who is signed in, and the token of the form that signs out.
     *
     * @return array{name: string, token: string}|null Null on the storefront and in a dialog's content
     */
    protected function getStaff(bool $isBare): ?array
    {
        if ($isBare || !$this->urls->isAdminArea() || !$this->users->isLoggedIn()) {
            return null;
        }

        $name = $this->users->getUserFullName();

        return [
            'name' => ($name !== '') ? $name : $this->users->getUserName(),
            'token' => $this->signedIn->getFormToken(),
        ];
    }

    protected function isForEveryone(HttpFoundation\Response $answer): bool
    {
        return $answer->headers->hasCacheControlDirective('public') && $answer->headers->getCookies() === [];
    }

    /**
     * Whether nothing is done to the body: redirects, files, failures, and what a task captured whole or has sent.
     */
    protected function goesOutAsItIs(Response $response): bool
    {
        return $response instanceof RedirectResponse
            || $response instanceof FileResponse
            || $response instanceof EmptyResponse
            || $response instanceof FailureResponse
            || $response instanceof CapturedResponse && ($response->isComplete() || $response->wasStreamed());
    }

    /**
     * Whether the body goes into the application's layout.
     */
    protected function isPage(Response $response): bool
    {
        return !$this->goesOutAsItIs($response)
            && $this->request->getOutputMode() !== Request::OUTPUT_ALONE
            && \in_array($response->getMimeType(), ['', 'text/html'], true);
    }

    /**
     * @param bool $isForEveryone Whether CBX says that caches may keep this page: nothing of one visitor goes into it
     */
    protected function getPage(string $body, bool $isForEveryone = false): string
    {
        $isBare = $this->request->getOutputMode() === Request::OUTPUT_DOCUMENT;
        $languageTag = $this->languages->getLanguageTag();
        $staff = $this->getStaff($isBare);
        $frame = $this->getFrame($staff);

        return $this->twig->render('@Cbx/page.html.twig', [
            'cbx_layout' => $isBare ? '@Cbx/document.html.twig' : ($this->urls->isAdminArea() ? $this->config->backOfficeLayout : $this->config->layout),
            'cbx_page' => $this->page,
            'cbx_body' => $body,
            'cbx_language' => $languageTag,
            'cbx_is_back_office' => $this->urls->isAdminArea(),
            'cbx_site_name' => $this->config->siteName,
            'cbx_staff' => $staff,
            'cbx_frame' => $frame,
            'cbx_currencies' => $isForEveryone ? '' : $this->getCurrencies($isBare),
            'cbx_breadcrumb' => $this->trail->getSteps(),
        ]);
    }

    /**
     * CBX's choice of the currency, for the layout of the storefront to print where it likes (`cbx_currencies`).
     *
     * @return string Empty in the back office, in a dialog's content and for a store with one currency; and in a page
     *                for caches, since the choice is a form with the visitor's token
     */
    protected function getCurrencies(bool $isBare): string
    {
        if ($isBare || $this->urls->isAdminArea() || !Cbx::get(CurrencyChoices::class)->storeHasChoice()) {
            return '';
        }

        return (string) View::getView(BlockCurrenciesView::class)->getHtml();
    }
}
