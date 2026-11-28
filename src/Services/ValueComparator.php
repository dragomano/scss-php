<?php

declare(strict_types=1);

namespace Bugo\SCSS\Services;

use Bugo\SCSS\Output\ValueSerializer;
use Bugo\SCSS\Output\ValueSerializerInterface;
use Bugo\SCSS\Style;
use Bugo\SCSS\Values\CalculationOperator;
use Bugo\SCSS\Values\EqualityProfile;
use Bugo\SCSS\Values\NumberComparison;
use Bugo\SCSS\Values\SassArgumentList;
use Bugo\SCSS\Values\SassCalculation;
use Bugo\SCSS\Values\SassCalculationGroup;
use Bugo\SCSS\Values\SassCalculationOperation;
use Bugo\SCSS\Values\SassCalculationSequence;
use Bugo\SCSS\Values\SassCssFunction;
use Bugo\SCSS\Values\SassList;
use Bugo\SCSS\Values\SassMap;
use Bugo\SCSS\Values\SassNumber;
use Bugo\SCSS\Values\SassSlashOperator;
use Bugo\SCSS\Values\SassString;
use Bugo\SCSS\Values\SassValue;
use Bugo\SCSS\Values\ValueEquality;

use function count;

final readonly class ValueComparator
{
    public function __construct(
        private ValueSerializerInterface $serializer = new ValueSerializer(),
        private Style $style = Style::EXPANDED,
        private bool $dartSassCompatibility = false,
    ) {}

    public function compare(SassValue $left, string $operator, SassValue $right): bool
    {
        if ($operator === '==' || $operator === '!=') {
            $equals = $this->valuesEqual($left, $right);

            return $operator === '==' ? $equals : ! $equals;
        }

        if ($left instanceof SassNumber && $right instanceof SassNumber) {
            return NumberComparison::compare($left, $operator, $right);
        }

        $leftText  = $this->serializer->serialize($left, $this->style);
        $rightText = $this->serializer->serialize($right, $this->style);

        return match ($operator) {
            '>='    => $leftText >= $rightText,
            '<='    => $leftText <= $rightText,
            '>'     => $leftText > $rightText,
            '<'     => $leftText < $rightText,
            default => false,
        };
    }

    private function valuesEqual(SassValue $left, SassValue $right): bool
    {
        if ($left instanceof SassArgumentList || $right instanceof SassArgumentList) {
            return false;
        }

        if ($left instanceof SassCalculationGroup) {
            return $this->valuesEqual($left->value, $right);
        }

        if ($right instanceof SassCalculationGroup) {
            return $this->valuesEqual($left, $right->value);
        }

        if ($left instanceof SassCssFunction || $right instanceof SassCssFunction) {
            if ($this->dartSassCompatibility) {
                $leftText  = $this->cssFunctionString($left);
                $rightText = $this->cssFunctionString($right);

                return $leftText !== null && $leftText === $rightText;
            }

            return $left === $right || ($left instanceof SassCssFunction
                && $right instanceof SassCssFunction
                && $left->name === $right->name
                && $this->itemsEqual($left->arguments, $right->arguments));
        }

        if ($left instanceof SassCalculation || $right instanceof SassCalculation) {
            return $left === $right || ($left instanceof SassCalculation
                && $right instanceof SassCalculation
                && $left->name === $right->name
                && $this->itemsEqual($left->arguments, $right->arguments));
        }

        if (
            $left instanceof SassCalculationOperation
            || $right instanceof SassCalculationOperation
        ) {
            return $left instanceof SassCalculationOperation
                && $right instanceof SassCalculationOperation
                && $left->operator === $right->operator
                && $this->valuesEqual($left->left, $right->left)
                && $this->valuesEqual($left->right, $right->right);
        }

        if (
            $left instanceof SassCalculationSequence
            || $right instanceof SassCalculationSequence
        ) {
            return $left instanceof SassCalculationSequence
                && $right instanceof SassCalculationSequence
                && $left->separator === $right->separator
                && $left->bracketed === $right->bracketed
                && $this->itemsEqual($left->items, $right->items);
        }

        if ($left instanceof SassSlashOperator) {
            $left = new SassString('/');
        } elseif ($left instanceof CalculationOperator) {
            $left = new SassString($left->value);
        }

        if ($right instanceof SassSlashOperator) {
            $right = new SassString('/');
        } elseif ($right instanceof CalculationOperator) {
            $right = new SassString($right->value);
        }

        if ($left instanceof SassList && $right instanceof SassList) {
            return $left->separator === $right->separator
                && $left->bracketed === $right->bracketed
                && $this->itemsEqual($left->items, $right->items);
        }

        if ($left instanceof SassMap && $right instanceof SassMap) {
            return $this->mapsEqual($left, $right);
        }

        if (
            ($left instanceof SassList
                && $left->bracketed
                && $right instanceof SassMap)
            || (
                $right instanceof SassList
                && $right->bracketed
                && $left instanceof SassMap
            )
        ) {
            return false;
        }

        return ValueEquality::equals($left, $right, EqualityProfile::Comparison);
    }

    private function cssFunctionString(SassValue $value): ?string
    {
        return match (true) {
            $value instanceof SassCssFunction => $this->serializer->serialize($value),
            $value instanceof SassString => $value->value,
            default => null,
        };
    }

    /**
     * @param list<SassValue> $left
     * @param list<SassValue> $right
     */
    private function itemsEqual(array $left, array $right): bool
    {
        if (count($left) !== count($right)) {
            return false;
        }

        foreach ($left as $index => $value) {
            if (! $this->valuesEqual($value, $right[$index])) {
                return false;
            }
        }

        return true;
    }

    private function mapsEqual(SassMap $left, SassMap $right): bool
    {
        if (count($left->pairs) !== count($right->pairs)) {
            return false;
        }

        $remaining = $right->pairs;

        foreach ($left->pairs as $pair) {
            foreach ($remaining as $index => $candidate) {
                if (! $this->valuesEqual($pair['key'], $candidate['key'])) {
                    continue;
                }

                if (! $this->valuesEqual($pair['value'], $candidate['value'])) {
                    return false;
                }

                unset($remaining[$index]);

                continue 2;
            }

            return false;
        }

        return true;
    }
}
