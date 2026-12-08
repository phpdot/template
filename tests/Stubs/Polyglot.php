<?php

declare(strict_types=1);

/**
 * A translator stand-in for tests that echoes what it was asked in the language it was given.
 *
 * @author Omar Hamdan <omar@phpdot.com>
 * @license MIT
 */

namespace PHPdot\Template\Tests\Stubs;

use PHPdot\Contracts\I18n\LocaleAwareInterface;
use PHPdot\Contracts\I18n\MessageTranslatorInterface;

final class Polyglot implements MessageTranslatorInterface, LocaleAwareInterface
{
    public function __construct(
        private string $language,
    ) {}

    public function translate(string $key, array $params = []): string
    {
        return "{$this->language}:{$key}(" . http_build_query($params) . ')';
    }

    public function setLocale(string $locale): void
    {
        $this->language = $locale;
    }

    public function getSupported(): array
    {
        return [$this->language];
    }

    public function getLanguage(): string
    {
        return $this->language;
    }
}
