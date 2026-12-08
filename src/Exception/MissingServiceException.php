<?php

declare(strict_types=1);

/**
 * Thrown when a template function is called and the service it reads is not in the container.
 *
 * @author Omar Hamdan <omar@phpdot.com>
 * @license MIT
 */

namespace PHPdot\Template\Exception;

final class MissingServiceException extends TemplateException
{
    /**
     * @param string $function The template function that was called, such as 'url()'
     * @param class-string $service The service it needs
     */
    public static function for(string $function, string $service): self
    {
        return new self("{$function} needs {$service}, which the container does not provide.");
    }
}
