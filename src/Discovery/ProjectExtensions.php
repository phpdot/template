<?php

declare(strict_types=1);

/**
 * The Twig extensions a project writes in its own folders (config/template.php's discoveryPaths), found by what
 * they implement; the extensions installed packages ship come from the manifest instead.
 *
 * @author Omar Hamdan <omar@phpdot.com>
 * @license MIT
 */

namespace PHPdot\Template\Discovery;

use PHPdot\Attribute\Scanner;
use PHPdot\Contracts\Config\ConfigurationInterface;
use PHPdot\Contracts\Package\DiscoveryInterface;
use PHPdot\Contracts\Package\KeptDiscovery;
use PHPdot\Contracts\Package\ManifestInterface;
use PHPdot\Template\TemplateConfig;
use ReflectionClass;
use Twig\Extension\ExtensionInterface;

final readonly class ProjectExtensions implements DiscoveryInterface
{
    public const string NAME = 'template.extensions';

    public function name(): string
    {
        return self::NAME;
    }

    /**
     * @return array{paths: list<string>, found: array<mixed>}
     */
    public function discover(ConfigurationInterface $config, ManifestInterface $manifest): array
    {
        $paths = $config->dto('template', TemplateConfig::class)->discoveryPaths;

        return KeptDiscovery::of($paths, self::in($paths));
    }

    /**
     * Every class under the folders that a Twig environment can take as an extension.
     *
     * @param list<string> $paths Absolute folders; one that does not exist holds nothing
     *
     * @return list<class-string<ExtensionInterface>>
     */
    public static function in(array $paths): array
    {
        $existing = array_values(array_filter($paths, is_dir(...)));

        if ($existing === []) {
            return [];
        }

        $found = [];

        foreach (new Scanner()->scan(directories: $existing, forceRescan: true)->findImplementing(ExtensionInterface::class) as $class) {
            if (class_exists($class) && is_subclass_of($class, ExtensionInterface::class) && new ReflectionClass($class)->isInstantiable()) {
                $found[] = $class;
            }
        }

        sort($found);

        return $found;
    }
}
