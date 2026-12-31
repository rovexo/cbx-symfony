# The back office

A website system has a back office that CBX moves into. A Symfony application has none, so the
bundle brings the frame around CBX's screens and the page where the staff sign in.

## The frame

| Part | What it shows | Template |
|---|---|---|
| Side bar | The store's name, the switch that folds the bar, CBX's logo, CBX's menu with the catalogue's tree | `@Cbx/_frame_sidebar.html.twig` |
| CBX's logo above the menu | The picture `cbx_frame.logo` (the component's `cbx-logo-on-dark.svg`), 16 px high | `@Cbx/_frame_logo.html.twig` |
| Top bar | The way to the shop, the menu of the person who is signed in (their name, "Sign-in security", "Sign out") | `@Cbx/_frame_topbar.html.twig` |
| Icons | | `@Cbx/_icon.html.twig` |
| Light or dark | Follows the browser's setting unless the page says `data-bs-theme` itself | `@Cbx/_color_scheme.html.twig` |
| Messages | What CBX tells the person at the screen (`.cbx-host-messages`, `.cbx-host-message-<type>`) | `@Cbx/_messages.html.twig` |

The frame itself is drawn by `@Cbx/page.html.twig`. `Host\SymfonyDelivery` hands it two
variables: `cbx_staff` (`name`, and `token` for the sign-out form) and `cbx_frame` (`menu`, CBX's
menu as HTML, and `logo`, the address of the logo). A class of your own that extends
`SymfonyDelivery` changes them in `getStaff()` and `getFrame()`
([Extending](extending.md#2-your-own-class-behind-a-contract)).

On a phone the side bar slides in over the page from the menu button of the top bar, and the way
to the shop is in the person's menu.

**What the menu holds is CBX's alone.** The side bar prints CBX's own menu view (`adminmainmenu`)
as it is. An entry is added or changed where it is on every platform: the event
`onConfigboxGetAdminMenu`, or a template of that view in the store's customization folder. The
bundle's templates draw only what is around the menu.

### Changing it

- **A template:** copy it to `templates/bundles/CbxBundle/<name>.html.twig`. Keep the classes
  the script needs; each template names them at its top. An entry of your own in the person's
  menu goes into a copy of `_frame_topbar.html.twig`.
- **The look:** `public/bundles/cbx/back-office.css` has classes and custom properties only, no
  `!important`. Set the `--cbx-host-*` properties on `.cbx-host-frame` (and `.cbx-host-signin`
  for the sign-in page) in a stylesheet of your own, or write your own rules for the classes.
- **The script:** `back-office.js` hangs on classes and sends two events from `.cbx-host-frame`,
  both bubbling: `cbxHostSidebarToggled` and `cbxHostUserMenuToggled`, each with `detail.open`.
- **The texts** are CBX's (`cbx_text('KEY', 'English')` in the templates): the same twenty
  languages as CBX's screens, and a store changes one in `overrides.ini` of its customization
  folder.

### The custom properties

All are set on `.cbx-host-frame` and `.cbx-host-signin` in `back-office.css`, with a second set
of values for dark (`data-bs-theme="dark"`, or the browser's setting where the page names no
scheme). Each name begins with `--cbx-host-`.

| Group | Properties |
|---|---|
| Page | `bg`, `surface`, `surface-2`, `text`, `text-strong`, `text-muted`, `border`, `border-strong`, `link`, `input-bg`, `shadow` |
| Brand | `brand`, `brand-text` |
| States | `danger-text`, `danger-bg`, `success-text`, `success-bg`, `warn-text`, `warn-bg`, `warn-border`, `info-bg` |
| Top bar | `topbar-bg`, `topbar-text`, `topbar-height`, `pill-bg`, `pill-text` |
| Side bar | `sidebar-bg`, `sidebar-brand-bg`, `sidebar-toggle-bg`, `sidebar-active-bg`, `sidebar-line`, `sidebar-text`, `sidebar-text-muted`, `sidebar-input-bg`, `sidebar-badge-bg`, `sidebar-badge-text`, `sidebar-width`, `sidebar-folded-width` |
| Shape and type | `radius`, `radius-card`, `font` |

The small bar without the frame has four of its own on `.cbx-staff-bar`:
`--cbx-staff-bar-background`, `--cbx-staff-bar-text`, `--cbx-staff-bar-border`,
`--cbx-staff-bar-accent`. The page for what is not there (`pages.css`, `.cbx-host-unavailable`)
reads `--cbx-host-font`, `--cbx-host-brand`, `--cbx-host-brand-text` and `--cbx-host-radius` where
your stylesheet sets them, also on the storefront.

```css
.cbx-host-frame,
.cbx-host-signin {
    --cbx-host-brand: #0b5c4a;
    --cbx-host-sidebar-width: 260px;
}
```

### What the scripts hang on

Keep these in a copied template. The scripts are served from `public/bundles/cbx/`.

| Script | Classes it looks for | Attributes it reads | What it sets or sends |
|---|---|---|---|
| `back-office.js` (plain script, runs once when the page has loaded) | `.cbx-host-frame`, `.cbx-host-sidebar`, `.cbx-host-sidebar-toggle`, `.cbx-host-frame-shade`, `.cbx-host-topbar-menu-button`, `.cbx-host-user-menu`, `.cbx-host-user-menu-button`, `.cbx-host-user-menu-panel`; on the sign-in page `.cbx-host-signin`, `.cbx-host-signin-form`, `.cbx-host-signin-submit`, `.cbx-host-signin-show` | `data-text-busy` on the submit button; `aria-controls`, `data-text-show` and `data-text-hide` on the "show password" button | The classes `cbx-host-frame-folded`, `cbx-host-frame-menu-open`, `cbx-host-button-busy`; the events `cbxHostSidebarToggled` and `cbxHostUserMenuToggled`; `localStorage` key `cbx-host-sidebar` |
| `sign-in.js` (module) | `.cbx-host-signin-passkey`, `.cbx-host-signin-card`, `.cbx-host-signin-answer`; the fields `_token` and `return`; `script[data-passkeys]` | `data-options-url`, `data-submit-url`, `data-username-field`, `data-way`, `data-text-busy`, `data-text-cancelled`, `data-text-unsupported` | `cbx-host-button-busy` |
| `staff-security.js` (module) | `.cbx-host-security`, its forms, `.cbx-host-security-passkey-form`, `.cbx-host-security-answer`, `.cbx-host-security-copy`, `.cbx-host-security-code`; `script[data-passkeys]` | `data-confirm` and `data-text-busy` on a form; `data-options-url`, `data-text-unsupported`, `data-text-cancelled` on the passkey form; `data-text-done` on the copy button | `cbx-host-button-busy` |

On a phone (up to 767 px wide) the side bar is a drawer. That width is written into
`page.html.twig`, `back-office.js` and `back-office.css`; there is no property for it.

### An application with a back office of its own

Set `cbx.back_office_frame: false` and name your layout in `cbx.back_office_layout`. CBX's screens
then go into the `body` block of your layout without the bundle's frame, CBX shows its menu in a
column beside its screens, and a small bar names who is signed in
(`@Cbx/_staff_bar.html.twig`; make your copy empty when your layout says it already).

## The staff's sign-in page

`/cbx-admin/sign-in` (`@Cbx/staff_sign_in.html.twig`, `Controller\StaffSignInController`). The page
is drawn by the server in each state, one template per state under `@Cbx/sign_in/`. The variables
they get are listed in [Extending](extending.md#3-templates). `sign_in/_passkey_texts.html.twig`
holds the texts the passkey's script shows, for `password` and `step` alike.

| State | Template | What it shows |
|---|---|---|
| `password` | `sign_in/password.html.twig` | "Sign in with a passkey", e-mail address and password |
| `step` | `sign_in/step.html.twig` | The second step: a code of the authenticator app, a backup code or a passkey, with links to the account's other ways |
| `help` | `sign_in/help.html.twig` | "I have none of these any more": lost or stolen, and "Ask for help" |
| `asked` | `sign_in/asked.html.twig` | The administrators have been told; the server's command for the only administrator |
| `other` | `sign_in/other.html.twig` | Signed in with an account that does not work in the back office |

Only the passkey needs script (`public/bundles/cbx/sign-in.js`, with CBX's own `passkeys.js`): a
button `.cbx-host-signin-passkey` names where to ask for the passkey's question
(`data-options-url`) and where to post the browser's answer (`data-submit-url`).

- Only somebody who works in the back office is signed in there. For any other name no password
  is checked: a customer's right password gets the same answer as a wrong one, after the same
  time, and signs nobody in.
- The password is checked by CBX's own `Customer\SignIn\PasswordSignIns`, as in the shop: the
  limit of sign-ins per visitor's address, the lock of an account after wrong passwords, and an
  account its company suspended are CBX's rules and texts.
- An account with an authenticator app or a passkey is asked for its second step on the same
  page (`Customer\AccountSecurity\SecondStep`); too many wrong codes send it back to the
  password. A passkey alone signs in without password and second step: its question has
  one form for every address, and the passkey has to be one of the address's account.
- "I have none of these any more" tells whoever may reset the account
  (`Customer\AccountSecurity\Help\SignInHelp`); a stolen device signs the account out everywhere
  at once. The only administrator is reset on the server: `bin/console cbx:signin:reset`.
- What a sign-in answers stands under the button, in a place that is kept free for it, so that
  nothing moves when it appears.
- "Forgot your password?" leads to `Urls::getPasswordResetLink()` where your own class names a
  page, else to the shop's sign-in page, which sends the code for a new password.
- Somebody who is signed in with an account that does not work in the back office reads so (403),
  with the way back to the shop and "Sign in with another account".

### What a script gets when nobody is signed in

A person who opens a screen of the back office without being signed in is sent to the sign-in page and back.
A script is not: a form that is posted and a call marked `X-Requested-With: XMLHttpRequest` get `401` with
`{"success": false, "errors": [...]}`, and `403` when the account signed in is not staff. So a session that
ended never reads as "done" (`CbxController::isScriptsRequest()` and `refuseScript()`, both `protected`).

## The staff's "Sign-in security" page

`/cbx-admin/security` (route `cbx_staff_security`, `Controller\StaffSecurityController`), reached
from the person's menu in the top bar: the password, an authenticator app, backup codes and
passkeys of the person who is signed in. It is a page of the back office, in the frame, and works
by the account: staff need no customer record for it, and it never leads into the shop's customer
area.

- **What it changes** is kept behind CBX's contract `AccountSecurity`, by the account's id. The
  staff's sign-in page and the shop's sign-in ask for it alike.
- **Drawn by the server:** every action is a form that posts to `cbx_staff_security_act` with its
  action (`password`, `app`, `app-confirm`, `backup-codes`, `remove`, `passkey-options`,
  `passkey`, `passkey-rename`) and the token `_token`. What is secret (the app's key, backup
  codes) is only in the answer to the form that asked for it. Only adding a passkey needs the
  script `staff-security.js`.
- **The current password is asked for** before the password is changed, before new backup codes, and
  before an app or passkey is removed (field `current_password`, in
  `security/_current_password.html.twig`; `StaffSecurityController::isCurrentPassword()`). Each try
  counts towards the limit of sign-ins.
- **The store's rules apply:** the password rules of CBX, the limit on tries, and the policy for
  staff (Settings: with "required", the last app or passkey cannot be removed).
- **Without `cbx.account_security`** the page has the password alone.

| To change | Do this |
|---|---|
| The page or one section | Copy `@Cbx/staff_security.html.twig` or a part of `@Cbx/security/` (`password`, `app`, `backup_codes`, `passkeys`, `codes`, `_factor`, `_current_password`, `_answer`) to `templates/bundles/CbxBundle/` |
| A text | It is CBX's (`ACCOUNT_SECURITY_...`): `overrides.ini` of the customization folder |
| The look | `.cbx-host-security*` and the `--cbx-host-*` properties in your own stylesheet |
| What an action does | Your own class that extends `StaffSecurityController` (every action is a `protected` method, named in `ACTIONS`), set as the service of that name |
| Another page altogether | A copy of `_frame_topbar.html.twig` whose link leads to yours |

## Limits

- The page for the link of a reset ("Set up your sign-in again") is the shop's own
  (`view=signinlink`), not one in the back office's look.
