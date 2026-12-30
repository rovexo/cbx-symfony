<?php

declare(strict_types=1);

namespace Rovexo\CbxSymfony\Security;

use Rovexo\CbxCore\Cbx;
use Rovexo\CbxCore\Framework\Platform\AccountSecurity;
use Rovexo\CbxCore\Framework\Texts\Text;
use Rovexo\CbxSymfony\Accounts\CbxAccount;
use Rovexo\CbxSymfony\Start;
use Symfony\Component\Security\Core\Authentication\Token\RememberMeToken;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Exception\CustomUserMessageAccountStatusException;
use Symfony\Component\Security\Core\User\UserCheckerInterface;
use Symfony\Component\Security\Core\User\UserInterface;

/**
 * For a firewall of the application whose form asks for the password alone: an account that confirms its sign-in
 * with a second step is sent to CBX's sign-in page, which asks for it.
 *
 *     security:
 *         firewalls:
 *             main: { user_checker: Rovexo\CbxSymfony\Security\SecondStepChecker }
 *
 * "Keep me signed in" of the firewall passes: the second step was done when the cookie was given.
 */
class SecondStepChecker implements UserCheckerInterface
{
    public function __construct(protected Start $start)
    {
    }

    public function checkPreAuth(UserInterface $user): void
    {
    }

    public function checkPostAuth(UserInterface $user, ?TokenInterface $token = null): void
    {
        // A sign-in on the bundle's own pages has asked for the second step itself
        if (!$user instanceof CbxAccount || $user->getCbxAccountId() <= 0 || $token instanceof RememberMeToken || $token instanceof AccountToken) {
            return;
        }

        $this->start->cbx();

        if (Cbx::container()->has(AccountSecurity::class) && Cbx::get(AccountSecurity::class)->needsSecondSignInStep($user->getCbxAccountId())) {
            throw new CustomUserMessageAccountStatusException((string) Text::_('HOST_SIGNIN_SECOND_STEP_ELSEWHERE', 'This account confirms its sign-in with a second step. Please sign in on the sign-in page of the shop.'));
        }
    }
}
