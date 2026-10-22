<?php

declare(strict_types=1);

namespace Bugo\SCSS\Output;

use Bugo\SCSS\Style;
use Bugo\SCSS\Values\CalculationOperator;
use Bugo\SCSS\Values\SassCalculation;
use Bugo\SCSS\Values\SassCalculationGroup;
use Bugo\SCSS\Values\SassCalculationOperation;
use Bugo\SCSS\Values\SassCalculationSequence;
use Bugo\SCSS\Values\SassNull;
use Bugo\SCSS\Values\SassNumber;
use Bugo\SCSS\Values\SassValue;

use function in_array;
use function is_finite;
use function max;
use function str_repeat;

final readonly class CalculationSerializer
{
    public function __construct(private NumberSerializer $numbers = new NumberSerializer()) {}

    /**
     * @param callable(SassValue): string $serializeValue
     */
    public function serialize(SassValue $value, Style $style, callable $serializeValue): string
    {
        if ($value instanceof SassNull) {
            return '';
        }

        if ($value instanceof SassNumber) {
            return $this->numbers->serializeCalculationOperand($value, $style);
        }

        if ($value instanceof CalculationOperator) {
            return $value->value;
        }

        if ($value instanceof SassCalculationGroup) {
            $count = max(1, $value->parenthesized);

            return str_repeat('(', $count) . $this->serialize($value->value, $style, $serializeValue) . str_repeat(')', $count);
        }

        if ($value instanceof SassCalculationOperation) {
            return $this->operand($value->left, $value->operator, false, $style, $serializeValue)
                . ' ' . $value->operator->value . ' '
                . $this->operand($value->right, $value->operator, true, $style, $serializeValue);
        }

        if ($value instanceof SassCalculationSequence) {
            $parts = [];

            foreach ($value->items as $item) {
                $parts[] = $this->serialize($item, $style, $serializeValue);
            }

            return ListSerializer::serialize($parts, $value->separator, $value->bracketed);
        }

        if ($value instanceof SassCalculation) {
            $parts = [];

            foreach ($value->arguments as $argument) {
                $parts[] = $argument instanceof SassNumber
                    ? $serializeValue($argument)
                    : $this->serialize($argument, $style, $serializeValue);
            }

            return FunctionSerializer::serialize($value->name, $parts);
        }

        return $serializeValue($value);
    }

    /**
     * @param callable(SassValue): string $serializeValue
     */
    private function operand(
        SassValue $value,
        CalculationOperator $operator,
        bool $isRight,
        Style $style,
        callable $serializeValue,
    ): string {
        $css = $this->serialize($value, $style, $serializeValue);

        if (
            $isRight && $operator === CalculationOperator::Divide
            && $value instanceof SassNumber
            && ! is_finite($value->value)
            && $value->unit !== null
            && $value->unit !== ''
        ) {
            return '(' . $css . ')';
        }

        if (
            $value instanceof SassCalculationOperation
            && (
                $value->operator->precedence() < $operator->precedence()
                || (
                    $isRight
                    && $value->operator->precedence() === $operator->precedence()
                    && in_array(
                        $operator,
                        [CalculationOperator::Subtract, CalculationOperator::Divide],
                        true
                    )
                )
            )
        ) {
            return '(' . $css . ')';
        }

        return $css;
    }
}
