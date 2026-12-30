<?php

declare(strict_types=1);

namespace Rovexo\CbxSymfony\Host;

use Psr\Container\ContainerInterface;

/**
 * What the host's classes may ask of Symfony's container: the few services `config/services.php` hands over -
 * the request stack, the request context and Twig under their class names, and `mailer` and
 * `security.token_storage` where the application has them.
 *
 * CBX makes the host's classes, not Symfony. A class of the bundle, and a class of a store's own that extends
 * one, names this in its constructor and CBX fills it in.
 */
class SymfonyServices implements ContainerInterface
{
    public function __construct(protected ContainerInterface $symfony)
    {
    }

    public function has(string $id): bool
    {
        return $this->symfony->has($id);
    }

    public function get(string $id): mixed
    {
        return $this->symfony->get($id);
    }
}
