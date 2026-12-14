<?php

declare(strict_types=1);

/**
 * Template functions over the request's session: csrf_token(), its CSRF token, and flash(key), the value flashed
 * under that key for this request. Without a session they give '' and null, so an error page still renders.
 *
 * @author Omar Hamdan <omar@phpdot.com>
 * @license MIT
 */

namespace PHPdot\Template\Extension;

use PHPdot\Container\Attribute\Singleton;
use PHPdot\Contracts\Session\SessionInterface;
use Psr\Container\ContainerExceptionInterface;
use Psr\Container\ContainerInterface;
use RuntimeException;
use Twig\Extension\AbstractExtension;
use Twig\TwigFunction;

#[Singleton]
final class SessionExtension extends AbstractExtension
{
    /**
     * The engine lives as long as the worker, so the session is asked for at each call, never kept.
     */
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
            new TwigFunction('flash', $this->flash(...)),
        ];
    }

    private function token(): string
    {
        return $this->session()?->token() ?? '';
    }

    /**
     * Only a flashed key: a value the session keeps for longer is never a template's to read.
     */
    private function flash(string $key): mixed
    {
        $session = $this->session();

        return $session !== null && $session->hasFlash($key) ? $session->getFlash($key) : null;
    }

    /**
     * A request that has no session yet, such as an error page drawn before one started, is refused while the
     * session is fetched; contracts names no exception for it. A fault of the container's own still stops the page.
     */
    private function session(): null|SessionInterface
    {
        if (!$this->container->has(SessionInterface::class)) {
            return null;
        }

        try {
            $session = $this->container->get(SessionInterface::class);
        } catch (RuntimeException $refused) {
            return $refused instanceof ContainerExceptionInterface ? throw $refused : null;
        }

        return $session instanceof SessionInterface ? $session : null;
    }
}
