<?php

declare(strict_types=1);

namespace Bugo\SCSS\Output;

use function str_contains;
use function str_ends_with;
use function str_starts_with;

final class ListSerializer
{
    /**
     * @param list<string> $items
     */
    public static function serialize(
        array $items,
        string $separator = 'space',
        bool $bracketed = false,
    ): string {
        return self::serializeItems(
            self::filterNullItems($items),
            $separator,
            $bracketed,
            '()',
        );
    }

    /** @param list<string> $items */
    public static function serializeCss(
        array $items,
        string $separator = 'space',
        bool $bracketed = false,
    ): string {
        return self::serializeItems(
            self::filterNullItems($items, true),
            $separator,
            $bracketed,
            '',
        );
    }

    /** @param list<string> $items */
    private static function serializeItems(
        array $items,
        string $separator,
        bool $bracketed,
        string $emptyValue,
    ): string {
        if ($items === [] && ! $bracketed) {
            return $emptyValue;
        }

        $value    = '';
        $first    = true;
        $previous = '';

        foreach ($items as $formatted) {
            if (! $first) {
                $joiner = self::resolveSeparator($separator);

                if (
                    $separator === 'space'
                    && str_ends_with($previous, '}')
                    && str_contains($previous, '#{')
                    && str_starts_with($formatted, '-')
                ) {
                    $joiner = '';
                }

                $value .= $joiner;
            }

            $value   .= $formatted;
            $first    = false;
            $previous = $formatted;
        }

        if ($bracketed) {
            return '[' . $value . ']';
        }

        return $value;
    }

    private static function resolveSeparator(string $separator): string
    {
        return match ($separator) {
            'comma' => ', ',
            'slash' => ' / ',
            default => ' ',
        };
    }

    /**
     * @param list<string> $items
     * @return list<string>
     */
    private static function filterNullItems(
        array $items,
        bool $preserveLiteralNull = false,
    ): array {
        $filtered = [];

        foreach ($items as $item) {
            if ($item === '' || (! $preserveLiteralNull && $item === 'null')) {
                continue;
            }

            $filtered[] = $item;
        }

        return $filtered;
    }
}
