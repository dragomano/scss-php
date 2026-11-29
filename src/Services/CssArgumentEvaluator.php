<?php

declare(strict_types=1);

namespace Bugo\SCSS\Services;

use Bugo\SCSS\Exceptions\InvalidCssValueException;
use Bugo\SCSS\Exceptions\SassThrowable;
use Bugo\SCSS\Nodes\ArgumentListNode;
use Bugo\SCSS\Nodes\AstNode;
use Bugo\SCSS\Nodes\FunctionNode;
use Bugo\SCSS\Nodes\ListNode;
use Bugo\SCSS\Nodes\MapNode;
use Bugo\SCSS\Nodes\NamedArgumentNode;
use Bugo\SCSS\Nodes\NumberNode;
use Bugo\SCSS\Nodes\SpreadArgumentNode;
use Bugo\SCSS\Nodes\StringNode;
use Bugo\SCSS\Runtime\Environment;
use Bugo\SCSS\Values\SassArgumentList;
use Bugo\SCSS\Values\SassCssFunction;
use Bugo\SCSS\Values\SassList;
use Bugo\SCSS\Values\SassValue;
use Bugo\SCSS\Values\ValueFactory;

use function count;
use function in_array;
use function strtolower;
use function trim;

final readonly class CssArgumentEvaluator
{
    private const OPERATORS = ['==', '!=', '>=', '<=', '>', '<', 'and', 'or', 'not'];

    public function __construct(
        private AstValueEvaluatorInterface $valueEvaluator,
        private ?AstValueEvaluatorInterface $skipConcatenationEvaluator = null,
        private ValueFactory $values = new ValueFactory(),
    ) {}

    /**
     * @param array<int, AstNode> $arguments
     * @return list<SassValue>
     */
    public function expandCssCallArguments(
        array $arguments,
        Environment $env,
        bool $skipConcatenation = false,
    ): array {
        $evaluator = $skipConcatenation && $this->skipConcatenationEvaluator !== null
            ? $this->skipConcatenationEvaluator
            : $this->valueEvaluator;

        $expanded = [];

        foreach ($arguments as $argument) {
            if ($argument instanceof NamedArgumentNode) {
                throw InvalidCssValueException::keywordArguments();
            }

            if ($argument instanceof SpreadArgumentNode) {
                $value    = $evaluator->evaluate($argument->value, $env);
                $resolved = $env->keywordAccess->forwardSpreadValue($value);

                if ($resolved->named !== []) {
                    throw InvalidCssValueException::keywordArguments();
                }

                if ($resolved->positional !== []) {
                    $expanded[] = new SassList($resolved->positional, 'comma');
                }

                continue;
            }

            $expanded[] = $this->evaluateFallbackCssArgument($argument, $env, $evaluator);
        }

        return $expanded;
    }

    /** @param array<int, AstNode> $arguments */
    public function canReuseCallArgumentsForCss(array $arguments): bool
    {
        foreach ($arguments as $argument) {
            if (
                $argument instanceof SpreadArgumentNode
                || $argument instanceof NamedArgumentNode
            ) {
                return false;
            }

            $canBeParenthesized = $argument instanceof ListNode || $argument instanceof NumberNode;

            if ($canBeParenthesized && $argument->parenthesized > 0) {
                return false;
            }

            if ($argument instanceof ListNode && $this->isSlashTriple($argument)) {
                return false;
            }

            if ($this->shouldPreserveCssArgument($argument, reuseEvaluatedFunctions: true)) {
                return false;
            }
        }

        return true;
    }

    private function evaluateFallbackCssArgument(
        AstNode $node,
        Environment $env,
        AstValueEvaluatorInterface $evaluator,
    ): SassValue {
        if ($node instanceof ListNode && $this->isSlashTriple($node)) {
            [$first, , $last] = $node->items;

            if (
                $node->parenthesized === 0
                && $first instanceof NumberNode
                && $first->isLiteral
                && $last instanceof NumberNode
                && $last->isLiteral
            ) {
                return $this->values->fromAst($node);
            }

            return $evaluator->evaluate($node, $env);
        }

        if (! $this->shouldPreserveCssArgument($node)) {
            return $evaluator->evaluate($node, $env);
        }

        if ($node instanceof ListNode || $node instanceof ArgumentListNode) {
            $items = [];

            foreach ($node->items as $item) {
                $items[] = $this->evaluateFallbackCssArgument(
                    $item,
                    $env,
                    $this->valueEvaluator,
                );
            }

            if ($node instanceof ListNode) {
                return new SassList(
                    $items,
                    $node->separator,
                    $node->bracketed,
                    $node->parenthesized,
                );
            }

            $keywords = [];

            foreach ($node->keywords as $name => $keyword) {
                $keywords[$name] = $this->evaluateFallbackCssArgument(
                    $keyword,
                    $env,
                    $this->valueEvaluator,
                );
            }

            return new SassArgumentList($items, $node->separator, $node->bracketed, $keywords);
        }

        if ($node instanceof FunctionNode) {
            try {
                return $evaluator->evaluate($node, $env);
            } catch (SassThrowable) {
                return new SassCssFunction(
                    $node->name,
                    $this->expandCssCallArguments(
                        $node->arguments,
                        $env,
                        $evaluator === $this->skipConcatenationEvaluator,
                    ),
                    $node->parenthesized,
                );
            }
        }

        return $evaluator->evaluate($node, $env);
    }

    private function isSlashTriple(ListNode $node): bool
    {
        return count($node->items) === 3
            && in_array(
                $node->separator,
                ['space', '/'],
                true,
            )
            && $node->items[1] instanceof StringNode
            && $node->items[1]->value === '/';
    }

    private function shouldPreserveCssArgument(
        AstNode $node,
        bool $reuseEvaluatedFunctions = false,
    ): bool {
        if ($node instanceof FunctionNode && ($reuseEvaluatedFunctions || strtolower(
            $node->name,
        ) === 'calc')) {
            return false;
        }

        if ($node instanceof ListNode) {
            if ($node->parenthesized > 0) {
                return true;
            }

            foreach ($node->items as $item) {
                if (($item instanceof StringNode
                    && in_array(
                        trim(strtolower($item->value)),
                        self::OPERATORS,
                        true,
                    ))
                    || $this->shouldPreserveCssArgument($item, $reuseEvaluatedFunctions)
                ) {
                    return true;
                }
            }
        }

        if ($node instanceof FunctionNode || $node instanceof ArgumentListNode) {
            $items = $node instanceof FunctionNode
                ? $node->arguments
                : [...$node->items, ...$node->keywords];

            foreach ($items as $item) {
                if ($this->shouldPreserveCssArgument($item, $reuseEvaluatedFunctions)) {
                    return true;
                }
            }
        }

        if ($node instanceof NamedArgumentNode) {
            return $this->shouldPreserveCssArgument($node->value, $reuseEvaluatedFunctions);
        }

        if ($node instanceof MapNode) {
            foreach ($node->pairs as $pair) {
                if ($this->shouldPreserveCssArgument($pair->key, $reuseEvaluatedFunctions)
                    || $this->shouldPreserveCssArgument($pair->value, $reuseEvaluatedFunctions)
                ) {
                    return true;
                }
            }
        }

        return false;
    }
}
