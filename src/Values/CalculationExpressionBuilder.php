<?php

declare(strict_types=1);

namespace Bugo\SCSS\Values;

use function count;

final readonly class CalculationExpressionBuilder
{
    /**
     * @param list<SassValue> $items
     */
    public function build(
        array $items,
        string $separator = 'space',
        bool $bracketed = false,
    ): SassValue {
        $count = count($items);
        $first = $items[0] ?? null;

        if (
            $separator !== 'space'
            || $bracketed
            || $first === null
            || $count % 2 === 0
            || $first instanceof CalculationOperator
        ) {
            return new SassCalculationSequence($items, $separator, $bracketed);
        }

        $pairs = [];

        for ($index = 1; $index < $count; $index += 2) {
            $operator = $items[$index];
            $right    = $items[$index + 1];

            if (
                ! $operator instanceof CalculationOperator
                || $right instanceof CalculationOperator
            ) {
                return new SassCalculationSequence($items, $separator, $bracketed);
            }

            $pairs[] = ['operator' => $operator, 'right' => $right];
        }

        $current   = $first;
        $terms     = [];
        $operators = [];

        foreach ($pairs as $pair) {
            if ($pair['operator']->precedence() === 2) {
                $current = new SassCalculationOperation(
                    $pair['operator'],
                    $current,
                    $pair['right'],
                );
            } else {
                $terms[]     = $current;
                $operators[] = $pair['operator'];
                $current     = $pair['right'];
            }
        }

        $terms[] = $current;
        $result  = $terms[0];

        foreach ($operators as $index => $operator) {
            $result = new SassCalculationOperation($operator, $result, $terms[$index + 1]);
        }

        return $result;
    }
}
