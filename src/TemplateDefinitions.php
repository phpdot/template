<?php

declare(strict_types=1);

/**
 * The Twig environment with every extension installed packages ship, the status pages config/template.php names, and
 * the template error page for phpdot/error-handler.
 *
 * @author Omar Hamdan <omar@phpdot.com>
 * @license MIT
 */

namespace PHPdot\Template;

use function PHPdot\Container\singleton;

use PHPdot\Contracts\Config\ConfigurationInterface;
use PHPdot\Contracts\Logs\TracerInterface;
use PHPdot\Contracts\Package\Definitions;
use PHPdot\Contracts\Package\DefinitionsProviderInterface;
use PHPdot\Contracts\Package\ManifestInterface;
use PHPdot\ErrorHandler\Contract\RendererInterface;
use PHPdot\ErrorHandler\Renderer\JsonRenderer;
use PHPdot\Template\Exception\TemplateException;
use PHPdot\Template\Middleware\StatusPages;
use Psr\Container\ContainerInterface;
use Twig\Extension\ExtensionInterface;

#[Definitions]
final class TemplateDefinitions implements DefinitionsProviderInterface
{
    /**
     * @throws TemplateException When status pages are named and phpdot/error-handler, which answers their JSON, is not installed
     */
    public static function definitions(ConfigurationInterface $config, ManifestInterface $manifest): array
    {
        $template = $config->dto('template', TemplateConfig::class);
        $extensions = $manifest->implementing(ExtensionInterface::class);

        if ($template->statusPages !== [] && !class_exists(JsonRenderer::class)) {
            throw new TemplateException('config/template.php names statusPages, whose JSON answer is phpdot/error-handler\'s problem+json; install it or name no status page.');
        }

        $definitions = [
            EngineFactory::class => singleton(static function (ContainerInterface $c) use ($template, $extensions): EngineFactory {
                return new EngineFactory($template, $c, $extensions);
            }),
            StatusPages::class => singleton(static function (ContainerInterface $c) use ($template): StatusPages {
                return new StatusPages(self::view($c), $template->statusPages, self::tracer($c));
            }),
        ];

        if (interface_exists(RendererInterface::class)) {
            $definitions[TemplateRenderer::class] = singleton(static function (ContainerInterface $c) use ($template): TemplateRenderer {
                return new TemplateRenderer(self::view($c), $template, self::tracer($c));
            });
        }

        return $definitions;
    }

    private static function view(ContainerInterface $c): View
    {
        $view = $c->get(View::class);

        if (!$view instanceof View) {
            throw new TemplateException('The container did not yield the view.');
        }

        return $view;
    }

    private static function tracer(ContainerInterface $c): null|TracerInterface
    {
        $tracer = $c->has(TracerInterface::class) ? $c->get(TracerInterface::class) : null;

        return $tracer instanceof TracerInterface ? $tracer : null;
    }
}
