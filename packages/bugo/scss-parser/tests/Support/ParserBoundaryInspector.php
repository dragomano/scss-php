<?php

declare(strict_types=1);

namespace Tests\Support;

use function array_filter;
use function array_keys;
use function array_map;
use function array_unique;
use function array_values;
use function count;
use function explode;
use function get_defined_functions;
use function implode;
use function in_array;
use function is_array;
use function ltrim;
use function str_contains;
use function str_replace;
use function str_starts_with;
use function strlen;
use function strtolower;
use function strtoupper;
use function substr;
use function token_get_all;
use function trim;

use const T_AS;
use const T_CLASS;
use const T_COMMENT;
use const T_CONST;
use const T_CONSTANT_ENCAPSED_STRING;
use const T_DOC_COMMENT;
use const T_DOUBLE_COLON;
use const T_ENUM;
use const T_FUNCTION;
use const T_INTERFACE;
use const T_NAME_FULLY_QUALIFIED;
use const T_NAME_QUALIFIED;
use const T_NAME_RELATIVE;
use const T_NAMESPACE;
use const T_NEW;
use const T_NULLSAFE_OBJECT_OPERATOR;
use const T_OBJECT_OPERATOR;
use const T_STRING;
use const T_TRAIT;
use const T_USE;
use const T_WHITESPACE;

final class ParserBoundaryInspector
{
    private const NATIVE_TYPES = [
        'Closure', 'Exception', 'InvalidArgumentException', 'LogicException',
        'RuntimeException', 'Stringable', 'Throwable', 'stdClass',
    ];

    /** @param array<string, string> $classMap */
    public static function dependencies(string $source, array $classMap): array
    {
        $tokens = array_values(array_filter(token_get_all($source), static fn($token): bool
            => ! is_array($token) || ! in_array(
                $token[0],
                [T_WHITESPACE, T_COMMENT],
                true,
            )));

        $namespace    = '';
        $aliases      = [];
        $skip         = [];
        $references   = [];
        $docAliases   = [];
        $classStarted = false;

        foreach ($tokens as $index => $token) {
            if (! is_array($token)) {
                continue;
            }

            if ($token[0] === T_NAMESPACE) {
                for ($cursor = $index + 1; $cursor < count(
                    $tokens,
                ) && $tokens[$cursor] !== ';' && $tokens[$cursor] !== '{'; $cursor++) {
                    $namespace    .= self::text($tokens[$cursor]);
                    $skip[$cursor] = true;
                }
            }

            if (in_array(
                $token[0],
                [T_CLASS, T_INTERFACE, T_TRAIT, T_ENUM],
                true,
            ) && (! isset($tokens[$index - 1][0]) || $tokens[$index - 1][0] !== T_DOUBLE_COLON)) {
                $classStarted     = true;
                $skip[$index + 1] = true;
            }

            if ($token[0] === T_USE && ! $classStarted) {
                $statement = [];

                for ($cursor = $index + 1; $cursor < count(
                    $tokens,
                ) && $tokens[$cursor] !== ';'; $cursor++) {
                    $statement[]   = $tokens[$cursor];
                    $skip[$cursor] = true;
                }

                foreach (self::imports($statement) as [$name, $alias]) {
                    $aliases[strtolower($alias)] = $name;
                    if (! self::isNamespace($name, $classMap)) {
                        $references[] = $name;
                    }
                }
            }

            if ($token[0] === T_DOC_COMMENT) {
                foreach ([
                    '@psalm-type',
                    '@phpstan-type',
                    '@psalm-import-type',
                    '@phpstan-import-type',
                    '@template',
                ] as $tag) {
                    foreach (explode($tag, $token[1]) as $partIndex => $part) {
                        if ($partIndex === 0) {
                            continue;
                        }

                        $words = self::names($part);

                        if ($words !== []) {
                            $docAliases[$words[0]] = true;
                        }
                    }
                }
            }
        }

        foreach ($tokens as $index => $token) {
            if (! is_array($token) || isset($skip[$index])) {
                continue;
            }

            $previous     = $tokens[$index - 1] ?? null;
            $next         = $tokens[$index + 1] ?? null;
            $previousType = is_array($previous) ? $previous[0] : null;

            if (in_array(
                $token[0],
                [T_NAME_FULLY_QUALIFIED, T_NAME_QUALIFIED, T_NAME_RELATIVE, T_STRING],
                true,
            )) {
                if (in_array(
                    $previousType,
                    [
                        T_OBJECT_OPERATOR,
                        T_NULLSAFE_OBJECT_OPERATOR,
                        T_DOUBLE_COLON,
                        T_FUNCTION,
                        T_CONST,
                        T_AS,
                    ],
                    true,
                )) {
                    continue;
                }

                if ($next === '(' && $previousType !== T_NEW && $token[0] === T_STRING) {
                    continue;
                }

                if ($next === '(' && $previousType !== T_NEW && in_array(
                    strtolower(ltrim($token[1], '\\')),
                    get_defined_functions()['internal'],
                    true,
                )) {
                    continue;
                }

                $name   = $token[1];
                $isType = $token[0] !== T_STRING || isset($aliases[strtolower(
                    $name,
                )]) || (self::isUpper($name[0]) && $name !== strtoupper($name));

                if ($isType && ! in_array(
                    strtolower($name),
                    ['self', 'parent', 'static'],
                    true,
                )) {
                    $references[] = self::resolve($name, $namespace, $aliases);
                }
            }

            if ($token[0] === T_CONSTANT_ENCAPSED_STRING) {
                $literal = str_replace(
                    '\\\\',
                    '\\',
                    substr(
                        $token[1],
                        1,
                        -1,
                    ),
                );

                if (str_starts_with(ltrim($literal, '\\'), 'Bugo\\SCSS\\')) {
                    $references[] = ltrim($literal, '\\');
                }
            }

            if ($token[0] === T_DOC_COMMENT) {
                foreach (explode("\n", $token[1]) as $line) {
                    $line = trim($line, " \t\r/*");

                    if (! str_starts_with($line, '@') && ! str_contains(
                        $line,
                        ':',
                    ) && ! str_contains($line, '\\')) {
                        continue;
                    }

                    foreach (self::names(self::typeText($line)) as $name) {
                        if (isset($docAliases[$name]) || in_array(
                            strtolower($name),
                            ['self', 'static', 'parent'],
                            true,
                        )) {
                            continue;
                        }

                        if (str_contains($name, '\\') || self::isUpper($name[0])) {
                            $references[] = self::resolve($name, $namespace, $aliases);
                        }
                    }
                }
            }
        }

        return array_values(array_unique(array_filter($references, static fn(string $name): bool
            => ! in_array(
                $name,
                self::NATIVE_TYPES,
                true,
            ))));
    }

    /** @param array<string, string> $classMap */
    public static function violations(string $source, array $classMap): array
    {
        return array_values(array_filter(self::dependencies(
            $source,
            $classMap,
        ), static fn(string $name): bool => ! isset($classMap[$name])), );
    }

    private static function imports(array $tokens): array
    {
        if (isset($tokens[0]) && is_array($tokens[0]) && in_array(
            $tokens[0][0],
            [T_FUNCTION, T_CONST],
            true,
        )) {
            return [];
        }

        $prefix = '';
        $parts  = [];
        $part   = [];

        foreach ($tokens as $token) {
            if ($token === '{') {
                $prefix = implode('', array_map(self::text(...), $part));
                $part   = [];
            } elseif ($token === ',' || $token === '}') {
                if ($part !== []) {
                    $parts[] = [$prefix, $part];
                    $part    = [];
                }
            } else {
                $part[] = $token;
            }
        }

        if ($part !== []) {
            $parts[] = [$prefix, $part];
        }

        $imports = [];

        foreach ($parts as [$group, $tokens]) {
            if (is_array($tokens[0]) && in_array(
                $tokens[0][0],
                [T_FUNCTION, T_CONST],
                true,
            )) {
                continue;
            }

            $name  = $group;
            $alias = null;

            foreach ($tokens as $index => $token) {
                if (is_array($token) && $token[0] === T_AS) {
                    $alias = self::text($tokens[$index + 1]);

                    break;
                }

                $name .= self::text($token);
            }

            $segments  = explode('\\', trim($name, '\\'));
            $imports[] = [trim($name, '\\'), $alias ?? $segments[count($segments) - 1]];
        }

        return $imports;
    }

    private static function resolve(string $name, string $namespace, array $aliases): string
    {
        if ($name[0] === '\\') {
            return ltrim($name, '\\');
        }

        if (str_starts_with($name, 'namespace\\')) {
            return $namespace . '\\' . substr($name, 10);
        }

        $parts = explode('\\', $name);
        $alias = $aliases[strtolower($parts[0])] ?? null;

        if ($alias !== null) {
            $parts[0] = $alias;

            return implode('\\', $parts);
        }

        if (in_array($name, self::NATIVE_TYPES, true)) {
            return $name;
        }

        return $namespace === '' ? $name : $namespace . '\\' . $name;
    }

    private static function names(string $text): array
    {
        $names = [];
        $name  = '';

        for ($index = 0; $index < strlen($text); $index++) {
            $char = $text[$index];

            if (
                (
                    $char >= 'a'
                    && $char <= 'z'
                )
                || (
                    $char >= 'A'
                    && $char <= 'Z'
                )
                || (
                    $char >= '0'
                    && $char <= '9'
                )
                || $char === '_'
                || $char === '\\'
            ) {
                $name .= $char;
            } elseif ($name !== '') {
                $names[] = $name;
                $name    = '';
            }
        }

        if ($name !== '') {
            $names[] = $name;
        }

        return $names;
    }

    private static function typeText(string $line): string
    {
        foreach ([
            '@param ',
            '@return ',
            '@var ',
            '@throws ',
            '@extends ',
            '@implements ',
        ] as $tag) {
            if (! str_starts_with($line, $tag)) {
                continue;
            }

            $text  = trim(substr($line, strlen($tag)));
            $depth = 0;

            for ($index = 0; $index < strlen($text); $index++) {
                $char = $text[$index];

                if (in_array(
                    $char,
                    ['<', '{', '('],
                    true,
                )) {
                    $depth++;
                } elseif (in_array(
                    $char,
                    ['>', '}', ')'],
                    true,
                )) {
                    $depth--;
                } elseif (($char === ' ' || $char === "\t") && $depth === 0) {
                    $next = ltrim(substr($text, $index));

                    if (in_array(
                        $text[$index - 1] ?? '',
                        ['|', '&'],
                        true,
                    ) || in_array(
                        $next[0] ?? '',
                        ['|', '&'],
                        true,
                    )) {
                        continue;
                    }

                    return substr($text, 0, $index);
                }
            }

            return $text;
        }

        return $line;
    }

    private static function isNamespace(string $name, array $classMap): bool
    {
        foreach (array_keys($classMap) as $class) {
            if (str_starts_with($class, $name . '\\')) {
                return true;
            }
        }

        return false;
    }

    private static function isUpper(string $char): bool
    {
        return $char >= 'A' && $char <= 'Z';
    }

    private static function text(array|string $token): string
    {
        return is_array($token) ? $token[1] : $token;
    }
}
