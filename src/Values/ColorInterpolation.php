<?php

declare(strict_types=1);

namespace Bugo\SCSS\Values;

use function fdiv;

final class ColorInterpolation
{
    /**
     * @param array{0: ?float, 1: ?float, 2: ?float} $first
     * @param array{0: ?float, 1: ?float, 2: ?float} $second
     * @return array{array{0: ?float, 1: ?float, 2: ?float}, ?float}
     */
    public static function interpolate(
        array $first,
        ?float $firstAlpha,
        array $second,
        ?float $secondAlpha,
        ?int $hueIndex,
        ?string $hueMethod,
        float $weight,
    ): array {
        $alpha1           = $firstAlpha ?? $secondAlpha ?? 0.0;
        $alpha2           = $secondAlpha ?? $firstAlpha ?? 0.0;
        $firstMultiplier  = ($firstAlpha ?? 1.0) * $weight;
        $secondMultiplier = ($secondAlpha ?? 1.0) * (1.0 - $weight);

        $alpha = $firstAlpha === null && $secondAlpha === null
            ? null
            : $alpha1 * $weight + $alpha2 * (1.0 - $weight);

        $result = [];

        for ($i = 0; $i < 3; $i++) {
            $value1 = $first[$i] ?? $second[$i];
            $value2 = $second[$i] ?? $first[$i];

            $result[$i] = $value1 === null || $value2 === null
                ? null
                : ($i === $hueIndex
                    ? self::hue($value1, $value2, $hueMethod, $weight)
                    : fdiv(
                        $value1 * $firstMultiplier + $value2 * $secondMultiplier,
                        $alpha ?? 1.0,
                    ));
        }

        return [[$result[0], $result[1], $result[2]], $alpha];
    }

    private static function hue(
        float $hue1,
        float $hue2,
        ?string $method,
        float $weight,
    ): float {
        switch ($method) {
            case 'longer':
                $delta = $hue2 - $hue1;

                if ($delta > 0.0 && $delta < 180.0) {
                    $hue2 += 360.0;
                } elseif ($delta > -180.0 && $delta <= 0.0) {
                    $hue1 += 360.0;
                }

                break;

            case 'increasing':
                if ($hue2 < $hue1) {
                    $hue2 += 360.0;
                }

                break;

            case 'decreasing':
                if ($hue1 < $hue2) {
                    $hue1 += 360.0;
                }

                break;

            default:
                $delta = $hue2 - $hue1;

                if ($delta > 180.0) {
                    $hue1 += 360.0;
                } elseif ($delta < -180.0) {
                    $hue2 += 360.0;
                }
        }

        return $hue1 * $weight + $hue2 * (1.0 - $weight);
    }
}
