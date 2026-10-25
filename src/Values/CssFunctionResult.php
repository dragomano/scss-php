<?php

declare(strict_types=1);

namespace Bugo\SCSS\Values;

use function implode;

final class CssFunctionResult
{
    /** @param list<string> $argumentTexts Canonical argument text, independent of output style. */
    public static function fromArgumentTexts(string $name, array $argumentTexts): SassString
    {
        return new SassString(self::compose($name, $argumentTexts));
    }

    /** @param list<string> $argumentTexts */
    public static function compose(string $name, array $argumentTexts): string
    {
        return $name . '(' . implode(', ', $argumentTexts) . ')';
    }
}
