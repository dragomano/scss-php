<?php

declare(strict_types=1);

namespace Bugo\SCSS\Values;

use LogicException;

final class CalculationValueValidator
{
    public static function validate(SassValue $value): void
    {
        if (
            $value instanceof SassNumber
            || $value instanceof SassCssFunction
            || (
                $value instanceof SassString
                && ! $value->quoted
            )
        ) {
            return;
        }

        if ($value instanceof SassCalculationGroup) {
            $operand = CalculationExpressionNormalizer::ungroup($value);

            if ($operand instanceof SassString) {
                throw new LogicException(
                    'Grouped calculation strings must be prepared before introspection or comparison.',
                );
            }

            self::validate($operand);

            return;
        }

        if ($value instanceof SassCalculationOperation) {
            self::validate($value->left);
            self::validate($value->right);

            return;
        }

        if ($value instanceof SassCalculation) {
            foreach ($value->arguments as $argument) {
                self::validate($argument);
            }

            return;
        }

        if ($value instanceof SassCalculationSequence) {
            foreach ($value->items as $item) {
                if (! $item instanceof CalculationOperator) {
                    self::validate($item);
                }
            }

            return;
        }

        throw new LogicException('Unsupported prepared calculation operand: ' . $value::class);
    }
}
