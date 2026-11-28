<?php

declare(strict_types=1);

namespace Bugo\SCSS\Services;

use Bugo\SCSS\Exceptions\InvalidCssValueException;
use Bugo\SCSS\Exceptions\TooManyArgumentsException;
use Bugo\SCSS\Output\CssFunctionResultBuilder;
use Bugo\SCSS\Output\ValueSerializerInterface;
use Bugo\SCSS\Values\CalculationExpressionBuilder;
use Bugo\SCSS\Values\CalculationNumberOperations;
use Bugo\SCSS\Values\CalculationOperator;
use Bugo\SCSS\Values\CalculationSimplifier;
use Bugo\SCSS\Values\SassCalculation;
use Bugo\SCSS\Values\SassCalculationGroup;
use Bugo\SCSS\Values\SassCalculationSequence;
use Bugo\SCSS\Values\SassCssFunction;
use Bugo\SCSS\Values\SassList;
use Bugo\SCSS\Values\SassNumber;
use Bugo\SCSS\Values\SassSlashOperator;
use Bugo\SCSS\Values\SassString;
use Bugo\SCSS\Values\SassValue;

use function array_map;
use function count;
use function in_array;
use function strtolower;
use function trim;

final readonly class CalculationEvaluator
{
    public function __construct(private ValueSerializerInterface $serializer) {}

    /** @param list<SassValue> $arguments */
    public function simplifyFunction(string $name, array $arguments): ?SassValue
    {
        if ($name === 'round') {
            return $this->round($arguments);
        }

        if (
            ($name === 'abs'
                && count($arguments) !== 1)
            || (
                $name === 'clamp'
                && count($arguments) !== 3
            )
            || (
                in_array(
                    $name,
                    ['min', 'max'],
                    true,
                )
                && $arguments === []
            )
        ) {
            return null;
        }

        if (
            $name === 'abs'
            && $arguments[0] instanceof SassCalculation
            && $arguments[0]->name === 'calc'
        ) {
            return new SassCssFunction($name, $arguments);
        }

        $calculation = new SassCalculation($name, array_map($this->operand(...), $arguments));
        $result      = (new CalculationSimplifier())->simplify($calculation);

        return $result instanceof SassCalculation
            ? (new CssFunctionResultBuilder($this->serializer))->prepareCalculation($result)
            : $result;
    }

    /** @param list<SassValue> $arguments */
    private function round(array $arguments): ?SassValue
    {
        if ($arguments === []) {
            return null;
        }

        foreach ($arguments as $argument) {
            if (
                $argument instanceof SassNumber
                || $argument instanceof SassCssFunction
                || $argument instanceof SassCalculation
                || $argument instanceof SassList
                || (
                    $argument instanceof SassString
                    && ! $argument->quoted
                )
            ) {
                continue;
            }

            return null;
        }

        $count = count($arguments);
        if ($count > 3) {
            throw new TooManyArgumentsException(3, $count);
        }

        $first = $arguments[0];

        $strategy = $first instanceof SassString && $count >= 2
            ? strtolower(trim($first->value))
            : '';

        $hasStrategy = in_array(
            $strategy,
            CalculationNumberOperations::ROUNDING_STRATEGIES,
            true,
        );

        $numberIndex = $hasStrategy ? 1 : 0;
        $number      = $this->number($arguments[$numberIndex]);

        if ($number === null) {
            return new SassCssFunction('round', $arguments);
        }

        $step = match (true) {
            $hasStrategy && $count === 3 => $arguments[2],
            ! $hasStrategy && $count === 2 => $arguments[1],
            default => null,
        };

        $stepNumber = $step === null ? null : $this->number($step);

        $result = $step === null || $stepNumber !== null
            ? CalculationNumberOperations::round(
                $number->value,
                $number->unit,
                $stepNumber === null ? null : [$stepNumber->value, $stepNumber->unit],
                $hasStrategy ? $strategy : 'nearest',
            )
            : null;

        if ($result !== null) {
            return new SassNumber(...$result);
        }

        $operands = $hasStrategy ? [new SassString($strategy), $number] : [$number];
        if ($step !== null) {
            $operands[] = $stepNumber ?? $step;
        }

        return new SassCssFunction('round', $operands);
    }

    private function number(SassValue $value): ?SassNumber
    {
        if ($value instanceof SassNumber) {
            return $value;
        }

        if ($value instanceof SassString && ! $value->quoted) {
            $constant = CalculationNumberOperations::constant($value->value);

            return $constant === null ? null : new SassNumber($constant);
        }

        if (
            $value instanceof SassList
            && $value->isUnbracketedSpaceSeparated()
            && count($value->items) === 2
        ) {
            [$sign, $operand] = $value->items;

            if (
                $sign instanceof SassString
                && $sign->value === '-'
                && $operand instanceof SassString
            ) {
                $constant = CalculationNumberOperations::constant('-' . $operand->value);

                return $constant === null ? null : new SassNumber($constant);
            }
        }

        return null;
    }

    private function operand(SassValue $value): SassValue
    {
        $number = $this->number($value);
        if ($number !== null) {
            return $number->parenthesized > 0
                ? new SassCalculationGroup($number, $number->parenthesized)
                : $number;
        }

        if ($value instanceof SassCssFunction && $value->parenthesized > 0) {
            return new SassCalculationGroup($value, $value->parenthesized);
        }

        if (! $value instanceof SassList) {
            return $value;
        }

        $items = [];
        foreach ($value->items as $item) {
            $operator = $item instanceof SassSlashOperator
                ? CalculationOperator::Divide
                : ($item instanceof SassString && ! $item->quoted ? CalculationOperator::tryFrom(
                    $item->value,
                ) : null);

            $items[] = $operator ?? $this->operand($item);
        }

        $result = (new CalculationExpressionBuilder())->build(
            $items,
            $value->separator,
            $value->bracketed && $value->parenthesized === 0,
        );

        if ($result instanceof SassCalculationSequence) {
            foreach ($result->items as $item) {
                if ($item instanceof CalculationOperator) {
                    throw new InvalidCssValueException(
                        "This expression can't be used in a calculation.",
                    );
                }
            }
        }

        return $value->parenthesized > 0
            ? new SassCalculationGroup($result, $value->parenthesized)
            : $result;
    }
}
