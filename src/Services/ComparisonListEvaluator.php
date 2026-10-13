<?php

declare(strict_types=1);

namespace Bugo\SCSS\Services;

use Bugo\SCSS\Nodes\AstNode;
use Bugo\SCSS\Nodes\ListNode;
use Bugo\SCSS\Nodes\StringNode;
use Bugo\SCSS\Runtime\Environment;
use Bugo\SCSS\Values\ValueFactory;

use function array_slice;
use function count;
use function in_array;
use function is_string;
use function trim;

final readonly class ComparisonListEvaluator implements ComparisonListEvaluatorInterface
{
    public function __construct(
        private ValueComparator $comparator,
        private ValueFactory $valueFactory,
        private AstValueEvaluatorInterface $evaluation,
        private AstValueEvaluatorInterface $slashDivision,
    ) {}

    public function evaluate(ListNode $list, Environment $env): ?AstNode
    {
        if ($list->separator !== 'space' || count($list->items) < 3) {
            return null;
        }

        $comparisonIndex = null;
        $operator        = null;

        foreach ($list->items as $index => $item) {
            if (
                $item instanceof StringNode
                && ! $item->quoted
                && in_array(trim($item->value), ['==', '!=', '>=', '<=', '>', '<'], true)
            ) {
                $comparisonIndex = $index;
                $operator        = trim($item->value);

                break;
            }
        }

        if (! is_string($operator)) {
            return null;
        }

        if (in_array($comparisonIndex, [null, 0, count($list->items) - 1], true)) {
            return null;
        }

        $count = count($list->items);

        $leftStart = $comparisonIndex - 1;

        while ($leftStart >= 2 && $this->isArithmeticOperatorItem($list->items[$leftStart - 1])) {
            $leftStart -= 2;
        }

        $left = $this->evaluateSpaceSeparatedItems(
            array_slice($list->items, $leftStart, $comparisonIndex - $leftStart),
            $env,
        );

        $rightEnd = $comparisonIndex + 2;

        while ($rightEnd + 1 < $count
            && $list->items[$rightEnd] instanceof StringNode
            && ! $list->items[$rightEnd]->quoted
            && in_array(trim($list->items[$rightEnd]->value), ['+', '-', '*', '/', '%'], true)
        ) {
            $rightEnd += 2;
        }

        $right = $this->evaluateSpaceSeparatedItems(
            array_slice($list->items, $comparisonIndex + 1, $rightEnd - $comparisonIndex - 1),
            $env,
        );

        $result = $this->valueFactory->createBooleanNode($this->comparator->compare($left, $operator, $right, $env));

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

            $chained = $this->evaluate(new ListNode([$result, ...$remaining], 'space'), $env);

            return $chained ?? new ListNode([$result, ...$remaining], 'space');
        }

        $tail = $remaining === [] ? [$result] : [$result, ...$remaining];

        return new ListNode([...$leading, ...$tail], 'space');
    }

    private function isArithmeticOperatorItem(AstNode $node): bool
    {
        return $node instanceof StringNode
            && ! $node->quoted
            && in_array(trim($node->value), ['+', '-', '*', '/', '%'], true);
    }

    /**
     * @param array<int, AstNode> $items
     */
    private function evaluateSpaceSeparatedItems(array $items, Environment $env): AstNode
    {
        if (count($items) === 1) {
            return $items[0] instanceof ListNode
                ? $this->slashDivision->evaluate($items[0], $env)
                : $this->evaluation->evaluate($items[0], $env);
        }

        return $this->slashDivision->evaluate(new ListNode($items, 'space'), $env);
    }
}
