<?php

declare(strict_types=1);

/**
 * The production error page from the project's own templates: the page config/template.php's statusPages names for
 * the exception's status, else the one for 500. Without either, or when the templates themselves fail, the error
 * handler's plain page answers, so an error page never fails with the error.
 *
 * @author Omar Hamdan <omar@phpdot.com>
 * @license MIT
 */

namespace PHPdot\Template;

use PHPdot\Contracts\Logs\TracerInterface;
use PHPdot\ErrorHandler\Context\ErrorContext;
use PHPdot\ErrorHandler\Contract\RendererInterface;
use PHPdot\ErrorHandler\Renderer\HtmlProdRenderer;
use Throwable;

final readonly class TemplateRenderer implements RendererInterface
{
    /**
     * @param View $view Renders the page
     * @param TemplateConfig $config Names the page of each status
     * @param TracerInterface|null $tracer Logs a page that failed to render
     * @param RendererInterface $plain The page shown when no template answers
     */
    public function __construct(
        private View $view,
        private TemplateConfig $config,
        private null|TracerInterface $tracer = null,
        private RendererInterface $plain = new HtmlProdRenderer(),
    ) {}

    public function render(ErrorContext $context): string
    {
        $template = $this->config->statusPages[$context->statusCode] ?? $this->config->statusPages[500] ?? null;

        if ($template === null) {
            return $this->plain->render($context);
        }

        try {
            return $this->view->render($template, ['status' => $context->statusCode, 'trace' => $context->traceId]);
        } catch (Throwable $failure) {
            /**
             * What a template throws comes wrapped in the name of the template and its line; why is what it wraps.
             */
            $why = $failure->getPrevious() ?? $failure;
            $this->tracer?->channel('http')->error('error_page.failed', ['class' => $why::class, 'reason' => $why->getMessage(), 'page' => $template, 'exception' => $failure]);

            return $this->plain->render($context);
        }
    }
}
