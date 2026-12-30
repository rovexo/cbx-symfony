# CBX beside Doctrine

CBX keeps its data its own way: models with property definitions (the Kenedo models), its own
tables, its own update scripts and its own connection. Doctrine is the application's. Both live in
one database and stay out of each other's way. This page says what the bundle does for that, what
you do, and what is not possible yet.

| You want to | Do |
|---|---|
| Run `doctrine:schema:update` or `doctrine:migrations:diff` safely | Nothing: the bundle hides CBX's tables from them |
| Read a product, an order, a customer in your code | Ask CBX's models and services (below) |
| Keep a CBX record in an entity of yours | Keep its number in a column; no association, no foreign key |
| Add a field to a CBX record | CBX's customization folder, not a migration |
| React when CBX stores something | An observer of CBX in the customization folder |
| Use the entity manager in a class behind a CBX contract | `cbx.application_services` |

## The tables are CBX's

CBX's tables are in the application's database by default (`cbx.database_url` is `DATABASE_URL`).
Doctrine knows no entity for them, and its schema tools list every table they do not know as one
to drop. So the bundle registers a schema filter (`cbx.doctrine.tables_filter`, class
`Doctrine\CbxTablesFilter`, tag `doctrine.dbal.schema_filter`) for Doctrine's default connection.
It answers "not yours" for the tables that begin with `<prefix>cbx_`, `<prefix>configbox_`,
`<prefix>cbcheckout_` (the two from before 4.0, which an update still meets) and
`<prefix>symfony_cbx_` (the bundle's accounts). `<prefix>` is `cbx.table_prefix`.

- `doctrine:schema:update`, `doctrine:schema:validate` and `doctrine:migrations:diff` then see
  your tables alone.
- **Another connection.** The tag is for the default connection. If CBX's database is another
  connection of Doctrine, register the class yourself with that connection's name:

  ```yaml
  # config/services.yaml
  services:
      app.cbx_tables_filter:
          class: Rovexo\CbxSymfony\Doctrine\CbxTablesFilter
          arguments: ['@cbx.host_config']
          tags: [{ name: doctrine.dbal.schema_filter, connection: shop }]
  ```

- **Switch it off** with `cbx.doctrine_schema_filter: false`, for an application that keeps CBX in
  a database of its own or filters by itself (`doctrine.dbal.schema_filter: '~^(?!cbx_)~'`).
- **What no filter stops.** `doctrine:schema:drop --full-database` and `doctrine:database:drop`
  take everything, CBX's tables too. Back up the database together with the folder `cbx/data`.

## Updates of the two

- `doctrine:migrations:migrate` changes your tables, `cbx:host:install` runs CBX's update
  scripts. Neither needs the other first. A deployment runs both.
- **Never change a table of CBX in a migration of yours.** CBX's updates expect the tables as
  they left them.
- **A field of your own on a CBX record** (a product, a customer, an order) is added in CBX's
  customization folder, under `model_property_customization/`. CBX then makes the column, shows
  the field in the back office, and carries it through its lists, copies, exports and the API. See
  `docs/customization/` of CBX.

## Two connections

CBX opens its own connection to the same database. So:

- CBX does not see what you have not committed, and you do not see what CBX has not committed.
- A transaction of the entity manager does not cover what CBX writes. If your code rolls back,
  CBX's part stays.

Where one piece of work writes on both sides:

1. Flush and commit your part before you ask CBX to read it.
2. Do CBX's write last. If it fails, undo your own part yourself.

**Why not one connection.** CBX has an interface for it
(`Rovexo\CbxCore\Framework\Database\Database`), and a host may put it on its own connection. Today
only a part of CBX asks that interface; the rest asks its older database class, which stays on
CBX's connection. Half of a piece of work inside your transaction and half outside is worse than
two connections everybody knows about, so the bundle does not do it. It comes when CBX's models
have moved to the interface.

**TLS.** CBX's connection is encrypted where `cbx.database_tls` or the address says so: `ssl_ca`,
`ssl_cert` and `ssl_key` in `DATABASE_URL` are read by CBX as Doctrine's `mysqli` driver reads
them. With `pdo_mysql` Doctrine wants its own `driverOptions`, so set `cbx.database_tls` for CBX
and Doctrine's options for Doctrine: [Configuration](configuration.md#an-encrypted-connection-to-the-database).

## Reading and writing CBX's data in your code

Ask CBX. Name `Rovexo\CbxSymfony\Start` in your constructor and call `forRequest()` (in a
controller or a listener) or `cbx()` (in a command) before the first question.

```php
use Rovexo\CbxCore\Cbx;
use Rovexo\CbxCore\Framework\Database\Database;
use Rovexo\CbxSymfony\Start;

final class ProductNotes
{
    public function __construct(private Start $start)
    {
    }

    public function titleOf(int $productId): string
    {
        $this->start->forRequest();

        // A record as the shop shows it: texts in the request's language, prices worked out
        $product = \KenedoModel::getModel('ConfigboxModelProduct')->getProduct($productId);

        return (string) ($product->title ?? '');
    }

    /** @return list<string> */
    public function skus(): array
    {
        $this->start->forRequest();

        // Or a statement of your own on CBX's connection: #__ stands for the table prefix
        return Cbx::get(Database::class)->getColumn('SELECT `sku` FROM `#__cbx_products` WHERE `published` = :on', ['on' => 1]);
    }
}
```

- **A record with every field**, your own fields included, comes from the model of the back
  office: `\KenedoModel::getModel('ConfigboxModelAdminproducts')->getRecord($id)`. Its
  `getProperties()` lists the fields.
- **Writing** goes through the same models (`store()`), so that CBX's checks, its cache and its
  observers see the change. Do not write to CBX's tables with Doctrine's connection: CBX's cache
  would not know.
- **Reading with Doctrine's connection** (`$connection->fetchAllAssociative(...)`) works for a
  report. You get the columns as they are stored: texts in every language are in
  `<prefix>cbx_strings`, not in the record's table.
- **An entity of yours that belongs to a CBX record** keeps the record's number in a plain
  column (`#[ORM\Column] public int $productId`). An association is not possible, since Doctrine
  has no entity for the other side. A foreign key made by hand would be listed as one to drop by
  the next `migrations:diff`. Look the record up when you need it, and expect that it may be gone.
- **Mapping an entity of your own onto a CBX table** is not supported: the filter hides the table
  from the schema tools, and CBX's updates change the tables without telling Doctrine.

## Reacting when CBX stores something

CBX tells its observers: a class in the customization folder (`custom_observers/`) with a method
per event, for example `onAfterStoreRecord($modelName, $data)` after any record was stored. The
events and how an observer is registered are in CBX's
`docs/customization/com_configbox_events_and_observers.md`. An observer that needs a service of
your application asks for it through `cbx.application_services`:

```yaml
# config/packages/cbx.yaml
cbx:
    application_services: ['doctrine.orm.entity_manager']
```

```php
// cbx/customization/custom_observers/Notes.php, inside a method of the observer
use Rovexo\CbxCore\Cbx;
use Rovexo\CbxSymfony\Host\SymfonyServices;

$entityManager = Cbx::get(SymfonyServices::class)->get('doctrine.orm.entity_manager');
```

A listener of the application does the same without a file in the customization folder: every
event of CBX is dispatched at Symfony's event dispatcher as `cbx.<name>`, and the listener names
the entity manager in its constructor as any service does:

```php
#[AsEventListener(event: 'cbx.onAfterStoreRecord')]
public function onStored(CbxEvent $event): void
{
    [$modelName, $data] = $event->getArguments();
    // CBX has written on its own connection: see "Two connections" above
}
```

See [Extending](extending.md#cbxs-events-at-symfonys-event-dispatcher).

## A class of yours behind a CBX contract

A class named under `cbx.services` (your own `HostUsers` on your user entity, your own
`Languages` from a table) is made by CBX, not by Symfony's container. It names
`Rovexo\CbxSymfony\Host\SymfonyServices` in its constructor and asks it for the services listed
under `cbx.application_services`. See [Extending](extending.md) and [Accounts](accounts.md).
