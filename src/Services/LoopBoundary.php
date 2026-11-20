<?php

declare(strict_types=1);

namespace Bugo\SCSS\Services;

use Bugo\SCSS\Exceptions\InvalidLoopBoundaryException;
use Bugo\SCSS\Values\SassNumber;
use Bugo\SCSS\Values\SassString;
use Bugo\SCSS\Values\SassValue;

use function is_numeric;

final class LoopBoundary
{
    /** @param callable(SassValue): string $format */
    public static function requireNumber(SassValue $value, callable $format): SassNumber
    {
        if ($value instanceof SassNumber) {
            return $value;
        }

        if ($value instanceof SassString && ! $value->quoted && is_numeric($value->value)) {
            return new SassNumber((float) $value->value);
        }

        $formatted = $format($value);

        if (! is_numeric($formatted)) {
            throw new InvalidLoopBoundaryException($formatted);
        }

        return new SassNumber((float) $formatted);
    }
}
