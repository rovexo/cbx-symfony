# CBX in Symfony's profiler

Where the application has Symfony's profiler (`symfony/web-profiler-bundle`, development only), CBX
has a panel in it and an entry in the debug toolbar. Nothing is to be switched on. Without the
profiler none of it exists, and no request pays for it.

The toolbar's entry shows the number of statements CBX sent to the database, and on hover the page
or the task that was asked for, the language, and how many events and log lines there were. It is
absent on a page CBX had no part in.

## What the panel shows

| Tab | |
|---|---|
| Request | The area (storefront, back office, or a page of the application's own that asked CBX), the route, the language CBX answered in, and what was asked for: `view`, `controller`, `task` and the ids, read from the words of the address too (`/shop/workbench` is `view: product`). Whether the request read CBX's session and which class was its cache |
| Events | Every event CBX fired, by the name it has at Symfony's event dispatcher (`cbx.onConfigboxBeforeTask`), how often, and how often it was given to listeners of the application. The list to find the event for a listener of your own, see [Extending](extending.md#cbxs-events-at-symfonys-event-dispatcher) |
| Statements | How many statements CBX sent. CBX uses a connection of its own ([CBX beside Doctrine](doctrine.md)), so they are not in Doctrine's panel. With the store's setting "Enable profiling for selection XHR calls" on (back office, Settings, "Analysis and Debugging") they are listed by the place in CBX that asked, the slowest first, with each statement and its time |
| Log lines | How many lines CBX logged, by its own log (`payment`, `error`, ...) and level. The lines themselves are in the profiler's "Logs" panel under the channel `cbx`, see [Logs](configuration.md#logs) |
| Set-up | The versions of the bundle and the component, the folders, the languages with the shop's address in each, and what the bundle's settings say about addresses, cache and log files |

The figures at the top are those of the whole request, with what CBX does after the answer has
gone (the mails of an order, the search index). Where the panel says "at the moment the response
was ready", the request ended in a way that left that work out (an exception before the end).

Statements are counted always; their list costs CBX a look at the call stack per statement, which
is why it follows the store's setting and is off by default.

## How it works

- `Profiler\RequestFigures` (service `cbx.profiler.figures`) reads what CBX's own services
  counted: `Host\SymfonyHostEvents` the events, `Host\SymfonyHostLog` the lines, CBX's database
  class the statements. It asks only the services the request made and makes none, so a request
  that never touched CBX's session has none afterwards either.
- `Start::endRequest()` runs CBX's work after the answer, lets `RequestFigures` keep the figures,
  and only then lets CBX forget the request. Without the profiler `Start` has no `RequestFigures`
  and the end of a request is as it was.
- `Profiler\CbxDataCollector` (service `cbx.profiler.collector`, tag `data_collector`, id `cbx`)
  stores the request's part when the response is ready and takes the kept figures when the
  profiler collects late.
- `DependencyInjection\CbxProfilerPass` removes both services where the container has no
  `profiler`.

## Changing it

| To change | Do this |
|---|---|
| The panel or the toolbar entry | copy `templates/profiler/cbx.html.twig` of the bundle to `templates/bundles/CbxBundle/profiler/cbx.html.twig`. The icon is `profiler/_icon.html.twig` |
| What is collected | a class of your own that extends `Profiler\CbxDataCollector` (`collect()`, `readAsked()`, `readSetup()`, the constant `ASKED`), as the service `cbx.profiler.collector` |
| How the figures are read | a class that extends `Profiler\RequestFigures` (`readFrom()`, `readEvents()`, `readLog()`, `readQueries()`, `readCallers()`; the constants limit how much of a long list is kept), as the service `cbx.profiler.figures` |
| No panel | remove the two services in a compiler pass of your own, or the tag `data_collector` from `cbx.profiler.collector` |

The panel is in English and in the profiler's own classes, like every panel of the profiler: CBX
is not started to show it, so its texts are not CBX's texts and `overrides.ini` does not reach
them. The template is the place to change them.
