# How the bundle hosts CBX

This page is for a developer or an AI agent who has never seen this code. It says which part owns
what, how CBX starts, which way a request takes, which class answers which question of CBX, and
where to look when something is wrong. Paths are relative to the package (`src/Start.php`), or to
the application where the text says so.

What you can change, and how, is on the other pages: [Configuration](configuration.md),
[Accounts and staff](accounts.md), [The back office](back-office.md), [Extending](extending.md).
What changed between versions: [Upgrading](upgrading.md).

## 1. The three layers

| Layer | Where | It owns |
|---|---|---|
| The application | your Symfony project | The website, its layout, its routes and firewalls, `DATABASE_URL`, `MAILER_DSN`, `DEFAULT_URI`, the deployment |
| The bundle | `rovexo/cbx-symfony`, namespace `Rovexo\CbxSymfony` | The **host** of CBX: routes for CBX's addresses, the turn from Symfony's request to CBX's and back, accounts and roles for an application that has none, the frame of the back office, the staff's sign-in pages, console commands |
| The component | `rovexo/cbx-lib`, namespace `Rovexo\CbxCore` | CBX itself: products with their pages, questions and answers, prices, cart, checkout, quotes, orders, the screens of the back office, its own database tables, its own session, its update scripts, the customization folder |

The bundle never changes the component, and the component knows no Symfony. They meet in the
**contracts**: interfaces in the component's `src/Framework/Platform/`
(`Rovexo\CbxCore\Framework\Platform`). CBX asks a contract; the host names the class that answers.

There are two containers, and they stay apart:

- **Symfony's container** holds the bundle's services (`config/services.php`): the controllers,
  `Start`, `Host\SymfonyHost`, `Host\HostConfig`, the listeners, the commands, the Twig extension,
  `Search\CatalogSearch`.
- **CBX's container** (`Rovexo\CbxCore\Framework\Container`, reached with `Cbx::get()`) makes the
  classes behind the contracts (`src/Host/`) and the bundle's account classes (`src/Accounts/`).
  It fills their constructors itself. Of Symfony they get five things, through a service locator
  that `SymfonyHost` holds: `RequestStack`, `RequestContext`, Twig's `Environment`, and, where the
  application has them, Security's token storage and the mailer. The first three are services of
  CBX's container under their own names; the last two are asked from `Host\SymfonyServices`, the
  locator as a class of its own, so that a class which extends `SymfonyMailer` or `SignedIn` has
  a constructor CBX can fill.

## 2. How CBX starts

Nothing of CBX runs until something needs it.

1. **The classes become known.** `CbxBundle::loadExtension()` and `CbxBundle::boot()` call
   `ComponentLoader::load()`, which requires the component's `src/autoload.php` once per process.
   That starts nothing. Without the file the application works without CBX.
2. **A controller, a command or a service calls `Start`** (`src/Start.php`, a public service).

| Caller | Call | What it declares before `Cbx::boot()` |
|---|---|---|
| The bundle's controllers, `Security\AccountUserProvider`, `Search\CatalogSearch` in a request | `Start::forRequest()` | `Runtime::declare(console: false, trusted: false)` and `Runtime::applyUpdatesAtBoot(false)` |
| `cbx:host:install`, `cbx:account:create`, `cbx:scheduled:run` | `Runtime::applyUpdatesAtBoot(false)`, then `Start::cbx()` | Console and trusted, by PHP's `cli` |
| A script of your own | `Start::inScript($kernel)` | `Runtime::declare(console: true, trusted: true)` and `Runtime::applyUpdatesAtBoot(false)` |
| The Twig function `cbx_text()`, `Security\SecondStepChecker` | `Start::cbx()` | Nothing of their own |
| CBX's own commands (`configbox:migrate` ...) | `Cbx::boot($host)` directly, from `Console\CbxCommandLoader` | The command says itself whether pending updates may run |

`Start::cbx()` does two things:

1. `Cbx::boot($this->host)` with `Host\SymfonyHost`. CBX checks the version of the contracts
   (`SymfonyHost::getContractsVersion()` against the component's `Contracts::VERSION`), registers
   the host's services, loads the engine. A host that does not fit is refused with the exception
   `HostRefused` and a text that says what to install. A second call does nothing.
2. Once per `Start`: `tellWhetherUpToDate()`. When the database has CBX's table of system
   variables, it asks `Updates::confirmUpToDate()`: one statement that says whether no update is
   pending and none has failed. Then CBX keeps what it has read about tables and columns for the
   rest of the request. While updates are pending, nothing is said and CBX goes on asking the
   database.

**A request never updates the database.** `Runtime::applyUpdatesAtBoot(false)` says so before the
start; `bin/console configbox:migrate` does it, as a step of the deployment (section 9).

At the end, two more calls of `Start`:

- `storeSession()` before the response leaves: the browser's next request may come before this one
  has ended, and has to find CBX's session as this request left it. `CbxController::answer()`
  calls it in a `finally`.
- `endRequest()` after the response has gone: `EventListener\RequestEndListener` listens to
  `kernel.terminate` and calls `Kernel::forgetRequest()` of CBX, which does what CBX left for
  after the answer and forgets every service of the request.

### The rule: do not ask CBX back while you answer a contract

A class behind a contract is asked by CBX at any moment, also while CBX starts and while it reads
a text. If the answer asks CBX for something that asks the same contract again, the request goes
round in a circle.

- Answer from `HostConfig`, from Symfony's objects and from the contracts the constructor was
  handed.
- `SymfonyHost::getCustomizationDir()` is asked before the first service is made: it reads the
  configuration and never calls `Cbx::get()`.
- `Host\SymfonyLanguages::getBackOfficeLanguageTag()` shows the guard for a case that cannot be
  avoided: reading the account may ask for a text's language, so the method answers `''` while it
  is reading (`$isAskingForAccount`).
- The few places that do ask a service of CBX do it for a link or for the finished page, not
  during the start: `SymfonyUrls::getReadable()` (the component's `PageAddresses`) and
  `SymfonyDelivery` (CBX's menu view, the currency choice, the session).

## 3. Routes

An application imports `config/routes.php` once (`config/routes/cbx.yaml`). The file asks the
bundle's own route loader, `Routing\CbxRouteLoader` (service `cbx.routing.loader`, type `cbx`),
which makes the routes from `HostConfig`: a routes file cannot read `cbx.languages`. There is one
route per area, not one per page: CBX finds the page or the task itself. `/shop` stands for
`cbx.storefront_path` (or the language's entry of `cbx.storefront_paths`), `/cbx-admin` for
`cbx.back_office_path`, `/de` for every language but the first.

| Route | Address | Methods | Controller | Area |
|---|---|---|---|---|
| `cbx_page` | `/shop`, `/de/shop` | any | `CbxController::page` | storefront |
| `cbx_page_by_path` | `/shop/{path}`, `/de/shop/{path}` | any | `CbxController::pageByPath` | storefront |
| `cbx_endpoint` | `/cbx-api/...`, `/de/cbx-api/...` | any | `CbxController::endpoint` | storefront |
| `cbx_document` | `/llms.txt`, `/.well-known/...` | any | `CbxController::endpoint` | storefront |
| `cbx_staff_sign_in` | `/cbx-admin/sign-in` | GET, POST | `StaffSignInController::signIn` | back office |
| `cbx_staff_sign_in_confirm` | `/cbx-admin/sign-in/confirm` | POST | `StaffSignInController::confirm` | back office |
| `cbx_staff_sign_in_passkey_options` | `/cbx-admin/sign-in/passkey-options` | POST | `StaffSignInController::passkeyOptions` | back office |
| `cbx_staff_sign_in_passkey` | `/cbx-admin/sign-in/passkey` | POST | `StaffSignInController::passkey` | back office |
| `cbx_staff_sign_in_help` | `/cbx-admin/sign-in/help` | GET, POST | `StaffSignInController::help` | back office |
| `cbx_staff_sign_in_cancel` | `/cbx-admin/sign-in/cancel` | POST | `StaffSignInController::cancel` | back office |
| `cbx_staff_sign_out` | `/cbx-admin/sign-out` | POST | `StaffSignInController::signOut` | back office |
| `cbx_staff_security` | `/cbx-admin/security` | GET | `StaffSecurityController::show` | back office |
| `cbx_staff_security_act` | `/cbx-admin/security/{action}` | POST | `StaffSecurityController::act` | back office |
| `cbx_back_office` | `/cbx-admin` | any | `CbxController::backOffice` | back office |

- **The area** is the request attribute `_cbx_area` (`Http\Area::ATTRIBUTE`), `storefront` or
  `back_office`. `SymfonyUrls::isAdminArea()` reads it, and with it CBX decides which side it is
  on. A route of your own to a controller of the bundle sets the same attribute among its
  defaults.
- **Localized routes.** The three routes of the storefront are localized routes as Symfony makes
  them from `path: {en: ..., de: ...}`: in the collection they are `cbx_page.en`, `cbx_page.de`
  with `_locale` and `_canonical_route` among their defaults, a request has `cbx_page` as its
  `_route` in every language, and `generate('cbx_page', ['_locale' => 'de'])` picks the German
  one. After them the loader adds a route under the bare name with the main language's address:
  no request reaches it (the main language's route has the same address and comes first), it only
  makes the address for a locale the shop does not speak, where Symfony alone finds no route.
- **Languages in the address.** The first language of `cbx.languages` has no code in its address.
  Every other one has its locale in front: `/de/shop`. Each route says which it is with the
  default `_cbx_language_in_address` (`CbxRouteLoader::LANGUAGE_IN_ADDRESS`). Symfony reads
  `_locale` from the route; `SymfonyLanguages::getLanguageTag()` turns the locale into CBX's
  language tag. A request without a language in its address may name it with `lang` (a tag,
  `de-DE`, or a locale, `de`). The back office has one address for all languages and speaks the
  language of the account that is signed in.
- **Links through the router.** `SymfonyUrls` writes a link of CBX with
  `router->generate()` on `cbx_page`, `cbx_page_by_path`, `cbx_endpoint` and `cbx_back_office`,
  always as a whole address. The router is one of the services handed to the host
  (`Host\SymfonyServices`), asked on the first link and not in the constructor. Where the
  application has no route of that name, or no router is at hand, `SymfonyUrls::generate()`
  answers null and the address is put together from `HostConfig` as before.
- **Addresses made of words.** With `cbx.readable_addresses` (on by default) a page has an address
  like `/shop/belt-conveyor/dimensions`. `SymfonyUrls::writeForStorefront()` writes them and
  `CbxController::pageByPath()` reads them; the words themselves come from the component's
  `Framework\Http\PageAddresses`. A page asked by its plain address with GET is sent on with 301.
  Details: [Extending](extending.md#addresses-made-of-words).
- **The endpoints.** What `/cbx-api/...` and the documents at the root of the website mean is the
  component's own table, `Framework\Http\EndpointAddresses`: `/cbx-api/<controller>/<task>`, and
  the interfaces `/cbx-api/v1/...`, `/cbx-api/mcp`, `/cbx-api/acp/...`, `/cbx-api/ucp/...`. The
  bundle keeps no copy. The route `cbx_document` takes exactly the addresses that
  `EndpointAddresses::getRootDocuments()` names; every other address at the root stays the
  application's.

## 4. A request's way

### A page of the storefront

1. The route leads to `CbxController::page()` or `pageByPath()`.
2. `page()` first looks for three cases that end in a 301: an old link to the product list
   (`view=productlisting`), the product list without a list (`view=productlist`, which is the
   shop's first page), and a plain address that has words (`getReadableAddress()`).
3. `getRouteOfPage()` takes what the route itself says (`view` among a route's defaults comes
   before the query). Without a view the storefront opens with `productlist` and the store's main
   list.
4. `answer()` calls `begin()`: `Start::forRequest()`, then `Http\RequestBridge::toCbx()` makes
   CBX's request from Symfony's (query, posted values, server values, cookies, uploaded files in
   the shape of `$_FILES`), with the route's values in front of the query. The request is put
   into CBX's container.
5. `followAccount()` lets CBX's session follow who is signed in at the application
   (`HostAccountSync::sync()` of CBX). Only for the storefront, and only for a request that brings
   cookies or has somebody signed in.
6. `Kernel::handle()` of CBX runs the view or the task and returns CBX's response.
7. `Host\SymfonyDelivery::toSymfony()` makes the application's response:
   - a redirect's message goes into the flash messages (`SymfonyMessages`);
   - a page and a task's own output pass the stores' observers (`onBeforeRender`);
   - **a page** (HTML, and not asked with `output_mode=view_only`) is rendered by
     `@Cbx/page.html.twig`, which extends the layout: `cbx.layout` on the storefront,
     `cbx.back_office_layout` in the back office, `@Cbx/document.html.twig` for a bare document
     (`output_mode=in_html_doc`, the content of a dialog);
   - CBX's session is stored;
   - the status and headers CBX named outside a task are applied (`CollectedHead`);
   - `Http\ResponseBridge` turns CBX's response into one of HttpFoundation and adds the cookies
     CBX set (`CollectedCookies::take()`).
8. `answer()` stores CBX's session once more in its `finally`, and returns the response to
   Symfony. Listeners and tests of the application see a normal response.

| CBX's response | HttpFoundation |
|---|---|
| A redirect | `RedirectResponse` |
| A file with a path | `BinaryFileResponse`; a temporary file is deleted after sending |
| A file that is written while it is sent | `StreamedResponse` |
| Output a task has sent already | `Http\SentResponse`: nothing follows, not even the headers again |
| Everything else | `Response` with the body as it is |

### A screen of the back office

1. `CbxController::backOffice()` starts CBX and asks `BackOfficeUsers::getBackOfficeUserId()`.
2. Nobody of the staff: a person is redirected to `cbx_staff_sign_in` with `return`; a script (a
   request whose method changes something, such as POST, or one marked
   `X-Requested-With: XMLHttpRequest`) gets JSON with 401, or 403 when an account is signed in
   that does not work there (`isScriptsRequest()`, `refuseScript()`).
3. Else `answer()` as above. The back office opens with the screen `admindashboard`. CBX checks
   every screen and task once more by its own permissions.
4. In `SymfonyDelivery::getPage()` a page of the back office gets the frame: `getStaff()` names who
   is signed in and the token of the sign-out form, `getFrame()` brings CBX's menu view and the
   logo's address, and `page.html.twig` draws `_frame_sidebar.html.twig` and
   `_frame_topbar.html.twig` around the screen (section 8).

The pages `cbx_staff_sign_in...` and `cbx_staff_security...` are the bundle's own
(`StaffSignInController`, `StaffSecurityController`). They ask CBX's services for every check and
render Twig templates of the bundle.

### An endpoint or a script's request

1. `CbxController::endpoint()` asks `EndpointAddresses::read($path)`. An address it does not know
   is a `NotFoundHttpException`.
2. `answer()` as above. The answer is no page: JSON, a fragment, a file or a redirect goes out as
   it is, without layout.
3. A script of a page of CBX calls `/cbx-api/<controller>/<task>` on the storefront
   (`SymfonyUrls::getEndpointUrl()`), and `/cbx-admin?controller=...&task=...` in the back office.

### What CBX refuses: 403, 404, 410

When CBX throws with a code from 400 to 499, `CbxController::refuse()` decides:

- **The bundle's page** for a page of the storefront or the back office (the routes of
  `Http\ShopPage::ROUTES` and `cbx_back_office`), asked by a person (no `view_only`, no
  `XMLHttpRequest`), with the status 403, 404 or 410: `SymfonyDelivery::refuse()` renders
  `@Cbx/unavailable.html.twig` as the content of a page, in the layout and, in the back office,
  inside the frame. The response has the status CBX gave, `Cache-Control: no-store`, and is not
  for search engines.
- **An `HttpException`** with that status for everything else: an endpoint, a script's request,
  another status, a delivery class of your own. The application's error handling answers.

Any other failure is thrown on as it is. A path made of words that nobody has is 404; the word of
a record that is not shown any more answers with 410.

## 5. Who answers which contract

Every entry of `SymfonyHost::getServices()` (`src/Host/SymfonyHost.php`). Classes without a
namespace in the table are in `Rovexo\CbxSymfony\Host`.

| Contract of CBX | Class | What it does |
|---|---|---|
| `Paths` | `SymfonyPaths` | Where CBX's folders are (`cbx.*_dir`) and at which address a browser reaches the public ones (`/cbx/...`) |
| `Urls` | `SymfonyUrls` | Writes CBX's links as addresses of the routes: storefront, back office, endpoints, by words; the site's address from the request context; the installation's address for the licence |
| `Languages` | `SymfonyLanguages` | The request's language tag from the locale, the back office's from the account, the list of `cbx.languages` |
| `HostSettings` | `SymfonyHostSettings` | CBX's and Symfony's version, the debug switch, the secret, the site's name |
| `DatabaseAccess` | `SymfonyDatabaseAccess` | Reads `cbx.database_url` into credentials; CBX opens its own connection with them |
| `ResponseHead` | `CollectedHead` (CBX's) | Keeps a status and headers that code of CBX names outside a task, for `SymfonyDelivery` |
| `ResponseDelivery` | `SymfonyDelivery` | CBX's response becomes the application's: layout, frame, session, cookies; the page for 403, 404, 410 |
| `Cookies` (`Framework\Http`) | `CollectedCookies` (CBX's) | Keeps CBX's cookies until the response is made |
| `Document` | `SymfonyDocument` | Collects title, meta tags, styles and scripts of the page in CBX's `StandalonePage`, and with `cbx.layout_breadcrumb` the steps of the breadcrumb in `PageTrail` |
| `Messages` | `SymfonyMessages` | Messages for the person go into the session's flash messages (`cbx-message`, `cbx-notice`, `cbx-warning`, `cbx-error`) |
| `ErrorHandling` | `SymfonyErrorHandling` | CBX sets PHP's own error handlers and writes into its log; without a logger in the application, PHP's messages from CBX's files go to PHP's error log as well |
| `HostEvents` | `SymfonyHostEvents` | Every event of CBX goes to Symfony's event dispatcher as `cbx.<name>`, after CBX's observers |
| `Csrf` | `SymfonyCsrf` | The field `_csrf_token` with Symfony's CSRF token `cbx`; an empty value where the application has no CSRF protection, which tells CBX that the host checks none. `CbxController::answer()` refuses a request that carries the field with a wrong value |
| `HostLog` | `SymfonyHostLog` | Every line CBX logs goes to the application's logger, channel `cbx`; with `cbx.log_files: false` it is the only place |
| `CacheStore` (`Framework\Cache`) | `Cache\SymfonyCacheStore`, only with `cbx.cache_pool` | CBX's cache in a cache pool of the application, locks from `symfony/lock`; without the setting CBX keeps its files |
| `HostUsers` | `SymfonyHostUsers` | Accounts: who is signed in, names, passwords, sign-in and sign-out, registering |
| `BackOfficeUsers` | `SymfonyBackOfficeUsers` | Who works in the back office, access levels, capabilities |
| `BackOfficeMenu` | `SymfonyBackOfficeMenu` | Says where CBX's menu is: in the frame's side bar, or in CBX's own column without the frame |
| `StaffRights` | `SymfonyStaffRights` | Roles and people for CBX's permission screens: list, save, create, who holds a permission |
| `AccountSecurity` | `SymfonyAccountSecurity` | Second sign-in step, backup codes, passkeys in CBX's own store; off with `cbx.account_security: false` |
| `Mailer` | `SymfonyMailer` | Sends CBX's mails through the application's mailer |
| `CommandLine` (`Framework\Console`) | made by `SymfonyHost::getCommandLine()` | How the console is called (`php bin/console`), for what CBX tells people to type and for commands it starts itself |

Beside the contracts the host names classes of its own, which the classes above ask for in their
constructors:

| Name | What it is |
|---|---|
| `Host\HostConfig` | What `config/packages/cbx.yaml` says, with its values resolved |
| `StandaloneSettings`, `StandalonePage` (CBX's `Framework\Platform\Standalone`) | The settings and the page object of CBX's own example host, which `SymfonyPaths`, `SymfonyUrls`, `SymfonyHostSettings` and `SymfonyDocument` build on |
| `RequestStack`, `RequestContext`, Twig's `Environment` | Symfony's own objects, fetched from Symfony's container when first needed |
| `Host\SymfonyServices` | What the bundle may ask of Symfony's container (PSR-11): the three above, `mailer` and `security.token_storage`; `has()` says whether the application has one |
| `Host\PageTrail` | The way to the page being built, for a layout that shows a breadcrumb (`cbx_breadcrumb`) |
| `Accounts\AccountStore` | The bundle's tables for accounts and roles |
| `Accounts\RoleBook` | What the roles of an account add up to |
| `Accounts\SignedIn` | Who is signed in, in this request |
| `Accounts\AccountEvents` | Tells CBX that an account was stored or deleted outside of CBX |

One more service is put into CBX's container elsewhere: `CbxController::begin()` sets CBX's
`Request` for each request.

**What the bundle does not bring.** `HostCommerce`, `HostGroups`, `BackOfficeSignIn`,
`HostOrders`, `HostTaxes`, `StorefrontMenu`, `SearchIndex`, `SampleData`, `TestPaths`,
`HostPrices`, `AccountGroups`, `RecordPages`, `SetupQuestions`, `MenuPages` and `SearchProviders`.
For these CBX's own default answers, which for most of them is "this host has none". The
database connection, the session and the filter for HTML are CBX's own too.

### Replacing one

```yaml
# config/packages/cbx.yaml
cbx:
    services:
        Rovexo\CbxCore\Framework\Platform\Urls: App\Cbx\MyUrls
```

- `HostConfig::$services` is laid over the bundle's list in `SymfonyHost::getServices()`: your
  entry takes the place of the bundle's class. The key is the contract's class name, or one of
  the bundle's own names in the second table (`Rovexo\CbxSymfony\Accounts\AccountStore`).
- CBX's container makes your class and fills its constructor. It can ask for contracts of CBX,
  for the names in the second table, and for other classes CBX's container can make. It is not a
  service of Symfony's container.
- Extend the bundle's class and change one method. No class of the bundle is `final`, and no
  member is `private`.
- A class of the store under `CbxCustom\Framework\Platform\<Contract>` in the customization
  folder comes before both: CBX's container looks there first.
- `bin/console configbox:platform:check` says whether every answer is of the right kind.

The bundle's services in Symfony's container (controllers, `Start`, `Search\CatalogSearch`, the
listeners, the Twig extension) have ids that begin with `cbx.`; a class of yours takes one's place
by decorating the id ([Extending](extending.md#the-bundles-services-in-symfonys-container)).

## 6. Accounts and staff

A Symfony application brings no accounts, so the bundle does. How to use them, and how to use
your own instead: [Accounts and staff](accounts.md).

### The tables

`Accounts\AccountStore` keeps four tables in CBX's database, behind the prefix of
`cbx.table_prefix`. It opens a PDO connection of its own for them, with the same credentials.

| Table | Columns |
|---|---|
| `<prefix>symfony_cbx_accounts` | `id`, `email` (unique), `username` (unique), `first_name`, `last_name`, `password` (a hash of `Security\Passwords`: the application's password hasher for `AccountUser`, or `password_hash()`), `language`, `timezone`, `is_blocked`, `is_administrator`, `registered_on`, `last_sign_in_on` |
| `<prefix>symfony_cbx_roles` | `id`, `title`, `place` (`back_office` or `website`), `only_own_partners`, `permissions` and `capabilities` (JSON lists), `changed_on` |
| `<prefix>symfony_cbx_account_roles` | `account_id`, `role_id`, with foreign keys to both |
| `<prefix>symfony_cbx_session_ends` | `account_id`, `ended_at`: the moment an account was signed out everywhere |

`AccountStore::install()` makes the tables that are missing and changes nothing in one that is
there. It runs in `cbx:host:install`, and by itself when a statement first misses a table
(`AccountStore::run()`), because CBX's own updates ask for roles.

**Why the names must not begin with `cbx_`.** The component decides in
`Framework\Updates\FreshInstall::isPossible()` whether a database is one without CBX: no version
is kept, and no table of the families `<prefix>cbx_`, `<prefix>configbox_` and
`<prefix>cbcheckout_` is there (CBX's own table of system variables does not count). Only then a
new store gets the baseline in one step. The bundle's tables are made before CBX's. Under a name
in CBX's families they would make every first install look like an old database: CBX would run
every update script since the first version instead, and fail. So the family is `symfony_cbx_`
(`AccountStore::FAMILY`). Keep this in mind for any table of your own: never name it
`<prefix>cbx_...`, `<prefix>configbox_...` or `<prefix>cbcheckout_...`.

### Who is signed in

`Accounts\SignedIn::getAccountId()` answers, in this order:

1. the account the request works as (`actAs()`, nothing of it reaches the session);
2. the user of Symfony's Security, when its class implements `Accounts\CbxAccount`;
3. the account the bundle's own sign-in put into the application's session.

| Key in the application's session | What it holds |
|---|---|
| `_cbx_account_id` | The account that is signed in (`SignedIn::SESSION_KEY`) |
| `_cbx_signed_in_at` | The moment of the sign-in, for "sign out everywhere" (`SIGNED_IN_AT_KEY`) |
| `_cbx_staff_sign_in_token` | The token of the staff's forms, posted as `_token`, only where the application has no CSRF protection of Symfony's; with it the token is Symfony's CSRF token `cbx` (`Security\FormToken`) |

- A visitor who is not signed in gets no session from the bundle.
- A sign-in gives the session a new id (`SignedIn::signIn()`).
- A session whose person signed in before the moment in `symfony_cbx_session_ends` counts as
  signed out. A new password ends the account's sessions on every other device
  (`SymfonyHostUsers::changeUserPassword()`).
- `SymfonyHostUsers::getUserId()` answers 0 for an account that was blocked or removed while its
  session lived.

### Sign-in pages

- **Customers** sign in and register on CBX's own pages in the shop. CBX calls
  `HostUsers::authenticate()`, `login()` and `registerUser()`.
- **Staff** sign in at `/cbx-admin/sign-in` (`Controller\StaffSignInController`). The password is
  checked by CBX's `Customer\SignIn\PasswordSignIns`, the second step by
  `Customer\AccountSecurity\SecondStep`. A name that is no staff's gets the same answer as a wrong
  password, after the same time: a password nobody has is checked in its place
  (`StaffSignInController::refuse()`).
- **Second step, backup codes, passkeys** are kept behind the contract `AccountSecurity`, in
  CBX's table `<prefix>cbx_signin_factors`. An authenticator app's secret is encrypted with a key
  derived from `kernel.secret`. Staff look after theirs at `/cbx-admin/security`
  (`Controller\StaffSecurityController`).
- **A firewall of your own** can sign the same accounts in: `Security\AccountUserProvider` and
  `Security\AccountUser` (roles `ROLE_USER`, `ROLE_CBX_STAFF`, `ROLE_CBX_ADMINISTRATOR`), with
  `Security\SecondStepChecker` as user checker. These two services exist only where the
  application has Symfony's Security.

### Roles, permissions, the administrator

- A **role** is for the back office or for the website (`RoleBook::BACK_OFFICE`, `WEBSITE`). It
  holds CBX's permissions (`quotes:view`, `quotes:manage`) and capabilities (`approvals`).
  `manage` counts for `view` (`RoleBook::roleHolds()`).
- Somebody **works in the back office** with a back-office role or as an administrator
  (`RoleBook::opensCbx()`).
- Roles are flat: nothing is inherited and nothing is denied. They are edited in CBX's own
  screens, through `SymfonyStaffRights`. The bundle has no screen of its own for them.
- **An administrator** is the column `is_administrator` of the account, not a role. It may do
  everything, and only an administrator edits roles and people (`mayEditRoles()`,
  `mayEditPeople()`). The mark is given on the console only:
  `bin/console cbx:account:create <address> --administrator`.
- A blocked account has no roles and is no administrator (`RoleBook::getRolesOf()`,
  `isAdministrator()`).

## 7. The page around CBX

`SymfonyDelivery::getPage()` renders `@Cbx/page.html.twig` with these variables. Your layout gets
them too, because the page extends it.

| Variable | What it is |
|---|---|
| `cbx_layout` | The template the page extends |
| `cbx_page` | CBX's page object: `title`, `canonicalUrl`, `metaTags`, `stylesheets`, `styles`, `scripts`, `headCode`, `bodyCode` |
| `cbx_body` | CBX's content, as HTML |
| `cbx_language` | The page's language tag (`en-GB`) |
| `cbx_is_back_office` | Whether this is a page of the back office |
| `cbx_site_name` | `cbx.site_name` |
| `cbx_staff` | In the back office with somebody signed in: `name` and `token` (for the sign-out form); else null |
| `cbx_frame` | With the frame: `menu` (CBX's menu as HTML) and `logo` (the address of CBX's logo); else null |
| `cbx_currencies` | CBX's choice of the currency as HTML, or `''` |
| `cbx_breadcrumb` | With `cbx.layout_breadcrumb`: the steps CBX's views named for the layout's breadcrumb (`Host\PageTrail`), else `[]` |

`page.html.twig` fills the blocks `title`, `stylesheets` and `body` of the layout. It prints what
CBX wants in the head through `_head.html.twig` and what it wants at the end of the body through
`_body_end.html.twig`. CBX's scripts are ES modules with an import map of their own. An
application with an import map of its own (AssetMapper) would have to merge the two; that is not
supported (`Host\SymfonyDocument`).

## 8. The frame of the back office

With `cbx.back_office_frame` (on by default) the bundle draws the frame around CBX's screens.
How to change it: [The back office](back-office.md).

| Part | Template | Script needs |
|---|---|---|
| The frame | `page.html.twig` (`.cbx-host-frame`, `.cbx-host-frame-main`, `.cbx-host-frame-content`, `.cbx-host-frame-shade`) | `.cbx-host-frame`, `.cbx-host-frame-shade` |
| Side bar: store's name, fold switch, logo, CBX's menu | `_frame_sidebar.html.twig` | `.cbx-host-sidebar`, `.cbx-host-sidebar-toggle` |
| CBX's logo above the menu | `_frame_logo.html.twig` | |
| Top bar: way to the shop, the person's menu | `_frame_topbar.html.twig` | `.cbx-host-topbar-menu-button`, `.cbx-host-user-menu`, `.cbx-host-user-menu-button`, `.cbx-host-user-menu-panel` |
| Icons | `_icon.html.twig` | |
| Light or dark | `_color_scheme.html.twig` | |
| Messages | `_messages.html.twig` | |
| Without the frame: who is signed in, sign out | `_staff_bar.html.twig` | |

- **The menu is CBX's.** `SymfonyDelivery::getFrame()` prints CBX's menu view (`MainMenuView`) as
  it is. `SymfonyBackOfficeMenu::getPlace()` tells CBX that the host shows the menu, so CBX
  prints none beside its screens. Without the frame CBX shows its menu in a column.
- **The logo** is the component's `assets/images/cbx-logo-on-dark.svg`, handed to the template as
  `cbx_frame.logo`.
- **The colour scheme** follows `data-bs-theme` on the page. `_color_scheme.html.twig` sets it
  from the browser's setting unless the page says it itself.
- **The look** is `public/back-office.css`: classes and custom properties, no `!important`. The
  `--cbx-host-*` properties are set on `.cbx-host-frame` and `.cbx-host-signin`, with a second set
  for dark; the full list is in [The back office](back-office.md#the-custom-properties).
- **The script** is `public/back-office.js`, a plain script without a library. It keeps the
  folded side bar in the browser (`localStorage`, key `cbx-host-sidebar`) and sends two bubbling
  events from `.cbx-host-frame`: `cbxHostSidebarToggled` and `cbxHostUserMenuToggled`, each with
  `detail.open`.

## 9. Database, updates and public files

### The connection

- `cbx.database_url` is by default the application's `DATABASE_URL`. `SymfonyDatabaseAccess`
  takes an address whose scheme is `mysql`, `mysqli`, `mysql2`, `pdo-mysql`, `pdo_mysql` or
  `mariadb`, and reads host, port, user, password, database and a socket (`unix_socket` or
  `socket` in the query).
- An application without `DATABASE_URL` still builds its container: the setting falls back to an
  empty address, and CBX says what is missing when the database is first asked for.
- `cbx.table_prefix` stands in front of every table: CBX's are `<prefix>cbx_...`, the bundle's
  `<prefix>symfony_cbx_...`.
- CBX opens **its own connection**. It does not see what the application has not committed, and a
  transaction of Doctrine does not cover what CBX writes.
- Doctrine's schema tools do not see CBX's tables (`Doctrine\CbxTablesFilter`). What an
  application with Doctrine does and leaves: [CBX beside Doctrine](doctrine.md).
- Every table is `utf8mb4` with the collation `utf8mb4_unicode_ci`.

### Updates are a step of the deployment

```bash
bin/console cbx:host:install        # everything below, in order
bin/console configbox:migrate       # CBX's tables alone; --status only looks
```

`cbx:host:install` (`Command\InstallCommand`) changes nothing that is there already. Run it with
every deployment.

| Step | What happens | When it fails |
|---|---|---|
| 1 | `cbx:host:link`: CBX's folders and the links below the public folder | The command ends with an error |
| 2 | `assets:install` with the public folder as target, only when `public/bundles/cbx/back-office.css` is missing | A warning; the command goes on |
| 3 | `AccountStore::install()`: the bundle's four tables, renamed from their earlier names or made. Left out with `--no-accounts` | An exception |
| 4 | `configbox:migrate`: CBX's tables. Left out with `--no-migrate` | The command ends with an error |
| 5 | `configbox:platform:check`: whether the application gives CBX what it needs | The command ends with an error |

A failed update script freezes further updates. `bin/console configbox:migrate --status` shows the
state; after the fix, `bin/console configbox:migrate:unblock` lifts the freeze.

### Public files

Symfony serves the public folder alone. Two things are put there.

**CBX's files, by links.** `cbx:host:link` (`Command\LinkCommand`) makes the folders CBX writes
into (`<work_dir>/cache`, `/tmp`, `/logs`; `<data_dir>/store/public`, `/store/private/settings`,
`/customer/public`, `/customer/private`) and these relative links below `public/cbx`
(`cbx.public_dir`, `cbx.public_path`):

| Link | Leads to |
|---|---|
| `public/cbx/assets` | The component's `assets`: scripts, styles, pictures |
| `public/cbx/docs/admin-guide` | The component's `docs/admin-guide`: the pictures of the help panel |
| `public/cbx/store/public` | `<data_dir>/store/public` |
| `public/cbx/customer/public` | `<data_dir>/customer/public` |
| `public/cbx/customization/assets` | The customization folder's `assets`; made also before the folder is there |

The private halves of the data folders, the cache and the logs are never linked. The command
starts nothing of CBX and needs no database. It refuses to replace something that is no link.

**The bundle's own files, by `assets:install`.** The five files of the package's `public/` folder
are served from `public/bundles/cbx/`: `back-office.css`, `back-office.js`, `pages.css`,
`sign-in.js`, `staff-security.js`. The Twig function `cbx_asset()` writes their addresses.

**The addresses, by Symfony's Asset component.** CBX asks the contract `Paths` for the addresses of
folders (`getUrlAssets()`, `getUrlDataStore()`, `getUrlDataCustomer()`, `getUrlCustomization()`) and
puts file names and its own version behind them. `Host\SymfonyPaths` answers with the address of
`public/cbx` plus the folder, and asks `Http\PublicFiles` (service `cbx.public_files`) for that
address once per request: the application's asset package named `cbx`, or its default package,
says where a file below `public/` is; `PublicFiles` asks it for a file that does not exist in the
folder and cuts the answer at the file's name, so a version the package adds is left out. A path
becomes a whole address (CBX's mails link to its files), an address without a scheme gets the
site's. Without the Asset component `assets.packages` is not there and the address is the site's.
`cbx_asset()` asks the same class for the bundle's files, with the time of the file's last change
as the version where the package has none
([Configuration](configuration.md#a-cdn-or-a-base-path-the-applications-asset-packages)).

## 10. The other services

### Mail

`Host\SymfonyMailer` builds a `Symfony\Component\Mime\Email` and sends it through the
application's mailer (`MAILER_DSN`), so also through Messenger where the application sends that
way. The sender is what CBX's own settings name; while they name none, `cbx.mail_from_address`
and `cbx.mail_from_name` (then `cbx.site_name`). Without a mailer service no mail is sent and CBX
is told so. When sending fails, the reason is an `error` line in the log channel `cbx`
(`A mail of CBX was not sent: ...`; PHP's error log where the application has no logger), and CBX
is told that the mail did not go out.

### Languages

`cbx.languages` maps the application's locales to CBX's language tags; the first is the main
language. `HostConfig` turns one into the other (`getLanguageTagOf()`, `getLocaleOf()`,
`getAddressPrefixOf()`). The console and everything without a request speak the main language.
The texts of the bundle's own templates are CBX's texts (`cbx_text()`), in CBX's languages; a
store changes one in `overrides.ini` of its customization folder. An application that keeps its
languages elsewhere overrides `SymfonyLanguages::getLocales()`.

### Cookies and the session

- **CBX has its own session**, for the customer and the cart. Its cookie and CBX's other cookies
  are collected (`CollectedCookies`) and put onto the response by `Http\ResponseBridge`, as CBX
  set them. Do not let anything encrypt or sign them.
- **The bundle's sign-in** lives in the application's session (section 6).
- **An answer CBX has sent itself** (an acknowledgement to a payment provider, a file written
  while it is sent) becomes `Http\SentResponse`. `EventListener\SentAnswerListener` then stores
  the application's session before Symfony's session listener would write its cookie again.
- **An answer for everyone.** Symfony makes every answer private when the request looked into
  the session. An answer CBX marked `public` that sets no cookie keeps what CBX said
  (`SymfonyDelivery::isForEveryone()`).

### Caches

| What | Where | Emptied by |
|---|---|---|
| CBX's own caches (calculations, translations, product and pricing data) | `<work_dir>/cache`, by default `var/cbx/cache` | `bin/console configbox:cache:clear`, and `bin/console cache:clear` (`Cache\CbxCacheClearer`) |
| What CBX has read about tables and columns | CBX's cache; kept only while `Updates::confirmUpToDate()` says yes | `configbox:cache:clear`, or `Cbx::get(SchemaReader::class)->forget()` |
| The configuration under `cbx`, the routes with their paths and languages | Symfony's container and router cache | `bin/console cache:clear` |
| CBX's scripts and styles in the browser | The address carries CBX's version, plus `-<release number>` where a function `getReleaseNumber()` is defined | A new version, or a higher release number |
| The bundle's scripts and styles in the browser | `cbx_asset()` adds `?v=<time of the file's last change>`, or the version of the application's asset package where it has one | A changed file, or the package's new version |
| Accounts and roles read in this request | Memory of `AccountStore`, one instance per request | The end of the request |

In production run `bin/console cache:clear` after every update and after a change of
`config/packages/cbx.yaml`. It empties CBX's caches with Symfony's. Where CBX cannot start (no
database yet, as in the build of an image), that part is left out and the command still succeeds;
the log's channel `cbx` says why.

### Logs

CBX writes its own logs below `<work_dir>/logs/configbox/`, by default
`var/cbx/logs/configbox/` in the application: `configbox_errors.log`, `configbox_db_errors.log`,
`configbox_deprecated.log` and others, unless `cbx.log_files` is `false`. What Symfony logs about
a request of CBX (an exception that was thrown on) is in the application's own log.

Every one of those lines goes to the application's logger as well, channel `cbx`
(`Host\SymfonyHostLog` behind CBX's contract `HostLog`; `Log\CbxLog`, service `cbx.log`, is the
way to the logger), with CBX's channel, the identifier and the origin in the context. The
bundle's own lines go the same way: a mail that was not sent, a cache that was not emptied. In
development they are in the profiler's log panel. [Configuration](configuration.md#logs) has the
levels and a handler for the channel.

### Search

The bundle has no search page. `Search\CatalogSearch` is a service of Symfony's container that
asks CBX's catalogue search and its search index and returns products with title, summary,
address and picture: [Extending](extending.md#a-search-page-of-your-own).

### Console commands

| Command | Class | What it does |
|---|---|---|
| `cbx:host:install` | `Command\InstallCommand` | Folders, public files, the bundle's tables, CBX's tables, the check. Options `--no-migrate`, `--no-accounts` |
| `cbx:host:link` | `Command\LinkCommand` | CBX's folders and the links below `public/cbx` |
| `cbx:account:create` | `Command\AccountCreateCommand` | Makes an account or changes one: name, language, password, roles, administrator, blocked |
| `cbx:scheduled:run` | `Command\ScheduledRunCommand` | Runs CBX's scheduled work that is due; call it every minute. A lock file in `<work_dir>/tmp` keeps a second run out |

CBX's own commands (`configbox:migrate`, `configbox:platform:check`, `configbox:cache:clear`,
`cbx:signin:reset` and those of the customization folder) are not services. `Console\CbxCommandLoader`
hands them to the console; `DependencyInjection\CbxCommandLoaderPass` puts it in front of the
framework's own loader. A command of CBX wins over one of the application with the same name.
`EventListener\ConsoleSiteAddressListener` gives every command the option `--live-site`, the
website's address for one run, which counts before `DEFAULT_URI`.

### Scheduled work

CBX's jobs get their tick from `cbx:scheduled:run`: it takes a lock file, starts CBX and calls the
core's `JobRunner::runDue('symfony-scheduler')`, which runs each job whose own interval has passed.
Two things can call the command every minute:

| Who | How |
|---|---|
| cron | The line in [Configuration](configuration.md#scheduled-work) |
| Symfony's Scheduler | `Scheduler\CbxSchedule` (service `cbx.scheduler.schedule`, schedule `cbx`, transport `scheduler_cbx`) sends the message `Scheduler\RunScheduledWork` every minute. `Scheduler\RunScheduledWorkHandler` (`cbx.scheduler.handler`) answers it by starting the command as a process of its own, with the worker's PHP and environment |

The three classes are services only where the application has Scheduler, Messenger and Process
(`config/services.php` asks for their classes). The handler never starts CBX inside the worker: a
worker is a long-running program, and CBX keeps one request's state in memory
([What the bundle does not do](#11-what-the-bundle-does-not-do)). With the application's
`lock.factory` the schedule holds a lock, so that one of several workers sends the tick.

### Twig

| Name | What it gives |
|---|---|
| `cbx_text('KEY', 'English')` | A text of CBX in the language of the request. The second argument is the text used when CBX has none for the key. It starts CBX |
| `cbx_asset('back-office.css')` | The address of a file of the bundle below `public/bundles/cbx`, where the application's asset package says it is, with the package's version or else the time of the file's last change |
| `@Cbx/...` | The bundle's templates; a copy in the application's `templates/bundles/CbxBundle/` comes first |

The bundle adds no global variables. Each template gets its variables from the class that renders
it; the lists are in [Extending](extending.md#3-templates).

## 11. What the bundle does not do

- **No long-running workers** (FrankenPHP worker mode, RoadRunner, Swoole). CBX keeps the state of
  a request in memory. Use php-fpm.
- **No shared transaction.** CBX's connection and Doctrine's do not see each other's uncommitted
  writes ([CBX beside Doctrine](doctrine.md#two-connections)).
- **No update of the database in a request.**
- **No events of Symfony's of its own.** The bundle listens to three (`kernel.terminate`,
  `kernel.response`, `console.command`; with Security also `kernel.request` and the firewall's
  logout). What it dispatches are CBX's own events, each also as `cbx.<name>` on Symfony's
  dispatcher (`Host\SymfonyHostEvents`, an `Event\CbxEvent`); a store still steps in with CBX's
  observers in the customization folder.
- **No use of Symfony's translator.** Texts are CBX's.
- **No screen for roles and people** of its own, and no search page.
- **No merge of import maps** with AssetMapper.
- **No "keep me signed in"** on the staff's sign-in page, on purpose.
- **No firewall of its own.** Symfony's Security is not required: the bundle checks who may open
  `/cbx-admin` itself. An application with Security adds the bundle's authenticator to its
  firewall and then knows CBX's staff by their roles ([Accounts and staff](accounts.md)).

## 12. Where to look when ...

| What you see | What it means | Do |
|---|---|---|
| `There is no extension able to load the configuration for "cbx"` | The bundle is not registered | Add `Rovexo\CbxSymfony\CbxSymfonyBundle` (or `CbxBundle`) to `config/bundles.php`: one of the two |
| `Interface "Rovexo\CbxCore\Framework\Platform\Host" not found` | The application's autoloader does not know CBX | Install `rovexo/cbx-lib` with Composer, or name the component's `src/autoload.php` under `autoload.files` ([Configuration](configuration.md#where-cbx-is)) |
| `CBX needs a MySQL or MariaDB database. Set cbx.database_url ...` | No `DATABASE_URL`, or one for another database system | Set `DATABASE_URL` or `cbx.database_url` to an address that begins with `mysql://` |
| `CBX was not started: the symfony package was made for version ...` | The bundle and CBX are of releases whose contracts differ | Install the two packages of one release ([Upgrading](upgrading.md)) |
| A first install runs old update scripts and fails | A table of CBX's families (`<prefix>cbx_`, `configbox_`, `cbcheckout_`) was there before CBX | Start from a database without such tables; never name your own tables so |
| `The tables for accounts are not there. Run bin/console cbx:host:install first.` | `cbx:account:create` before the install | Run `cbx:host:install` |
| The back office or the sign-in page has no styles | `public/bundles/cbx/` is missing or old | `bin/console assets:install` |
| CBX's scripts, styles or pictures answer 404 | The links below `public/cbx` are missing, or the component moved | `bin/console cbx:host:link` |
| `... exists and is no link. Move it away and run the command again.` | A real folder stands where `cbx:host:link` wants a link | Move it away |
| Links in mails or on the console have no host | The console does not know the site's address | Set `DEFAULT_URI`, or pass `--live-site=https://www.example.com` |
| The licence counts two installations | The website answers under two names | Set `cbx.installation_url` |
| A form of the staff's pages answers 403 | The token `_token` is missing, the session is gone, or Symfony cleared its tokens at a sign-in | Keep the hidden field in a copied template; open the page again |
| A form of CBX answers 403 "The token of the form is not valid any more" | The field `_csrf_token` carries a token of an earlier session | Open the page again |
| A script of the back office gets 401 or 403 as JSON | Nobody is signed in, or the account is no staff | Sign in again; this is on purpose |
| Somebody signs in at the shop but not at `/cbx-admin/sign-in` | The account has no back-office role and is no administrator | Give it a role in CBX's screens, or `cbx:account:create <address> --administrator` |
| Authenticator apps stopped working for everybody, and the payment methods have lost their keys | `APP_SECRET` changed: everything CBX stores encrypted has a key made from it | `bin/console configbox:secrets:rotate` with the old value encrypts the stored values again ([accounts](accounts.md)); backup codes stay lost, passkeys go on working |
| No mail arrives | No mailer, a wrong `MAILER_DSN`, or no sender | The log channel `cbx` has `A mail of CBX was not sent: ...`; set `MAILER_DSN` and `cbx.mail_from_address` |
| A new column of one of CBX's tables is not seen | CBX kept what it read about the table | `bin/console configbox:cache:clear` |
| A changed setting under `cbx` has no effect in production | Symfony's cache | `bin/console cache:clear` |
| `cache:clear` said OK in a deploy script, and the new route or setting is still unknown (a page of CBX answers 404) | Symfony leaves a cache alone that was made in the same second: Composer's own `cache:clear` had just run | In scripts: `rm -rf var/cache/prod` before `bin/console cache:clear` |
| A changed file of the customization folder's `assets` is not fetched | The browser's cache | Raise the release number ([Extending](extending.md#browser-caches-the-release-number)) |
| A fault inside CBX | | `var/cbx/logs/configbox/configbox_errors.log` |
| Updates do not run | One failed before and froze the rest | `configbox:migrate --status`, fix, `configbox:migrate:unblock`, `configbox:migrate` |
