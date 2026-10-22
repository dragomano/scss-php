<?php

declare(strict_types=1);

namespace Bugo\SCSS\Values;

use Bugo\SCSS\Builtins\Color\ColorAstParser;
use Bugo\SCSS\Builtins\Color\Conversion\ColorValueConverter;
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
use Bugo\SCSS\Runtime\ColorFunctionValue;
use Bugo\SCSS\Runtime\FunctionInvocation;
use Bugo\SCSS\Runtime\FunctionReference;
use Bugo\SCSS\Runtime\MixinReference;
use Bugo\SCSS\Runtime\ModuleReference;
use Bugo\SCSS\Runtime\ResolvedCssFunction;
use LogicException;

use function max;
use function str_contains;
use function strtolower;

final readonly class ValueFactory
{
    public function __construct(
        private ColorValueConverter $colors = new ColorValueConverter(),
    ) {}

    /**
     * @param null|callable(AstNode): string $formatter
     */
    public function fromAst(
        AstNode $node,
        ?callable $formatter = null,
    ): SassValue {
        if ($node instanceof FunctionInvocation) {
            throw new LogicException('Deferred function invocation must be evaluated before converting to a Sass value.');
        }

        if ($node instanceof BooleanNode) {
            return SassBoolean::fromBool($node->value);
        }

        if ($node instanceof NullNode) {
            return SassNull::instance();
        }

        if ($node instanceof NumberNode) {
            return new SassNumber($node->value, $node->unit);
        }

        if ($node instanceof ColorNode) {
            $color = $this->colors->fromLiteral($node->value);

            if ($color !== null) {
                return $color;
            }

            if (str_contains($node->value, '(')) {
                $parsed = (new ColorAstParser())->parse($node->value);

                if ($parsed instanceof FunctionNode) {
                    $value = $this->fromAst($parsed, $formatter);

                    if ($value instanceof SassColor) {
                        return new SassColor($value->space, $value->channels, $value->alpha, representation: $node->value);
                    }
                }
            }

            return new SassString($node->value);
        }

        if ($node instanceof StringNode) {
            if (! $node->quoted && $node->isSlashOperator && $node->value === '/') {
                return new SassSlashOperator();
            }

            return new SassString($node->value, $node->quoted);
        }

        if ($node instanceof FunctionReference) {
            return new SassFunctionRef(
                $node->name,
                $node->module,
                $node->capturedScope,
                $node->lockedDefinition,
                $node->css,
                $node->builtinBinding,
            );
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

            return new SassList($items, $node->separator, $node->bracketed);
        }

        if ($node instanceof MapNode) {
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
            $isCalculation = ! $node instanceof ColorFunctionValue && SassCalculation::isCalculationFunctionName($node->name);
            $arguments     = [];

            foreach ($node->arguments as $argument) {
                $arguments[] = $isCalculation && ! $node instanceof ResolvedCssFunction
                    ? $this->fromCalculationArgument($argument, $formatter)
                    : $this->fromAst($argument, $formatter);
            }

            $name = $isCalculation ? strtolower($node->name) : $node->name;

            if ($isCalculation && ! $node instanceof ResolvedCssFunction) {
                return new SassCalculation($name, $arguments);
            }

            $cssFunction = new SassCssFunction($name, $arguments);

            if ($node instanceof ColorFunctionValue) {
                return new SassColor(
                    $node->originColorSpace,
                    $node->originChannels,
                    $node->originAlpha,
                    $node->originColorSpace,
                    $node->originSrgbChannels,
                    $node->literalRepresentation ?? $cssFunction,
                );
            }

            $color = $node instanceof ResolvedCssFunction ? null : $this->colors->fromFunction($cssFunction);

            if ($color !== null) {
                return $color;
            }

            return $cssFunction;
        }

        if ($node instanceof MixinReference) {
            return new SassMixin($node->name, $node->lockedDefinition);
        }

        if ($node instanceof ModuleReference) {
            return new SassModule($node->scope, $node->builtinName);
        }

        if ($formatter !== null) {
            /** @var string $formatted */
            $formatted = $formatter($node);

            return new SassString($formatted);
        }

        return SassBoolean::fromBool(true);
    }

    /**
     * @param null|callable(AstNode): string $formatter
     */
    private function fromCalculationArgument(AstNode $node, ?callable $formatter): SassValue
    {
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

            return $node->parenthesized > 0 ? new SassCalculationGroup($value, $node->parenthesized) : $value;
        }

        $value = $this->fromAst($node, $formatter);

        $parenthesized = $node instanceof NumberNode || $node instanceof FunctionNode ? max($node->parenthesized, 0) : 0;

        return $parenthesized > 0 ? new SassCalculationGroup($value, $parenthesized) : $value;
    }
}
