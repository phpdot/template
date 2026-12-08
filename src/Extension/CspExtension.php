<?php

declare(strict_types=1);

/**
 * Template function csp_nonce(): the request's Content-Security-Policy nonce, for inline script tags.
 * It is the same instance the security headers middleware writes into the policy.
 *
 * @author Omar Hamdan <omar@phpdot.com>
 * @license MIT
 */

namespace PHPdot\Template\Extension;

use PHPdot\Container\Attribute\Singleton;
use PHPdot\HttpMiddleware\Security\CspNonce;
use PHPdot\Template\Exception\MissingServiceException;
use Psr\Container\ContainerInterface;
use Twig\Extension\AbstractExtension;
use Twig\TwigFunction;

#[Singleton]
final class CspExtension extends AbstractExtension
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
            new TwigFunction('csp_nonce', $this->nonce(...)),
        ];
    }

    /**
     * @throws MissingServiceException When the container has no nonce: an empty one would block every inline script.
     */
    private function nonce(): string
    {
        $nonce = $this->container->has(CspNonce::class) ? $this->container->get(CspNonce::class) : null;

        if (!$nonce instanceof CspNonce) {
            throw MissingServiceException::for('csp_nonce()', CspNonce::class);
        }

        return $nonce->value();
    }
}
