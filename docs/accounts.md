# Accounts and staff

A website system brings accounts, a sign-in page and roles. A Symfony application brings none of
them by itself, so the bundle does. You can use the bundle's, or your own.

## The bundle's accounts

Tables in CBX's database, made by `bin/console cbx:host:install`, or by themselves when they are
first needed (CBX's own updates ask for roles). Their names stand behind the prefix of the database
and do not begin with `cbx_`: such tables are CBX's own, and CBX installs itself only into a
database that has none of them. The reason in full, and the columns of each table:
[How the bundle hosts CBX](architecture.md#the-tables).

| Table | |
|---|---|
| `symfony_cbx_accounts` | Customers and staff: one list. Address, sign-in name, name, password, language, time zone, blocked, administrator |
| `symfony_cbx_roles` | Roles: a title, whether for the back office or the website, CBX's permissions |
| `symfony_cbx_account_roles` | Who has which role |
| `symfony_cbx_session_ends` | The moment an account was signed out everywhere |

The class is `Accounts\AccountStore`. It makes the tables that are missing and changes nothing in
one that is there, so a column of your own in the accounts table stays, and `find()` answers it
with the row. `bin/console cbx:host:install --no-accounts` leaves the tables out, for an
application that keeps its accounts elsewhere.

- **Customers** register and sign in on CBX's own pages in the shop.
- **Staff** sign in at `/cbx-admin/sign-in` ([The back office](back-office.md)). Somebody works
  in the back office when they have a role for the back office or are an administrator.
- **An administrator** may do everything, the roles and the people included. It is a mark on the
  account, given on the console only: `bin/console cbx:account:create <address> --administrator`.
  The first one is made that way; everybody else is invited from CBX's screens.
- **Roles and their permissions** are edited in CBX's own screens for roles and people, in the back office.
- **What saving a role adds:** managing an area includes viewing it, so `quotes:manage` is stored with
  `quotes:view`. A role for the website that gets an area (to view or to manage) becomes a role for the back
  office, since areas are worked on there; the way in is never taken away by a save.
- **Passwords** are hashed by the password hasher your application names for the bundle's accounts
  (`security.password_hashers`, the class `Rovexo\CbxSymfony\Security\AccountUser`), and by PHP's
  `password_hash()` where it names none or has no Security ([Passwords](#passwords)). The bundle asks
  for eight characters (`SymfonyHostUsers::PASSWORD_MIN_LENGTH`; a class of your own that extends it
  sets another).
- Who is signed in is kept in the application's session (`_cbx_account_id`, with the moment of
  the sign-in in `_cbx_signed_in_at`). A visitor who is not signed in gets no session from the bundle.
- **The forms' token against forged requests** is a CSRF token of Symfony's token manager with the
  id `cbx` where your application has Symfony's CSRF protection, and a value in the session
  (`_cbx_staff_sign_in_token`) where it has none ([The forms' token](#the-forms-token)).

```bash
bin/console cbx:account:create you@example.org --first-name=Anna --role="Order desk"
bin/console cbx:account:create you@example.org --blocked --keep-password
PASS=... bin/console cbx:account:create you@example.org --password-env=PASS
```

The command makes the account, or changes the one with that address. Its options: `--first-name`,
`--last-name`, `--language` (a language tag, `de-DE`), `--administrator` and `--no-administrator`,
`--blocked` and `--no-blocked`, `--role` (a role's title or id, several times for several roles),
`--password-env` (the name of an environment variable that holds the password) and
`--keep-password`. Without one of the last two it asks for the password.

## Your own users

**The bundle's accounts, signed in through your firewall.** Name the bundle's provider and use
any authenticator of Symfony (form login, login link, a second step, passkeys):

```yaml
security:
    password_hashers:
        Rovexo\CbxSymfony\Security\AccountUser: auto
    providers:
        cbx: { id: cbx.security.user_provider }
    firewalls:
        main: { provider: cbx, form_login: ~ }
```

The user has `ROLE_CBX_STAFF` when the person works in the back office and
`ROLE_CBX_ADMINISTRATOR` for an administrator, for your own access rules.

**The bundle's sign-in pages, known to your firewall.** Without anything from you, somebody who
signs in on the bundle's own pages (`/cbx-admin/sign-in`, the shop's sign-in) is signed in for
CBX only: Symfony's Security sees an anonymous visitor. Add the bundle's authenticator to a
firewall, and the same person is the firewall's user:

```yaml
security:
    providers:
        cbx: { id: cbx.security.user_provider }
    firewalls:
        main:
            provider: cbx
            custom_authenticators:
                - cbx.security.account_authenticator
```

- `is_granted('ROLE_CBX_STAFF')`, `access_control`, `#[IsGranted]`, `app.user` in Twig and the
  profiler's toolbar then know who is in the back office. Protecting pages of your own for the
  shop's staff is one line: `- { path: ^/reports, roles: ROLE_CBX_STAFF }`.
- **CBX's sign-in decides.** The token is a `Security\AccountToken`. It is there while the
  account is signed in on CBX's pages and goes with it: a sign-out there, "sign out everywhere", a
  blocked account. A request after that is anonymous for the firewall too.
- **A logout at the firewall** (`logout: ~` and its path) ends the sign-in on CBX's pages as well.
- The authenticator signs nobody in by itself and has no page. It does not start a session for a
  visitor who has none.
- It works beside your own authenticators (`form_login`, a login link). A user your own
  authenticator signed in is not replaced.
- The service is there when the application has Symfony's SecurityBundle. Change what it does in
  a class that extends `AccountAuthenticator` and decorates `cbx.security.account_authenticator`:
  `supports()`, `getSignedInAccountId()`, `onLogout()`.

**Your own users, signed in through your firewall.** Add `Rovexo\CbxSymfony\Accounts\CbxAccount` to your user
class and answer the id of the person's account. Whoever is signed in to your application is then
signed in to CBX, in the shop and, with a role, in the back office.

**Kept in your own tables.** Name your classes behind CBX's contracts:

```yaml
cbx:
    services:
        Rovexo\CbxCore\Framework\Platform\HostUsers: App\Cbx\MyUsers
        Rovexo\CbxCore\Framework\Platform\BackOfficeUsers: App\Cbx\MyStaff
        Rovexo\CbxCore\Framework\Platform\StaffRights: App\Cbx\MyRights
```

The bundle's `SymfonyHostUsers`, `SymfonyBackOfficeUsers` and `SymfonyStaffRights` show what each
answer has to be; extend them and change what differs. An account is known to CBX by a whole
number that never changes.

## Passwords

`Security\Passwords` (service `cbx.passwords`) makes, checks and renews every password of the
bundle's accounts: at the sign-in pages, in CBX's screens for people, in `cbx:account:create`.

```yaml
security:
    password_hashers:
        Rovexo\CbxSymfony\Security\AccountUser: auto          # or an algorithm and cost of your choice
```

| The application has | Passwords are hashed with |
|---|---|
| no Security, or no hasher for `AccountUser` | PHP's `password_hash(PASSWORD_DEFAULT)` |
| a hasher for `AccountUser` | that hasher |

- `auto` and PHP's default read each other's hashes, so adding or removing the lines locks nobody
  out. Another algorithm reads the hashes from before only with `migrate_from`.
- **A hash of an older kind is renewed at the account's next sign-in**, on the bundle's pages
  (`SymfonyHostUsers::checkPassword()`) and at a firewall that checks the password itself
  (`AccountUserProvider::upgradePassword()`, Symfony's `PasswordUpgraderInterface`).
- **Accounts from another system** keep their passwords with `migrate_from`: name the old algorithm
  as a hasher and list it there; each hash is renewed when its owner signs in.

## The forms' token

`Security\FormToken` (service `cbx.form_token`) is the token of the bundle's own forms: the staff's
sign-in and "Sign-in security" pages and the sign-out, posted in the field `_token`.

| The application has | The token is | Checked by |
|---|---|---|
| Symfony's CSRF protection (`framework.csrf_protection`, `symfony/security-csrf`) | the CSRF token `cbx` of Symfony's token manager | the manager: `isTokenValid()` |
| none | a random value in the session, `_cbx_staff_sign_in_token` | the bundle |

- Symfony clears its tokens when somebody signs in at a firewall; a page opened before shows a 403
  for its form then. Open the page again.
- To have the token without a session, list `cbx` under
  `framework.csrf_protection.stateless_token_ids`. Symfony then checks where the request comes from
  (`Origin`, `Sec-Fetch-Site`). This setting has not been tried with CBX.
- **CBX's own forms and scripts** are held to CBX's own guard (`RequestGuard` of the component: a
  form token of CBX's session, or where the request comes from), whatever the application has. With
  Symfony's CSRF protection CBX's forms that have a field for the host's token carry the same
  token `cbx` in the field `_csrf_token` (`Host\SymfonyCsrf`, the contract `Csrf`), and the bundle
  refuses a request to CBX that carries this field with a wrong value, with 403, before CBX starts.
  A request without the field is CBX's guard's to judge.
- In a template of your own, `{{ csrf_token('cbx') }}` is the same token.

## Signing out, and an application with a sign-in of its own

Above every page of the back office the bundle shows who is signed in and a "Sign out" button
(`templates/_staff_bar.html.twig`, look: `public/back-office.css`). Copy the template to
`templates/bundles/CbxBundle/_staff_bar.html.twig` to change it, or make the copy empty when the
application's back-office layout has its own. The form posts the field `_token` to the route
`cbx_staff_sign_out`.

CBX keeps a session of its own for the customer and the cart. At the start of every storefront
request of a browser with cookies the bundle lets it follow the application
(`HostAccountSync::sync()` of CBX): somebody who signed in on a page of the application is the
customer in the shop at once, and after a sign-out there the shop lets go of the customer and the
cart. Nothing has to be called for it.

## Accounts stored by code of the application

CBX keeps a customer record for every account. Code that stores an account with `AccountStore`
(a command, a registration form, an import) tells CBX afterwards:

```php
Cbx::get(\Rovexo\CbxSymfony\Accounts\AccountEvents::class)->stored($accountId, $isNew);
```

`cbx:account:create` does. What CBX stores itself (a registration in the checkout, an invitation,
"new account" in the back office) needs no call.

Code that deletes an account (`AccountStore::remove()`) tells CBX too:

```php
Cbx::get(\Rovexo\CbxSymfony\Accounts\AccountEvents::class)->deleted($accountId);
```

The customer record goes. Orders, quotes and addresses stay; the back office has "Anonymise" for
a person's request to be forgotten.

### What CBX does with the call

- `stored()` makes a customer record where there is none. An application that registers people
  who are no customers of the shop leaves the call out for those.
- CBX is told the account's own name, or nothing: first and last name, never the sign-in name in
  their place. A sign-in writes the name into the customer's billing address.
- For an account that exists, call `stored()` only after a save in your own screen for users. A
  call from elsewhere in the back office takes the customer groups CBX gave out of CBX's care.

## Second sign-in step, backup codes and passkeys

A Symfony application keeps none of them, so the bundle's accounts have them in CBX's own store
(`Host\SymfonyAccountSecurity`, table `cbx_signin_factors`): an authenticator app's secret
encrypted with a key derived from the application's secret (`kernel.secret`, `APP_SECRET`), backup
codes as hashes, a passkey's public key.

- **Where a person sets them up:** a customer on the shop's page "Account security" of the
  customer area (`/shop?view=accountsecurity`), which works by the customer. Somebody who works
  in the back office on the staff's own page there (`/cbx-admin/security`, "Sign-in security" in
  the person's menu), which works by the account and needs no customer record, see
  [The back office](back-office.md). Both keep the factors in the same place, so either sign-in
  asks for what was set up on either page.
- **Where they are asked for:** CBX's sign-in page of the shop and the staff's sign-in page of
  the back office, each with the second step, the backup code, the passkey and the way for
  somebody who has none of them any more.
- **A new `APP_SECRET`** makes the authenticator apps unreadable, and with them every credential
  CBX stores (the payment methods' keys, the secrets of webhooks, PunchOut and the Google
  connection): all of it is encrypted with a key made from `kernel.secret`, which the bundle hands
  CBX as its site secret. The component's `bin/console configbox:secrets:rotate` encrypts the
  values again with the present secret. It asks for the old one with a hidden question; a script
  gives it in `CBX_OLD_SITE_SECRET` or on standard input. After the command the values read as
  before and the apps' codes are accepted again. Backup codes are hashes made with the secret and
  cannot be carried over; passkeys go on working. Never leave `APP_SECRET` empty. The steps for a
  store: the knowledge base's deployment page, "A new `APP_SECRET`".
- **Signed out everywhere** (after a reset, a new password, or by the person): the moment is written into
  `symfony_cbx_session_ends`, and a session whose person signed in before it counts as signed out
  (`Accounts\SignedIn`). That reaches the bundle's own sign-in. A session of your own firewall is
  yours to end. A new password ends the account's sessions on every device but the one it was set
  on (`SymfonyHostUsers::changeUserPassword()`): whoever knew the old one is out.
- **A sign-in form of your own firewall needs the bundle's user checker**
  (`user_checker: Rovexo\CbxSymfony\Security\SecondStepChecker`): the form asks for the password
  alone, and the checker sends an account with a second step to the shop's sign-in page. Or set
  `cbx.account_security: false`: then no account has a second step or a passkey.
- **Factors of your own** (scheb/2fa, your own passkeys): name your class for the contract
  `Rovexo\CbxCore\Framework\Platform\AccountSecurity` in `cbx.services`.

## Limits

- The staff's sign-in has no "keep me signed in", on purpose.
