<?php

declare(strict_types=1);

namespace Bugo\SCSS\Services;

use Bugo\SCSS\Nodes\ArgumentListNode;
use Bugo\SCSS\Nodes\AstNode;
use Bugo\SCSS\Nodes\FunctionNode;
use Bugo\SCSS\Nodes\ListNode;
use Bugo\SCSS\Nodes\NamedArgumentNode;
use Bugo\SCSS\Nodes\StringNode;
use Bugo\SCSS\Runtime\Environment;

use function count;
use function in_array;
use function strtolower;

final readonly class ArithmeticListEvaluator implements ArithmeticListEvaluatorInterface
{
    public function __construct(
        private ArithmeticEvaluator $arithmetic,
        private AstValueFormatterInterface $valueFormatter,
    ) {}

    public function evaluate(ListNode $list, bool $strict, Environment $env, bool $insideCalc = false): ?AstNode
    {
        $callback = $strict ? null : function (array $items) use ($env): ?string {
            /** @var array<int, AstNode> $items */
            return $this->detectUnsupportedOperation($items, $env);
        };

        return $this->arithmetic->evaluate($list, $strict, $callback, $insideCalc);
    }

    /**
     * @param array<int, AstNode> $items
     */
    public function detectUnsupportedOperation(array $items, Environment $env): ?string
    {
        if (count($items) < 3 || count($items) % 2 === 0) {
            return null;
        }

        for ($i = 1; $i < count($items); $i += 2) {
            $operator = $items[$i];

            if (
                ! ($operator instanceof StringNode)
                || ! in_array($operator->value, ['+', '-', '*', '/'], true)
            ) {
                continue;
            }

            $left  = $items[$i - 1];
            $right = $items[$i + 1];

            if (! $this->containsCalculationValue($left) && ! $this->containsCalculationValue($right)) {
                continue;
            }

            if ($operator->value === '/') {
                continue;
            }

            return $this->valueFormatter->format($left, $env)
                . ' '
                . $operator->value
                . ' '
                . $this->valueFormatter->format($right, $env);
        }

        return null;
    }

    private function containsCalculationValue(AstNode $node): bool
    {
        if ($node instanceof FunctionNode) {
            if (in_array(strtolower($node->name), ['calc', 'min', 'max', 'clamp'], true)) {
                return true;
            }

            foreach ($node->arguments as $argument) {
                if ($this->containsCalculationValue($argument)) {
                    return true;
                }
            }

            return false;
        }

        if ($node instanceof ListNode || $node instanceof ArgumentListNode) {
            foreach ($node->items as $item) {
                if ($this->containsCalculationValue($item)) {
                    return true;
                }
            }
        }

        if ($node instanceof NamedArgumentNode) {
            return $this->containsCalculationValue($node->value);
        }

        return false;
    }
}
