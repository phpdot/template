<?php

declare(strict_types=1);

/**
 * Template functions for built assets: css() and js() give the address of an entry's built file.
 * The manifest is read on each call, so a rebuild is picked up without restarting the worker.
 *
 * @author Omar Hamdan <omar@phpdot.com>
 * @license MIT
 */

namespace PHPdot\Template\Extension;

use PHPdot\Bun\Resources\AssetPipeline;
use PHPdot\Container\Attribute\Singleton;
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
            new TwigFunction('css', fn(string $entry): string => $this->pipeline('css()')->manifest()->css($entry)),
            new TwigFunction('js', fn(string $entry): string => $this->pipeline('js()')->manifest()->js($entry)),
        ];
    }

    /**
     * @throws MissingServiceException When the container has no asset pipeline.
     */
    private function pipeline(string $function): AssetPipeline
    {
        $pipeline = $this->container->has(AssetPipeline::class) ? $this->container->get(AssetPipeline::class) : null;

        if (!$pipeline instanceof AssetPipeline) {
            throw MissingServiceException::for($function, AssetPipeline::class);
        }

        return $pipeline;
    }
}
