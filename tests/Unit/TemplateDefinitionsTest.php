<?php

declare(strict_types=1);

/**
 * @author Omar Hamdan <omar@phpdot.com>
 * @license MIT
 */

namespace PHPdot\Template\Tests\Unit;

use PHPdot\Config\Configuration;
use PHPdot\Container\ContainerBuilder;
use PHPdot\Contracts\Package\ManifestInterface;
use PHPdot\ErrorHandler\ErrorHandlerDefinitions;
use PHPdot\ErrorHandler\ExceptionHandler;
use PHPdot\ErrorHandler\Renderer\HtmlDevRenderer;
use PHPdot\ErrorHandler\Renderer\JsonRenderer;
use PHPdot\Package\PackageManager;
use PHPdot\Template\EngineFactory;
use PHPdot\Template\Exception\TemplateException;
use PHPdot\Template\HtmlFormatter;
use PHPdot\Template\TemplateConfig;
use PHPdot\Template\TemplateDefinitions;
use PHPdot\Template\TemplateRenderer;
use PHPdot\Template\Tests\Stubs\GreetingExtension;
use PHPdot\Template\View;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use RuntimeException;

final class TemplateDefinitionsTest extends TestCase
{
    private string $dir;

    protected function setUp(): void
    {
        $this->dir = sys_get_temp_dir() . '/phpdot_template_definitions_' . uniqid();
        mkdir($this->dir . '/config', 0o755, true);
        mkdir($this->dir . '/views/Errors', 0o755, true);
        file_put_contents($this->dir . '/views/Errors/status.twig', 'Status {{ status }}, reference {{ trace }}');
        file_put_contents($this->dir . '/views/Errors/broken.twig', '{{ nothing_here }}');
    }

    protected function tearDown(): void
    {
        exec('rm -rf ' . escapeshellarg($this->dir));
    }

    #[Test]
    public function anExceptionShowsThePageItsStatusNamesElse500s(): void
    {
        $pages = $this->handler([403 => 'Errors/status.twig', 500 => 'Errors/status.twig']);

        self::assertSame('Status 500, reference ', $pages->handle(new RuntimeException('hidden')));
        self::assertSame('Status 403, reference ', $pages->handle(new class ('hidden') extends RuntimeException {
            public function getStatusCode(): int
            {
                return 403;
            }
        }));
    }

    #[Test]
    public function theErrorHandlerShowsThisPageWhenItsConfigNamesTemplate(): void
    {
        file_put_contents($this->dir . '/config/error-handler.php', '<?php return ' . var_export(['page' => 'template'], true) . ';');
        $definitions = ErrorHandlerDefinitions::definitions(new Configuration($this->dir . '/config', environment: 'production'), new PackageManager($this->dir)->loadedManifest());
        $handler = $this->container([500 => 'Errors/status.twig'], $definitions)->get(ExceptionHandler::class);

        self::assertInstanceOf(ExceptionHandler::class, $handler);
        self::assertSame('Status 500, reference ', $handler->handle(new RuntimeException('hidden')));
    }

    #[Test]
    public function aPageThatFailsGivesWayToThePlainOne(): void
    {
        $page = $this->handler([500 => 'Errors/broken.twig'])->handle(new RuntimeException('hidden'));

        self::assertStringContainsString('<title>500 &middot; ', $page);
    }

    #[Test]
    public function withoutAPageNamedThePlainOneAnswers(): void
    {
        self::assertStringContainsString('<title>500 &middot; ', $this->handler([])->handle(new RuntimeException('hidden')));
    }

    #[Test]
    public function aStatusPageIsAnErrorStatus(): void
    {
        $this->expectException(TemplateException::class);
        $this->expectExceptionMessage('config/template.php: statusPages maps an error status (400 to 599) to a template name.');

        new TemplateConfig(statusPages: [302 => 'Errors/status.twig']);
    }

    #[Test]
    public function theEngineHasTheExtensionsInstalledPackagesShip(): void
    {
        $factory = $this->container([])->get(EngineFactory::class);

        self::assertInstanceOf(EngineFactory::class, $factory);
        self::assertTrue($factory->environment()->hasExtension(GreetingExtension::class));
    }

    /**
     * @param array<int, string> $statusPages
     */
    private function handler(array $statusPages): ExceptionHandler
    {
        $renderer = $this->container($statusPages)->get(TemplateRenderer::class);

        self::assertInstanceOf(TemplateRenderer::class, $renderer);

        return new ExceptionHandler('production', new HtmlDevRenderer(), $renderer, new JsonRenderer());
    }

    /**
     * @param array<int, string> $statusPages
     * @param array<string, mixed> $more
     */
    private function container(array $statusPages, array $more = []): ContainerInterface
    {
        $template = ['paths' => ['__main__' => [$this->dir . '/views']], 'format' => false, 'statusPages' => $statusPages];
        file_put_contents($this->dir . '/config/template.php', '<?php return ' . var_export($template, true) . ';');
        $config = new TemplateConfig(paths: ['__main__' => [$this->dir . '/views']], format: false, statusPages: $statusPages);

        return new ContainerBuilder()
            ->addDefinitions([
                ...TemplateDefinitions::definitions(new Configuration($this->dir . '/config'), new class implements ManifestInterface {
                    /**
                     * @var list<string>
                     */
                    private array $services = [GreetingExtension::class];

                    public function translationPaths(): array
                    {
                        return [];
                    }

                    public function implementing(string $type): array
                    {
                        $found = [];

                        foreach ($this->services as $class) {
                            if (is_a($class, $type, true)) {
                                $found[] = $class;
                            }
                        }

                        return $found;
                    }

                    public function attributed(string $attribute): array
                    {
                        return [];
                    }

                    public function cached(string $name): array|null
                    {
                        return null;
                    }
                }),
                TemplateConfig::class => $config,
                GreetingExtension::class => new GreetingExtension(),
                ...$more,
                View::class => static function (ContainerInterface $c) use ($config): View {
                    $factory = $c->get(EngineFactory::class);
                    self::assertInstanceOf(EngineFactory::class, $factory);

                    return new View($factory, new HtmlFormatter($config));
                },
            ])
            ->build();
    }
}
