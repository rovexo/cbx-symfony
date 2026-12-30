<?php

declare(strict_types=1);

namespace Rovexo\CbxSymfony\Host;

use Rovexo\CbxCore\Framework\Platform\Csrf;
use Rovexo\CbxSymfony\Security\FormToken;

/**
 * The application's token against forged requests for CBX's forms: Symfony's CSRF token with the id `cbx`
 * (Security\FormToken), in the field `_csrf_token`.
 *
 * Without Symfony's CSRF protection in the application the value is empty, which tells CBX that the host checks no
 * token of its own. CBX's own guard works either way. The bundle refuses a request to CBX that carries the field
 * with a wrong value (Controller\CbxController).
 */
class SymfonyCsrf implements Csrf
{
    public function __construct(protected SymfonyServices $symfony)
    {
    }

    public function getCsrfTokenName(): string
    {
        return FormToken::FIELD_IN_CBX;
    }

    public function getCsrfTokenValue(): string
    {
        $token = $this->getFormToken();

        return ($token !== null && $token->isSymfonys()) ? $token->getValueOfOpenSession() : '';
    }

    protected function getFormToken(): ?FormToken
    {
        $token = $this->symfony->has(FormToken::class) ? $this->symfony->get(FormToken::class) : null;

        return ($token instanceof FormToken) ? $token : null;
    }
}
