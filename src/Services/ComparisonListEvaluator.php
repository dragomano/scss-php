<?php

declare(strict_types=1);

namespace Bugo\SCSS\Services;

use Bugo\SCSS\Runtime\Environment;
use Bugo\SCSS\Values\SassBoolean;
use Bugo\SCSS\Values\SassList;
use Bugo\SCSS\Values\SassString;
use Bugo\SCSS\Values\SassValue;
use Override;

use function array_slice;
use function count;
use function in_array;
use function is_string;
use function trim;

final readonly class ComparisonListEvaluator implements ComparisonListEvaluatorInterface
{
    public function __construct(
        private ValueComparator $comparator,
        private ArithmeticEvaluator $arithmetic,
        private SlashDivisionEvaluator $slashDivision,
    ) {}

    #[Override]
    public function evaluate(SassList $list, Environment $env): ?SassValue
    {
        if ($list->separator !== 'space' || count($list->items) < 3) {
            return null;
        }

        $comparisonIndex = null;
        $operator        = null;

        foreach ($list->items as $index => $item) {
            if (
                $item instanceof SassString
                && ! $item->quoted
                && in_array(
                    trim($item->value),
                    ['==', '!=', '>=', '<=', '>', '<'],
                    true,
                )
            ) {
                $comparisonIndex = $index;
                $operator        = trim($item->value);

                break;
            }
        }

        if (! is_string($operator)) {
            return null;
        }

        if (in_array(
            $comparisonIndex,
            [null, 0, count($list->items) - 1],
            true,
        )) {
            return null;
        }

        $count = count($list->items);

        $leftStart = $comparisonIndex - 1;

        while ($leftStart >= 2 && $this->isArithmeticOperatorItem(
            $list->items[$leftStart - 1],
        )) {
            $leftStart -= 2;
        }

        $left = $this->evaluateSpaceSeparatedItems(
            array_slice(
                $list->items,
                $leftStart,
                $comparisonIndex - $leftStart,
            ),
            $env,
        );

        $rightEnd = $comparisonIndex + 2;

        while ($rightEnd + 1 < $count
            && $list->items[$rightEnd] instanceof SassString
            && ! $list->items[$rightEnd]->quoted
            && in_array(
                trim($list->items[$rightEnd]->value),
                ['+', '-', '*', '/', '%'],
                true,
            )
        ) {
            $rightEnd += 2;
        }

        $right = $this->evaluateSpaceSeparatedItems(
            array_slice(
                $list->items,
                $comparisonIndex + 1,
                $rightEnd - $comparisonIndex - 1,
            ),
            $env,
        );

        $result = SassBoolean::fromBool($this->comparator->compare($left, $operator, $right));

        $leading   = [];
        $remaining = [];

        if ($leftStart > 0) {
            $leading = array_slice($list->items, 0, $leftStart);
        }

        if ($rightEnd < $count) {
            $remaining = array_slice($list->items, $rightEnd);
        }

        if ($leading === []) {
            if ($remaining === []) {
                return $result;
            }

            $chained = $this->evaluate(new SassList([$result, ...$remaining], 'space'), $env);

            return $chained ?? new SassList([$result, ...$remaining], 'space');
        }

        $tail = $remaining === [] ? [$result] : [$result, ...$remaining];

        return new SassList([...$leading, ...$tail], 'space');
    }

    private function isArithmeticOperatorItem(SassValue $node): bool
    {
        return $node instanceof SassString
            && ! $node->quoted
            && in_array(
                trim($node->value),
                ['+', '-', '*', '/', '%'],
                true,
            );
    }

    /**
     * @param list<SassValue> $items
     */
    private function evaluateSpaceSeparatedItems(array $items, Environment $env): SassValue
    {
        if (count($items) === 1) {
            return $this->slashDivision->applySlashArithmetic($items[0]);
        }

        $list = new SassList($items);

        return $this->slashDivision->applySlashArithmetic(
            $this->arithmetic->evaluate($list, true) ?? $list,
        );
    }
}
