<?php

declare(strict_types=1);

namespace Bugo\SCSS\Values;

use Bugo\SCSS\Exceptions\IncompatibleUnitsException;
use Bugo\SCSS\Exceptions\InvalidCssValueException;
use Bugo\SCSS\Utils\UnitConverter;

use function abs;
use function array_map;
use function array_slice;
use function count;
use function exp;
use function in_array;
use function is_nan;
use function sqrt;
use function strtolower;

final readonly class CalculationSimplifier
{
    public function simplify(
        SassCalculation|SassCalculationOperation|SassCalculationGroup|SassCalculationSequence $value,
    ): SassValue {
        return $this->simplifyOperand($value);
    }

    private function simplifyOperand(SassValue $value, bool $allowUnitless = false): SassValue
    {
        if ($value instanceof SassCalculation) {
            return $this->simplifyCalculation($value);
        }

        if ($value instanceof SassCalculationOperation) {
            return $this->simplifyOperation($value, $allowUnitless);
        }

        if ($value instanceof SassCalculationGroup) {
            $operand = $this->simplifyOperand($value->value, $allowUnitless);

            if ($operand instanceof SassNumber) {
                return $operand;
            }

            return $operand === $value->value
                ? $value
                : new SassCalculationGroup($operand, $value->parenthesized);
        }

        if (! $value instanceof SassCalculationSequence) {
            if (
                $value instanceof SassNumber
                || $value instanceof SassCssFunction
                || (
                    $value instanceof SassString
                    && ! $value->quoted
                )
            ) {
                return $value;
            }

            throw new InvalidCssValueException(
                'Unsupported calculation operand: ' . $value::class,
            );
        }

        $items   = [];
        $changed = false;

        foreach ($value->items as $item) {
            $simplified = $item instanceof SassCalculation
                || $item instanceof SassCalculationOperation
                || $item instanceof SassCalculationGroup
                || $item instanceof SassCalculationSequence
                    ? $this->simplifyOperand($item, $allowUnitless)
                    : $item;

            $items[] = $simplified;
            $changed = $changed || $simplified !== $item;
        }

        return $changed
            ? new SassCalculationSequence($items, $value->separator, $value->bracketed)
            : $value;
    }

    private function simplifyCalculation(SassCalculation $value): SassValue
    {
        $name = strtolower($value->name);

        if ($name === 'round') {
            return $this->simplifyRound($value);
        }

        if ($name === 'clamp') {
            return $this->simplifyClamp($value);
        }

        if ($name === 'calc-size') {
            return $this->simplifyCalcSize($value);
        }

        if (in_array(
            $name,
            ['sin', 'cos', 'tan', 'asin', 'acos', 'atan', 'atan2'],
            true,
        )) {
            return $this->simplifyTrigonometric($value, $name);
        }

        if (in_array(
            $name,
            ['pow', 'sqrt', 'log'],
            true,
        )) {
            return $this->simplifyExponential($value, $name);
        }

        if (in_array(
            $name,
            ['abs', 'min', 'max', 'hypot', 'sign', 'exp', 'mod', 'rem'],
            true,
        )) {
            return $this->simplifyScalarFunction($value, $name);
        }

        if (count($value->arguments) !== 1) {
            throw new InvalidCssValueException('calc() requires exactly one argument.');
        }

        $argument = $this->simplifyArgument($value->arguments[0]);

        if ($argument instanceof SassNumber) {
            return $argument;
        }

        if ($argument instanceof SassCalculation && strtolower($argument->name) !== 'calc') {
            return $argument;
        }

        return $argument === $value->arguments[0]
            ? $value
            : new SassCalculation($value->name, [$argument]);
    }

    private function simplifyArgument(SassValue $value, bool $allowUnitless = false): SassValue
    {
        return CalculationExpressionNormalizer::normalizeOperand(
            $this->simplifyOperand($value, $allowUnitless),
        );
    }

    private function simplifyCalcSize(SassCalculation $value): SassCalculation
    {
        $count = count($value->arguments);

        if ($count === 0 || $count > 2) {
            throw new InvalidCssValueException('calc-size() requires one or two arguments.');
        }

        $arguments = [];

        foreach ($value->arguments as $argument) {
            $argument = $this->simplifyArgument($argument);

            $arguments[] = $argument instanceof SassNumber && $argument->unit === ''
                ? new SassNumber($argument->value) : $argument;
        }

        if (count($arguments) === 1 && $arguments[0] instanceof SassNumber) {
            throw new InvalidCssValueException(
                'calc-size() requires two arguments for a numeric input.',
            );
        }

        return $arguments === $value->arguments
            ? $value
            : new SassCalculation($value->name, $arguments);
    }

    private function simplifyOperation(
        SassCalculationOperation $value,
        bool $allowUnitless,
    ): SassValue {
        $left  = $this->simplifyOperand($value->left, $allowUnitless);
        $right = $this->simplifyOperand($value->right, $allowUnitless);

        if ($left instanceof SassNumber && $right instanceof SassNumber) {
            $leftUnit  = $left->unit === '' ? null : $left->unit;
            $rightUnit = $right->unit === '' ? null : $right->unit;
            $additive  = $value->operator === CalculationOperator::Add || $value->operator === CalculationOperator::Subtract;

            if (
                $additive
                && ! (
                    $allowUnitless
                    && (
                        $leftUnit === null
                        || $rightUnit === null
                    )
                )
                && ! UnitConverter::possiblyCompatibleInCalculation($leftUnit, $rightUnit)
            ) {
                throw IncompatibleUnitsException::forNumbers($left, $right);
            }

            if (! $additive || UnitConverter::compatible($leftUnit, $rightUnit)) {
                [$number, $unit] = NumberArithmetic::calculate(
                    $left->value,
                    $leftUnit,
                    $value->operator->value,
                    $right->value,
                    $rightUnit,
                    true,
                );

                return new SassNumber($number, $unit);
            }
        }

        $value = $left === $value->left && $right === $value->right
            ? $value
            : new SassCalculationOperation($value->operator, $left, $right);

        return CalculationExpressionNormalizer::normalizeOperation($value);
    }

    private function simplifyScalarFunction(SassCalculation $value, string $name): SassValue
    {
        $count     = count($value->arguments);
        $isExtreme = $name              === 'min' || $name === 'max';
        $isModulo  = $name              === 'mod';
        $isBinary  = $isModulo || $name === 'rem';

        if (
            $count === 0
            || (
                in_array(
                    $name,
                    ['abs', 'sign', 'exp'],
                    true,
                )
                && $count !== 1
            )
            || (
                $isBinary
                && $count > 2
            )
        ) {
            throw new InvalidCssValueException('Invalid argument count for ' . $name . '().');
        }

        $arguments = [];
        $numbers   = [];

        foreach ($value->arguments as $argument) {
            $argument = $this->simplifyArgument($argument, $isExtreme || $name === 'abs');

            if ($argument instanceof SassNumber) {
                $argument = $argument->unit === ''
                    ? new SassNumber($argument->value)
                    : $argument;

                $numbers[] = $argument;
            }

            $arguments[] = $argument;
        }

        if ($isBinary && $count === 1 && $numbers !== []) {
            throw new InvalidCssValueException(
                $name . '() requires exactly two numeric arguments.',
            );
        }

        if ($isExtreme && count($numbers) === $count) {
            $extreme  = $numbers[0];
            $resolved = true;

            foreach ($numbers as $number) {
                $result = CalculationNumberOperations::extreme(
                    [[$extreme->value, $extreme->unit], [$number->value, $number->unit]],
                    $name === 'max',
                );

                if (
                    $result === null
                    || ! UnitConverter::compatible($extreme->unit, $number->unit)
                ) {
                    $resolved = false;

                    break;
                }

                $extreme = new SassNumber(...$result);
            }

            if ($resolved) {
                return $extreme;
            }
        }

        if ($name === 'exp' && isset($numbers[0]) && $numbers[0]->unit !== null) {
            throw new InvalidCssValueException('exp() requires a unitless number.');
        }

        if ($name === 'hypot' || $isBinary || $isExtreme) {
            $this->validateNumericArguments($numbers, ! $isExtreme);
        }

        $result = null;

        if (count($numbers) === $count) {
            $first = $numbers[0];

            $result = match ($name) {
                'abs' => [abs($first->value), $first->unit],
                'sign' => $first->unit === '%' && $first->value != 0 && ! is_nan(
                    (float) $first->value,
                )
                    ? null : [CalculationNumberOperations::sign($first->value), $first->unit],
                'exp' => [exp($first->value), null],
                'hypot' => CalculationNumberOperations::hypot([
                    [$first->value, $first->unit],
                    ...array_map(
                        static fn(SassNumber $number): array => [$number->value, $number->unit],
                        array_slice($numbers, 1),
                    ),
                ]),
                'mod', 'rem' => CalculationNumberOperations::moduloRemainder(
                    $first->value,
                    $first->unit,
                    $numbers[1]->value,
                    $numbers[1]->unit,
                    $isModulo,
                ),
                default => null,
            };
        }

        if ($result !== null) {
            return new SassNumber(...$result);
        }

        return $arguments === $value->arguments
            ? $value
            : new SassCalculation($value->name, $arguments);
    }

    private function simplifyRound(SassCalculation $value): SassValue
    {
        $count = count($value->arguments);

        if ($count === 0 || $count > 3) {
            throw new InvalidCssValueException(
                'round() requires between one and three arguments.',
            );
        }

        $arguments = [];

        foreach ($value->arguments as $argument) {
            $argument = $this->simplifyArgument($argument, true);

            $arguments[] = $argument instanceof SassNumber && $argument->unit === ''
                ? new SassNumber($argument->value) : $argument;
        }

        $deferred = $arguments === $value->arguments
            ? $value
            : new SassCalculation($value->name, $arguments);

        $first = $arguments[0];

        $strategy = $first instanceof SassString
            && in_array($first->value, CalculationNumberOperations::ROUNDING_STRATEGIES, true)
                ? $first->value
                : null;

        $hasStrategy = $strategy !== null;

        if ($count === 3 && ! $hasStrategy) {
            if ($first instanceof SassCssFunction) {
                return $deferred;
            }

            throw new InvalidCssValueException('Invalid rounding strategy.');
        }

        if ($hasStrategy && $count === 1) {
            throw new InvalidCssValueException(
                'A rounding strategy requires a number and a step.',
            );
        }

        $number = $arguments[$hasStrategy ? 1 : 0];

        if (! $number instanceof SassNumber) {
            return $deferred;
        }

        if ($hasStrategy && $count === 2) {
            throw new InvalidCssValueException('A rounding strategy requires a step.');
        }

        $step = $arguments[$hasStrategy ? 2 : 1] ?? null;

        if ($step === null) {
            $result = CalculationNumberOperations::round($number->value, $number->unit);
        } else {
            if (! $step instanceof SassNumber) {
                return $deferred;
            }

            $this->validateNumericArguments([$number, $step], true);

            $result = CalculationNumberOperations::round(
                $number->value,
                $number->unit,
                [$step->value, $step->unit],
                $strategy ?? 'nearest',
            );
        }

        return $result === null ? $deferred : new SassNumber(...$result);
    }

    private function simplifyClamp(SassCalculation $value): SassValue
    {
        $count = count($value->arguments);

        if ($count === 0 || $count > 3) {
            throw new InvalidCssValueException('clamp() requires three arguments.');
        }

        $arguments = [];
        $numbers   = [];

        foreach ($value->arguments as $argument) {
            $argument = $this->simplifyArgument($argument);

            if ($argument instanceof SassNumber) {
                $argument = $argument->unit === ''
                    ? new SassNumber($argument->value)
                    : $argument;

                $numbers[] = $argument;
            }

            $arguments[] = $argument;
        }

        if ($count < 3 && count($numbers) === $count) {
            throw new InvalidCssValueException('clamp() requires three numeric arguments.');
        }

        $this->validateNumericArguments($numbers, count($numbers) !== 3);

        if (count($numbers) === 3) {
            $result = CalculationNumberOperations::clamp(
                [$numbers[0]->value, $numbers[0]->unit],
                [$numbers[1]->value, $numbers[1]->unit],
                [$numbers[2]->value, $numbers[2]->unit],
            );

            if ($result !== null) {
                return new SassNumber(...$result);
            }
        }

        return $arguments === $value->arguments
            ? $value
            : new SassCalculation($value->name, $arguments);
    }

    private function simplifyTrigonometric(SassCalculation $value, string $name): SassValue
    {
        $count    = count($value->arguments);
        $isBinary = $name === 'atan2';

        if ($count === 0 || $count > ($isBinary ? 2 : 1)) {
            throw new InvalidCssValueException('Invalid argument count for ' . $name . '().');
        }

        $arguments = [];
        $numbers   = [];

        foreach ($value->arguments as $argument) {
            $argument = $this->simplifyArgument($argument);

            if ($argument instanceof SassNumber) {
                $argument = $argument->unit === ''
                    ? new SassNumber($argument->value)
                    : $argument;

                $numbers[] = $argument;
            }

            $arguments[] = $argument;
        }

        if ($isBinary) {
            if ($count === 1 && $numbers !== []) {
                throw new InvalidCssValueException('atan2() requires two numeric arguments.');
            }

            $this->validateNumericArguments($numbers, true);
        }

        if (count($numbers) === $count) {
            $number = $numbers[0];
            $result = null;

            if (in_array(
                $name,
                ['sin', 'cos', 'tan'],
                true,
            )) {
                $result = CalculationNumberOperations::trigonometric(
                    $name,
                    $number->value,
                    $number->unit,
                );

                if ($result === null) {
                    throw new InvalidCssValueException(
                        $name . '() requires a unitless number or an angle.',
                    );
                }
            } elseif (in_array(
                $name,
                ['asin', 'acos', 'atan'],
                true,
            )) {
                if ($number->unit !== null) {
                    throw new InvalidCssValueException(
                        $name . '() requires a unitless number.',
                    );
                }

                $result = CalculationNumberOperations::inverseTrigonometric(
                    $name,
                    $number->value,
                );
            } elseif (count(
                $numbers,
            ) === 2 && $number->unit !== '%' && $numbers[1]->unit !== '%') {
                $result = CalculationNumberOperations::atan2(
                    [$number->value, $number->unit],
                    [$numbers[1]->value, $numbers[1]->unit],
                );
            }

            if ($result !== null) {
                return new SassNumber(...$result);
            }
        }

        return $arguments === $value->arguments
            ? $value
            : new SassCalculation($value->name, $arguments);
    }

    private function simplifyExponential(SassCalculation $value, string $name): SassValue
    {
        $count = count($value->arguments);

        if ($count === 0 || $count > ($name === 'sqrt' ? 1 : 2)) {
            throw new InvalidCssValueException('Invalid argument count for ' . $name . '().');
        }

        $arguments = [];
        $numbers   = [];

        foreach ($value->arguments as $argument) {
            $argument = CalculationExpressionNormalizer::normalizeArgument(
                $this->simplifyOperand($argument),
                $name,
            );

            if ($argument instanceof SassNumber) {
                $argument = $argument->unit === ''
                    ? new SassNumber($argument->value)
                    : $argument;

                $numbers[] = $argument;
            }

            $arguments[] = $argument;
        }

        if (count($numbers) === $count) {
            foreach ($numbers as $number) {
                if ($number->unit !== null) {
                    throw new InvalidCssValueException($name . '() requires unitless numbers.');
                }
            }

            $number = $numbers[0];

            if ($name === 'pow') {
                if (count($numbers) !== 2) {
                    throw new InvalidCssValueException('pow() requires two numeric arguments.');
                }

                $result = CalculationNumberOperations::power(
                    $number->value,
                    $numbers[1]->value,
                );
            } elseif ($name === 'log') {
                $base   = $numbers[1] ?? null;
                $result = CalculationNumberOperations::logarithm($number->value, $base?->value);
            } else {
                $result = sqrt($number->value);
            }

            return new SassNumber($result);
        }

        return $arguments === $value->arguments
            ? $value
            : new SassCalculation($value->name, $arguments);
    }

    /** @param list<SassNumber> $numbers */
    private function validateNumericArguments(array $numbers, bool $requireCssUnits): void
    {
        foreach ($numbers as $index => $left) {
            if ($requireCssUnits) {
                if (! UnitConverter::isSimpleUnit($left->unit)) {
                    throw new InvalidCssValueException(
                        'Compound units are not supported by this calculation function.',
                    );
                }
            }

            foreach ($numbers as $rightIndex => $right) {
                if (
                    $rightIndex > $index
                    && ! UnitConverter::possiblyCompatibleInCalculation(
                        $left->unit,
                        $right->unit,
                    )
                ) {
                    throw IncompatibleUnitsException::forNumbers($left, $right);
                }
            }
        }
    }
}
