<?php

declare(strict_types=1);

namespace Bugo\SCSS\Builtins\Color\Support;

use function abs;
use function round;

final class ColorCssChannels
{
    private const float CANONICAL_EPSILON = 0.00000000001;

    public static function isOutOfPercentageRange(float ...$channels): bool
    {
        foreach ($channels as $channel) {
            if ($channel < 0.0 || $channel > 100.0) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param array{0: float, 1: float, 2: float} $channels
     * @return array{0: float, 1: float, 2: float}
     */
    public static function rgbPercentages(array $channels): array
    {
        return [
            $channels[0] * 100.0 / 255.0,
            $channels[1] * 100.0 / 255.0,
            $channels[2] * 100.0 / 255.0,
        ];
    }

    /** @param array{0: float, 1: float, 2: float} $channels */
    public static function hasCanonicalIntegralBytes(array $channels): bool
    {
        foreach ($channels as $channel) {
            if (! self::withinCanonicalPrecision($channel, round($channel))) {
                return false;
            }
        }

        return true;
    }

    public static function isOutsideCanonicalRgbRange(float ...$channels): bool
    {
        foreach ($channels as $channel) {
            if (
                ($channel < 0.0
                    && ! self::withinCanonicalPrecision($channel, 0.0))
                || (
                    $channel > 255.0
                    && ! self::withinCanonicalPrecision($channel, 255.0)
                )
            ) {
                return true;
            }
        }

        return false;
    }

    private static function withinCanonicalPrecision(float $left, float $right): bool
    {
        return abs($left - $right) < self::CANONICAL_EPSILON;
    }
}
