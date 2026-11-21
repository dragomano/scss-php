<?php

declare(strict_types=1);

namespace Bugo\SCSS\Output;

final class OpaqueCssFragment
{
    public const START = "\x1E";

    public const END = "\x1F";

    public static function wrap(string $css): string
    {
        return $css === '' ? '' : self::START . $css . self::END;
    }
}
