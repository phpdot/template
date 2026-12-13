<?php

declare(strict_types=1);

/**
 * Gives a page to a response that has a status and no body, such as the router's own 404 or 405.
 * The status and the headers are kept; only the body is filled: from the template mapped to the status, or for a
 * JSON request with phpdot/error-handler's problem+json, the shape an exception answers with, for every error
 * status (400 and up), a page mapped or not.
 *
 * @author Omar Hamdan <omar@phpdot.com>
 * @license MIT
 */

namespace PHPdot\Template\Middleware;

use PHPdot\Contracts\Logs\TracerInterface;
use PHPdot\ErrorHandler\Renderer\JsonRenderer;
use PHPdot\Template\View;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;

final readonly class StatusPages implements MiddlewareInterface
{
    /**
     * @param array<int, string> $pages Status code to the template rendered for it
     * @param TracerInterface|null $tracer Gives the page the trace id, to show as a reference a visitor can report
     */
    public function __construct(
        private View $view,
        private array $pages,
        private TracerInterface|null $tracer = null,
    ) {}

    public function process(ServerRequestInterface $request, RequestHandlerInterface $handler): ResponseInterface
    {
        $response = $handler->handle($request);
        $status = $response->getStatusCode();
        $template = $this->pages[$status] ?? null;
        $body = $response->getBody();
        $json = $this->wantsJson($request);

        if ($status < 400 || $body->getSize() !== 0 || !$body->isWritable() || (!$json && $template === null)) {
            return $response;
        }

        $trace = $this->tracer?->context()->traceId();

        $body->write($json ? JsonRenderer::forStatus($status, $trace) : $this->view->render($template, ['status' => $status, 'trace' => $trace]));

        if ($body->isSeekable()) {
            $body->rewind();
        }

        return $response->withHeader('Content-Type', $json ? 'application/problem+json; charset=UTF-8' : 'text/html; charset=UTF-8');
    }

    private function wantsJson(ServerRequestInterface $request): bool
    {
        $accept = strtolower($request->getHeaderLine('Accept'));

        return str_contains($accept, '/json') || str_contains($accept, '+json');
    }
}
