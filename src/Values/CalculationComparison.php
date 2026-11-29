<?php

declare(strict_types=1);

namespace Bugo\SCSS\Values;

use function count;
use function strtolower;

final class CalculationComparison
{
    public static function equals(SassCalculation $left, SassCalculation $right): bool
    {
        CalculationValueValidator::validate($left);
        CalculationValueValidator::validate($right);

        return self::calculationsEqual($left, $right);
    }

    private static function calculationsEqual(
        SassCalculation $left,
        SassCalculation $right,
    ): bool {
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

        if (
            $left instanceof SassCalculationOperation
            && $right instanceof SassCalculationOperation
        ) {
            return $left->operator === $right->operator
                && self::operandsEqual($left->left, $right->left)
                && self::operandsEqual($left->right, $right->right);
        }

        if ($left instanceof SassCssFunction && $right instanceof SassCssFunction) {
            return ValueEquality::equals($left, $right, EqualityProfile::Comparison);
        }

        if (
            $left instanceof SassCalculationSequence
            && $right instanceof SassCalculationSequence
        ) {
            if (
                $left->separator !== $right->separator
                || $left->bracketed !== $right->bracketed
                || count($left->items) !== count($right->items)
            ) {
                return false;
            }

            foreach ($left->items as $index => $item) {
                $other = $right->items[$index];

                if ($item instanceof CalculationOperator ? $item !== $other : ! self::operandsEqual(
                    $item,
                    $other,
                )) {
                    return false;
                }
            }

            return true;
        }

        return false;
    }
}
