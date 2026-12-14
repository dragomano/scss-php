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
    private const array TRIGONOMETRIC = ['sin', 'cos', 'tan', 'asin', 'acos', 'atan', 'atan2'];

    private const array EXPONENTIAL = ['pow', 'sqrt', 'log'];

    private const array SCALAR = ['abs', 'min', 'max', 'hypot', 'sign', 'exp', 'mod', 'rem'];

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

        if ($value instanceof SassCalculationSequence) {
            return $this->simplifySequence($value, $allowUnitless);
        }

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

        throw new InvalidCssValueException('Unsupported calculation operand: ' . $value::class);
    }

    private function simplifySequence(
        SassCalculationSequence $value,
        bool $allowUnitless,
    ): SassValue {
        $items   = [];
        $changed = false;

        foreach ($value->items as $item) {
            $simplified = $this->isCalculationNode($item)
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

        return match (true) {
            $name === 'round' => $this->simplifyRound($value),
            $name === 'clamp' => $this->simplifyClamp($value),
            $name === 'calc-size' => $this->simplifyCalcSize($value),
            in_array($name, self::TRIGONOMETRIC, true) => $this->simplifyTrigonometric($value, $name),
            in_array($name, self::EXPONENTIAL, true) => $this->simplifyExponential($value, $name),
            in_array($name, self::SCALAR, true) => $this->simplifyScalarFunction($value, $name),
            default => $this->simplifyPlainCalc($value),
        };
    }

    private function simplifyPlainCalc(SassCalculation $value): SassValue
    {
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

        return $this->rebuild($value, [$argument]);
    }

    private function simplifyArgument(SassValue $value, bool $allowUnitless = false): SassValue
    {
        return CalculationExpressionNormalizer::normalizeOperand(
            $this->simplifyOperand($value, $allowUnitless),
        );
    }

    private function simplifyCalcSize(SassCalculation $value): SassCalculation
    {
        $this->assertArgumentCount(
            count($value->arguments),
            2,
            'calc-size() requires one or two arguments.',
        );

        [$arguments] = $this->prepareArguments($value);

        if (count($arguments) === 1 && $arguments[0] instanceof SassNumber) {
            throw new InvalidCssValueException(
                'calc-size() requires two arguments for a numeric input.',
            );
        }

        return $this->rebuild($value, $arguments);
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
            $additive  = in_array(
                $value->operator,
                [CalculationOperator::Add, CalculationOperator::Subtract],
                true,
            );

            $unitlessAllowed = $allowUnitless && ($leftUnit === null || $rightUnit === null);

            if (
                $additive
                && ! $unitlessAllowed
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
        $isExtreme = in_array($name, ['min', 'max'], true);
        $isModulo  = $name === 'mod';
        $isBinary  = $isModulo || $name === 'rem';
        $isUnary   = in_array($name, ['abs', 'sign', 'exp'], true);

        if ($count === 0 || ($isUnary && $count !== 1) || ($isBinary && $count > 2)) {
            throw new InvalidCssValueException('Invalid argument count for ' . $name . '().');
        }

        [$arguments, $numbers] = $this->prepareArguments($value, $isExtreme || $name === 'abs');

        if ($isBinary && $count === 1 && $numbers !== []) {
            throw new InvalidCssValueException(
                $name . '() requires exactly two numeric arguments.',
            );
        }

        if ($isExtreme && $numbers !== [] && count($numbers) === $count) {
            $extreme = $this->resolveExtreme($numbers, $name === 'max');

            if ($extreme !== null) {
                return $extreme;
            }
        }

        if ($name === 'exp' && isset($numbers[0]) && $numbers[0]->unit !== null) {
            throw new InvalidCssValueException('exp() requires a unitless number.');
        }

        if ($name === 'hypot' || $isBinary || $isExtreme) {
            $this->validateNumericArguments($numbers, ! $isExtreme);
        }

        $result = $numbers !== [] && count($numbers) === $count
            ? $this->calculateScalar($name, $numbers, $isModulo)
            : null;

        return $result !== null
            ? new SassNumber(...$result)
            : $this->rebuild($value, $arguments);
    }

    /** @param non-empty-list<SassNumber> $numbers */
    private function resolveExtreme(array $numbers, bool $max): ?SassNumber
    {
        $extreme = $numbers[0];

        foreach ($numbers as $number) {
            $result = CalculationNumberOperations::extreme(
                [self::pair($extreme), self::pair($number)],
                $max,
            );

            if ($result === null || ! UnitConverter::compatible(
                $extreme->unit,
                $number->unit,
            )) {
                return null;
            }

            $extreme = new SassNumber(...$result);
        }

        return $extreme;
    }

    /**
     * @param non-empty-list<SassNumber> $numbers
     * @return array{float|int, string|null}|null
     */
    private function calculateScalar(string $name, array $numbers, bool $isModulo): ?array
    {
        $first = $numbers[0];

        return match ($name) {
            'abs'       => [abs($first->value), $first->unit],
            'sign'      => $this->isUndeterminedPercentSign($first)
                ? null
                : [CalculationNumberOperations::sign($first->value), $first->unit],
            'exp'       => [exp($first->value), null],
            'hypot'     => CalculationNumberOperations::hypot([
                self::pair($first),
                ...array_map(self::pair(...), array_slice($numbers, 1)),
            ]),
            'mod', 'rem' => CalculationNumberOperations::moduloRemainder(
                $first->value,
                $first->unit,
                $numbers[1]->value,
                $numbers[1]->unit,
                $isModulo,
            ),
            default     => null,
        };
    }

    private function isUndeterminedPercentSign(SassNumber $number): bool
    {
        return $number->unit === '%'
            && $number->value != 0
            && ! is_nan((float) $number->value);
    }

    private function simplifyRound(SassCalculation $value): SassValue
    {
        $count = count($value->arguments);

        $this->assertArgumentCount(
            $count,
            3,
            'round() requires between one and three arguments.',
        );

        [$arguments] = $this->prepareArguments($value, true);

        $deferred = $this->rebuild($value, $arguments);
        $first    = $arguments[0];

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
                self::pair($step),
                $strategy ?? 'nearest',
            );
        }

        return $result === null ? $deferred : new SassNumber(...$result);
    }

    private function simplifyClamp(SassCalculation $value): SassValue
    {
        $count = count($value->arguments);

        $this->assertArgumentCount($count, 3, 'clamp() requires three arguments.');

        [$arguments, $numbers] = $this->prepareArguments($value);

        if ($count < 3 && count($numbers) === $count) {
            throw new InvalidCssValueException('clamp() requires three numeric arguments.');
        }

        $this->validateNumericArguments($numbers, count($numbers) !== 3);

        if (count($numbers) === 3) {
            $result = CalculationNumberOperations::clamp(
                self::pair($numbers[0]),
                self::pair($numbers[1]),
                self::pair($numbers[2]),
            );

            if ($result !== null) {
                return new SassNumber(...$result);
            }
        }

        return $this->rebuild($value, $arguments);
    }

    private function simplifyTrigonometric(SassCalculation $value, string $name): SassValue
    {
        $count    = count($value->arguments);
        $isBinary = $name === 'atan2';

        $this->assertArgumentCount(
            $count,
            $isBinary ? 2 : 1,
            'Invalid argument count for ' . $name . '().',
        );

        [$arguments, $numbers] = $this->prepareArguments($value);

        if ($isBinary) {
            if ($count === 1 && $numbers !== []) {
                throw new InvalidCssValueException('atan2() requires two numeric arguments.');
            }

            $this->validateNumericArguments($numbers, true);
        }

        $result = $numbers !== [] && count($numbers) === $count
            ? $this->calculateTrigonometric($name, $numbers)
            : null;

        return $result !== null
            ? new SassNumber(...$result)
            : $this->rebuild($value, $arguments);
    }

    /**
     * @param non-empty-list<SassNumber> $numbers
     * @return array{float|int, string|null}|null
     */
    private function calculateTrigonometric(string $name, array $numbers): ?array
    {
        $number = $numbers[0];

        if (in_array($name, ['sin', 'cos', 'tan'], true)) {
            return CalculationNumberOperations::trigonometric(
                $name,
                $number->value,
                $number->unit,
            )
                ?? throw new InvalidCssValueException(
                    $name . '() requires a unitless number or an angle.',
                );
        }

        if (in_array($name, ['asin', 'acos', 'atan'], true)) {
            if ($number->unit !== null) {
                throw new InvalidCssValueException($name . '() requires a unitless number.');
            }

            return CalculationNumberOperations::inverseTrigonometric($name, $number->value);
        }

        if (count($numbers) === 2 && $number->unit !== '%' && $numbers[1]->unit !== '%') {
            return CalculationNumberOperations::atan2(
                self::pair($number),
                self::pair($numbers[1]),
            );
        }

        return null;
    }

    private function simplifyExponential(SassCalculation $value, string $name): SassValue
    {
        $count = count($value->arguments);

        $this->assertArgumentCount(
            $count,
            $name === 'sqrt' ? 1 : 2,
            'Invalid argument count for ' . $name . '().',
        );

        [$arguments, $numbers] = $this->prepareArguments($value, false, $name);

        if (count($numbers) !== $count) {
            return $this->rebuild($value, $arguments);
        }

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

            $result = CalculationNumberOperations::power($number->value, $numbers[1]->value);
        } elseif ($name === 'log') {
            $result = CalculationNumberOperations::logarithm(
                $number->value,
                ($numbers[1] ?? null)?->value,
            );
        } else {
            $result = sqrt($number->value);
        }

        return new SassNumber($result);
    }

    /**
     * Simplifies every argument of the calculation and collects the numeric ones.
     * Empty units are normalized to "no unit".
     *
     * @param string|null $normalizeFor when set, arguments are normalized for this function
     *                                  instead of the generic operand normalization
     * @return array{list<SassValue>, list<SassNumber>}
     */
    private function prepareArguments(
        SassCalculation $value,
        bool $allowUnitless = false,
        ?string $normalizeFor = null,
    ): array {
        $arguments = [];
        $numbers   = [];

        foreach ($value->arguments as $argument) {
            $argument = $normalizeFor === null
                ? $this->simplifyArgument($argument, $allowUnitless)
                : CalculationExpressionNormalizer::normalizeArgument(
                    $this->simplifyOperand($argument),
                    $normalizeFor,
                );

            if ($argument instanceof SassNumber) {
                if ($argument->unit === '') {
                    $argument = new SassNumber($argument->value);
                }

                $numbers[] = $argument;
            }

            $arguments[] = $argument;
        }

        return [$arguments, $numbers];
    }

    /** @param list<SassValue> $arguments */
    private function rebuild(SassCalculation $value, array $arguments): SassCalculation
    {
        return $arguments === $value->arguments
            ? $value
            : new SassCalculation($value->name, $arguments);
    }

    private function assertArgumentCount(int $count, int $max, string $message): void
    {
        if ($count === 0 || $count > $max) {
            throw new InvalidCssValueException($message);
        }
    }

    private function isCalculationNode(SassValue $value): bool
    {
        return $value instanceof SassCalculation
            || $value instanceof SassCalculationOperation
            || $value instanceof SassCalculationGroup
            || $value instanceof SassCalculationSequence;
    }

    /** @return array{float|int, string|null} */
    private static function pair(SassNumber $number): array
    {
        return [$number->value, $number->unit];
    }

    /** @param list<SassNumber> $numbers */
    private function validateNumericArguments(array $numbers, bool $requireCssUnits): void
    {
        foreach ($numbers as $index => $left) {
            if ($requireCssUnits && ! UnitConverter::isSimpleUnit($left->unit)) {
                throw new InvalidCssValueException(
                    'Compound units are not supported by this calculation function.',
                );
            }

            foreach (array_slice($numbers, $index + 1) as $right) {
                if (! UnitConverter::possiblyCompatibleInCalculation(
                    $left->unit,
                    $right->unit,
                )) {
                    throw IncompatibleUnitsException::forNumbers($left, $right);
                }
            }
        }
    }
}
