<?php

declare(strict_types=1);

namespace Bugo\SCSS\Values;

use LogicException;

use function count;
use function strtolower;

final class CalculationComparison
{
    public static function equals(SassCalculation $left, SassCalculation $right): bool
    {
        self::requireComparable($left);
        self::requireComparable($right);

        return self::calculationsEqual($left, $right);
    }

    private static function requireComparable(SassValue $value): void
    {
        if ($value instanceof SassNumber || ($value instanceof SassString && ! $value->quoted)) {
            return;
        }

        if ($value instanceof SassCalculationGroup) {
            $operand = CalculationExpressionNormalizer::ungroup($value);

            if ($operand instanceof SassString) {
                throw new LogicException('Grouped calculation strings must be prepared before comparison.');
            }

            self::requireComparable($operand);

            return;
        }

        if ($value instanceof SassCalculationOperation) {
            self::requireComparable($value->left);
            self::requireComparable($value->right);

            return;
        }

        if ($value instanceof SassCalculation) {
            foreach ($value->arguments as $argument) {
                self::requireComparable($argument);
            }

            return;
        }

        throw new LogicException('Unsupported calculation equality operand: ' . $value::class);
    }

    private static function calculationsEqual(SassCalculation $left, SassCalculation $right): bool
    {
        if ($left === $right) {
            return true;
        }

        if (strtolower($left->name) !== strtolower($right->name)
            || count($left->arguments) !== count($right->arguments)
        ) {
            return false;
        }

        foreach ($left->arguments as $index => $argument) {
            if (! self::operandsEqual($argument, $right->arguments[$index])) {
                return false;
            }
        }

        return true;
    }

    private static function operandsEqual(SassValue $left, SassValue $right): bool
    {
        $left  = CalculationExpressionNormalizer::ungroup($left);
        $right = CalculationExpressionNormalizer::ungroup($right);

        if ($left instanceof SassNumber && $right instanceof SassNumber) {
            return NumberComparison::equals($left, $right, EqualityProfile::Comparison);
        }

        if ($left instanceof SassString && $right instanceof SassString) {
            return $left->value === $right->value;
        }

        if ($left instanceof SassCalculation && $right instanceof SassCalculation) {
            return self::calculationsEqual($left, $right);
        }

        if ($left instanceof SassCalculationOperation && $right instanceof SassCalculationOperation) {
            return $left->operator === $right->operator
                && self::operandsEqual($left->left, $right->left)
                && self::operandsEqual($left->right, $right->right);
        }

        return false;
    }
}
