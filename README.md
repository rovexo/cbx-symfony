# CBX for Symfony

`rovexo/cbx-symfony` runs CBX, the product configurator with quotes, orders and checkout, inside a
Symfony application. The application stays what it is: CBX gets its addresses from the router, its
page from your Twig layout, its mail from your mailer, and its commands in `bin/console`.

- Website and licences: [cbx-configurator.com](https://www.cbx-configurator.com)
- Documentation: [Install CBX on Symfony](https://docs.cbx-configurator.com/docs/platform/symfony/symfony_quickstart)
- What changed: [CHANGELOG.md](CHANGELOG.md)

## Requirements

| | |
|---|---|
| Symfony | 7.4 or 8 |
| PHP | 8.2 to 8.5, as PHP-FPM or Apache's module. No worker runtimes (see below) |
| ionCube Loader | 13 or later for PHP 8.2, 14 for PHP 8.3, 15 for PHP 8.4, 15.5 for PHP 8.5. For the website's PHP **and** for the command line's: `php -v` has to name the "ionCube PHP Loader" |
| PHP extensions | gd, json, mbstring, mysqli, openssl, pdo_mysql, soap, xml, zip |
| Database | MySQL 5.7 or MariaDB 10.6, or later |
| A CBX licence | The key is in your account on the CBX website |

## Install

```bash
composer require rovexo/cbx-symfony
```

Composer installs the bundle and with it CBX itself, the package `rovexo/cbx-lib`, at the same
version.

CBX uses the application's database (`DATABASE_URL`, MySQL or MariaDB), its mailer (`MAILER_DSN`)
and the address of the website for what runs without a request (`DEFAULT_URI`). Then:

```bash
bin/console cbx:host:install              # config files, folders, public files, tables, and the check whether CBX has what it needs
bin/console cbx:account:create you@example.org --administrator
```

What these two steps leave in the application:

- **The bundle in `config/bundles.php`.** Symfony Flex writes the line with the `composer require`.
  Without Flex, add it yourself; one of the two names, never both:

  ```php
  Rovexo\CbxSymfony\CbxSymfonyBundle::class => ['all' => true],
  ```

- **`config/routes/cbx.yaml` and `config/packages/cbx.yaml`.** `cbx:host:install` writes them into an
  application that has no route of CBX yet (`--no-config` to write them yourself). The routes file
  is two lines; the settings file names nothing and has the common settings as comments:

  ```yaml
  # config/packages/cbx.yaml
  cbx:
      site_name: 'My shop'
      languages:
          en: en-GB
          de: de-DE
      layout: 'base.html.twig'
  ```

The shop is at `/shop`, the back office at `/cbx-admin`. The first sign-in opens the setup assistant,
which asks for the licence key. `cbx:host:install` changes nothing that is there already: run it with
every deployment, also after an update of CBX.

Composer also installs `symfony/mailer` (a shop sends mails: set `MAILER_DSN`), and
`intervention/image`, `geoip2/geoip2` and `ezyang/htmlpurifier`: CBX uses the application's copies of
these and does not load its own.

## Update

Make a backup of the database first, and read [Upgrading](docs/upgrading.md) and the
[changelog](CHANGELOG.md).

```bash
composer update rovexo/cbx-symfony rovexo/cbx-lib
bin/console assets:install
bin/console cbx:host:install
bin/console cache:clear
```

Always name both packages: the bundle requires CBX at exactly its own version.

## More

- [Configuration](docs/configuration.md): every setting, the routes, the layout
- [Accounts and staff](docs/accounts.md): the bundle's accounts, your own users, sign-in, roles
- [The back office](docs/back-office.md): the frame around CBX's screens, the staff's sign-in page, changing both
- [Extending](docs/extending.md): your own class behind a contract, templates, the bundle's services, CBX's customization folder
- [CBX beside Doctrine](docs/doctrine.md): schema tools and migrations, two connections, CBX's data in your code
- [CBX in Symfony's profiler](docs/profiler.md): the panel with a request's events, statements and log lines
- [How the bundle hosts CBX](docs/architecture.md): the layers, the start, a request's way, who answers which contract, where to look when something is wrong
- [Upgrading](docs/upgrading.md): how to update, and every change an application could notice

## What it does not do

- **No long-running workers** (FrankenPHP worker mode, RoadRunner, Swoole): CBX keeps the state of
  a request in memory. Use php-fpm.
- CBX keeps **its own database connection and its own session**. A transaction of Doctrine does
  not cover what CBX writes. Doctrine's schema tools leave CBX's tables alone
  ([CBX beside Doctrine](docs/doctrine.md)).

## Licence

Proprietary: the package is used with a valid CBX licence and under the terms of CBX, see
[LICENSE](LICENSE). The licensor is CBCRV LLC.
