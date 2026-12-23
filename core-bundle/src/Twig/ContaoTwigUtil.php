<?php

declare(strict_types=1);

/*
 * This file is part of Contao.
 *
 * (c) Leo Feyer
 *
 * @license LGPL-3.0-or-later
 */

namespace Contao\CoreBundle\Twig;

use Symfony\Component\Filesystem\Path;

final class ContaoTwigUtil
{
    /**
     * Splits a Contao name into [namespace, short name]. The short name part will be
     * null if $name is only a namespace.
     *
     * If parsing fails - i.e. if the given name does not describe a "Contao" or
     * "Contao_*" namespace - null is returned instead.
     *
     * @return array{string, string|null}|null
     */
    public static function parseContaoName(string $logicalNameOrNamespace): array|null
    {
        if (1 === preg_match('%^@(Contao(?:_[a-zA-Z0-9_-]+)?)(?:/(.*))?$%', $logicalNameOrNamespace, $matches)) {
            return [$matches[1], $matches[2] ?? null];
        }

        return null;
    }

    /**
     * Returns the template name without namespace and file extension.
     */
    public static function getIdentifier(string $name): string
    {
        preg_match('/^(?:@[^\/]+\/)?(.*?)\.(?:[^.]+\.)?twig$/', $name, $matches);

        return $matches[1] ?? $name;
    }

    /**
     * Returns true if a given template name is a legacy Contao template from a
     * "Contao" or "Contao_*" namespace and with a ".html5" file extension.
     */
    public static function isLegacyTemplate(string $logicalName): bool
    {
        trigger_deprecation('contao/core-bundle', '6.0', 'Calling ContaoTwigUtil::isLegacyTemplate() is deprecated and will no longer work in Contao 7.');

        if (null === $parts = self::parseContaoName($logicalName)) {
            return false;
        }

        return 'html5' === Path::getExtension($parts[1] ?? '', true);
    }

    /**
     * Returns the file extension of a path including an optional .twig suffix.
     */
    public static function getExtension(string $path): string
    {
        preg_match('/\.([^.]+(?:\.twig)?)$/', $path, $matches);

        return $matches[1] ?? '';
    }
}
