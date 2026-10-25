<?php

declare(strict_types=1);

namespace Bugo\SCSS\Builtins\Color\Support;

use Bugo\SCSS\Builtins\Color\Conversion\DartColorMath;

use function abs;
use function round;

/**
 * @phpstan-import-type ChannelVector from DartColorMath
 * @psalm-import-type ChannelVector from DartColorMath
 */
final class ColorCssChannels
{
    private const CANONICAL_EPSILON = 0.00000000001;

    /**
     * @param ChannelVector $channels
     * @return ChannelVector
     */
    public static function normalizeNearZero(array $channels): array
    {
        foreach ($channels as $index => $channel) {
            if ($channel !== null && abs($channel) < 0.000000000001) {
                $channels[$index] = 0.0;
            }
        }

        return $channels;
    }

    public static function isOutOfByteRange(float ...$channels): bool
    {
        foreach ($channels as $channel) {
            if ($channel < 0.0 || $channel > 255.0) {
                return true;
            }
        }

        return false;
    }

    public static function isOutOfPercentageRange(float ...$channels): bool
    {
        foreach ($channels as $channel) {
            if ($channel < 0.0 || $channel > 100.0) {
                return true;
            }
        }

        return false;
    }

    public static function isOutOfLightnessRange(string $space, ?float $lightness): bool
    {
        if ($lightness === null) {
            return false;
        }

        $limit = $space === 'oklab' || $space === 'oklch' ? 1.0 : 100.0;

        return $lightness < -$limit * 0.000000001
            || $lightness > $limit + $limit * 0.000000001;
    }

    /** @param ChannelVector $channels */
    public static function hasFuzzyIntegralBytes(array $channels, DartColorMath $math): bool
    {
        foreach ($channels as $channel) {
            if ($channel === null || ! $math->fuzzyIsInt($channel)) {
                return false;
            }
        }

        return true;
    }

    /** @param ChannelVector $channels */
    public static function hasBoundaryBytes(array $channels): bool
    {
        foreach ($channels as $channel) {
            if (! ($channel === 0.0 || $channel === 255.0)) {
                return false;
            }
        }

        return true;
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
                ($channel < 0.0 && ! self::withinCanonicalPrecision($channel, 0.0))
                || ($channel > 255.0 && ! self::withinCanonicalPrecision($channel, 255.0))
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
