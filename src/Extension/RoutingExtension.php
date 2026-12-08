<?php

declare(strict_types=1);

/**
 * Template functions for links: url(), route_is() and current_url().
 * The router and the current route are read from the container on each call: the Twig
 * environment lives as long as the worker, the current route as long as one request.
 *
 * @author Omar Hamdan <omar@phpdot.com>
 * @license MIT
 */

namespace PHPdot\Template\Extension;

use PHPdot\Container\Attribute\Singleton;
use PHPdot\Routing\CurrentRoute;
use PHPdot\Routing\Router;
use PHPdot\Template\Exception\MissingServiceException;
use Psr\Container\ContainerInterface;
use Twig\Extension\AbstractExtension;
use Twig\TwigFunction;

#[Singleton]
final class RoutingExtension extends AbstractExtension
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
            new TwigFunction('url', $this->url(...)),
            new TwigFunction('route_is', $this->routeIs(...)),
            new TwigFunction('current_url', $this->currentUrl(...)),
        ];
    }

    /**
     * @param array<string, string|int> $parameters Route parameters
     * @param array<string, string|int> $query Query string pairs
     *
     * @throws MissingServiceException When the container has no router.
     */
    private function url(string $name, array $parameters = [], array $query = []): string
    {
        $router = $this->container->has(Router::class) ? $this->container->get(Router::class) : null;

        if (!$router instanceof Router) {
            throw MissingServiceException::for('url()', Router::class);
        }

        return $router->url($name, $parameters, $query);
    }

    /**
     * @param string|list<string> $patterns One route name, or several
     */
    private function routeIs(string|array $patterns): bool
    {
        return $this->current()?->is($patterns) ?? false;
    }

    private function currentUrl(): string
    {
        return $this->current()?->url() ?? '';
    }

    private function current(): CurrentRoute|null
    {
        $current = $this->container->has(CurrentRoute::class) ? $this->container->get(CurrentRoute::class) : null;

        return $current instanceof CurrentRoute ? $current : null;
    }
}
