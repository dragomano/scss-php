<?php

declare(strict_types=1);

namespace Bugo\SCSS\Output;

use Bugo\SCSS\Style;
use Bugo\SCSS\Utils\UnitConverter;
use Bugo\SCSS\Values\CalculationExpressionNormalizer;
use Bugo\SCSS\Values\CalculationOperator;
use Bugo\SCSS\Values\CssFunctionResult;
use Bugo\SCSS\Values\SassCalculation;
use Bugo\SCSS\Values\SassCalculationGroup;
use Bugo\SCSS\Values\SassCalculationOperation;
use Bugo\SCSS\Values\SassCalculationSequence;
use Bugo\SCSS\Values\SassNull;
use Bugo\SCSS\Values\SassNumber;
use Bugo\SCSS\Values\SassValue;

use function implode;
use function in_array;
use function is_finite;
use function max;
use function str_repeat;
use function strtolower;

final readonly class CalculationSerializer
{
    public function __construct(
        private NumberSerializer $numbers = new NumberSerializer(),
        private bool $inlineCalculationNumbers = false,
    ) {}

    /**
     * @param callable(SassValue): string $serializeValue
     */
    public function serialize(
        SassValue $value,
        Style $style,
        callable $serializeValue,
        bool $canonicalArgument = false,
    ): string {
        if ($value instanceof SassNull) {
            return '';
        }

        if ($value instanceof SassNumber) {
            return $canonicalArgument ? $serializeValue($value) : $this->numbers->serializeCalculationOperand(
                $value,
                $style,
            );
        }

        if ($value instanceof CalculationOperator) {
            return $value->value;
        }

        if ($value instanceof SassCalculationGroup) {
            $count = max(1, $value->parenthesized);

            return str_repeat('(', $count)
                . $this->serialize($value->value, $style, $serializeValue, $canonicalArgument)
                . str_repeat(')', $count);
        }

        if ($value instanceof SassCalculationOperation) {
            if ($canonicalArgument) {
                $value = CalculationExpressionNormalizer::normalizeOperation($value);
            }

            $operator = $value->operator;
            $left     = $value->left;
            $right    = $value->right;

            return $this->operand(
                $left,
                $operator,
                false,
                $style,
                $serializeValue,
                $canonicalArgument,
            )
                . ' ' . $operator->value . ' '
                . $this->operand(
                    $right,
                    $operator,
                    true,
                    $style,
                    $serializeValue,
                    $canonicalArgument,
                );
        }

        if ($value instanceof SassCalculationSequence) {
            $parts = [];

            foreach ($value->items as $item) {
                if ($canonicalArgument && $item instanceof SassCalculationGroup) {
                    $item = CalculationExpressionNormalizer::normalizeSequenceGroup($item);
                }

                $parts[] = $canonicalArgument && $item instanceof SassNumber
                    ? $this->numbers->serialize($item, $style)
                    : $this->serialize($item, $style, $serializeValue, $canonicalArgument);
            }

            return $canonicalArgument
                ? implode(' ', $parts)
                : ListSerializer::serialize($parts, $value->separator, $value->bracketed);
        }

        if ($value instanceof SassCalculation) {
            $parts = [];

            foreach ($value->arguments as $argument) {
                if ($canonicalArgument) {
                    $argument = CalculationExpressionNormalizer::normalizeArgument(
                        $argument,
                        $value->name,
                    );
                }

                $parts[] = $argument instanceof SassNumber && ! $this->inlineCalculationNumbers
                    ? $serializeValue($argument)
                    : $this->serialize($argument, $style, $serializeValue, $canonicalArgument);
            }

            return $canonicalArgument
                ? CssFunctionResult::compose(strtolower($value->name), $parts)
                : FunctionSerializer::serialize($value->name, $parts);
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
        bool $canonicalArgument,
    ): string {
        $css = $this->serialize($value, $style, $serializeValue, $canonicalArgument);

        if (
            $isRight && $operator === CalculationOperator::Divide
            && $value instanceof SassNumber
            && (
                ! is_finite($value->value)
                || ($canonicalArgument && ! UnitConverter::isSimpleUnit($value->unit))
            )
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
                        true,
                    )
                )
            )
        ) {
            return '(' . $css . ')';
        }

        return $css;
    }
}
