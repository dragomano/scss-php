<?php

declare(strict_types=1);

namespace Bugo\SCSS\Values;

use Bugo\SCSS\Exceptions\BuiltinArgumentException;

use function array_slice;
use function count;
use function implode;
use function max;
use function min;
use function ord;
use function strlen;
use function substr;

final class StringOperations
{
    public static function length(string $value): int
    {
        return count(self::characters($value));
    }

    public static function index(string $value, string $substring): ?int
    {
        $offset = self::findCharacters(self::characters($value), self::characters($substring));

        return $offset === null ? null : $offset + 1;
    }

    public static function insert(string $value, string $insert, int $index): string
    {
        $characters = self::characters($value);
        $length     = count($characters);
        $offset     = $index > 0 ? $index - 1 : ($index === 0 ? 0 : $length + $index + 1);
        $offset     = min($length, max(0, $offset));

        return implode('', array_slice($characters, 0, $offset))
            . $insert
            . implode('', array_slice($characters, $offset));
    }

    public static function slice(string $value, int $start, int $end = -1): string
    {
        $characters  = self::characters($value);
        $length      = count($characters);
        $startOffset = max(0, $start > 0 ? $start - 1 : ($start === 0 ? 0 : $length + $start));
        $endOffset   = max(0, $end >= 0 ? $end : $length + $end + 1);

        return $endOffset < $startOffset
            ? ''
            : implode('', array_slice($characters, $startOffset, $endOffset - $startOffset));
    }

    /** @return list<string> */
    public static function split(
        string $value,
        string $separator,
        ?int $limit = null,
        string $context = 'string.split',
    ): array {
        if ($limit !== null && $limit < 1) {
            throw BuiltinArgumentException::mustBePositiveInteger($context, 'limit');
        }

        if ($value === '') {
            return [];
        }

        $remaining = self::characters($value);

        if ($separator === '') {
            return $remaining;
        }

        $separatorCharacters = self::characters($separator);

        $parts   = [];
        $limit ??= count($remaining);
        $splits  = 0;

        while ($splits <= $limit && $remaining !== []) {
            if ($splits === $limit) {
                $parts[] = implode('', $remaining);

                break;
            }

            $index = self::findCharacters($remaining, $separatorCharacters);

            if ($index === null) {
                $parts[] = implode('', $remaining);

                break;
            }

            $parts[]   = implode('', array_slice($remaining, 0, $index));
            $remaining = array_slice($remaining, $index + count($separatorCharacters));

            $splits++;

            if ($remaining === []) {
                $parts[] = '';

                break;
            }
        }

        return $parts;
    }

    /** @return list<string> */
    private static function characters(string $value): array
    {
        $characters = [];
        $length     = strlen($value);

        for ($index = 0; $index < $length;) {
            $byte          = ord($value[$index]);
            $width         = $byte >= 0xF0 ? 4 : ($byte >= 0xE0 ? 3 : ($byte >= 0xC0 ? 2 : 1));
            $characters[]  = substr($value, $index, $width);
            $index        += $width;
        }

        return $characters;
    }

    /**
     * @param list<string> $haystack
     * @param list<string> $needle
     */
    private static function findCharacters(array $haystack, array $needle): ?int
    {
        if ($needle === []) {
            return 0;
        }

        foreach ($haystack as $index => $_) {
            if (array_slice(
                $haystack,
                $index,
                count($needle),
            ) === $needle) {
                return $index;
            }
        }

        return null;
    }
}
