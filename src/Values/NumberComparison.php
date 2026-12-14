<?php

declare(strict_types=1);

namespace Bugo\SCSS\Values;

use Bugo\SCSS\Exceptions\IncompatibleUnitsException;
use Bugo\SCSS\Utils\UnitConverter;

use function abs;
use function floor;
use function round;

final class NumberComparison
{
    private const float EPSILON = 0.00000000001;

    private const float INVERSE_EPSILON = 100000000000.0;

    public static function isNegativeBeyondPrecision(float $value): bool
    {
        return $value < 0 && ! self::withinPrecision($value, 0.0);
    }

    public static function isIntegerWithinPrecision(float $value): bool
    {
        return self::withinPrecision($value, round($value));
    }

    public static function equals(
        SassNumber $left,
        SassNumber $right,
        EqualityProfile $profile,
    ): bool {
        if (
            $profile === EqualityProfile::MapKey
            || (
                $profile === EqualityProfile::ListIndex
                && $left->unit === $right->unit
            )
        ) {
            return (float) $left->value === (float) $right->value
                && $left->unit === $right->unit;
        }

        if (
            $left->unit !== $right->unit
            && (
                $left->unit === null
                || $right->unit === null
                || ! UnitConverter::compatible($left->unit, $right->unit)
            )
        ) {
            return false;
        }

        $leftValue  = (float) $left->value;
        $rightValue = (float) $right->value;

        if ($profile === EqualityProfile::Comparison) {
            $leftValue  = self::normalizePrecision($leftValue);
            $rightValue = self::normalizePrecision($rightValue);
        }

        if ($left->unit !== $right->unit) {
            $rightValue = UnitConverter::convert($rightValue, $right->unit, $left->unit);

            if ($profile === EqualityProfile::Comparison) {
                $rightValue = self::normalizePrecision($rightValue);
            }
        }

        return $leftValue === $rightValue || abs($leftValue - $rightValue) < self::EPSILON;
    }

    public static function compare(
        SassNumber $left,
        string $operator,
        SassNumber $right,
    ): bool {
        $leftValue  = self::normalizePrecision((float) $left->value);
        $rightValue = self::normalizePrecision((float) $right->value);

        if (! UnitConverter::compatible($left->unit, $right->unit)) {
            throw IncompatibleUnitsException::forNumbers($left, $right);
        }

        if ($left->unit !== $right->unit) {
            $rightValue = self::normalizePrecision(
                UnitConverter::convert(
                    $rightValue,
                    $right->unit,
                    $left->unit,
                ),
            );
        }

        return match ($operator) {
            '>='    => $leftValue >= $rightValue,
            '<='    => $leftValue <= $rightValue,
            '>'     => $leftValue > $rightValue,
            '<'     => $leftValue < $rightValue,
            default => false,
        };
    }

    private static function withinPrecision(float $left, float $right): bool
    {
        return abs($left - $right) <= self::EPSILON
            && self::precisionBucket($left) === self::precisionBucket($right);
    }

    private static function precisionBucket(float $value): float
    {
        $magnitude = abs($value * self::INVERSE_EPSILON);
        $integer   = floor($magnitude);
        $rounded   = $magnitude - $integer < 0.5 ? $integer : $integer + 1.0;

        return $value < 0 ? -$rounded : $rounded;
    }

    private static function normalizePrecision(float $value): float
    {
        return round($value, 11);
    }
}
