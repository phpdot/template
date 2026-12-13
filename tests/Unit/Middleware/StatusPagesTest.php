<?php

declare(strict_types=1);

/**
 * StatusPages fills an empty response with the page mapped to its status, and leaves every other response alone.
 *
 * @author Omar Hamdan <omar@phpdot.com>
 * @license MIT
 */

namespace PHPdot\Template\Tests\Unit\Middleware;

use PHPdot\Container\Context\ArrayContextProvider;
use PHPdot\Contracts\Logs\TracerInterface;
use PHPdot\Contracts\Logs\WriterInterface;
use PHPdot\ErrorHandler\Renderer\JsonRenderer;
use PHPdot\Http\Message\Response;
use PHPdot\Http\Message\ServerRequest;
use PHPdot\Logs\CoreTracer;
use PHPdot\Logs\ScopeManager;
use PHPdot\Template\EngineFactory;
use PHPdot\Template\HtmlFormatter;
use PHPdot\Template\Middleware\StatusPages;
use PHPdot\Template\TemplateConfig;
use PHPdot\Template\Tests\Stubs\ArrayContainer;
use PHPdot\Template\View;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\RequestHandlerInterface;

final class StatusPagesTest extends TestCase
{
    private const array PAGES = [
        404 => 'Errors/not-found.html.twig',
        403 => 'Errors/status.html.twig',
        405 => 'Errors/status.html.twig',
    ];

    private View $view;

    protected function setUp(): void
    {
        $config = new TemplateConfig(paths: ['__main__' => [__DIR__ . '/../../fixtures/views']], format: false);

        $this->view = new View(
            new EngineFactory($config, new ArrayContainer()),
            new HtmlFormatter($config),
        );
    }

    #[Test]
    public function anEmptyResponseGetsThePageOfItsStatusAndKeepsItsStatusAndHeaders(): void
    {
        $response = $this->ask(new Response(405, ['Allow' => 'GET, HEAD']), method: 'DELETE');

        self::assertSame(405, $response->getStatusCode());
        self::assertSame('GET, HEAD', $response->getHeaderLine('Allow'));
        self::assertSame('text/html; charset=UTF-8', $response->getHeaderLine('Content-Type'));
        self::assertSame("<h1>Status 405</h1>\n", (string) $response->getBody());
    }

    #[Test]
    public function eachStatusHasItsOwnTemplate(): void
    {
        self::assertSame('<h1>Not found</h1>', (string) $this->ask(new Response(404))->getBody());
        self::assertSame("<h1>Status 403</h1>\n", (string) $this->ask(new Response(403))->getBody());
    }

    /**
     * @return array<string, array{ResponseInterface, string}>
     */
    public static function leftAlone(): array
    {
        return [
            'a status without a page' => [new Response(410), 'text/html'],
            'a page that succeeded' => [new Response(200), 'text/html'],
            'a response that has a body' => [new Response(404, [], 'custom'), 'text/html'],
        ];
    }

    #[Test]
    #[DataProvider('leftAlone')]
    public function everyOtherResponseIsLeftAlone(ResponseInterface $response, string $accept): void
    {
        $before = (string) $response->getBody();
        $after = $this->ask($response, accept: $accept);

        self::assertSame($before, (string) $after->getBody());
        self::assertFalse($after->hasHeader('Content-Type'));
    }

    /**
     * @return array<string, array{string}>
     */
    public static function jsonCallers(): array
    {
        return [
            'a caller asking for JSON' => ['application/json'],
            'a caller asking for problem JSON' => ['application/problem+json'],
            'a caller asking for a vendor JSON type, in capitals' => ['Application/VND.API+JSON'],
        ];
    }

    #[Test]
    #[DataProvider('jsonCallers')]
    public function aJsonCallerReadsTheProblemShapeAnExceptionAnswersWith(string $accept): void
    {
        $answer = $this->ask(new Response(404), accept: $accept);

        self::assertSame(404, $answer->getStatusCode());
        self::assertSame('application/problem+json; charset=UTF-8', $answer->getHeaderLine('Content-Type'));
        self::assertSame(JsonRenderer::forStatus(404, null), (string) $answer->getBody());
    }

    #[Test]
    public function aJsonCallerReadsTheProblemShapeForAStatusThatHasNoPage(): void
    {
        $answer = $this->ask(new Response(429), accept: 'application/json');

        self::assertSame('application/problem+json; charset=UTF-8', $answer->getHeaderLine('Content-Type'));
        self::assertSame(JsonRenderer::forStatus(429, null), (string) $answer->getBody());
        self::assertSame('', (string) $this->ask(new Response(204), accept: 'application/json')->getBody(), 'only an error status gets a body');
    }

    #[Test]
    public function thePageShowsTheTraceIdWhenATracerIsGiven(): void
    {
        $writer = new class implements WriterInterface {
            public function write(array $record): void {}
        };
        $tracer = new CoreTracer(new ScopeManager(new ArrayContextProvider()), $writer);
        $span = $tracer->span('GET /nowhere', 'server');

        $body = (string) $this->ask(new Response(404), tracer: $tracer)->getBody();
        $span->end();

        self::assertSame("<h1>Not found</h1><p>Reference: {$span->context()->traceId()}</p>", $body);
    }

    #[Test]
    public function withoutATracerThePageShowsNoReference(): void
    {
        self::assertSame('<h1>Not found</h1>', (string) $this->ask(new Response(404))->getBody());
    }

    private function ask(ResponseInterface $response, string $accept = 'text/html', string $method = 'GET', TracerInterface|null $tracer = null): ResponseInterface
    {
        $handler = new class ($response) implements RequestHandlerInterface {
            public function __construct(private readonly ResponseInterface $response) {}

            public function handle(ServerRequestInterface $request): ResponseInterface
            {
                return $this->response;
            }
        };

        return new StatusPages($this->view, self::PAGES, $tracer)->process(new ServerRequest($method, '/nowhere', ['Accept' => $accept]), $handler);
    }
}
