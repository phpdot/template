<?php

declare(strict_types=1);

/**
 * The template functions read their services from the container when called, and stay quiet
 * where an error page may call them before anything was set.
 *
 * @author Omar Hamdan <omar@phpdot.com>
 * @license MIT
 */

namespace PHPdot\Template\Tests\Unit\Extension;

use PHPdot\Bun\Bun;
use PHPdot\Bun\Config\BunConfig;
use PHPdot\Bun\Manifest\ManifestAssetUrls;
use PHPdot\Bun\Resources\AssetPipeline;
use PHPdot\Container\ContainerBuilder;

use function PHPdot\Container\scoped;

use PHPdot\Contracts\Asset\AssetUrlsInterface;
use PHPdot\Contracts\I18n\LocaleAwareInterface;
use PHPdot\Contracts\I18n\MessageTranslatorInterface;
use PHPdot\Contracts\Session\SessionInterface;
use PHPdot\Http\Factory\ResponseFactory;
use PHPdot\Http\Message\Response;
use PHPdot\Http\Message\Uri;
use PHPdot\HttpMiddleware\Security\CspNonce;
use PHPdot\Routing\CurrentRoute;
use PHPdot\Routing\MatchedRoute;
use PHPdot\Routing\Router;
use PHPdot\Session\Session;
use PHPdot\Session\SessionId;
use PHPdot\Session\SessionScope;
use PHPdot\Template\Exception\MissingServiceException;
use PHPdot\Template\Extension\AssetExtension;
use PHPdot\Template\Extension\CspExtension;
use PHPdot\Template\Extension\EmbedExtension;
use PHPdot\Template\Extension\RoutingExtension;
use PHPdot\Template\Extension\SessionExtension;
use PHPdot\Template\Extension\TranslationExtension;
use PHPdot\Template\Tests\Stubs\ArrayContainer;
use PHPdot\Template\Tests\Stubs\Polyglot;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Container\NotFoundExceptionInterface;
use Psr\Http\Message\ResponseInterface;
use ReflectionClass;
use RuntimeException;
use Twig\Environment;
use Twig\Error\RuntimeError;
use Twig\Loader\ArrayLoader;

final class ExtensionsTest extends TestCase
{
    private ArrayContainer $container;

    protected function setUp(): void
    {
        $this->container = new ArrayContainer();
    }

    #[Test]
    public function urlLinksANamedRouteThroughTheRouter(): void
    {
        $router = new Router($this->container, new ResponseFactory());
        $router->setBaseUrl('https://net5.example');
        $router->get('/mail/{id}', static fn(): ResponseInterface => new Response())->name('mail.open');
        $this->container->set(Router::class, $router);

        self::assertSame('https://net5.example/mail/5?tab=all', $this->render("{{ url('mail.open', {id: 5}, {tab: 'all'})|raw }}"));
    }

    #[Test]
    public function routeIsAndCurrentUrlReadTheRequestsRoute(): void
    {
        $router = new Router($this->container, new ResponseFactory());
        $route = $router->get('/mail/inbox', static fn(): ResponseInterface => new Response())->name('mail:inbox');
        $current = new CurrentRoute();
        $current->set(new MatchedRoute($route, []), new Uri('https://net5.example/mail/inbox?page=2'));
        $this->container->set(CurrentRoute::class, $current);

        self::assertSame('yes no yes', $this->render("{{ route_is('mail') ? 'yes' : 'no' }} {{ route_is('calendar') ? 'yes' : 'no' }} {{ route_is(['calendar', 'mail']) ? 'yes' : 'no' }}"));
        self::assertSame('https://net5.example/mail/inbox?page=2', $this->render('{{ current_url()|raw }}'));
    }

    #[Test]
    public function onAPageWhereNothingMatchedTheRouteFunctionsStayQuiet(): void
    {
        $withoutARoute = $this->render("{{ route_is('mail') ? 'yes' : 'no' }} [{{ current_url() }}]");
        self::assertSame('no []', $withoutARoute);

        $this->container->set(CurrentRoute::class, new CurrentRoute());

        self::assertSame('no []', $this->render("{{ route_is('mail') ? 'yes' : 'no' }} [{{ current_url() }}]"));
    }

    #[Test]
    public function tTranslatesAndLocaleNamesTheLanguage(): void
    {
        $polyglot = new Polyglot('ar');
        $this->container->set(MessageTranslatorInterface::class, $polyglot);
        $this->container->set(LocaleAwareInterface::class, $polyglot);

        self::assertSame('ar:greeting(name=Omar) ar', $this->render("{{ t('greeting', {name: 'Omar'}) }} {{ locale() }}"));
    }

    #[Test]
    public function withoutTheSessionPackageThereIsNoTokenAndNothingFlashed(): void
    {
        self::assertSame('[][null]', $this->render('[{{ csrf_token() }}][{{ flash("success") ?? "null" }}]'));
    }

    #[Test]
    public function beforeTheRequestHasASessionThereIsNoTokenAndNothingFlashed(): void
    {
        $scope = new SessionScope();

        self::assertSame('[][null]', $this->renderWith($this->sessionContainer($scope), '[{{ csrf_token() }}][{{ flash("success") ?? "null" }}]'));
    }

    #[Test]
    public function aFaultOfTheContainerIsNeverTakenForNoSession(): void
    {
        $container = new ContainerBuilder()
            ->addDefinitions([
                SessionInterface::class => scoped(static function (ContainerInterface $c): SessionInterface {
                    $found = $c->get('a missing entry');

                    return $found instanceof SessionInterface ? $found : throw new RuntimeException('Not a session.');
                }),
            ])
            ->build();

        try {
            $this->renderWith($container, '[{{ csrf_token() }}]');
            self::fail('a missing entry was read as no session');
        } catch (RuntimeError $error) {
            self::assertInstanceOf(NotFoundExceptionInterface::class, $error->getPrevious());
        }
    }

    #[Test]
    public function csrfTokenIsTheSessionsToken(): void
    {
        $scope = new SessionScope();
        $session = new Session(SessionId::generate(), time(), time());
        $scope->set($session);

        self::assertSame("[{$session->token()}]", $this->renderWith($this->sessionContainer($scope), '[{{ csrf_token() }}]'));
    }

    #[Test]
    public function flashGivesOnlyWhatWasFlashedAndDrawsNothing(): void
    {
        $scope = new SessionScope();
        $session = new Session(SessionId::generate(), time(), time());
        $session->flash('success', 'Saved.');
        $session->flash('errors', [['code' => '000010318', 'description' => 'Wrong']]);
        $session->set('kept', 'not a flash');
        $scope->set($session);

        self::assertSame(
            '[Saved.][000010318][null][null]',
            $this->renderWith($this->sessionContainer($scope), '[{{ flash("success") }}][{{ flash("errors")[0].code }}][{{ flash("kept") ?? "null" }}][{{ flash("absent") ?? "null" }}]'),
        );
    }

    #[Test]
    public function cspNonceIsTheRequestsNonce(): void
    {
        $nonce = new CspNonce();
        $this->container->set(CspNonce::class, $nonce);

        self::assertSame("<script nonce=\"{$nonce->value()}\">", $this->render('<script nonce="{{ csp_nonce() }}">'));
    }

    #[Test]
    public function cssAndJsResolveAnEntryThroughTheBuildManifest(): void
    {
        $root = sys_get_temp_dir() . '/phpdot-template-assets-' . bin2hex(random_bytes(4));
        mkdir($root . '/public/build', 0o755, true);
        file_put_contents($root . '/public/build/manifest.json', (string) json_encode(['outputs' => [
            'js/app-BX.js' => ['entryPoint' => 'app.ts'],
            'css/app-QZ.css' => ['entryPoint' => 'app.css'],
        ]]));
        $config = new BunConfig(resourcesDir: $root . '/resources', outputDir: $root . '/public/build', baseUrl: 'https://cdn.example/build');
        $this->container->set(AssetUrlsInterface::class, new ManifestAssetUrls(new AssetPipeline(new ReflectionClass(Bun::class)->newInstanceWithoutConstructor(), $config)));

        try {
            $rendered = $this->render("{{ js('app.ts')|raw }} {{ css('app.css')|raw }}");
        } finally {
            unlink($root . '/public/build/manifest.json');
            rmdir($root . '/public/build');
            rmdir($root . '/public');
            rmdir($root);
        }

        self::assertSame('https://cdn.example/build/js/app-BX.js https://cdn.example/build/css/app-QZ.css', $rendered);
    }

    #[Test]
    public function cssAndJsTakeTheirAddressesFromWhateverTheContractIsBoundTo(): void
    {
        $this->container->set(AssetUrlsInterface::class, new class implements AssetUrlsInterface {
            public function css(string $entry): string
            {
                return '/fake/' . $entry;
            }

            public function js(string $entry): string
            {
                return '/fake/' . $entry;
            }
        });

        self::assertSame('/fake/app.ts /fake/app.css', $this->render("{{ js('app.ts')|raw }} {{ css('app.css')|raw }}"));
    }

    #[Test]
    public function embedWritesJsonThatCannotLeaveAScriptTag(): void
    {
        $rendered = $this->render('<script>var d = {{ data|embed }};</script>', ['data' => ['name' => '</script><b>&\'"', 'city' => 'عمّان', 'n' => 3]]);

        self::assertSame('<script>var d = {"name":"\u003C\/script\u003E\u003Cb\u003E\u0026\u0027\u0022","city":"عمّان","n":3};</script>', $rendered);
    }

    /**
     * @return array<string, array{string, string}>
     */
    public static function needy(): array
    {
        return [
            'url' => ["{{ url('home') }}", Router::class],
            't' => ["{{ t('key') }}", MessageTranslatorInterface::class],
            'locale' => ['{{ locale() }}', LocaleAwareInterface::class],
            'csp_nonce' => ['{{ csp_nonce() }}', CspNonce::class],
            'css' => ["{{ css('app.css') }}", AssetUrlsInterface::class],
            'js' => ["{{ js('app.ts') }}", AssetUrlsInterface::class],
        ];
    }

    #[Test]
    #[DataProvider('needy')]
    public function aFunctionWhoseServiceIsMissingSaysWhichOne(string $template, string $service): void
    {
        try {
            $this->render($template);
            self::fail('The function must refuse.');
        } catch (RuntimeError $error) {
            self::assertInstanceOf(MissingServiceException::class, $error->getPrevious());
            self::assertStringContainsString($service, $error->getMessage());
        }
    }

    /**
     * @param array<string, mixed> $context
     */
    private function render(string $template, array $context = []): string
    {
        return $this->renderWith($this->container, $template, $context);
    }

    /**
     * The session bound as phpdot/session binds it: scoped, refused while the request has none.
     */
    private function sessionContainer(SessionScope $scope): ContainerInterface
    {
        return new ContainerBuilder()
            ->addDefinitions([
                SessionScope::class => $scope,
                SessionInterface::class => scoped(static function (ContainerInterface $c): SessionInterface {
                    $scope = $c->get(SessionScope::class);

                    return $scope instanceof SessionScope ? $scope->session() : throw new RuntimeException('No session scope.');
                }),
            ])
            ->build();
    }

    /**
     * @param array<string, mixed> $context
     */
    private function renderWith(ContainerInterface $container, string $template, array $context = []): string
    {
        $twig = new Environment(new ArrayLoader(['page' => $template]), ['strict_variables' => true]);

        foreach ([RoutingExtension::class, TranslationExtension::class, AssetExtension::class, SessionExtension::class, CspExtension::class] as $class) {
            $twig->addExtension(new $class($container));
        }

        $twig->addExtension(new EmbedExtension());

        return $twig->render('page', $context);
    }
}
