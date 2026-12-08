<?php

declare(strict_types=1);

/**
 * Template filter |embed: a value as JSON that is safe inside a script tag.
 * Angle brackets, ampersands and quotes are written as escapes, so no value can close the tag.
 *
 * @author Omar Hamdan <omar@phpdot.com>
 * @license MIT
 */

namespace PHPdot\Template\Extension;

use PHPdot\Container\Attribute\Singleton;
use Twig\Extension\AbstractExtension;
use Twig\Markup;
use Twig\TwigFilter;

#[Singleton]
final class EmbedExtension extends AbstractExtension
{
    private const int FLAGS = JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE;

    /**
     * @return list<TwigFilter>
     */
    public function getFilters(): array
    {
        return [
            new TwigFilter('embed', static fn(mixed $value): Markup => new Markup(json_encode($value, self::FLAGS), 'UTF-8')),
        ];
    }
}
