<?php

declare(strict_types=1);

namespace Bugo\SCSS\Values;

use Bugo\SCSS\Builtins\Color\Conversion\ColorValueConverter;
use Bugo\SCSS\ExpressionParserInterface;
use Bugo\SCSS\Nodes\ArgumentListNode;
use Bugo\SCSS\Nodes\AstNode;
use Bugo\SCSS\Nodes\BooleanNode;
use Bugo\SCSS\Nodes\ColorNode;
use Bugo\SCSS\Nodes\FunctionNode;
use Bugo\SCSS\Nodes\ListNode;
use Bugo\SCSS\Nodes\MapNode;
use Bugo\SCSS\Nodes\NullNode;
use Bugo\SCSS\Nodes\NumberNode;
use Bugo\SCSS\Nodes\StringNode;
use Bugo\SCSS\Parser;
use LogicException;

use function max;
use function str_contains;
use function strtolower;

final readonly class ValueFactory
{
    public function __construct(
        private ColorValueConverter $colors = new ColorValueConverter(),
        private ?ExpressionParserInterface $expressions = null,
    ) {}

    /**
     * @param null|callable(AstNode): string $formatter
     */
    public function fromAst(AstNode $node, ?callable $formatter = null): SassValue
    {
        if ($node instanceof BooleanNode) {
            return SassBoolean::fromBool($node->value);
        }

        if ($node instanceof NullNode) {
            return SassNull::instance();
        }

        if ($node instanceof NumberNode) {
            return new SassNumber(
                $node->value,
                $node->unit,
                $node->isLiteral,
                $node->parenthesized,
            );
        }

        if ($node instanceof ColorNode) {
            $color = $this->colors->fromLiteral($node->value);

            if ($color !== null) {
                return $color;
            }

            if (str_contains($node->value, '(')) {
                $parsed = ($this->expressions ?? new Parser())->parseInlineExpression(
                    $node->value,
                );

                if ($parsed instanceof FunctionNode) {
                    $value = $this->fromAst($parsed, $formatter);

                    if ($value instanceof SassColor) {
                        return new SassColor(
                            $value->space,
                            $value->channels,
                            $value->alpha,
                            representation: $node->value,
                        );
                    }
                }
            }

            return new SassString($node->value);
        }

        if ($node instanceof StringNode) {
            if (! $node->quoted && $node->isSlashOperator && $node->value === '/') {
                return new SassSlashOperator();
            }

            return new SassString($node->value, $node->quoted, $node->isSpecialString);
        }

        if ($node instanceof ListNode || $node instanceof ArgumentListNode) {
            $items = [];

            foreach ($node->items as $item) {
                $items[] = $this->fromAst($item, $formatter);
            }

            if ($node instanceof ArgumentListNode) {
                $keywords = [];

                foreach ($node->keywords as $name => $value) {
                    $keywords[$name] = $this->fromAst($value, $formatter);
                }

                return new SassArgumentList(
                    $items,
                    $node->separator,
                    $node->bracketed,
                    $keywords,
                );
            }

            return new SassList(
                $items,
                $node->separator,
                $node->bracketed,
                $node->parenthesized,
            );
        }

        if ($node instanceof MapNode) {
            if ($node->isEmptyList && $node->pairs === []) {
                return new SassList();
            }

            $pairs = [];

            foreach ($node->pairs as $pair) {
                $pairs[] = [
                    'key'   => $this->fromAst($pair->key, $formatter),
                    'value' => $this->fromAst($pair->value, $formatter),
                ];
            }

            return new SassMap($pairs);
        }

        if ($node instanceof FunctionNode) {
            return $this->fromFunction($node, $formatter);
        }

        if ($formatter !== null) {
            /** @var string $formatted */
            $formatted = $formatter($node);

            return new SassString($formatted);
        }

        throw new LogicException('Cannot construct a Sass value from ' . $node::class . '.');
    }

    /**
     * @param null|callable(AstNode): string $formatter
     */
    private function fromFunction(FunctionNode $node, ?callable $formatter): SassValue
    {
        $isCalculation = SassCalculation::isCalculationFunctionName($node->name);
        $arguments     = [];

        foreach ($node->arguments as $argument) {
            $arguments[] = $isCalculation
                ? $this->fromCalculationArgument($argument, $formatter)
                : $this->fromAst($argument, $formatter);
        }

        $name = $isCalculation ? strtolower($node->name) : $node->name;

        if ($isCalculation) {
            return new SassCalculation($name, $arguments);
        }

        $cssFunction = new SassCssFunction($name, $arguments);

        return $this->colors->fromFunction($cssFunction) ?? $cssFunction;
    }

    /**
     * @param null|callable(AstNode): string $formatter
     */
    private function fromCalculationArgument(
        AstNode $node,
        ?callable $formatter,
    ): SassValue {
        if ($node instanceof ListNode) {
            $items = [];

            foreach ($node->items as $item) {
                $operator = $item instanceof StringNode && ! $item->quoted
                    ? CalculationOperator::tryFrom($item->value)
                    : null;

                $items[] = $operator ?? $this->fromCalculationArgument($item, $formatter);
            }

            $value = (new CalculationExpressionBuilder())->build(
                $items,
                $node->separator,
                $node->bracketed,
            );

            return $node->parenthesized > 0 ? new SassCalculationGroup(
                $value,
                $node->parenthesized,
            ) : $value;
        }

        $value = $this->fromAst($node, $formatter);

        $parenthesized = $node instanceof NumberNode || $node instanceof FunctionNode ? max(
            $node->parenthesized,
            0,
        ) : 0;

        return $parenthesized > 0 ? new SassCalculationGroup($value, $parenthesized) : $value;
    }
}
