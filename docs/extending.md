# Extending

Nothing in the bundle or in CBX is edited to change a shop. There are four doors, and a few
smaller ones behind them. Which class does what is in [How the bundle hosts CBX](architecture.md);
what changed between versions is in [Upgrading](upgrading.md).

| You want to change | Door |
|---|---|
| A screen, a field, a text, a price rule, a mail of CBX | 1. CBX's customization folder |
| An answer the application gives CBX (addresses, languages, accounts, mail, the page) | 2. Your own class behind a contract |
| What the bundle itself draws (the page, the frame, the sign-in pages) | 3. Templates, and the look in your own stylesheet |
| Where a view of CBX is shown | 4. A view of CBX in your own page, or a route of your own |
| A controller, a command, a listener of the bundle | [The bundle's services in Symfony's container](#the-bundles-services-in-symfonys-container) |
| A value | [Configuration](configuration.md) |

## 1. CBX's customization folder

`cbx/customization` (the setting `customization_dir`) works as on every platform: your own
templates and parts of templates, fields on CBX's records, question types, texts
(`overrides.ini`), styles (`custom.css`), observers of CBX's events, and classes of your own in
place of CBX's under `CbxCustom\`. The guide is CBX's own documentation,
`docs/customization/README.md` of the component.

## 2. Your own class behind a contract

CBX asks the application through contracts (`Rovexo\CbxCore\Framework\Platform\...`): addresses,
languages, accounts, staff rights, mail, the page around a view. The bundle answers each with a
class in `Rovexo\CbxSymfony\Host`. To answer one yourself:

```yaml
cbx:
    services:
        Rovexo\CbxCore\Framework\Platform\Urls: App\Cbx\MyUrls
```

CBX makes the class and fills its constructor: ask there for contracts of CBX, for the bundle's
classes, and for `HostConfig`, `RequestStack`, `RequestContext`, Twig's `Environment` and
`SymfonyServices` (the application's mailer and Security's token storage, where it has them). Extend
the bundle's class and change one method; its methods are `protected` or `public`, never
`private`, and no class is `final`. A class must not ask CBX back while it answers.

`bin/console configbox:platform:check` says whether every answer is of the right kind.

**Which contracts.** Every contract the bundle answers, with its class, is in the table of
[How the bundle hosts CBX](architecture.md#5-who-answers-which-contract). A contract the bundle
does not bring (`HostPrices`, `SearchIndex`, `StorefrontMenu` ...) can be named the same way. The
bundle's own account classes can be replaced too, under their own names:
`Rovexo\CbxSymfony\Accounts\AccountStore`, `RoleBook`, `AccountEvents`.

**What comes first.** A class of the store under `CbxCustom\Framework\Platform\<Contract>` in the
customization folder's `src/` comes before the class named here, and that one before the bundle's.

**Services of your application.** CBX's container makes the class, not Symfony's, so a service of
the application is not handed to its constructor by itself. List the ids you need under
`cbx.application_services` and ask `SymfonyServices` for them:

```yaml
cbx:
    application_services: ['doctrine.orm.entity_manager', 'App\Crm\Client']
```

```php
namespace App\Cbx;

use Rovexo\CbxSymfony\Host\HostConfig;
use Rovexo\CbxSymfony\Host\SymfonyBackOfficeMenu;
use Rovexo\CbxSymfony\Host\SymfonyServices;

class MyMenu extends SymfonyBackOfficeMenu
{
    public function __construct(HostConfig $config, protected SymfonyServices $symfony)
    {
        parent::__construct($config);
    }

    public function getPlace(): string
    {
        // When it is needed, not in the constructor
        $entityManager = $this->symfony->get('doctrine.orm.entity_manager');
        // ...

        return parent::getPlace();
    }
}
```

**The constructor is the one of the class you extend, with `SymfonyServices` added.** Each class has
its own: `SymfonyBackOfficeMenu` asks for `HostConfig` alone, `SymfonyUrls` for six things. Copy it
from the class. `SymfonyMailer`, `SymfonyCsrf` and `SymfonyHostEvents` have `$this->symfony` already.

An id that is not listed is not there (`has()` says so). An observer or a template of the store
asks the same way: `Cbx::get(SymfonyServices::class)->get(...)`.

**What a class of your own usually changes.** These are `protected` or `public` on purpose.

| Class | Methods and constants |
|---|---|
| `SymfonyLanguages` | `getLocales()` (where the languages are kept), `getLabel()` |
| `SymfonyUrls` | `writeForStorefront()`, `writeForBackOffice()`, `getReadable()`, `getLanguagePrefix()`, `getInstallationUrl()`, `getStorefrontHomeUrl()` |
| `SymfonyDelivery` | `getPage()` (the variables of the page), `getFrame()`, `getStaff()`, `getCurrencies()`, `isPage()`, `refuse()` |
| `SymfonyPaths` | The folders (`getDirCache()`, `getLogPath()`, `getDirDataStore()` ...) and `getUrlOf()` (their addresses) |
| `SymfonyHostUsers` | `PASSWORD_MIN_LENGTH`, `passwordMeetsStandards()`, `getHostPasswordRules()`, `hash()`, `registerUser()` |
| `SymfonyStaffRights` | `withWhatManagingIncludes()`, `hasAnArea()`, `concernsCbx()`, `mayEditRoles()`, `mayEditPeople()` |
| `SymfonyAccountSecurity` | `isOn()`, `endAllSessions()` |
| `SymfonyMessages` | `sendSystemMessage()` (where a message for the person goes) |
| `Accounts\AccountStore` | `FAMILY` (the tables' names), `getAccountsTable()` and its siblings, `toAccount()`, `getConnection()` |

## 3. Templates

Copy a template of the bundle to `templates/bundles/CbxBundle/`, under the same name and folder
(`templates/bundles/CbxBundle/sign_in/password.html.twig`). Every template of the bundle is
asked for as `@Cbx/...`, so every one can be replaced, and a part alone too. The comment at the
top of each template says what it is and what a copy has to keep.

| Template | What it is | Variables |
|---|---|---|
| `page.html.twig` | A page of CBX in the layout: head, frame or bar, messages, content | `cbx_layout`, `cbx_page`, `cbx_body`, `cbx_language`, `cbx_is_back_office`, `cbx_site_name`, `cbx_breadcrumb`, `cbx_staff`, `cbx_frame`, `cbx_currencies` |
| `layout.html.twig` | The plain page used when you name no layout | As `page.html.twig` |
| `document.html.twig` | The bare document for a dialog's content | As `page.html.twig` |
| `_head.html.twig`, `_body_end.html.twig` | What CBX puts into the head and at the end of the body. Keep the order | `cbx_page` |
| `_messages.html.twig` | What CBX tells the person at the screen: the flash messages `cbx-message`, `cbx-notice`, `cbx-warning`, `cbx-error` | none |
| `_color_scheme.html.twig` | Light or dark for the back office, before the first paint | none |
| `_frame_sidebar.html.twig` | The side bar of the back office | `cbx_site_name`, `cbx_frame.menu` |
| `_frame_logo.html.twig` | CBX's logo above the menu | `cbx_frame.logo` |
| `_frame_topbar.html.twig` | The top bar with the person's menu | `cbx_site_name`, `cbx_staff.name`, `cbx_staff.token` |
| `_staff_bar.html.twig` | Without the frame: who is signed in, and "Sign out" | `cbx_staff.name`, `cbx_staff.token` |
| `_icon.html.twig` | The frame's icons | `name` (`box`, `toggle`, `menu`, `person`, `out`, `chevron`, `key`), `size` |
| `unavailable.html.twig` | The page for 403, 404 and 410 | `cbx_status`, `cbx_title`, `cbx_reason`, `cbx_is_back_office`, `cbx_is_signed_in`, `cbx_sign_in_url` |
| `staff_sign_in.html.twig` and `sign_in/password`, `step`, `help`, `asked`, `other`, `_passkey_texts` | The staff's sign-in page, one part per state | `cbx_state`, `cbx_layout`, `cbx_site_name`, `cbx_language`, `cbx_problem` (`text`, `kind`), `cbx_username`, `cbx_return`, `cbx_token`, `cbx_other_account`, `cbx_forgot_url`, `cbx_shop_url`, `cbx_passkeys_url`, `cbx_way`, `cbx_ways`, `cbx_store_name`, `cbx_reset_command` |
| `staff_security.html.twig` and `security/password`, `app`, `backup_codes`, `passkeys`, `codes`, `_factor`, `_current_password`, `_answer` | The staff's "Sign-in security" page | `cbx_problem` and `cbx_done` (`at`, `text`; `cbx_problem` also `factor`), `cbx_setup` (`secret`, `uri`, `qr`), `cbx_codes`, `cbx_token`, `cbx_support` (`secondFactor`, `passkeys`), `cbx_apps`, `cbx_passkeys`, `cbx_backup_codes`, `cbx_is_protected`, `cbx_asks_second_step`, `cbx_policy`, `cbx_email`, `cbx_passkeys_url`; in `_factor`: `factor` (`id`, `kind`, `title`, `added`, `used`, `remaining`), `rename`, `field`; in `_current_password`: `id`, `focus`; in `_answer`: `at`, `of` |

What the frame's and the pages' parts show, and which classes the scripts need:
[The back office](back-office.md).

**Links in the head.** `_head.html.twig` prints, after the canonical link, every link CBX asks
for on the page (`cbx_page.headLinks`, each with `relation`, `url` and `type`). With "Customers'
AI Assistants" switched on, one of them names the catalogue for assistants:
`<link rel="ai-catalog" href="…">`. A copy of the template keeps that loop; a page of your own
that includes `@Cbx/_head.html.twig` has it. What the catalogue says and how a store changes it:
`docs/customization/cbx_assistant_discovery.md` of the component.

**Texts.** The bundle's templates take their texts from CBX with the Twig function
`cbx_text('KEY', 'English')`, not from Symfony's translator. They come in CBX's languages, and a
store changes one in `overrides.ini` of its customization folder. Use the function in your own
templates too.

**Files.** `cbx_asset('back-office.css')` writes the address of a file of the bundle below
`public/bundles/cbx`, with the time of its last change. A copied template can name a stylesheet
or a script of your own in its place.

**Styles.** Classes and custom properties, without `!important` and without styles written into
the elements: `--cbx-host-*` on `.cbx-host-frame` and `.cbx-host-signin`, `--cbx-staff-bar-*` on
`.cbx-staff-bar` ([the list](back-office.md#the-custom-properties)). Set them in a stylesheet of
your own that your layout loads.

## 4. A view of CBX in your own page

```php
public function home(Request $request, CbxController $cbx): Response
{
    $products = $cbx->embed($request, 'productlist', ['list_id' => 3]);

    return $this->render('home.html.twig', ['products' => $products->getBody()]);
}
```

The template extends `@Cbx/page.html.twig` or includes `@Cbx/_head.html.twig` and
`@Cbx/_body_end.html.twig` itself. Both parts read the variable `cbx_page`, CBX's page object
with the styles and scripts the view named: hand it to your template,
`'cbx_page' => Cbx::get(\Rovexo\CbxCore\Framework\Platform\Standalone\StandalonePage::class)`.
`embed()` never redirects and never ends the request; look at the response's status where the
view can refuse.

**A route of your own** to `CbxController::page` shows a view of CBX as a whole page at an
address you choose. Name the view and what it needs among the defaults, and the area:

```yaml
# config/routes.yaml
configurator:
    path: /configure/{prod_id}
    controller: Rovexo\CbxSymfony\Controller\CbxController::page
    defaults: { view: product, _cbx_area: storefront }
```

## The breadcrumb in your layout

CBX's pages draw the way to a page themselves where they have one ("Office / Oak desk" above a product). A layout
with a breadcrumb of its own takes that over:

```yaml
# config/packages/cbx.yaml
cbx:
    layout_breadcrumb: true
```

```twig
{# your layout: your own beginning, then what CBX names #}
<nav aria-label="Breadcrumb">
    <a href="{{ path('home') }}">Home</a> / <a href="{{ path('cbx_page') }}">Shop</a>
    {% for step in cbx_breadcrumb|default([]) %}
        / {% if step.url %}<a href="{{ step.url }}">{{ step.title }}</a>{% else %}{{ step.title }}{% endif %}
    {% endfor %}
</nav>
```

- A product list, a product and the legal pages name a step; the last one is the page itself and has no `url`.
  The cart, the checkout and the areas name none: `cbx_page.title` is the page's title there.
- With the setting the views draw no trail of their own. Without it nothing changes and `cbx_breadcrumb` is `[]`.
- The steps are collected by `Host\PageTrail` through `SymfonyDocument::addToHostBreadcrumb()`. To decide per
  page, put a class of your own behind `Document` that extends `SymfonyDocument`.

## The page for what is not there or not allowed

When CBX refuses a page with 403, 404 or 410 (a screen of an add-on the shop has not, a record that is gone,
something the person may not open), the bundle answers with a page in your layout, and in the back office
inside its frame, with the status CBX gave and a way on. Requests of scripts and every other status stay
exceptions for your own error handling.

| To change | Do this |
|---|---|
| The page | copy `unavailable.html.twig` to `templates/bundles/CbxBundle/`; it gets `cbx_status`, `cbx_title`, `cbx_reason` (what CBX said about it, or `''`), `cbx_is_back_office`, `cbx_is_signed_in`, `cbx_sign_in_url` |
| A text | `HOST_UNAVAILABLE_TITLE`, `HOST_UNAVAILABLE_TEXT`, `HOST_UNAVAILABLE_BACK`, `HOST_FORBIDDEN_TITLE`, `HOST_FORBIDDEN_TEXT`, `HOST_FORBIDDEN_SIGN_IN_TEXT` in the customization folder's `overrides.ini` |
| The look | the classes `.cbx-host-unavailable*` of `public/pages.css`; the button takes `--cbx-host-brand` and `--cbx-host-brand-text` where you set them |
| When it shows, or what is sent | replace `CbxController::refuse()` or `SymfonyDelivery::refuse()` in a class of your own |

## Addresses made of words

The storefront's pages have readable addresses: `/shop/belt-conveyor`, `/shop/belt-conveyor/dimensions`,
`/shop/cart`, `/de/shop/kasse`. CBX itself writes and reads them, the same on every host without a menu; which
page has which words, and what a store changes about them, is in the component's guide
`docs/customization/storefront/page-addresses.md`. The bundle puts its parts around the words: the shop's path
(`cbx.storefront_path`) and the language's.

- Every link CBX writes to a page is written by its words. A link to a task, a script's address and a view
  without words keep the plain form (`/shop?view=...`, `/cbx-api/...`).
- A page asked by its plain address with GET (`/shop?view=cart`) is sent on with 301 to its words. So a menu of
  your own may keep `path('cbx_page', {view: 'cart'})` and needs no CBX to write its links.
- A path that was a page's address before (a former word, another language's word) is sent on with 301 to the
  present one, the query kept; a form's or a payment provider's request is served where it is. The word of a
  record that is not published answers 410, a word nobody has 404 (the page above).
- An address made of words has no `view` in its query. For a layout that marks its menu's current entry or links
  to the same page in another language: `Rovexo\CbxSymfony\Http\ShopPage::getView($request)` and
  `::getParameters($request)` give the page whichever way it was asked; `ShopPage::ROUTES` are the storefront's
  routes.

| To change | Do this |
|---|---|
| Turn it off | `cbx.readable_addresses: false` |
| The words | in the store's customization folder, as the component's guide says (events, `AddressWords`) |
| An address for a page of your own | a route of your own to `CbxController::page` with `view` among its defaults; it is never sent on |
| How a link is written | a class of your own behind `Urls` (`cbx.services`) that extends `SymfonyUrls`: `writeForStorefront()`, `getReadable()` |
| How a path is read | replace `CbxController::pageByPath()`; route `cbx_page_by_path` |
| The routes themselves | a class of your own that extends `Routing\CbxRouteLoader`, as the service `cbx.routing.loader`: `addShop()`, `addEndpoints()`, `addStaff()`, `addPerLanguage()` |
| The shop's address in one language | `cbx.storefront_paths: {de: /de/laden}` |

With a component from before `PageAddresses` the bundle writes plain addresses, as if the setting were off.

## A search page of your own

The bundle has no search page: the page, its address and its look are the application's. What it has is the
service that finds the products, `Rovexo\CbxSymfony\Search\CatalogSearch`. Ask for it in a constructor or a
controller's method:

```php
public function search(Request $request, CatalogSearch $search): Response
{
    $words = $search->toWords((string) $request->query->get('q'));
    $products = $search->find($words, 'en-GB');

    return $this->render('search.html.twig', ['words' => $words, 'products' => $products]);
}
```

`find($words, $languageTag, $limit = 20)` gives the products, best first, each as `productId`, `title`, `summary`
(plain text: escape it as any text), `url` (the product's page as a visitor opens it in that language, by its
words where the storefront has readable addresses) and `imageUrl` (`''` without a picture). The language tag is one
of `cbx.languages`. No words, no products: an empty list. CBX is started by the service itself.

- `toWords()` makes one line of what was typed and cuts it at `CatalogSearch::WORDS_MAX_LENGTH` characters; `find()`
  does the same with what it gets. Use it for the field's value and its `maxlength`.
- Found is every published product that has a title in the language asked, by title, article number, descriptions,
  the lists it is in and the names of its questions and answers. Prices are not part of the answer.
- What is searched and how much a field counts is CBX's: a store adds fields and weights with the event
  `onConfigboxGetSearchIndexFields`, and a search engine of its own with `onConfigboxGetCatalogSearchProviders`,
  both in the customization folder (the component's guide `docs/customization/com_configbox_site_search.md`). The
  service asks whatever answers there.
- A store that shows some products to some visitors only leaves the others out of the list itself: the search
  is the same for everybody.

| To change | Do this |
|---|---|
| Which products are listed, or what a result says | a class of your own that extends `CatalogSearch` (`find()`, `toSummary()`) and decorates `cbx.catalog_search` in your `services.yaml` |
| How a result's address or picture is written | the same class: `toPageUrl()`, `toImageUrl()`; or `Urls` behind `cbx.services` for every link of CBX |
| The longest search, the longest summary | the constants `WORDS_MAX_LENGTH`, `LIMIT_MAX`, `SUMMARY_MAX_LENGTH` in that class |

```yaml
# config/services.yaml
services:
    App\Search\MyCatalogSearch:
        decorates: cbx.catalog_search
```

## A script of your own that uses CBX

A command of `bin/console` is the best home for work that runs by the clock: CBX is started for it, and
`bin/console cbx:scheduled:run` already does CBX's own jobs. A plain PHP script, started with `php` by the
server's scheduler, starts the application and CBX with one call:

```php
require __DIR__ . '/vendor/autoload.php';
(new Symfony\Component\Dotenv\Dotenv())->bootEnv(__DIR__ . '/.env');
Rovexo\CbxSymfony\Start::inScript(new App\Kernel($_SERVER['APP_ENV'], (bool) $_SERVER['APP_DEBUG']));

echo Rovexo\CbxCore\Cbx::get(Rovexo\CbxCore\Framework\Platform\Languages::class)->getLanguageTag();
```

Such a script is the shell's: nobody's permissions are asked, as in `bin/console`, and the database is not
updated on the way (`configbox:migrate` does that). It has no request, so it speaks the main language, and links
it writes need the website's address: set `DEFAULT_URI`, or `$_SERVER['HTTP_HOST']` before the call.

## CBX's commands in `bin/console`

CBX's commands (`configbox:migrate`, `cbx:key:create`, and those of your customization folder) are not services:
which ones there are is known when the console runs. The bundle hands them to the console through its loader of
commands (`Console\CbxCommandLoader`, put in front of the framework's by `DependencyInjection\CbxCommandLoaderPass`).
A command of CBX wins over one of the application with the same name. Every command takes
`--live-site=https://www.example.com`, the website's address for that one run.

## Updates of the database, and your own changes of CBX's tables

A request never updates the database: `bin/console configbox:migrate` does, as a step of your deployment. At the
start of a request the bundle looks whether an update is pending or has failed (a few settings read from the
database) and, when none is, tells CBX that the database is at the version of the files (`Start::tellWhetherUpToDate()`).
CBX then keeps what it has read about tables and columns instead of asking the database on every page; in the back
office that is several hundred questions fewer for one page.

A migration of your own that adds a column to one of CBX's tables, or a table CBX's code asks for, past CBX's
database class (Doctrine migrations, plain SQL): call `Cbx::get(SchemaReader::class)->forget()` after it, or run
`bin/console configbox:cache:clear`.

## Browser caches: the release number

CBX puts its version behind the address of every script and stylesheet (`?version=4.2.1`). When files change
without a new version of CBX (your customization folder's assets, a patched component), define a function
`getReleaseNumber(): string` anywhere that is loaded with every request, for instance in a file named under
`autoload.files` in your `composer.json`. Its answer is added (`?version=4.2.1-17`), and browsers fetch the
files anew when you raise it.

## Languages kept elsewhere than in the configuration

`cbx.languages` names the locales and their language tags. An application that keeps its languages in a table
or a file extends `Rovexo\CbxSymfony\Host\SymfonyLanguages`, answers `getLocales()` (locale => tag, the main
language first) and names the class under `cbx.services` for the contract
`Rovexo\CbxCore\Framework\Platform\Languages`.

## The bundle's services in Symfony's container

The bundle's services have ids that begin with `cbx.` (`config/services.php`). None is autowired:
each names its arguments. Each also has an alias by its class name, so a constructor of yours can
name the class (`Start $start`, `CatalogSearch $search`, `HostConfig $config`).

**To change one, extend its class and decorate its id.** The service keeps its id, its tags and
whether it is public; your class is filled by autowiring (the default of a new application's
`services.yaml`), and the bundle's classes in its constructor are found by their aliases.

```yaml
# config/services.yaml
services:
    App\Cbx\MyStaffSecurityController:
        decorates: cbx.controller.staff_security

    App\Search\MyCatalogSearch:
        decorates: cbx.catalog_search
```

Do not define a service under the bundle's class name: the routes, the tags and the other
services name the id, and would go on using the bundle's class.

| Id | Class (`Rovexo\CbxSymfony\...`) | What you change there |
|---|---|---|
| `cbx.controller.shop` | `Controller\CbxController` | `getRouteOfPage()`, `answer()`, `refuse()`, `getRefusalStatus()`, `getRefusingNamespaces()`, `followAccount()`, `isScriptsRequest()`, `refuseScript()`, `pageByPath()` |
| `cbx.controller.staff_sign_in` | `Controller\StaffSignInController` | `getPage()` (the variables), `getAnswer()`, `getReturnAddress()`, `getForgotAddress()`, `checkToken()` |
| `cbx.controller.staff_security` | `Controller\StaffSecurityController` | The actions named in `ACTIONS`, `getPage()`, `getFactors()`, `getQrCode()` |
| `cbx.start` | `Start` | `tellWhetherUpToDate()`, `storeSession()`, `endRequest()` |
| `cbx.routing.loader` | `Routing\CbxRouteLoader` | `addShop()`, `addEndpoints()`, `addStaff()`, `addPerLanguage()`: the bundle's routes |
| `cbx.form_token` | `Security\FormToken` | `getValue()`, `isValid()`, `isValidIn()`, `refuses()`: the token of the bundle's forms and the one CBX's forms carry |
| `cbx.passwords` | `Security\Passwords` | `hash()`, `isRight()`, `needsRehash()`, `spendTime()`, `getHasher()`: the accounts' passwords |
| `cbx.public_files` | `Http\PublicFiles` | `getFolderUrl()`, `getFileUrl()`, `getPackage()`, `toWholeAddress()`: where a browser finds CBX's and the bundle's public files |
| `cbx.scheduler.schedule` | `Scheduler\CbxSchedule` | `getMessages()`, `getFrequency()`, `makeSchedule()`: the schedule `cbx` of Symfony's Scheduler. Only with Scheduler, Messenger and Process |
| `cbx.scheduler.handler` | `Scheduler\RunScheduledWorkHandler` | `getCommandLine()`, `getPhp()`, `makeProcess()`: how the tick starts `cbx:scheduled:run` |
| `cbx.profiler.collector`, `cbx.profiler.figures` | `Profiler\CbxDataCollector`, `Profiler\RequestFigures` | Only with Symfony's profiler, see [CBX in Symfony's profiler](profiler.md) |
| `cbx.host` | `Host\SymfonyHost` | `getServices()`: which class answers which contract. For one contract, `cbx.services` is the shorter way |
| `cbx.host_config` | `Host\HostConfig` | The settings under `cbx`, as an object |
| `cbx.request_bridge` | `Http\RequestBridge` | `toCbx()`, `getFiles()`, `getServerValues()`: what CBX's request is made of |
| `cbx.endpoint_addresses` | CBX's own `Rovexo\CbxCore\Framework\Http\EndpointAddresses` | Which addresses are CBX's endpoints; in Symfony's container so that a controller can ask for it |
| `cbx.catalog_search` | `Search\CatalogSearch` | See [A search page of your own](#a-search-page-of-your-own) |
| `cbx.twig_extension` | `Twig\CbxExtension` | `getText()`, `getAsset()` |
| `cbx.log` | `Log\CbxLog` | `write()`: where the bundle's log lines go. Channel `cbx` |
| `cbx.cache_clearer` | `Cache\CbxCacheClearer` | `clear()`: what `cache:clear` empties of CBX |
| `cbx.doctrine.tables_filter` | `Doctrine\CbxTablesFilter` | `FAMILIES`, `getBeginnings()`: which tables Doctrine's schema tools do not see ([CBX beside Doctrine](doctrine.md)) |
| `cbx.listener.console_site_address` | `EventListener\ConsoleSiteAddressListener` | `OPTION`, `onCommand()` |
| `cbx.listener.request_end`, `cbx.listener.sent_answer` | `EventListener\RequestEndListener`, `SentAnswerListener` | What happens after an answer |
| `cbx.command.install`, `.link`, `.account_create`, `.scheduled_run` | `Command\InstallCommand`, `LinkCommand`, `AccountCreateCommand`, `ScheduledRunCommand` | `hasPublicFiles()`, `getLanguageNote()`, `getLinks()`, `findRoleIds()`, `TRIGGER` |
| `cbx.security.user_provider`, `cbx.security.second_step_checker`, `cbx.security.account_authenticator` | `Security\AccountUserProvider`, `SecondStepChecker`, `AccountAuthenticator` | Which accounts a firewall finds, when the second step sends them on, when a sign-in on CBX's pages counts at the firewall ([Accounts and staff](accounts.md)). Only with Symfony's Security; the authenticator only with its bundle |

Public are the three controllers, `cbx.start` and `cbx.host`; everything else is private.

An action of your own on the staff's security page needs a route of its own beside the entry in
`ACTIONS`: the bundle's route `cbx_staff_security_act` takes the bundle's actions only.

**Which exceptions become an answer with their code.** A controller of the bundle answers an
exception whose code is 400 to 499 with that status and CBX's page for it, when the exception is
`\Exception` itself or of a class of CBX, the bundle or the store (`getRefusingNamespaces()`:
`Rovexo\CbxCore\`, `Rovexo\CbxSymfony\`, `CbxCustom\`). Any other exception is thrown on to
Symfony, whatever its code says. Add your own namespace in a controller of your own.

**PHP's warnings from CBX's files.** CBX logs them itself (channel `php_error`), and the line
reaches the application's log like every other ([Configuration](configuration.md#logs)). Where the
application has no logger, `Host\SymfonyErrorHandling` (behind CBX's contract `ErrorHandling`, so
replaced under `cbx.services`) tells PHP's error log about them; `isOfCbx()` decides which files
are CBX's, `tell()` what is logged. Deprecations are left out.

## Events

- **Symfony's events.** The bundle dispatches none of its own beside CBX's (`cbx.<name>`, see
  below). With Symfony's Security it also listens to
  `kernel.request` (priority 7) and to the firewall's `LogoutEvent`, see
  [Accounts and staff](accounts.md). Otherwise it listens to three: `kernel.terminate`
  (`RequestEndListener`: CBX finishes and forgets the request), `kernel.response` with priority
  -999 (`SentAnswerListener`: the session is stored for an answer CBX has sent itself) and
  `console.command` (`ConsoleSiteAddressListener`: `--live-site`). Your own listeners on
  `kernel.request`, `kernel.response` and `kernel.exception` see CBX's requests and answers as any
  other: the route's name (`cbx_...`) and the attribute `_cbx_area` say that a request is CBX's.
- **CBX's events.** Where a store steps into CBX's work (before and after storing, sending,
  deciding), a listener of your application hears it at Symfony's event dispatcher: see
  [CBX's events at Symfony's event dispatcher](#cbxs-events-at-symfonys-event-dispatcher) below.
  An observer in the customization folder works as on every platform: the component's
  `docs/customization/com_configbox_events_and_observers.md`. The bundle itself fires one event,
  `onBeforeRender`, with the content of every page and of every task's own output, before the
  layout is put around it (`SymfonyDelivery::toSymfony()`).
- **Events in the browser.** `back-office.js` sends `cbxHostSidebarToggled` and
  `cbxHostUserMenuToggled` from `.cbx-host-frame` ([The back office](back-office.md)).
- **Accounts changed by your code.** There is no event to listen to; you tell CBX with
  `Accounts\AccountEvents::stored()` and `deleted()` ([Accounts and staff](accounts.md)).

### CBX's events at Symfony's event dispatcher

Every event of CBX is dispatched as `cbx.<name>`, with the names of CBX's list of events
(`docs/customization/com_configbox_events_and_observers.md` of the component, "The event
catalog"): `cbx.onConfigBoxAddToCart`, `cbx.onAfterStoreRecord`. The listener gets a
`Rovexo\CbxSymfony\Event\CbxEvent`:

```php
namespace App\EventListener;

use Rovexo\CbxSymfony\Event\CbxEvent;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;

class OrderStatusListener
{
    #[AsEventListener(event: 'cbx.onConfigBoxSetStatus')]
    public function onStatus(CbxEvent $event): void
    {
        [$orderId, $status] = $event->getArguments();
        // ...
    }
}
```

| Method | |
|---|---|
| `getName()` | CBX's name of the event, without `cbx.` |
| `getArguments()`, `getArgument($key)` | What an observer of CBX gets, in the same order |
| `setArgument($key, $value)` | Changes an argument for CBX, where the event hands it over to be changed (the catalog says which). For another argument the change stays with this event's later listeners |
| `setAnswer($value)`, `hasAnswer()`, `getAnswer()` | The answer to an event that asks for one. It counts as the last observer's: the listener with the lowest priority that answers has the final word. Without an answer the observers' answers stay |

- The listeners run after CBX's own observers and the store's: they see what those made of the
  arguments.
- An exception of a listener goes where an observer's goes: to the code that fired the event.
- CBX fires many events in a request. One nobody listens to costs a look into the dispatcher's
  list (`hasListeners()`), and no event object is made.
- `bin/console debug:event-dispatcher cbx.onConfigBoxSetStatus` shows who listens.
- A listener needs no entry under `cbx.application_services`: it is a service of the application
  and names what it needs in its constructor.
- Your own class in the place of `Host\SymfonyHostEvents` (contract
  `Rovexo\CbxCore\Framework\Platform\HostEvents`, named under `cbx.services`) changes the prefix
  (`PREFIX`), the event's class (`makeEvent()`) or which events go out at all.

## What cannot be changed without a class of your own

- The addresses below `/cbx-api` and at the root of the website are CBX's own on every platform
  (`EndpointAddresses`); they do not follow a setting.
- The paths below the back office's address (`/sign-in`, `/sign-out`, `/security`) are fixed in
  `config/routes.php`. An application that wants others writes its own routes file in place of
  the import, with the same route names.
- The screen the back office opens with (`admindashboard`) and the page the shop opens with
  (`productlist`) are the constants `FIRST_SCREEN` and `FIRST_PAGE` of `CbxController`. A class of
  your own that extends it sets its own; or write a route with `view` among its defaults. The same
  holds for every constant of the bundle: all are read through `static::`, so a subclass changes
  one by naming it again (`StaffSignInController::WAYS` for the order of the second-step ways,
  `SymfonyMessages::TYPES`, `LinkCommand::MAY_COME_LATER`, the session keys of `SignedIn`).
- **Not open yet**, each needing a change of the bundle itself:
  - A class named in `cbx.services`, or put into the customization folder, is made by CBX's
    container. It gets CBX's services, the bundle's own names, `RequestStack`, `RequestContext`,
    Twig and `SymfonyServices`, and through that the services of your application that are
    listed under `cbx.application_services`; no other one.
  - `ResponseBridge` is made with `new` where it is used (`SymfonyDelivery::toSymfony()`,
    `StaffSignInController::finish()`): other cookie attributes need those methods overridden.
  - The name "CBX" in the frame is written in `_frame_sidebar`, `_frame_topbar` and `_frame_logo`:
    a copy of the template changes it, no setting.
  - The width below which the frame is a phone's (767 px) stands in `page.html.twig`,
    `back-office.js` and `back-office.css`.
  - `back-office.js` wires the frame once, when the page has loaded: a frame put into the page
    later is not wired.
  - `cbx_staff_security_act` takes only the bundle's own actions; an action of your own on the
    security page needs a route of its own.
  - The messages of the bundle's four console commands are English.
