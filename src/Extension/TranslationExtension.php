<?php

declare(strict_types=1);

/**
 * Template functions for language: t() translates a key, locale() names the language in use.
 * The translator is read from the container on each call: it lives as long as one request.
 *
 * @author Omar Hamdan <omar@phpdot.com>
 * @license MIT
 */

namespace PHPdot\Template\Extension;

use PHPdot\Container\Attribute\Singleton;
use PHPdot\Contracts\I18n\LocaleAwareInterface;
use PHPdot\Contracts\I18n\MessageTranslatorInterface;
use PHPdot\Template\Exception\MissingServiceException;
use Psr\Container\ContainerInterface;
use Twig\Extension\AbstractExtension;
use Twig\TwigFunction;

#[Singleton]
final class TranslationExtension extends AbstractExtension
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
            new TwigFunction('t', $this->translate(...)),
            new TwigFunction('locale', $this->locale(...)),
        ];
    }

    /**
     * @param array<string, mixed> $params ICU interpolation parameters
     *
     * @throws MissingServiceException When the container has no translator.
     */
    private function translate(string $key, array $params = []): string
    {
        $translator = $this->container->has(MessageTranslatorInterface::class) ? $this->container->get(MessageTranslatorInterface::class) : null;

        if (!$translator instanceof MessageTranslatorInterface) {
            throw MissingServiceException::for('t()', MessageTranslatorInterface::class);
        }

        return $translator->translate($key, $params);
    }

    /**
     * The language, such as 'en': a valid HTML lang value, which a locale such as 'en_US' is not.
     *
     * @throws MissingServiceException When the container has nothing locale-aware.
     */
    private function locale(): string
    {
        $aware = $this->container->has(LocaleAwareInterface::class) ? $this->container->get(LocaleAwareInterface::class) : null;

        if (!$aware instanceof LocaleAwareInterface) {
            throw MissingServiceException::for('locale()', LocaleAwareInterface::class);
        }

        return $aware->getLanguage();
    }
}
