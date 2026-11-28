<?php

declare(strict_types=1);

namespace Bugo\SCSS\Values;

use Bugo\SCSS\Exceptions\DivisionByZeroException;
use Bugo\SCSS\Exceptions\IncompatibleUnitsException;
use Bugo\SCSS\Utils\UnitConverter;
use LogicException;

use function fdiv;
use function floor;
use function fmod;
use function is_infinite;

final class NumberArithmetic
{
    public static function applyOperator(
        SassNumber $left,
        string $operator,
        SassNumber $right,
        bool $insideCalc = false,
        bool $isLiteral = true,
    ): SassNumber {
        [$value, $unit] = self::calculate(
            $left->value,
            $left->unit,
            $operator,
            $right->value,
            $right->unit,
            $insideCalc,
        );

        return new SassNumber($value, $unit, $isLiteral);
    }

    public static function negate(SassNumber $number): SassNumber
    {
        return new SassNumber(-$number->value, $number->unit);
    }

    /** @return array{float, ?string} */
    public static function calculate(
        int|float $leftValue,
        ?string $leftUnit,
        string $operator,
        int|float $rightValue,
        ?string $rightUnit,
        bool $insideCalc = false,
    ): array {
        if ($operator === '+' || $operator === '-') {
            self::requireCompatibleUnits($leftValue, $leftUnit, $rightValue, $rightUnit);

            $rightValue = UnitConverter::convert((float) $rightValue, $rightUnit, $leftUnit);

            return [
                $operator === '+'
                    ? (float) $leftValue + $rightValue
                    : (float) $leftValue - $rightValue,
                $leftUnit ?? $rightUnit,
            ];
        }

        if ($operator === '*') {
            [$unit, $factor] = UnitConverter::multiplyWithConversion($leftUnit, $rightUnit);

            return [(float) $leftValue * (float) $rightValue * $factor, $unit];
        }

        if ($operator === '%') {
            if ((float) $rightValue === 0.0) {
                if (! $insideCalc) {
                    throw new DivisionByZeroException();
                }

                return [
                    self::calculationModulo(
                        (float) $leftValue,
                        (float) $rightValue,
                    ), $leftUnit ?? $rightUnit,
                ];
            }

            self::requireCompatibleUnits($leftValue, $leftUnit, $rightValue, $rightUnit);

            $rightValue = UnitConverter::convert((float) $rightValue, $rightUnit, $leftUnit);

            return [
                self::calculationModulo((float) $leftValue, $rightValue),
                $leftUnit ?? $rightUnit,
            ];
        }

        if ($operator !== '/') {
            throw new LogicException('Unsupported numeric operator: ' . $operator);
        }

        if ((float) $rightValue === 0.0 && ! $insideCalc) {
            throw new DivisionByZeroException();
        }

        [$unit, $factor] = UnitConverter::divideWithConversion($leftUnit, $rightUnit);

        return [
            (float) $rightValue === 0.0
                ? fdiv((float) $leftValue * $factor, (float) $rightValue)
                : (float) $leftValue / (float) $rightValue * $factor,
            $unit,
        ];
    }

    public static function calculationModulo(float $left, float $right): float
    {
        if ($right === 0.0 || is_infinite($left)) {
            return fdiv(0.0, 0.0);
        }

        if (is_infinite($right)) {
            return self::isNegative($left) === self::isNegative($right)
                ? $left
                : fdiv(0.0, 0.0);
        }

        return $left - $right * floor($left / $right);
    }

    public static function calculationRemainder(float $left, float $right): float
    {
        if ($right === 0.0) {
            return fdiv(0.0, 0.0);
        }

        if (is_infinite($right)) {
            return is_infinite($left) && ($left >= 0) === ($right >= 0)
                ? fdiv(0.0, 0.0)
                : $left;
        }

        $result = fmod($left, $right);

        return $result === 0.0
            ? self::signedZero(self::isNegative($left) !== self::isNegative($right))
            : $result;
    }

    /**
     * IEEE-754 signed zero, derived at runtime: OPcache folds `$x ? -0.0 : 0.0`
     * into a lone -0.0 because the two zeros compare equal as floats.
     */
    public static function signedZero(bool $negative): float
    {
        return 0.0 * ($negative ? -1.0 : 1.0);
    }

    private static function requireCompatibleUnits(
        int|float $left,
        ?string $leftUnit,
        int|float $right,
        ?string $rightUnit,
    ): void {
        if (! UnitConverter::compatible($leftUnit, $rightUnit)) {
            throw IncompatibleUnitsException::forNumbers(
                new SassNumber($left, $leftUnit),
                new SassNumber($right, $rightUnit),
            );
        }
    }

    private static function isNegative(float $value): bool
    {
        return $value < 0.0 || fdiv(1.0, $value) < 0.0;
    }
}
