<?php

declare(strict_types=1);

namespace Bugo\SCSS\Values;

final class Truthiness
{
    public static function isTruthy(SassValue $value): bool
    {
        return ! $value instanceof SassNull
            && (! $value instanceof SassBoolean || $value->value);
    }
}
