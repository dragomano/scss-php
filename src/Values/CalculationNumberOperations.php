<?php

declare(strict_types=1);

namespace Bugo\SCSS\Values;

use Bugo\SCSS\Exceptions\InvalidCssValueException;
use Bugo\SCSS\Utils\UnitConverter;

use function acos;
use function asin;
use function atan;
use function atan2;
use function ceil;
use function cos;
use function count;
use function deg2rad;
use function fdiv;
use function floor;
use function fmod;
use function is_finite;
use function is_infinite;
use function is_nan;
use function log;
use function rad2deg;
use function round;
use function sin;
use function sqrt;
use function strtolower;
use function tan;
use function trim;

use const M_E;
use const M_PI;
use const PHP_INT_MAX;
use const PHP_INT_MIN;

/**
 * @phpstan-type NumberOperand array{int|float, ?string}
 * @psalm-type NumberOperand = array{int|float, ?string}
 */
final class CalculationNumberOperations
{
    public const array ROUNDING_STRATEGIES = ['nearest', 'up', 'down', 'to-zero'];

    /**
     * @param NumberOperand|null $step
     * @return NumberOperand|null
     */
    public static function round(
        int|float $value,
        ?string $unit,
        ?array $step = null,
        string $strategy = 'nearest',
    ): ?array {
        $value = (float) $value;

        if ($step === null) {
            return self::roundInteger($value, $unit);
        }

        [$stepValue, $stepUnit] = $step;

        $stepValue = (float) $stepValue;

        if (! UnitConverter::compatible($unit, $stepUnit)) {
            return null;
        }

        if (
            is_nan($value)
            || is_nan($stepValue)
            || $stepValue === 0.0
            || (
                is_infinite($value)
                && is_infinite($stepValue)
            )
        ) {
            return [fdiv(0.0, 0.0), $unit ?? $stepUnit];
        }

        if (is_infinite($stepValue)) {
            if ($value === 0.0) {
                return [$value, $unit ?? $stepUnit];
            }

            return match ($strategy) {
                'up'    => $value > 0
                    ? [fdiv(1.0, 0.0), $unit]
                    : [NumberArithmetic::signedZero(true), $unit],
                'down'  => $value < 0
                    ? [fdiv(-1.0, 0.0), $unit]
                    : [0.0, $unit],
                default => [NumberArithmetic::signedZero($value < 0), $unit ?? $stepUnit],
            };
        }

        if (is_infinite($value)) {
            return [$value, $unit];
        }

        $convertedStep  = UnitConverter::convert($stepValue, $stepUnit, $unit);
        $scaled         = fdiv($value, $convertedStep);
        $isNegativeStep = $convertedStep < 0;

        $rounded = match ($strategy) {
            'up'      => $isNegativeStep ? floor($scaled) : ceil($scaled),
            'down'    => $isNegativeStep ? ceil($scaled) : floor($scaled),
            'to-zero' => $isNegativeStep
                ? ($scaled < 0 ? floor($scaled) : ceil($scaled))
                : ($scaled < 0 ? ceil($scaled) : floor($scaled)),
            default   => round($scaled),
        };

        return [(float) self::roundedInteger($rounded) * $convertedStep, $unit ?? $stepUnit];
    }

    /** @return NumberOperand */
    public static function roundInteger(int|float $value, ?string $unit): array
    {
        return [self::roundedInteger(round((float) $value)), $unit];
    }

    /**
     * @param NumberOperand $minimum
     * @param NumberOperand $number
     * @param NumberOperand $maximum
     * @return NumberOperand|null
     */
    public static function clamp(array $minimum, array $number, array $maximum): ?array
    {
        $operands = self::clampOperands($minimum, $number, $maximum);

        if ($operands === null) {
            return null;
        }

        [$minValue, $value, $maxValue] = $operands;

        if (NumberComparison::compare($value, '<=', $minValue)) {
            return $minimum;
        }

        return NumberComparison::compare($value, '>=', $maxValue) ? $maximum : $number;
    }

    /**
     * @param NumberOperand $minimum
     * @param NumberOperand $number
     * @param NumberOperand $maximum
     * @return NumberOperand|null
     */
    public static function clampMath(array $minimum, array $number, array $maximum): ?array
    {
        $operands = self::clampOperands($minimum, $number, $maximum);

        if ($operands === null) {
            return null;
        }

        [$minValue, $value, $maxValue] = $operands;

        if (
            NumberComparison::compare($minValue, '>=', $maxValue)
            || NumberComparison::compare($minValue, '>=', $value)
        ) {
            return $minimum;
        }

        return NumberComparison::compare($value, '>=', $maxValue) ? $maximum : $number;
    }

    /**
     * @param 'sin'|'cos'|'tan' $name
     * @param int|float $number
     * @param string|null $unit
     * @return NumberOperand|null
     */
    public static function trigonometric(string $name, int|float $number, ?string $unit): ?array
    {
        $radians = match ($unit) {
            null,
            '',
            'rad'   => (float) $number,
            'deg'   => deg2rad((float) $number),
            'turn'  => ((float) $number) * 2.0 * M_PI,
            'grad'  => ((float) $number) * (M_PI / 200.0),
            default => null,
        };

        if ($radians === null) {
            return null;
        }

        return [match ($name) {
            'sin' => sin($radians),
            'cos' => cos($radians),
            'tan' => tan($radians),
        }, null];
    }

    /**
     * @param 'asin'|'acos'|'atan' $name
     * @param int|float $number
     * @return NumberOperand
     */
    public static function inverseTrigonometric(string $name, int|float $number): array
    {
        $radians = match ($name) {
            'asin' => asin((float) $number),
            'acos' => acos((float) $number),
            'atan' => atan((float) $number),
        };

        return [rad2deg($radians), 'deg'];
    }

    /**
     * @param NumberOperand $y
     * @param NumberOperand $x
     * @return NumberOperand|null
     */
    public static function atan2(array $y, array $x): ?array
    {
        $yUnit = $y[1] === '' ? null : $y[1];
        $xUnit = $x[1] === '' ? null : $x[1];

        if (
            ($yUnit === null) !== ($xUnit === null)
            || ! UnitConverter::compatible($yUnit, $xUnit)
        ) {
            return null;
        }

        $divisor = UnitConverter::convert((float) $x[0], $xUnit, $yUnit);

        return [rad2deg(atan2((float) $y[0], $divisor)), 'deg'];
    }

    /**
     * @param non-empty-list<NumberOperand> $numbers
     * @return NumberOperand|null
     */
    public static function hypot(array $numbers): ?array
    {
        $unit = $numbers[0][1];

        if ($unit === '%') {
            return null;
        }

        foreach ($numbers as $number) {
            if (! UnitConverter::compatible($unit, $number[1])) {
                return null;
            }
        }

        $sum = 0.0;

        foreach ($numbers as [$value, $numberUnit]) {
            $value = UnitConverter::convert((float) $value, $numberUnit, $unit);
            $sum  += $value * $value;
        }

        return [sqrt($sum), $unit];
    }

    /**
     * @param non-empty-list<NumberOperand> $numbers
     * @return NumberOperand|null
     */
    public static function extreme(array $numbers, bool $wantMax): ?array
    {
        $comparisonUnit = null;

        foreach ($numbers as $number) {
            if ($number[1] !== null) {
                $comparisonUnit = $number[1];

                break;
            }
        }

        $extreme      = $numbers[0];
        $extremeValue = UnitConverter::convert(
            (float) $extreme[0],
            $extreme[1],
            $comparisonUnit,
        );

        for ($index = 1; $index < count($numbers); $index++) {
            $current = $numbers[$index];

            if (! UnitConverter::potentiallyCompatible($comparisonUnit, $current[1])) {
                return null;
            }

            $currentValue = UnitConverter::convert(
                (float) $current[0],
                $current[1],
                $comparisonUnit,
            );

            if (
                ($wantMax
                    && $currentValue > $extremeValue)
                || (
                    ! $wantMax
                    && $currentValue < $extremeValue
                )
            ) {
                $extremeValue = $currentValue;
                $extreme      = $current;
            }
        }

        return [(float) $extreme[0], $extreme[1]];
    }

    public static function power(float $base, float $exponent): float
    {
        if ($base === 0.0 && $exponent < 0.0) {
            $isNegativeZero = fdiv(1.0, $base) < 0.0;

            $isOddInteger = is_finite($exponent)
                && floor($exponent) === $exponent
                && fmod($exponent, 2.0) !== 0.0;

            return fdiv($isNegativeZero && $isOddInteger ? -1.0 : 1.0, 0.0);
        }

        return $base ** $exponent;
    }

    public static function logarithm(float $number, ?float $base = null): float
    {
        if ($base === null) {
            return log($number);
        }

        return $base < 0.0 ? fdiv(0.0, 0.0) : fdiv(log($number), log($base));
    }

    public static function sign(int|float $value): float
    {
        $value = (float) $value;

        return match (true) {
            is_nan($value)          => fdiv(0.0, 0.0),
            $value > 0.0            => 1.0,
            $value < 0.0            => -1.0,
            fdiv(1.0, $value) < 0.0 => NumberArithmetic::signedZero(true),
            default                 => NumberArithmetic::signedZero(false),
        };
    }

    /** @return NumberOperand|null */
    public static function moduloRemainder(
        int|float $left,
        ?string $leftUnit,
        int|float $right,
        ?string $rightUnit,
        bool $isModulo,
    ): ?array {
        if (
            ($leftUnit === null) !== ($rightUnit === null)
            || ! UnitConverter::compatible($leftUnit, $rightUnit)
        ) {
            return null;
        }

        $right = UnitConverter::convert((float) $right, $rightUnit, $leftUnit);

        $value = $isModulo
            ? NumberArithmetic::calculationModulo((float) $left, $right)
            : NumberArithmetic::calculationRemainder((float) $left, $right);

        return [$value, $leftUnit];
    }

    public static function constant(string $name): ?float
    {
        return match (strtolower(trim($name))) {
            'pi'        => M_PI,
            'e'         => M_E,
            'infinity'  => fdiv(1.0, 0.0),
            '-infinity' => fdiv(-1.0, 0.0),
            'nan'       => fdiv(0.0, 0.0),
            default     => null,
        };
    }

    /**
     * @param NumberOperand $minimum
     * @param NumberOperand $number
     * @param NumberOperand $maximum
     * @return array{SassNumber, SassNumber, SassNumber}|null
     */
    private static function clampOperands(array $minimum, array $number, array $maximum): ?array
    {
        $minUnit   = $minimum[1] === '' ? null : $minimum[1];
        $valueUnit = $number[1]  === '' ? null : $number[1];
        $maxUnit   = $maximum[1] === '' ? null : $maximum[1];

        if (
            ($minUnit === null) !== ($valueUnit === null)
            || ($minUnit === null) !== ($maxUnit === null)
            || ! UnitConverter::compatible($minUnit, $valueUnit)
            || ! UnitConverter::compatible($minUnit, $maxUnit)
        ) {
            return null;
        }

        return [
            new SassNumber($minimum[0], $minUnit),
            new SassNumber($number[0], $valueUnit),
            new SassNumber($maximum[0], $maxUnit),
        ];
    }

    private static function roundedInteger(float $value): int
    {
        if (! is_finite($value)) {
            throw new InvalidCssValueException('Rounding requires a finite integer result.');
        }

        if ($value >= PHP_INT_MAX) {
            return PHP_INT_MAX;
        }

        if ($value <= PHP_INT_MIN) {
            return PHP_INT_MIN;
        }

        return (int) $value;
    }
}
