<?php

declare(strict_types=1);

namespace Bugo\SCSS\Services;

use function str_contains;
use function strlen;

final class CssPreludeWhitespace
{
    public static function normalize(string $prelude): string
    {
        if (str_contains($prelude, "\n") || str_contains($prelude, "\r")) {
            return $prelude;
        }

        return self::collapse($prelude);
    }

    public static function collapse(string $text): string
    {
        $result  = '';
        $length  = strlen($text);
        $pending = false;

        for ($i = 0; $i < $length; $i++) {
            $char = $text[$i];

            if ($char === ' ' || $char === "\n" || $char === "\r" || $char === "\t") {
                $pending = true;

                continue;
            }

            if ($pending && $result !== '') {
                $result .= ' ';
            }

            $pending = false;
            $result .= $char;
        }

        return $result;
    }
}
