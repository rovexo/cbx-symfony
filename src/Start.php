<?php

declare(strict_types=1);

namespace Rovexo\CbxSymfony;

use Rovexo\CbxCore\Cbx;
use Rovexo\CbxCore\Framework\Kernel;
use Rovexo\CbxCore\Framework\Runtime;
use Rovexo\CbxCore\Framework\Session\Session;
use Rovexo\CbxCore\Framework\Database\TableNames;
use Rovexo\CbxCore\Framework\Updates\Updates;
use Rovexo\CbxSymfony\Host\SymfonyHost;
use Rovexo\CbxSymfony\Profiler\RequestFigures;
use Symfony\Component\HttpKernel\KernelInterface;

/**
 * Starts CBX with the bundle's host. Safe from anywhere and as often as it is called: a controller, a listener, a
 * scheduled message, a test.
 */
class Start
{
    protected bool $started = false;

    /**
     * @param RequestFigures|null $figures Where the profiler is on: what it shows of CBX's part in a request
     */
    public function __construct(protected SymfonyHost $host, protected ?RequestFigures $figures = null)
    {
    }

    /**
     * For a visitor's request: no console, nobody trusted, and updates of the database are a step of the
     * deployment (`bin/console configbox:migrate`), never a visitor's wait.
     */
    public function forRequest(): void
    {
        Runtime::declare(console: false, trusted: false);
        Runtime::applyUpdatesAtBoot(false);
        $this->cbx();
    }

    /**
     * For a script of the store's own that the server's scheduler or a person starts with `php`: the application
     * and CBX are started, and CBX's classes work after it. Such a script is the shell's, so nobody's permissions
     * are asked, as in `bin/console`; it prints nothing.
     *
     *     require __DIR__ . '/vendor/autoload.php';
     *     (new Symfony\Component\Dotenv\Dotenv())->bootEnv(__DIR__ . '/.env');
     *     Rovexo\CbxSymfony\Start::inScript(new App\Kernel($_SERVER['APP_ENV'], (bool) $_SERVER['APP_DEBUG']));
     *
     * A command of `bin/console` is the better home for most of them: it gets this for nothing.
     */
    public static function inScript(KernelInterface $kernel): void
    {
        $kernel->boot();

        Runtime::declare(console: true, trusted: true);
        Runtime::applyUpdatesAtBoot(false);

        $start = $kernel->getContainer()->get('cbx.start');
        \assert($start instanceof self);
        $start->cbx();
    }

    public function cbx(): void
    {
        Cbx::boot($this->host);

        if (!$this->started) {
            $this->tellWhetherUpToDate();
        }

        $this->started = true;
    }

    /**
     * Updates are a step of the deployment here, so CBX's own Updates::apply() never runs in a request, and nobody
     * tells CBX that the database is at the version of the files. This host asks, with the one statement CBX has for
     * it; when nothing is left to do, CBX knows it for the rest of the request and keeps what it has read about
     * tables and columns instead of asking the database again on every page. While updates are pending or one has
     * failed, nothing is said and CBX goes on asking.
     *
     * A database without CBX (before the first `cbx:host:install`) has not even the table that is asked: then
     * there is nothing to ask. That look costs no statement of its own.
     */
    protected function tellWhetherUpToDate(): void
    {
        if (Cbx::get(TableNames::class)->hasSystemVariablesTable()) {
            Cbx::get(Updates::class)->confirmUpToDate();
        }
    }

    public function hasStarted(): bool
    {
        return $this->started;
    }

    /**
     * Before the response goes out: the browser's next request may come before this one has ended, and has to
     * find the session as this request left it.
     */
    public function storeSession(): void
    {
        // Only a session this request asked for: none is made to be stored
        $session = $this->started ? (Cbx::container()->getSharedReference()[Session::class] ?? null) : null;

        if ($session instanceof Session) {
            $session->store();
        }
    }

    /**
     * After the response has gone: what CBX does after the answer (mails of an order, the search index), and
     * nothing of this request left for the next one of the same process.
     */
    public function endRequest(): void
    {
        if (!$this->started) {
            return;
        }

        $kernel = Cbx::get(Kernel::class);

        if ($this->figures !== null) {
            // The work after the answer first, so that it is among the figures; forgetRequest() finds it done
            $kernel->terminate();
            $this->figures->keep();
        }

        $kernel->forgetRequest();
    }
}
