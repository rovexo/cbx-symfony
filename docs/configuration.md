# Configuration

Everything is under `cbx` in `config/packages/cbx.yaml`. `bin/console config:dump-reference cbx`
prints the list with its defaults.

| Setting | Default | What it is |
|---|---|---|
| `component_dir` | `vendor/rovexo/cbx-lib` | Where CBX itself is |
| `customization_dir` | `cbx/customization` | The store's customization folder: templates, own fields, own classes, texts |
| `data_dir` | `cbx/data` | Uploads and generated files. Keep it out of the public folder; back it up with the database |
| `work_dir` | `var/cbx` | Cache, temporary files, CBX's logs |
| `public_dir` | `public` | The application's public folder |
| `public_path` | `cbx` | Where CBX's public files are below it (`public/cbx/...`), see `cbx:host:link` |
| `storefront_path` | `/shop` | The address of the shop. Every language but the first has its locale in front: `/de/shop` |
| `storefront_paths` | `{}` | The shop's address in single languages, where it is not the usual one: `{de: /de/laden}`. Locale => address |
| `back_office_path` | `/cbx-admin` | The address of the back office |
| `languages` | `{en: en-GB}` | The application's locale => CBX's language. The first is the main language |
| `site_name` | | The store's name while CBX's own settings name none |
| `database_url` | the application's `DATABASE_URL` | CBX's database: MySQL or MariaDB. Without `DATABASE_URL` the setting is an empty address: the application still starts, and CBX says what is missing when the database is first asked for |
| `table_prefix` | `''` | In front of every table's name |
| `layout` | `@Cbx/layout.html.twig` | The template the shop's pages extend |
| `back_office_layout` | `@Cbx/layout.html.twig` | The template the back office and the staff's sign-in page extend |
| `account_security` | `true` | Whether the bundle's accounts can have a second sign-in step, backup codes and passkeys, see [Accounts](accounts.md) |
| `installation_url` | `''` | The one address this installation has, for its licence. Set it where the website answers under more than one name; empty means the address of the request, and then every name is an installation of its own to the licence |
| `privacy_policy_route` | `''` | The name of the route of your application's own privacy page (`app_privacy`). CBX then offers it as "The site's own privacy page" under Settings, Data protection, and links to it where it names the privacy policy (checkout, assistant, customer area), in the visitor's language where the route has an address per language. Empty: the application names none, and the store writes its privacy text in CBX or names an address |
| `readable_addresses` | `true` | Whether the storefront's pages have addresses made of words (`/shop/belt-conveyor/dimensions`, `/de/shop/kasse`). `false`: every page keeps its plain address (`/shop?view=product&prod_id=16`). See [extending.md](extending.md#addresses-made-of-words) |
| `layout_breadcrumb` | `false` | Whether the storefront's layout shows the way to a page (a breadcrumb). `true`: a product list, a product and a legal page hand their step to the layout (`cbx_breadcrumb`) and draw no trail of their own. `false`: CBX's pages draw their own where they have one |
| `back_office_frame` | `true` | Whether the bundle draws the back office's frame (side bar with CBX's menu, top bar), see [The back office](back-office.md) |
| `mail_from_address`, `mail_from_name` | `''` | The sender while CBX's own settings name none |
| `services` | `{}` | Your own classes behind contracts of CBX, see [Extending](extending.md) |
| `application_services` | `[]` | Ids of services of your application that a class named under `services`, or an observer of the store, may ask for through `Host\SymfonyServices`: `doctrine.orm.entity_manager`, `App\Crm\Client` |
| `log_files` | `true` | Whether CBX writes its own log files beside the application's log, see [Logs](#logs) |
| `cache_pool` | `''` | A cache pool of the application for CBX's cache, see [CBX's cache in a pool of the application](#cbxs-cache-in-a-pool-of-the-application). Empty: CBX's own files below `work_dir` |
| `database_tls` | off | An encrypted connection to the database, see [An encrypted connection to the database](#an-encrypted-connection-to-the-database) |
| `doctrine_schema_filter` | `true` | Whether CBX's tables are kept out of Doctrine's schema tools, which would list them as tables to drop, see [CBX beside Doctrine](doctrine.md) |

The folders' defaults are below the application's folder (`%kernel.project_dir%`). The settings
are checked when the container is built, so in production a change needs `bin/console cache:clear`.
How the bundle uses each value: [How the bundle hosts CBX](architecture.md).

The bundle sets these container parameters from the settings, for the routes and for your own
configuration: `cbx.component_dir`, `cbx.storefront_path`, `cbx.back_office_path`, `cbx.locales`
(the list of locales), `cbx.main_locale` (the first), `cbx.locale_pattern` (every locale but the
first, as a requirement for routes of your own), `cbx.layout` and `cbx.cache_pool`.

## Where CBX is

`component_dir` names the folder of CBX (the package `rovexo/cbx-lib`). Installed by Composer, its
classes are known to the application from the first line, and nothing more is needed.

With CBX in a folder that Composer does not manage (a checkout beside the application), name its
autoload file in the application's `composer.json` and run `composer dump-autoload`:

```json
"autoload": {
    "files": ["../cbx/src/autoload.php"]
}
```

Without it the application fails in debug mode as soon as a class of the bundle changes, with
`Interface "Rovexo\CbxCore\Framework\Platform\Host" not found`: Symfony checks its stored container
before any bundle has started, and reads the bundle's classes for that.

## Addresses

| Route | Address | |
|---|---|---|
| `cbx_page` | `/shop`, `/de/shop` | The shop: `/shop?view=cart`. Without a language in the address it is the main language's |
| `cbx_page_by_path` | `/shop/...`, `/de/shop/...` | A page by its address made of words |
| `cbx_endpoint` | `/cbx-api/...`, `/de/cbx-api/...` | What scripts and other programs call |
| `cbx_document` | `/.well-known/...`, `/llms.txt` | What a standard fixes at the root of the website |
| `cbx_back_office` | `/cbx-admin` | The back office, for staff |
| `cbx_staff_sign_in`, `cbx_staff_sign_out` | `/cbx-admin/sign-in`, `/sign-out` | The staff's way in and out |
| `cbx_staff_sign_in_confirm`, `_passkey_options`, `_passkey`, `_help`, `_cancel` | `/cbx-admin/sign-in/confirm`, `/passkey-options`, `/passkey`, `/help`, `/cancel` | The steps of the staff's sign-in |
| `cbx_staff_security`, `cbx_staff_security_act` | `/cbx-admin/security`, `/security/{action}` | The staff's "Sign-in security" page and its forms |

Every route with its controller and methods: [How the bundle hosts CBX](architecture.md#3-routes).
An application imports them once, in `config/routes/cbx.yaml` (`resource: '@CbxBundle/config/routes.php'`).
Each route carries the area among its defaults (`_cbx_area`: `storefront` or `back_office`), and a
route of your own to a controller of the bundle needs it too.

**One name, an address per language.** The first three are localized routes, as Symfony has them
for your own pages. So the usual ways work on CBX's pages:

```twig
{# The shop in German, from anywhere #}
<a href="{{ path('cbx_page', {_locale: 'de'}) }}">Shop</a>

{# This page in the other language: a language switch that knows nothing about CBX #}
<a href="{{ path(app.current_route, app.current_route_parameters|merge({_locale: 'de'})) }}">Deutsch</a>
```

The second one keeps the words of the page that is shown (`/de/shop/workbench`); CBX sends the
visitor on to the German words (`/de/shop/werkbank`, 301). A layout that wants the right address
at once asks CBX for it, see [Extending](extending.md#addresses-made-of-words). Without `_locale`
the router takes the request's language, and for a locale the shop does not speak the main
language's address.

**CBX's links follow your import.** CBX writes every link through the router (`Host\SymfonyUrls`).
What the import says is therefore in the links on CBX's pages, in its mails and in what its scripts
call:

```yaml
# config/routes/cbx.yaml
cbx:
    resource: '@CbxBundle/config/routes.php'
    prefix: /b2b                 # /b2b/shop, /b2b/de/shop, /b2b/cbx-admin
    host: shop.example.com       # and only under this name
```

An application that writes routes of its own to the bundle's controllers, under other names,
gets links put together from `storefront_path`, `storefront_paths` and `back_office_path`.

There is one route per area, not one per page: CBX finds the page or the task itself. For an
address of your own, write a route to `CbxController::page` with `view` and what the view needs
among its defaults, or call `CbxController::embed()` from your controller to put a view of CBX
into a page of yours.

The site's address must be known to the console (`DEFAULT_URI`, or the router's
`default_uri`): links in mails and the licence check use it.

For one run with another address, every command takes `--live-site`:

```
bin/console cbx:api:export -f openapi --dir var/api --live-site=https://www.example.com
```

It counts before `DEFAULT_URI`, and is the option CBX's own messages name on every platform. An
address that is not `http://` or `https://` is refused. The class is
`EventListener\ConsoleSiteAddressListener` (service of the same name), replaceable like any service.

## The layout

CBX's pages extend the template you name. It needs the blocks `title`, `stylesheets`
and `body`, as `base.html.twig` of a new application has them. The page itself is
`@Cbx/page.html.twig`: copy it to `templates/bundles/CbxBundle/page.html.twig` to change what is
around CBX's content. CBX's scripts are ES modules with an import map of their own; they do not
need AssetMapper or Encore and do not disturb them.

What the layout gets beside the blocks:

| Variable | What it is |
|---|---|
| `cbx_language` | The page's language tag (`en-GB`), for `<html lang>` |
| `cbx_is_back_office` | Whether the page is one of the back office |
| `cbx_site_name` | `site_name` |
| `cbx_page` | CBX's page object: `title`, `canonicalUrl`, `headLinks`, `metaTags`, `stylesheets`, `styles`, `scripts`, `headCode`, `bodyCode`. `@Cbx/_head.html.twig` and `@Cbx/_body_end.html.twig` print it; a layout rarely reads it itself |
| `cbx_body` | CBX's content as HTML, printed by `page.html.twig` |
| `cbx_staff`, `cbx_frame` | In the back office: who is signed in (`name`, `token`), and the frame's menu and logo (`menu`, `logo`); else null. See [The back office](back-office.md) |
| `cbx_currencies` | CBX's choice of the currency as HTML, to print where you like: `{{ cbx_currencies|default('')|raw }}`. Empty for a store with one currency, in the back office, in a dialog's content and in a page that caches may keep (the choice is a form with the visitor's token). It works on CBX's pages only: its script comes with them. |
| `cbx_breadcrumb` | With `cbx.layout_breadcrumb`: the way to this page as CBX names it, a list of `title` and `url` (`''` for the page itself, the last one). Put your own beginning in front (the home page, the shop): `{% for step in cbx_breadcrumb|default([]) %}`. Empty without the setting, in the back office and on a page CBX names no step for (the cart, the checkout); the page's title is `cbx_page.title` |

An old link to the product list (`?view=productlisting&listing_id=4`, as CBX 3 wrote them) leads on to
the list's address of today; the list without an id (`?view=productlist`) leads to the shop's first
page.

## Public files

Symfony serves `public/` alone. `bin/console cbx:host:link` makes links below `public/cbx` to
CBX's scripts and styles, the public halves of the data folders and the customization folder's
`assets`. Run it again after an update that moves the component. The link to the customization
folder's `assets` is made before the folder is there, so a store's first `custom.css` is served
without another run. The private halves, the cache and the logs are never linked.

| Link below `public/cbx` | Leads to |
|---|---|
| `assets` | The component's `assets` |
| `docs/admin-guide` | The component's `docs/admin-guide`: the pictures of the help panel |
| `store/public` | `<data_dir>/store/public` |
| `customer/public` | `<data_dir>/customer/public` |
| `customization/assets` | `<customization_dir>/assets` |

The bundle's own five files (the styles and scripts of the frame, of the staff's pages and of the
page for what is not there) are published by Symfony's `bin/console assets:install` to
`public/bundles/cbx/`. `bin/console cbx:host:install` runs it when they are missing; after an
update run it yourself where your files are copies and not links.

### A CDN or a base path: the application's asset packages

With Symfony's Asset component (`composer require symfony/asset`) the addresses of all these files
follow `framework.assets`, as the addresses of your own files do with `asset()`. Without the
component, and without a setting there, they are the site's own, as before.

```yaml
# config/packages/framework.yaml
framework:
    assets:
        base_urls: ['https://cdn.example.com']     # your files and CBX's
```

| The application has | CBX's files (`public/cbx/...`) and the bundle's (`public/bundles/cbx/...`) are at |
|---|---|
| no Asset component, or no setting | the site: `https://www.example.com/cbx/assets/...` |
| `base_urls` | the CDN: `https://cdn.example.com/cbx/assets/...` |
| `base_path: /static` | `https://www.example.com/static/cbx/assets/...` |
| a package named `cbx` | what that package says, whatever the default package says |
| `version`, `version_strategy`, `json_manifest_path` | no change for CBX's files: they carry CBX's own version (below). The bundle's five files take the application's version instead of their `?v=<time>` |

**Other rules for CBX's files than for yours: a package named `cbx`.** It counts before the default
package.

```yaml
framework:
    assets:
        base_urls: ['https://cdn.example.com']     # your files
        packages:
            cbx:
                base_path: ''                      # CBX's files stay on the site
```

Know before you switch a CDN on:

- **The CDN must fetch from the site** (a pull CDN with the site as its origin), or you must copy
  everything below `public/cbx` and `public/bundles/cbx` to it at every deployment. `store/public`
  and `customer/public` change while the shop runs (product pictures, files of customers), so a CDN
  that is filled at deployments only does not fit them: keep CBX's files on the site with a package
  `cbx` then.
- **CBX's scripts are ES modules.** A browser fetches a module from another address only when that
  address answers with `Access-Control-Allow-Origin` for the site. Fonts need the same.
- **Mails and documents link to the same addresses** as pages do.
- **Empty CBX's cache after the change**: it keeps products with the addresses of their pictures.
  `bin/console cache:clear` empties it too; `bin/console configbox:cache:clear` empties CBX's alone.
- **Versions.** CBX writes its own version behind each of its files (`?version=...`, or in the file's
  folder), so a package's `version` is left out for them. A manifest that knows every file by name
  (`json_manifest_path` with `strict_mode`) has none of CBX's files: they stay at the site then.

Tried: the addresses on pages follow the package. Not tried: a shop behind a real CDN.

## Languages and the application's default locale

The first entry of `languages` is the shop's main language. A page of the shop without a language
in its address (`/shop`, `/shop/cart`) is in that language: the two routes carry it as their
`_locale`, so Symfony's translator, your layout and `app.request.locale` agree with CBX. The other
languages have their prefix (`/de/shop`).

`framework.default_locale` is the application's own and is not changed. Where it differs from the
shop's main language, `cbx:host:install` says so in a note: the shop's pages are then in one
language and your own pages without a locale in another. Set both to the same unless you want that.

## Behind a proxy or a load balancer

CBX takes the visitor's address from Symfony's request (`Request::getClientIp()`), so it follows
`framework.trusted_proxies` and `trusted_headers`. Set them as for any Symfony application behind
a proxy. CBX uses the address for the country of a visitor, the limits on sign-in tries and what
an order records. Without the setting every visitor has the proxy's address.

## Logs

Every line CBX logs goes to the channel `cbx` of the application's logger: its errors and
warnings, PHP's messages from CBX's own files, payments, mails, a store's own channels. So do the
bundle's own lines: a mail that could not be sent, a cache that could not be emptied.

| In the application's log | Where it comes from |
|---|---|
| The level | CBX's channel: `error`, `db_error` and the like are `error`; `warning` and `php_error` are `warning`; `deprecated` is `notice`; `debug` is `debug`; everything else (`payment`, `custom_...`) is `info` |
| `channel` in the context | CBX's own name for the channel, which is also the name of its file: `payment`, `custom_webhooks` |
| `identifier` | What a visitor was told with an error message, to find the line again |
| `origin` | The class, method and line that logged |
| `trace` | For faults: how the code came there |

With Monolog, give the channel a file of its own if you like:

```yaml
# config/packages/monolog.yaml
monolog:
    handlers:
        cbx:
            type: stream
            path: '%kernel.logs_dir%/cbx.log'
            channels: [cbx]
```

CBX's own log files below `<work_dir>/logs/configbox/` are written as on every platform, and the
back office shows them. On a server without a disk that lasts (a container), switch them off and
the application's log is the only one:

```yaml
# config/packages/cbx.yaml
cbx:
    log_files: false
```

- Without a logger in the application the files are written whatever the setting says, and errors
  and warnings of the bundle go to PHP's error log.
- A line can hold a name, an e-mail address or an IP address. How long the application's log is
  kept, and where it is sent, is then a matter of your privacy rules.
- `debug` lines exist only while CBX's debug mode is on, which on Symfony is the application's
  (`kernel.debug`).
- PHP's messages from files that are not CBX's are not passed on: Symfony logs them itself.
- Your own class in the place of `Host\SymfonyHostLog` (contract
  `Rovexo\CbxCore\Framework\Platform\HostLog`, named under `cbx.services`) decides differently:
  other levels, some channels only, another logger.

## CBX's cache in a pool of the application

CBX keeps its cache in files below `<work_dir>/cache`. With several web servers, or a disk that
does not last, name a cache pool of the application instead:

```yaml
# config/packages/cache.yaml
framework:
    cache:
        pools:
            cache.cbx:
                adapter: cache.adapter.redis
                provider: '%env(REDIS_URL)%'

# config/packages/lock.yaml  (composer require symfony/lock)
framework:
    lock: '%env(LOCK_DSN)%'

# config/packages/cbx.yaml
cbx:
    cache_pool: cache.cbx
```

- **`symfony/lock` is required for it.** CBX's cache counts on a lock being given to exactly one
  asker, which a cache pool cannot promise. With several web servers the lock's store has to be
  one they share (Redis, the database), not `flock`. The container refuses to build with a
  message that names the setting when the pool or the locks are missing.
- Shared memory (APCu) stays in front of the pool where the server has it, as it does in front of
  the files.
- An entry is kept under a hash of CBX's key, for 30 days at most
  (`Cache\SymfonyCacheStore::LIFETIME`). CBX's own purge does not delete from the pool: it starts
  a new generation, nobody asks for the old entries again, and they end by themselves. To free
  the room at once: `bin/console cache:pool:clear cache.cbx`.
- `bin/console cache:clear` purges CBX's cache as before; it does not empty an application's pool
  (Symfony's own rule for pools), and need not.
- CBX has to be in the same folder on every web server: the folder's path is part of the keys.
- `bin/console configbox:platform:check` tries the store with two entries of its own and a lock.

Your own store: a class behind `Rovexo\CbxCore\Framework\Cache\CacheStore`, named under
`cbx.services`; it counts before `cache_pool`.

## An encrypted connection to the database

A managed database usually asks for one. Either in the settings:

```yaml
# config/packages/cbx.yaml
cbx:
    database_tls:
        ca_file: '%kernel.project_dir%/config/db-ca.pem'
        # certificate_file and key_file: where the server asks the client for a certificate
        # verify: false   encrypted, but the server's certificate and name are not checked
```

or in the database's address, with the names Doctrine's `mysqli` driver has for them:
`DATABASE_URL="mysql://user:password@host/db?ssl_ca=/path/ca.pem&ssl_cert=...&ssl_key=..."`, and
`ssl_verify=0` for an encrypted connection that is not checked. A value in the settings counts
before the same one in the address.

| Setting | Default | |
|---|---|---|
| `enabled` | `null` | `null`: on as soon as a file below or an option of the address is given. `true` without a file: encrypted, checked against the certificates PHP and the system trust. `false`: off, whatever the address says |
| `ca_file` | | The certificates of who signed the server's |
| `verify` | `true` | `false` only where the network is your own |
| `certificate_file`, `key_file` | | The client's own certificate and its key |

The bundle's accounts are in the same database and have a connection of their own
(`Accounts\AccountStore`, PDO): it is encrypted the same way. Without a file PDO encrypts only when
the ciphers are named, so the bundle names OpenSSL's own list (`DEFAULT`).

Doctrine reads its own options from the address: with `pdo_mysql` those are other names
(`driverOptions`), so say it once for each ([CBX beside Doctrine](doctrine.md)).

Tried: an encrypted connection without verification, CBX's and the accounts'. Not tried: a verified
connection (a server whose certificate PHP trusts, or a `ca_file`), and a server that takes
encrypted connections only.

## Mail

CBX's mails go out through the application's mailer (`symfony/mailer`, `MAILER_DSN`), also
through Messenger where the application sends that way. The bundle requires the mailer; an
application that takes it out sends no mail, and CBX is told so.

## Scheduled work

CBX has work that runs on a schedule: the daily licence check, asking payment providers again,
reminders, translations, clean-up. Give it a tick every minute; each job keeps its own interval,
and a run that is still going keeps the next one out.

```
* * * * * cd /path/to/application && php bin/console cbx:scheduled:run --quiet
```

Without the tick some of the work is still done after a page was sent, but reminders, payment
providers and translations are not.

### With Symfony's Scheduler in place of cron

With `symfony/scheduler`, `symfony/messenger` and `symfony/process` in the application the bundle
has a schedule named `cbx`. It sends the tick every minute; you start the worker that answers it:

```
composer require symfony/scheduler symfony/messenger symfony/process
php bin/console debug:scheduler cbx            # every 1 minute  Rovexo\CbxSymfony\Scheduler\RunScheduledWork
php bin/console messenger:consume scheduler_cbx
```

Keep the worker alive the way you keep your other workers alive (systemd, Supervisor, a container),
and start it again at every deployment (`messenger:stop-workers`). Use the worker or the cron line,
not both; both together do no harm, the second run of a minute finds nothing due.

| Question | Answer |
|---|---|
| What does the worker do with a tick? | It starts `php bin/console cbx:scheduled:run --env=<the worker's>` as a process of its own and waits for it (`Scheduler\RunScheduledWorkHandler`). CBX does not run inside the worker: a worker lives for hours, CBX keeps the state of one request in memory |
| Which PHP? | The one the worker runs with. It needs what the console needs, the ionCube loader too |
| Several workers, several servers | With `symfony/lock` the schedule holds a lock named `cbx-scheduled-work` in the application's lock store, so one worker sends the tick. The store must be one all servers share (not `flock`). Without `symfony/lock` every worker sends it; the command's own lock keeps two runs apart on one server only |
| A run that fails | An `error` line in the log channel `cbx` with what the command said, and the worker sees an exception (your failure transport, if you have one) |
| What ran? | A `debug` line in the channel `cbx`: `CBX's scheduled work: Ran: ...`, or `Nothing was due.`; and the back office's list of scheduled work, where the runs are marked `symfony-scheduler` |
| Another transport | The tick is a message of its own class, `Rovexo\CbxSymfony\Scheduler\RunScheduledWork`: route it under `framework.messenger.routing` as any message |
| Another frequency, more messages | A class of your own in place of `cbx.scheduler.schedule` ([Extending](extending.md#the-bundles-services-in-symfonys-container)) |

The longest a run may take is an hour (`RunScheduledWorkHandler::TIMEOUT`); the worker answers no
other tick of this schedule meanwhile.

Tried: the schedule is listed, and a worker that answers one tick runs the command. Not tried:
several workers with a shared lock store.
