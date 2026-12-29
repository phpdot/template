# phpdot/template

Swoole-safe [Twig](https://twig.symfony.com/) integration for PHPdot. A single `Twig\Environment` is
built once per worker and shared across coroutines; the Twig extensions installed packages ship are found
through the package manifest and resolved through the container. Application code touches only the small `View`
API.

## Table of Contents

- [Requirements](#requirements)
- [Installation](#installation)
- [Usage](#usage)
- [Architecture](#architecture)
- [Testing](#testing)
- [License](#license)

## Requirements

| Requirement | Constraint |
|---|---|
| PHP | `>= 8.5` |
| `phpdot/attribute` | `^0.8` |
| `phpdot/contracts` | `^0.8` |
| `psr/container` | `^2.0` |
| `psr/http-message` | `^2.0` |
| `psr/http-server-handler` | `^1.0` |
| `psr/http-server-middleware` | `^1.0` |
| `twig/twig` | `^3.10` |

`phpdot/config` and `phpdot/container` are `require-dev` only (`phpdot/container` also appears in
`suggest`) — the `#[Config('template')]` / binding attributes are inert until a phpdot application
reflects them.

## Installation

```bash
composer require phpdot/template
```

## Usage

Three objects; your application code touches only `View`:

```php
use PHPdot\Template\EngineFactory;
use PHPdot\Template\HtmlFormatter;
use PHPdot\Template\TemplateConfig;
use PHPdot\Template\View;

$config  = new TemplateConfig(paths: ['__main__' => [__DIR__ . '/views']]);
$factory = new EngineFactory($config, $container, [MyExtension::class]);
$view    = new View($factory, new HtmlFormatter($config));

echo $view->render('hello.twig', ['name' => 'Omar']);
```

### The View API

```php
$view->render('mail/welcome.twig', ['user' => $user]);
$view->renderBlock('mail/welcome.twig', 'subject', ['user' => $user]);  // one block
$view->exists('admin/dashboard.twig');                                  // bool

$twig = $view->environment();   // escape hatch to the underlying Twig\Environment
```

`TemplateConfig` carries namespaced paths, an optional compiled-template `cache`, and the `debug`,
`strictVariables`, `autoReload`, and `autoescape` flags.

### Template functions

The package ships the Twig functions an application needs, each reading its service from the container at
the moment it is called — the Twig environment lives as long as the worker, the route, session and nonce as
long as one request. They are registered automatically. Each group works once its package is installed:

| Function | Does | Needs |
|---|---|---|
| `url('name', {params}, {query})` | URL of a named route — absolute when the router knows the host | `phpdot/routing` |
| `route_is('mail')`, `route_is(['a', 'b'])` | Whether the current route is, or lives under, a name | `phpdot/routing` |
| `current_url()` | Address of this page, query included | `phpdot/routing` |
| `t('key', {params})` | Translation | a `MessageTranslatorInterface` (`phpdot/i18n`) |
| `locale()` | Language in use, such as `en` | a `LocaleAwareInterface` (`phpdot/i18n`) |
| `css('entry')`, `js('entry')` | Address of a built asset, on the base URL the build is configured with | `phpdot/bun` |
| `csrf_token()` | CSRF token of the request's session | `phpdot/session` |
| `flash('key')` | Value flashed under that key for this request, or null; it draws nothing | `phpdot/session` |
| `csp_nonce()` | Nonce for an inline script tag | `phpdot/http-middleware` |
| `value\|embed` | The value as JSON that is safe inside a `<script>` tag | — |

```twig
<html lang="{{ locale() }}">
<link rel="stylesheet" href="{{ css('app.css') }}">
<a href="{{ url('mail.open', {id: 5}) }}" class="{{ route_is('mail') ? 'is-active' }}">{{ t('nav.mail') }}</a>
<form method="post"><input type="hidden" name="_token" value="{{ csrf_token() }}"></form>
{% if flash('success') %}<p class="alert">{{ flash('success') }}</p>{% endif %}
<script nonce="{{ csp_nonce() }}">window.boot = {{ boot|embed }};</script>
```

On a page where no route matched or no session exists — an error page — `route_is()` is false,
`current_url()` and `csrf_token()` are empty, `flash()` is null, and nothing throws. A function whose package is not installed
throws `MissingServiceException`, naming the service it needs.

### Status pages

`Middleware\StatusPages` gives a page to a response that has a status and no body — the router's own 404 or
405, a bare 403:

```php
// config/template.php
return [
    'statusPages' => [
        404 => 'Errors/not-found.html.twig',
        405 => 'Errors/status.html.twig',
        500 => 'Errors/status.html.twig',
    ],
];
```

In a phpdot application the provider (`TemplateDefinitions`) builds `StatusPages` from that map; put it in the
pipeline. The status and the headers are kept; only the body is filled. A response that already has a body and a
status below 400 are left alone, and so is an error status without a template unless the request accepts JSON
(`/json` or `+json`, any case): it gets phpdot/error-handler's problem+json for every error status
(`JsonRenderer::forStatus()`), the shape an exception answers with, so naming status pages needs
phpdot/error-handler, or the boot stops.

**The error page.** `TemplateRenderer` is phpdot/error-handler's production page from the same map: an exception
shows the page named for its status, else the one for 500. Without either, or when the template itself fails
(logged as `error_page.failed` on `http`), the error handler's plain page answers. Choose it with
`config/error-handler.php` `'page' => 'template'`. The template receives `status` and
`trace` — the trace id when a tracer is given, else null — so a visitor can report a reference that finds
their request in the logs:

```twig
{% if trace %}<p class="muted">Reference: {{ trace }}</p>{% endif %}
```

### Output formatting

`format` re-indents rendered browser HTML through ext-tidy — **on by default**, off with
`'format' => false`. Only browser HTML is touched (`.html.twig`, `.htm.twig`, or a bare
`.twig`); `.mail.twig`, `.txt`/`.csv`/`.xml.twig` templates are returned exactly as rendered,
because tidy restructures the table layouts and Outlook conditional comments email depends on.
Formatting is fail-open: markup tidy cannot parse comes back unchanged, never lost. With
formatting enabled the constructor requires ext-tidy and fails at boot, naming both remedies.

### Console

When a phpdot application discovers commands, the package contributes one:

```bash
php dot template:clear     # remove every compiled template from the `cache` directory
```

It removes only what Twig writes — the two-character buckets of hash-named `.php` files — so a
misconfigured `cache` path cannot cost application code, and it reports "already empty" when the
directory does not exist yet or "disabled" when no cache path is set. A running Swoole worker keeps
the compiled classes it has already loaded, so clear, then restart the server. Clear on every deploy
that changes templates, `autoescape`, or `charset`: Twig's compiled-class key covers neither of those
two options, so a warm cache keeps the previous setting silently.

`phpdot/console` and `symfony/console` are `require-dev` + `suggest` only: the command class stays
inert until a console loads it, so standalone consumers pay nothing for it.

## Architecture

`View` delegates to `EngineFactory`, which builds the shared `Twig\Environment` on first use — wiring the
filesystem loader from the configured paths and registering every Twig extension it is given — in a phpdot
application, every one an installed package ships (`ManifestInterface::implementing()`) — each resolved as a
singleton through the container — and every one the project writes in its own folders, `config/template.php`'s
`discoveryPaths` (scanned for classes implementing `Twig\Extension\ExtensionInterface`; `php dot optimize` keeps the
list as `template.extensions`, read only while those folders stay the same). The extensions that read something per request (the session's CSRF token, the
CSP nonce, the current route, the translator) look it up through the container at each call: Twig keeps a loaded
runtime for the environment's whole life, so a runtime holding them would serve the first request's to every other. The environment is
built once and reused, which keeps it safe to share across Swoole coroutines.

```mermaid
graph TD
    APP["Application"]
    VIEW["View<br/><br/>render / renderBlock / exists"]
    FACTORY["EngineFactory<br/><br/>builds + caches the Twig Environment"]
    CONFIG["TemplateConfig<br/><br/>paths, cache, debug flags (#[Config])"]
    MANIFEST["Package Manifest + container<br/><br/>auto-discovered Twig extensions (singletons)"]
    TWIG["Twig\\Environment<br/><br/>one per worker, shared across coroutines"]

    APP --> VIEW
    VIEW --> FACTORY
    CONFIG --> FACTORY
    MANIFEST --> FACTORY
    FACTORY --> TWIG
```

## Testing

```bash
composer install
composer test        # PHPUnit
composer analyse     # PHPStan, level max + strict rules
composer cs-check    # PHP-CS-Fixer
composer check       # All three
```

## License

MIT.

**This repository is a read-only mirror**, generated by CI from
[phpdot/monorepo](https://github.com/phpdot/monorepo). [Pull requests](https://github.com/phpdot/monorepo/pulls)
and [issues](https://github.com/phpdot/monorepo/issues) belong in the monorepo.
