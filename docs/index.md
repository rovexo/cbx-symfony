# CBX for Symfony: the documentation

Start with the [README](../README.md): what the bundle is, and the installation.

| Page | For |
|---|---|
| [Configuration](configuration.md) | Every setting under `cbx`, the routes, the layout, public files, mail, scheduled work |
| [Accounts and staff](accounts.md) | The bundle's accounts, your own users, the firewall, roles, the second sign-in step |
| [The back office](back-office.md) | The frame around CBX's screens, the staff's sign-in page, changing both |
| [Extending](extending.md) | Your own class behind a contract, templates, the bundle's services, CBX's customization folder |
| [CBX beside Doctrine](doctrine.md) | Schema tools and migrations, two connections, reading CBX's data, your entities |
| [CBX in Symfony's profiler](profiler.md) | The panel and the toolbar entry: what a request asked CBX for, its events, statements and log lines |
| [How the bundle hosts CBX](architecture.md) | The layers, the start, a request's way, who answers which contract, where to look when something is wrong |
| [Upgrading](upgrading.md) | How to update, and every change an application could notice |

The store's side of CBX (products, rules, prices, the customization folder) is documented in CBX
itself: `docs/` of the package `rovexo/cbx-lib`.

**The published guides** for CBX on Symfony are there too, in `docs/platform/symfony/`, and in the
knowledge base on the CBX website: quick start, configuration, deployment, extending,
troubleshooting and the platform guide. They are what a developer new to CBX reads first, and
they are the public word; the pages here go deeper into the bundle's own code.
