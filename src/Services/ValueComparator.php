<?php

declare(strict_types=1);

namespace Bugo\SCSS\Services;

use Bugo\SCSS\Nodes\AstNode;
use Bugo\SCSS\Nodes\BooleanNode;
use Bugo\SCSS\Nodes\ColorNode;
use Bugo\SCSS\Nodes\FunctionNode;
use Bugo\SCSS\Nodes\ListNode;
use Bugo\SCSS\Nodes\MapNode;
use Bugo\SCSS\Nodes\NullNode;
use Bugo\SCSS\Nodes\NumberNode;
use Bugo\SCSS\Nodes\StringNode;
use Bugo\SCSS\Output\ValueSerializer;
use Bugo\SCSS\Output\ValueSerializerInterface;
use Bugo\SCSS\Runtime\Environment;
use Bugo\SCSS\Runtime\FunctionReference;
use Bugo\SCSS\Runtime\MixinReference;
use Bugo\SCSS\Runtime\ModuleReference;
use Bugo\SCSS\Style;
use Bugo\SCSS\Values\AstColorComparator;
use Bugo\SCSS\Values\EqualityProfile;
use Bugo\SCSS\Values\NumberComparison;
use Bugo\SCSS\Values\SassNumber;
use Bugo\SCSS\Values\SassString;
use Bugo\SCSS\Values\SassValue;
use Bugo\SCSS\Values\ValueEquality;
use Bugo\SCSS\Values\ValueFactory;

use function count;
use function strtolower;

final readonly class ValueComparator
{
    public function __construct(
        private ValueFactory $valueFactory,
        private AstValueFormatterInterface $valueFormatter,
        private ValueSerializerInterface $valueSerializer = new ValueSerializer(),
        private Style $style = Style::EXPANDED,
    ) {}

    public function compare(AstNode $left, string $operator, AstNode $right, Environment $env): bool
    {
        if ($operator === '==' || $operator === '!=') {
            $equals = $this->areValuesEqual($left, $right);

            return $operator === '==' ? $equals : ! $equals;
        }

        if ($left instanceof NumberNode && $right instanceof NumberNode) {
            return NumberComparison::compare(new SassNumber($left->value, $left->unit), $operator, new SassNumber($right->value, $right->unit));
        }

        return $this->compareValues(
            $this->valueSerializer->serialize($this->toSassValueForFormatting($left, $env), $this->style),
            $operator,
            $this->valueSerializer->serialize($this->toSassValueForFormatting($right, $env), $this->style),
        );
    }

    private function areValuesEqual(AstNode $left, AstNode $right): bool
    {
        if ($left instanceof NullNode && $right instanceof NullNode) {
            return true;
        }

        if ($left instanceof BooleanNode && $right instanceof BooleanNode) {
            return $left->value === $right->value;
        }

        if ($left instanceof NumberNode && $right instanceof NumberNode) {
            return NumberComparison::equals(new SassNumber($left->value, $left->unit), new SassNumber($right->value, $right->unit), EqualityProfile::Comparison);
        }

        if ($left instanceof StringNode && $right instanceof StringNode) {
            return ValueEquality::equals(new SassString($left->value, $left->quoted), new SassString($right->value, $right->quoted), EqualityProfile::Comparison);
        }

        $colorEquals = AstColorComparator::equals($left, $right, $this->valueFactory);

        if ($colorEquals !== null) {
            return $colorEquals;
        }

        if ($left instanceof ColorNode && $right instanceof ColorNode) {
            return strtolower($left->value) === strtolower($right->value);
        }

        if ($left instanceof ListNode && $right instanceof ListNode) {
            return $this->areListsEqual($left, $right);
        }

        if ($left instanceof MapNode && $right instanceof MapNode) {
            return $this->areMapsEqual($left, $right);
        }

        if (($left instanceof FunctionReference && $right instanceof FunctionReference)
            || ($left instanceof MixinReference && $right instanceof MixinReference)
            || ($left instanceof ModuleReference && $right instanceof ModuleReference)
        ) {
            return ValueEquality::equals($this->valueFactory->fromAst($left), $this->valueFactory->fromAst($right), EqualityProfile::Comparison);
        }

        if ($left instanceof FunctionNode && $right instanceof FunctionNode) {
            return $this->areFunctionsEqual($left, $right);
        }

        return false;
    }

    private function areListsEqual(ListNode $left, ListNode $right): bool
    {
        if ($left->separator !== $right->separator) {
            return false;
        }

        if ($left->bracketed !== $right->bracketed) {
            return false;
        }

        if (count($left->items) !== count($right->items)) {
            return false;
        }

        foreach ($left->items as $index => $leftItem) {
            if (! $this->areValuesEqual($leftItem, $right->items[$index])) {
                return false;
            }
        }

        return true;
    }

    private function areMapsEqual(MapNode $left, MapNode $right): bool
    {
        if (count($left->pairs) !== count($right->pairs)) {
            return false;
        }

        $remaining = $right->pairs;

        foreach ($left->pairs as $leftPair) {
            $matched = false;

            foreach ($remaining as $index => $rightPair) {
                if (! $this->areValuesEqual($leftPair->key, $rightPair->key)) {
                    continue;
                }

                if (! $this->areValuesEqual($leftPair->value, $rightPair->value)) {
                    return false;
                }

                unset($remaining[$index]);

                $matched = true;

                break;
            }

            if (! $matched) {
                return false;
            }
        }

        return true;
    }

    private function areFunctionsEqual(FunctionNode $left, FunctionNode $right): bool
    {
        if ($left === $right) {
            return true;
        }

        if ($left->name !== $right->name) {
            return false;
        }

        if (count($left->arguments) === count($right->arguments)) {
            $allMatch = true;

            foreach ($left->arguments as $index => $argument) {
                if (! $this->areValuesEqual($argument, $right->arguments[$index])) {
                    $allMatch = false;

                    break;
                }
            }

            if ($allMatch) {
                return true;
            }
        }

        return false;
    }

    private function compareValues(string $left, string $operator, string $right): bool
    {
        return match ($operator) {
            '>='    => $left >= $right,
            '<='    => $left <= $right,
            '>'     => $left > $right,
            '<'     => $left < $right,
            default => false,
        };
    }

    private function toSassValueForFormatting(AstNode $node, Environment $env): SassValue
    {
        return $this->valueFactory->fromAst(
            $node,
            fn(AstNode $inner): string => $this->valueFormatter->format($inner, $env),
        );
    }
}
