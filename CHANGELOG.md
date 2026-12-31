# Changelog

## 4.2.1

Small corrections to 4.2.0.

### How to update:
1. Make a backup of the files and the database.
2. Run `composer update rovexo/cbx-symfony rovexo/cbx-lib`.
3. Run `bin/console assets:install`.
4. Run `bin/console cbx:host:install`.
5. Run `bin/console cache:clear`.

### Changed:
- “Sign-in security” in the back office asks for the current password when you make new backup codes or remove an authenticator app or a passkey.
- Signing in to the back office with a passkey alone opens it at once.
- A sign-in form of your own application keeps the person signed in when Symfony renews the password’s hash.
- For developers: your own copies of the templates `security/_factor.html.twig` and `security/backup_codes.html.twig` need the field `current_password`. The bundle’s template `security/_current_password.html.twig` has it.
- AI assistants, `llms.txt` and the product feed name the products of your published product lists. A store without a published list names all its published products. To add one that is in no list, developers use the event `onCbxStorefrontProducts`.
- For developers: a menu entry of your own is shown to everybody who may open its screen.
- For developers: what an update did is in the log channel `upgrade`. The channel `upgrade_errors` holds errors only.
- For developers: the check of the customization folder finds more. Run it again.
- For developers: the new event `onCbxCommerceSettingChanged` tells when a Commerce setting gets another value.

### Fixed:
- `CbxController::embed()` shows the product list, product or configurator page you name in its values.
- A route of your application can name `CbxController` by its class.
- When PayU or Saferpay does not answer, the customer reads a clear message.
- Long product lists load with fewer database queries.
- The link “Skip to main content” stays out of sight until somebody reaches it with the keyboard, on every page that has it.
- A rule that says when something is not offered reads correctly in every language, in the answers of the store API too.
- The word “Price” stands beside an answer’s price only where a recurring price is shown too. A label of your own always stays.
- If a field is missing, the setup assistant names it by its label.
- Forms that ask before they act do so from the first moment, also while the page is still loading.
- The message of an unanswered question is shown in question templates of your own too.
- The description of the API fits four more settings and the taxes of countries, states, counties and cities.
- For developers: an observer in `system_overrides/` hears the event `onConfigboxInitialized`. If you called it yourself, take that call out.
- For developers: a product with rules can be deleted where a model of your own extends one of CBX’s.
- For developers: observers of `onAfterStoreRecord` and `onAfterPublishRecord` read the saved values, also through cached models.
- For developers: a script whose request is refused gets the JSON alone.

## 4.2.0

CBX now runs inside Symfony applications.

### Added:
- CBX as a bundle for your own Symfony application: configurator, cart, checkout, quotes, orders and a back office. [Install CBX on Symfony](https://docs.cbx-configurator.com/docs/platform/symfony/symfony_quickstart)
- The bundle brings accounts of its own, or CBX uses the users of your application.
- The pages of the shop appear in your Twig layout.
- It needs Symfony 7.4 or 8 with PHP 8.2 to 8.5, MySQL 5.7 or MariaDB 10.6 or later, and the free ionCube Loader.
