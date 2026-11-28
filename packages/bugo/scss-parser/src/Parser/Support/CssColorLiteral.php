<?php

declare(strict_types=1);

namespace Bugo\SCSS\Parser\Support;

use function in_array;
use function str_starts_with;
use function strlen;
use function strspn;
use function strtolower;
use function substr;
use function trim;

final class CssColorLiteral
{
    public static function toHex(string $literal): ?string
    {
        $normalized = strtolower(trim($literal));
        $hex        = CssNamedColors::NAMED_HEX[$normalized] ?? $normalized;

        return str_starts_with($hex, '#') && self::isHexColorDigits(substr($hex, 1))
            ? $hex
            : null;
    }

    public static function isHexColorDigits(string $digits): bool
    {
        $length = strlen($digits);

        return in_array(
            $length,
            [3, 4, 6, 8],
            true,
        )
            && strspn($digits, '0123456789abcdefABCDEF') === $length;
    }
}
