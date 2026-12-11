<?php

declare(strict_types=1);

/**
 * Template functions for built assets: css() and js() give the address of an entry's built file.
 * The addresses come from whatever the container binds to the asset contract: the build manifest in an
 * application, a fake in tests.
 *
 * @author Omar Hamdan <omar@phpdot.com>
 * @license MIT
 */

namespace PHPdot\Template\Extension;

use PHPdot\Container\Attribute\Singleton;
use PHPdot\Contracts\Asset\AssetUrlsInterface;
use PHPdot\Template\Exception\MissingServiceException;
use Psr\Container\ContainerInterface;
use Twig\Extension\AbstractExtension;
use Twig\TwigFunction;

#[Singleton]
final class AssetExtension extends AbstractExtension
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
            new TwigFunction('css', fn(string $entry): string => $this->urls('css()')->css($entry)),
            new TwigFunction('js', fn(string $entry): string => $this->urls('js()')->js($entry)),
        ];
    }

    /**
     * @throws MissingServiceException When the container has no asset addresses.
     */
    private function urls(string $function): AssetUrlsInterface
    {
        $urls = $this->container->has(AssetUrlsInterface::class) ? $this->container->get(AssetUrlsInterface::class) : null;

        if (!$urls instanceof AssetUrlsInterface) {
            throw MissingServiceException::for($function, AssetUrlsInterface::class);
        }

        return $urls;
    }
}
