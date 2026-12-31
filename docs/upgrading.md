# Upgrading

How to take in a new version of the bundle, and the register of everything that changed in a way
an application could notice. It is written for the developer or the AI agent that brings an
application up to date.

- How the bundle works: [How the bundle hosts CBX](architecture.md).
- **What changes inside CBX** (classes, tables, scripts, templates of the component, and what a
  customization folder has to change) is the component's own subject. Read its pages with every
  update, in the package under `vendor/rovexo/cbx-lib/docs/customization/`:
  `cbx_services_breaking_changes.md` (every difference a customization can feel) and
  `cbx_upgrade_to_services.md` (how to do the work, step by step).

## How to update

The bundle and CBX are released together and carry the same version (`CbxBundle::VERSION`). The
bundle's package requires `rovexo/cbx-lib` at exactly its own version, so the two always move
together.

1. **Make a backup of the database.**
2. **Update both packages.**

   ```bash
   composer update rovexo/cbx-symfony rovexo/cbx-lib
   ```

   Name both: named alone, the bundle stays at its version, because Composer may not move CBX.

3. **Read the register below**, from your old version up, and do what it says.
4. **Publish the bundle's own styles and scripts**, where Composer does not do it for you:

   ```bash
   bin/console assets:install
   ```

   `cbx:host:install` runs this only when `public/bundles/cbx/back-office.css` is missing. With
   copied files (no symlinks) an update leaves the old copies there.
5. **Run the install command.** It changes nothing that is there already: links, the bundle's
   tables, CBX's database updates, the check.

   ```bash
   bin/console cbx:host:install
   ```

6. **In production, clear Symfony's cache.** The settings under `cbx` and the routes are part of
   it.

   ```bash
   bin/console cache:clear
   ```

7. **Verify.** Open `/shop` and `/cbx-admin`, sign in as staff, and look into
   `var/cbx/logs/configbox/configbox_errors.log`. `bin/console configbox:migrate --status` says
   whether an update is pending or has failed.

A bundle and a CBX whose contracts differ do not start: CBX refuses with `CBX was not started: the
symfony package was made for version ... of the contracts`. Composer keeps that from happening, as
long as both packages come from one release.

## What changed that an application could notice

Each entry says what changed, who is affected, what to do and how to verify it. Entries are
grouped by the version that brought them, newest first. An entry is a renamed or removed class,
method, service, route, setting, template, template variable, CSS class or custom property, script
hook, table or column, a new requirement, or a default that behaves differently.

### 4.2.1

| Id | What | Who has work |
|---|---|---|
| `up-embed-values` | `embed()` hands `list_id`, `prod_id` and `page_id` to the view; a route may name `CbxController` by its class | Nobody |
| `up-security-page-password` | "Sign-in security" asks for the current password before new backup codes and before an app or passkey is removed | An application with its own copy of `security/_factor.html.twig` or `security/backup_codes.html.twig`; a script that posts these two actions |
| `up-passkey-question` | The staff's sign-in page answers the question for a passkey in one form for every address | A script that reads the answer of `cbx_staff_sign_in_passkey_options` |
| `up-staff-passkey` | Signing in to the back office with a passkey alone opens it at once; staff without a customer record sign in | Nobody |
| `up-renewed-password-hash` | A sign-in form of your own firewall keeps the person signed in when Symfony renews the password's hash | Nobody. `Security\AccountUser` has one method more, `renewPasswordHash()` |

#### up-embed-values: a view in a page of your own, a route by the controller's class

**What changed.** `CbxController::embed()` tells the view which product list (`list_id`), product (`prod_id`) or
configurator page (`page_id`) to show. `CbxController` is found in the container by its class name, so that a route
of yours can name it. New protected method: `CbxController::tellView()`.

**Who is affected.** Nobody has work. A class of yours that extends `CbxController` and has a method `tellView()` or
a constant `SETTERS` needs another name for it.

**Verify.** The example in [Extending](extending.md) shows the product you name.

#### up-security-page-password: the current password on "Sign-in security"

**What changed.** The actions `backup-codes` and `remove` of `cbx_staff_security_act` take the field
`current_password`, as `password` does. "Remove" and "Make new backup codes" open a form with that field on the
page. A password that is not right answers 422 with the page and changes nothing. New template
`security/_current_password.html.twig`; new methods `StaffSecurityController::isCurrentPassword()` and
`askPasswordAgain()`; `cbx_problem` may have `factor`, the id of the app or passkey it is about; new classes
`cbx-host-security-ask`, `cbx-host-security-remove` and `cbx-host-security-new-codes`.

**Who is affected.** An application with its own copy of `security/_factor.html.twig` or
`security/backup_codes.html.twig`: without the field these two forms answer "Your current password is not right."
A script that posts these actions.

**Do.** Include the field in your copy, inside the form, with an id of its own:
`{{ include('@Cbx/security/_current_password.html.twig', {id: 'my-field'}) }}`. Or take the bundle's template anew.

**Verify.** Open `/cbx-admin/security` with an authenticator app set up, press "Make new backup codes": the page
asks for the current password.

#### up-passkey-question: one form of answer for every address

**What changed.** `cbx_staff_sign_in_passkey_options`, asked with a `username`, answers 200 with `options` of one form
for every address: `challenge`, `rpId`, `timeout`, `userVerification`, `allowCredentials`. Where an address has no
passkey, the ids in `allowCredentials` are made from the address and `kernel.secret`
(`StaffSignInController::getStandInPasskeyIds()`). What the browser answers is checked as before, and every answer
that is no passkey of the account gets "The passkey was not accepted." (401).

**Who is affected.** A script of yours that reads this answer: 404 stands only for a shop without passkeys.

**Do.** Nothing.

**Verify.** On `/cbx-admin/sign-in` enter your address and press "Sign in with a passkey".

### 4.2.0

4.2.0 is the first release of CBX for Symfony. There is nothing to change.
