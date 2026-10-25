<?php

declare(strict_types=1);

namespace Bugo\SCSS\Values;

use function count;
use function strncasecmp;
use function strpbrk;
use function strtolower;

final class CalculationExpressionNormalizer
{
    public static function normalizeOperation(
        SassCalculationOperation $value,
    ): SassCalculationOperation {
        $left     = self::normalizeOperand($value->left);
        $right    = self::normalizeOperand($value->right);
        $operator = $value->operator;

        if (
            (
                $operator === CalculationOperator::Add
                || $operator === CalculationOperator::Subtract
            )
            && $right instanceof SassNumber
            && NumberComparison::isNegativeBeyondPrecision($right->value)
        ) {
            $operator = $operator === CalculationOperator::Add
                ? CalculationOperator::Subtract : CalculationOperator::Add;

            $right = new SassNumber(-$right->value, $right->unit);
        }

        return $left === $value->left
            && $right === $value->right
            && $operator === $value->operator
                ? $value
                : new SassCalculationOperation($operator, $left, $right);
    }

    public static function normalizeOperand(SassValue $value): SassValue
    {
        $value = self::ungroupMath($value);

        if (
            $value instanceof SassCalculation
            && strtolower($value->name) === 'calc'
            && count($value->arguments) === 1
        ) {
            $argument = self::normalizeOperand($value->arguments[0]);

            if (
                $argument instanceof SassCssFunction
                || $argument instanceof SassCalculationGroup
                || $argument instanceof SassCalculationSequence
            ) {
                return $argument === $value->arguments[0]
                    ? $value
                    : new SassCalculation($value->name, [$argument]);
            }

            return $argument instanceof SassString
                && self::needsParentheses($argument->value)
                    ? new SassCalculationGroup($argument)
                    : $argument;
        }

        return $value;
    }

    public static function normalizeArgument(SassValue $value, string $name): SassValue
    {
        return strtolower($name) === 'pow'
            ? self::ungroupMath($value)
            : self::normalizeOperand($value);
    }

    public static function normalizeSequenceGroup(SassCalculationGroup $value): SassValue
    {
        $value = self::ungroupMath($value);

        return $value instanceof SassCalculationOperation
            ? new SassCalculationGroup($value)
            : $value;
    }

    public static function ungroup(SassValue $value): SassValue
    {
        while ($value instanceof SassCalculationGroup) {
            $value = $value->value;
        }

        return $value;
    }

    private static function ungroupMath(SassValue $value): SassValue
    {
        $ungrouped = self::ungroup($value);

        return $ungrouped instanceof SassCalculationOperation
            || $ungrouped instanceof SassCalculation
            || $ungrouped instanceof SassNumber
                ? $ungrouped
                : $value;
    }

    private static function needsParentheses(string $text): bool
    {
        return strncasecmp($text, 'var(', 4) === 0 || strpbrk($text, " \t\n\r\f/*") !== false;
    }
}
