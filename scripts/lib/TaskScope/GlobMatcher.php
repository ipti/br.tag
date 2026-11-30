<?php

declare(strict_types=1);

namespace Tag\Scripts\TaskScope;

use function count;
use function explode;
use function levenshtein;
use function ltrim;
use function min;
use function preg_match;
use function preg_quote;
use function rtrim;
use function str_replace;
use function str_starts_with;
use function strlen;
use function substr;

use const PHP_INT_MAX;

final class GlobMatcher
{
    public static function normalize(string $path): string
    {
        $normalized = str_replace('\\', '/', $path);
        while (str_starts_with($normalized, './')) {
            $normalized = substr($normalized, 2);
        }

        return ltrim($normalized, '/');
    }

    public static function matches(string $pattern, string $path): bool
    {
        $normalizedPattern = self::normalize($pattern);
        $normalizedPath = self::normalize($path);

        if ($normalizedPattern === '') {
            return false;
        }

        $regex = self::globToRegex($normalizedPattern);

        return preg_match($regex, $normalizedPath) === 1;
    }

    /**
     * @param list<string> $patterns
     */
    public static function matchesAny(array $patterns, string $path): ?string
    {
        foreach ($patterns as $pattern) {
            if (self::matches($pattern, $path)) {
                return $pattern;
            }
        }

        return null;
    }

    /**
     * Retorna o glob mais proximo de $path para ajudar no diagnostico de erro.
     *
     * @param list<string> $patterns
     */
    public static function findClosestPattern(string $path, array $patterns): ?string
    {
        if ($patterns === []) {
            return null;
        }

        $normalizedPath = self::normalize($path);
        $pathSegments = explode('/', $normalizedPath);

        $bestPattern = null;
        $bestCommonPrefix = -1;
        $bestDistance = PHP_INT_MAX;

        foreach ($patterns as $pattern) {
            $cleanPattern = rtrim(str_replace(['**', '*'], '', self::normalize($pattern)), '/');
            $patternSegments = $cleanPattern === '' ? [] : explode('/', $cleanPattern);

            $common = 0;
            $limit = min(count($pathSegments), count($patternSegments));
            for ($i = 0; $i < $limit; $i++) {
                if ($pathSegments[$i] === $patternSegments[$i]) {
                    $common++;
                } else {
                    break;
                }
            }

            $distance = levenshtein(
                substr($normalizedPath, 0, 255),
                substr($cleanPattern, 0, 255)
            );

            if ($common > $bestCommonPrefix || ($common === $bestCommonPrefix && $distance < $bestDistance)) {
                $bestCommonPrefix = $common;
                $bestDistance = $distance;
                $bestPattern = $pattern;
            }
        }

        return $bestPattern;
    }

    private static function globToRegex(string $glob): string
    {
        $length = strlen($glob);
        $regex = '#^';
        $i = 0;

        while ($i < $length) {
            if ($i + 1 < $length && $glob[$i] === '*' && $glob[$i + 1] === '*') {
                $nextIndex = $i + 2;
                if ($nextIndex < $length && $glob[$nextIndex] === '/') {
                    // "**/" casa zero ou mais diretorios intermediarios.
                    $regex .= '(?:.*/)?';
                    $i += 3;
                } else {
                    $regex .= '.*';
                    $i += 2;
                }
                continue;
            }

            $char = $glob[$i];
            if ($char === '*') {
                $regex .= '[^/]*';
            } elseif ($char === '?') {
                $regex .= '[^/]';
            } else {
                $regex .= preg_quote($char, '#');
            }

            $i++;
        }

        return $regex . '$#';
    }
}
