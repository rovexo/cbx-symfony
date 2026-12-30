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

### 4.2.0

4.2.0 is the first release of CBX for Symfony. There is nothing to change.
