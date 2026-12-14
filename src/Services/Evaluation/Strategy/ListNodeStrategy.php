<?php

declare(strict_types=1);

namespace Bugo\SCSS\Services\Evaluation\Strategy;

use Bugo\SCSS\Nodes\AstNode;
use Bugo\SCSS\Nodes\ListNode;
use Bugo\SCSS\Nodes\NumberNode;
use Bugo\SCSS\Nodes\StringNode;
use Bugo\SCSS\Runtime\Environment;
use Bugo\SCSS\Services\ComparisonListEvaluatorInterface;
use Bugo\SCSS\Services\Evaluation\EvaluationOptions;
use Bugo\SCSS\Services\Evaluation\EvaluationStrategyInterface;
use Bugo\SCSS\Services\Evaluation\ValueEvaluatorInterface;
use Bugo\SCSS\Values\SassList;
use Bugo\SCSS\Values\SassNull;
use Bugo\SCSS\Values\SassValue;
use Bugo\SCSS\Values\ValueFactory;
use Closure;
use Override;

use function count;
use function in_array;

final readonly class ListNodeStrategy implements EvaluationStrategyInterface
{
    /**
     * @param Closure(ListNode, Environment): ?SassValue $evaluateLogicalList
     * @param Closure(SassList, bool, Environment): ?SassValue $evaluateArithmeticList
     * @param Closure(SassList, ?Environment, EvaluationOptions): ?SassValue $evaluateStringConcatenationList
     */
    public function __construct(
        private ValueEvaluatorInterface $evaluateValue,
        private Closure $evaluateLogicalList,
        private ComparisonListEvaluatorInterface $comparisonListEvaluator,
        private Closure $evaluateArithmeticList,
        private Closure $evaluateStringConcatenationList,
        private ValueFactory $values = new ValueFactory(),
    ) {}

    #[Override]
    public function supports(AstNode $node): bool
    {
        return $node instanceof ListNode;
    }

    #[Override]
    public function evaluate(
        AstNode $node,
        Environment $env,
        EvaluationOptions $options,
    ): SassValue {
        /** @var ListNode $node */
        if (! $node->isComputed && count($node->items) > 1) {
            $logical = ($this->evaluateLogicalList)($node, $env);

            if ($logical !== null) {
                return $logical;
            }
        }

        $sourceItems = $this->foldSlashTriples($node);
        $items       = [];

        foreach ($sourceItems as $item) {
            if ($item instanceof ListNode
                && $item->isUnbracketedSpaceSeparated()
                && count($item->items) === 3
            ) {
                [$itemFirst, $itemMid, $itemLast] = $item->items;

                if ($itemFirst instanceof NumberNode
                    && $itemMid instanceof StringNode
                    && $itemMid->value === '/'
                    && $itemLast instanceof NumberNode
                ) {
                    $items[] = $this->values->fromAst($item);

                    continue;
                }
            }

            $items[] = $this->evaluateValue->evaluate($item, $env, $options);
        }

        $separator = $node->separator === 'slash' ? '/' : $node->separator;
        $evaluated = new SassList($items, $separator, $node->bracketed, $node->parenthesized);

        if ($node->isComputed) {
            return $evaluated;
        }

        if (count($evaluated->items) === 1) {
            if ($node->parenthesized > 0
                && $node->isUnbracketedSpaceSeparated()
                && $evaluated->items[0] instanceof SassNull
            ) {
                return $evaluated->items[0];
            }

            return $evaluated;
        }

        $comparison = $this->comparisonListEvaluator->evaluate($evaluated, $env);

        if ($comparison !== null) {
            return $comparison;
        }

        if (! $options->skipSlashArithmetic) {
            $arithmetic = ($this->evaluateArithmeticList)($evaluated, true, $env);

            if ($arithmetic !== null && ! $arithmetic instanceof SassList) {
                return $arithmetic;
            }

            if ($arithmetic instanceof SassList) {
                $concatenated = ($this->evaluateStringConcatenationList)(
                    $arithmetic,
                    $env,
                    $options,
                );

                return $concatenated ?? $arithmetic;
            }
        }

        $concatenation = ($this->evaluateStringConcatenationList)($evaluated, $env, $options);

        return $concatenation ?? $evaluated;
    }

    /**
     * @return array<int, AstNode>
     */
    private function foldSlashTriples(ListNode $node): array
    {
        if (
            ! $node->isUnbracketedSpaceSeparated()
            || $node->isComputed
            || count($node->items) <= 3
        ) {
            return $node->items;
        }

        $items = $node->items;
        $count = count($items);

        $result = [];

        for ($i = 0; $i < $count; $i++) {
            $current  = $items[$i];
            $operator = $items[$i + 1] ?? null;

            if (
                $i + 2 < $count
                && $current instanceof NumberNode
                && $operator instanceof StringNode
                && $operator->value === '/'
                && $items[$i + 2] instanceof NumberNode
                && (
                    $i === 0
                    || ! $this->isSlashLikeOperator($items[$i - 1])
                )
                && (
                    $i + 3 >= $count
                    || ! $this->isSlashLikeOperator($items[$i + 3])
                )
            ) {
                $result[] = new ListNode([$current, $items[$i + 1], $items[$i + 2]], 'space');

                $i += 2;

                continue;
            }

            $result[] = $current;
        }

        return $result;
    }

    private function isSlashLikeOperator(AstNode $node): bool
    {
        return $node instanceof StringNode
            && in_array(
                $node->value,
                ['+', '-', '*', '%', '/'],
                true,
            );
    }
}
