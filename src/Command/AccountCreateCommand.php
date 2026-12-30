<?php

declare(strict_types=1);

namespace Rovexo\CbxSymfony\Command;

use Rovexo\CbxCore\Cbx;
use Rovexo\CbxCore\Framework\Platform\HostUsers;
use Rovexo\CbxCore\Framework\Runtime;
use Rovexo\CbxSymfony\Accounts\AccountEvents;
use Rovexo\CbxSymfony\Accounts\AccountStore;
use Rovexo\CbxSymfony\Security\Passwords;
use Rovexo\CbxSymfony\Start;
use Rovexo\CbxSymfony\Support\Value;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * `cbx:account:create` - makes an account in the bundle's own table, or changes one that is there: its password,
 * its name, whether it is an administrator, whether it is blocked.
 *
 * The first administrator is made here, as nobody can sign in before. Everybody after that is invited from CBX's
 * own screens. The password is asked for at the keyboard; `--password-env` names an environment variable that
 * holds it, for scripts, so that it is not in the command line or the shell's history.
 */
#[AsCommand(name: 'cbx:account:create', description: 'Makes an account for the shop and the back office, or changes one')]
class AccountCreateCommand extends Command
{
    public function __construct(protected Start $start, protected Passwords $passwords)
    {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addArgument('email', InputArgument::REQUIRED, 'The address the person signs in with')
            ->addOption('first-name', null, InputOption::VALUE_REQUIRED, 'First name')
            ->addOption('last-name', null, InputOption::VALUE_REQUIRED, 'Last name')
            ->addOption('language', null, InputOption::VALUE_REQUIRED, "The language the person sees CBX in (de-DE); the site's when left out")
            ->addOption('administrator', null, InputOption::VALUE_NEGATABLE, 'May do everything in CBX, the roles and people included')
            ->addOption('blocked', null, InputOption::VALUE_NEGATABLE, 'Cannot sign in')
            ->addOption('role', null, InputOption::VALUE_REQUIRED | InputOption::VALUE_IS_ARRAY, 'A role by its title or id; several times for several roles')
            ->addOption('password-env', null, InputOption::VALUE_REQUIRED, 'The name of an environment variable that holds the password')
            ->addOption('keep-password', null, InputOption::VALUE_NONE, 'Change an account without asking for a new password');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);

        Runtime::applyUpdatesAtBoot(false);
        $this->start->cbx();

        $store = Cbx::get(AccountStore::class);
        $users = Cbx::get(HostUsers::class);

        if (!$store->isInstalled()) {
            $io->error('The tables for accounts are not there. Run bin/console cbx:host:install first.');

            return Command::FAILURE;
        }

        $email = \trim(Value::text($input->getArgument('email')));

        if (\filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
            $io->error('This is not an e-mail address: ' . $email);

            return Command::FAILURE;
        }

        $account = $store->findByEmail($email);
        $values = [];

        foreach (['first-name' => 'first_name', 'last-name' => 'last_name', 'language' => 'language'] as $option => $column) {
            if ($input->getOption($option) !== null) {
                $values[$column] = Value::text($input->getOption($option));
            }
        }

        foreach (['administrator' => 'is_administrator', 'blocked' => 'is_blocked'] as $option => $column) {
            if ($input->getOption($option) !== null) {
                $values[$column] = Value::int($input->getOption($option));
            }
        }

        $roleIds = $this->findRoleIds($store, (array) $input->getOption('role'), $io);

        if ($roleIds === null) {
            return Command::FAILURE;
        }

        if ($account === null || !$input->getOption('keep-password')) {
            $password = $this->readPassword($input, $io);

            if (!$users->passwordMeetsStandards($password)) {
                $rules = $users->getHostPasswordRules();
                $io->error('The password is too short' . (isset($rules['minLength']) ? ': at least ' . $rules['minLength'] . ' characters.' : '.'));

                return Command::FAILURE;
            }

            $values['password'] = $this->passwords->hash($password);
        }

        if ($account === null) {
            $accountId = $store->add(['email' => $email, 'username' => $email] + $values);
            $done = 'Made the account';
        } else {
            $accountId = (int) $account['id'];
            $store->change($accountId, $values);
            $done = 'Changed the account';
        }

        // The roles first: who the account is (one of the staff, say) is asked when CBX hears of it
        if ($input->getOption('role') !== []) {
            $store->setRoleIdsOf($accountId, $roleIds);
        }

        // CBX keeps a customer record for every account, unless the store says otherwise for this one
        Cbx::get(AccountEvents::class)->stored($accountId, $account === null);

        $account = $store->find($accountId) ?? [];
        $io->success($done . ' ' . $email . ' (id ' . $accountId . ')' . (!empty($account['is_administrator']) ? ', an administrator.' : '.'));

        return Command::SUCCESS;
    }

    protected function readPassword(InputInterface $input, SymfonyStyle $io): string
    {
        $variable = Value::text($input->getOption('password-env'));

        if ($variable !== '') {
            return Value::text($_SERVER[$variable] ?? $_ENV[$variable] ?? \getenv($variable) ?: '');
        }

        if (!$input->isInteractive()) {
            return '';
        }

        return Value::text($io->askHidden('Password'));
    }

    /**
     * @param array<mixed> $named Titles or ids, as the console hands the option on
     * @return list<int>|null null when one of them is no role
     */
    protected function findRoleIds(AccountStore $store, array $named, SymfonyStyle $io): ?array
    {
        $roles = $store->getRoles();
        $roleIds = [];

        foreach ($named as $name) {
            $name = Value::text($name);
            $found = null;

            foreach ($roles as $role) {
                if ((string) $role['id'] === $name || \strcasecmp((string) $role['title'], $name) === 0) {
                    $found = $role['id'];
                }
            }

            if ($found === null) {
                $io->error('There is no role "' . $name . '". The roles: ' . (\implode(', ', \array_column($roles, 'title')) ?: 'none yet'));

                return null;
            }

            $roleIds[] = $found;
        }

        return $roleIds;
    }
}
