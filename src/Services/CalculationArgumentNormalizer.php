<?php

declare(strict_types=1);

namespace Bugo\SCSS\Services;

use Bugo\SCSS\Nodes\AstNode;
use Bugo\SCSS\Nodes\FunctionNode;
use Bugo\SCSS\Nodes\ListNode;
use Bugo\SCSS\Nodes\NamedArgumentNode;
use Bugo\SCSS\Nodes\NumberNode;

use function count;
use function in_array;
use function max;
use function strtolower;

final readonly class CalculationArgumentNormalizer implements CalculationArgumentNormalizerInterface
{
    /**
     * @param array<int, AstNode> $arguments
     * @return array<int, AstNode>
     */
    public function normalize(string $name, array $arguments): array
    {
        $lowerName = strtolower($name);

        if (! in_array($lowerName, ['calc', 'min', 'max', 'clamp', 'hypot'], true)) {
            return $arguments;
        }

        $normalized = [];

        foreach ($arguments as $argument) {
            $normalized[] = $this->unwrapNestedNode($argument, $lowerName);
        }

        return $normalized;
    }

    private function unwrapNestedNode(
        AstNode $node,
        ?string $calculationContext = null,
        bool $insideList = false,
    ): AstNode {
        if ($node instanceof FunctionNode) {
            $arguments = [];

            foreach ($node->arguments as $argument) {
                $arguments[] = $this->unwrapNestedNode($argument, $calculationContext);
            }

            $normalized = new FunctionNode(
                name: $node->name,
                arguments: $arguments,
                parenthesized: $node->parenthesized,
            );

            if (strtolower($normalized->name) === 'calc' && count($normalized->arguments) === 1) {
                $inner = $normalized->arguments[0];

                if ($insideList && $calculationContext === 'calc' && $inner instanceof ListNode) {
                    return new ListNode(
                        items: $inner->items,
                        separator: $inner->separator,
                        bracketed: $inner->bracketed,
                        parenthesized: max($inner->parenthesized, 1),
                    );
                }

                if (
                    $insideList && $calculationContext === 'calc'
                    && ($inner instanceof FunctionNode || $inner instanceof NumberNode)
                    && $inner->parenthesized <= 0
                ) {
                    $inner->parenthesized = 1;

                    return $inner;
                }

                return $inner;
            }

            return $normalized;
        }

        if ($node instanceof ListNode) {
            $items = [];

            foreach ($node->items as $item) {
                $items[] = $this->unwrapNestedNode($item, $calculationContext, true);
            }

            return new ListNode($items, $node->separator, $node->bracketed, $node->parenthesized);
        }

        if ($node instanceof NamedArgumentNode) {
            return new NamedArgumentNode($node->name, $this->unwrapNestedNode($node->value, $calculationContext));
        }

        return $node;
    }
}
