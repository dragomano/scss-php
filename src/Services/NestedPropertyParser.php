<?php

declare(strict_types=1);

namespace Bugo\SCSS\Services;

use function ctype_alpha;
use function ctype_digit;
use function strlen;
use function strpos;
use function substr;
use function trim;

final class NestedPropertyParser
{
    /**
     * @return array{property: string, value: ?string}|null
     */
    public static function parse(string $selector): ?array
    {
        $parsed = self::parseColonSeparatedPair($selector);

        if ($parsed === null) {
            return null;
        }

        $name  = $parsed['name'];
        $value = $parsed['value'];

        if (! self::isValidNestedPropertyName($name)) {
            return null;
        }

        if ($value === '') {
            return ['property' => $name, 'value' => null];
        }

        $colonPosition = strpos($selector, ':');

        if (
            $colonPosition !== false
            && $colonPosition + 1 < strlen($selector)
            && $selector[$colonPosition + 1] !== ' '
        ) {
            return null;
        }

        return ['property' => $name, 'value' => $value];
    }

    /**
     * @return array{name: string, value: string}|null
     */
    private static function parseColonSeparatedPair(string $input): ?array
    {
        $input = trim($input);

        if ($input === '') {
            return null;
        }

        $colonPosition = strpos($input, ':');

        if ($colonPosition === false) {
            return null;
        }

        $name  = trim(substr($input, 0, $colonPosition));
        $value = trim(substr($input, $colonPosition + 1));

        return ['name' => $name, 'value' => $value];
    }

    private static function isValidNestedPropertyName(string $name): bool
    {
        if ($name === '') {
            return false;
        }

        $length = strlen($name);
        $index  = 0;

        while ($index < $length && $name[$index] === '-') {
            $index++;
        }

        if ($index === $length) {
            return false;
        }

        $first = $name[$index];

        if ($first >= "\x80" || (! ctype_alpha($first) && $first !== '_')) {
            return false;
        }

        for ($i = $index + 1; $i < $length; $i++) {
            $char = $name[$i];

            if (
                $char >= "\x80"
                || (
                    ! ctype_alpha($char)
                    && ! ctype_digit($char)
                    && $char !== '_'
                    && $char !== '-'
                )
            ) {
                return false;
            }
        }

        return true;
    }
}
