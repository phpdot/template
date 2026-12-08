<?php

declare(strict_types=1);

/**
 * Template function csrf_token(): the CSRF token of the request's session, '' when it has none.
 * An error page rendered before any session exists therefore still renders.
 *
 * @author Omar Hamdan <omar@phpdot.com>
 * @license MIT
 */

namespace PHPdot\Template\Extension;

use PHPdot\Container\Attribute\Singleton;
use PHPdot\Session\SessionScope;
use Psr\Container\ContainerInterface;
use Twig\Extension\AbstractExtension;
use Twig\TwigFunction;

#[Singleton]
final class CsrfExtension extends AbstractExtension
{
    public function __construct(
        private readonly ContainerInterface $container,
    ) {}

    /**
     * @return list<TwigFunction>
     */
    public function getFunctions(): array
    {
        return [
            new TwigFunction('csrf_token', $this->token(...)),
        ];
    }

    private function token(): string
    {
        $scope = $this->container->has(SessionScope::class) ? $this->container->get(SessionScope::class) : null;

        return $scope instanceof SessionScope ? ($scope->current()?->token() ?? '') : '';
    }
}
