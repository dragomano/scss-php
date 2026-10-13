<?php

declare(strict_types=1);

namespace Bugo\SCSS\Services;

use Bugo\Iris\LiteralParser;
use Bugo\Iris\Spaces\RgbColor;
use Bugo\SCSS\Builtins\Color\Conversion\CssColorFunctionConverter;
use Bugo\SCSS\Builtins\Color\Support\RgbChannelScale;
use Bugo\SCSS\Exceptions\IncompatibleUnitsException;
use Bugo\SCSS\Nodes\AstNode;
use Bugo\SCSS\Nodes\BooleanNode;
use Bugo\SCSS\Nodes\ColorNode;
use Bugo\SCSS\Nodes\FunctionNode;
use Bugo\SCSS\Nodes\ListNode;
use Bugo\SCSS\Nodes\MapNode;
use Bugo\SCSS\Nodes\NullNode;
use Bugo\SCSS\Nodes\NumberNode;
use Bugo\SCSS\Nodes\StringNode;
use Bugo\SCSS\Runtime\Environment;
use Bugo\SCSS\Runtime\FunctionReference;
use Bugo\SCSS\Runtime\MixinReference;
use Bugo\SCSS\Runtime\ModuleReference;
use Bugo\SCSS\Utils\UnitConverter;
use Bugo\SCSS\Values\SassNumber;
use Bugo\SCSS\Values\SassValue;
use Bugo\SCSS\Values\ValueFactory;

use function abs;
use function count;
use function in_array;
use function round;
use function strtolower;
use function trim;

final readonly class ValueComparator
{
    public function __construct(
        private ValueFactory $valueFactory,
        private AstValueFormatterInterface $valueFormatter,
    ) {}

    public function compare(AstNode $left, string $operator, AstNode $right, Environment $env): bool
    {
        if ($operator === '==' || $operator === '!=') {
            $equals = $this->areValuesEqual($left, $right);

            return $operator === '==' ? $equals : ! $equals;
        }

        if ($left instanceof NumberNode && $right instanceof NumberNode) {
            return $this->compareNumbers($left, $operator, $right);
        }

        return $this->compareValues(
            $this->toSassValueForFormatting($left, $env)->toCss(),
            $operator,
            $this->toSassValueForFormatting($right, $env)->toCss(),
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
            return $this->areNumbersEqual($left, $right);
        }

        if ($left instanceof StringNode && $right instanceof StringNode) {
            return $this->areStringsEqual($left, $right);
        }

        if ($left instanceof ColorNode && $right instanceof ColorNode) {
            return $this->areColorsEqual($left, $right);
        }

        if ($left instanceof ListNode && $right instanceof ListNode) {
            return $this->areListsEqual($left, $right);
        }

        if ($left instanceof MapNode && $right instanceof MapNode) {
            return $this->areMapsEqual($left, $right);
        }

        if ($left instanceof FunctionReference && $right instanceof FunctionReference) {
            return $this->areFunctionRefsEqual($left, $right);
        }

        if ($left instanceof MixinReference && $right instanceof MixinReference) {
            return $this->areMixinRefsEqual($left, $right);
        }

        if ($left instanceof ModuleReference && $right instanceof ModuleReference) {
            return $this->areModuleRefsEqual($left, $right);
        }

        if ($left instanceof FunctionNode && $right instanceof FunctionNode) {
            return $this->areFunctionsEqual($left, $right);
        }

        if ($this->areColorsCrossType($left, $right)) {
            return true;
        }

        return false;
    }

    private function areNumbersEqual(NumberNode $left, NumberNode $right): bool
    {
        if ($left->unit !== $right->unit) {
            if ($left->unit === null || $right->unit === null) {
                return false;
            }

            if (! UnitConverter::compatible($left->unit, $right->unit)) {
                return false;
            }
        }

        $leftValue  = $this->normalizeNumberPrecision((float) $left->value);
        $rightValue = $this->normalizeNumberPrecision((float) $right->value);

        if ($left->unit !== $right->unit) {
            $rightValue = $this->normalizeNumberPrecision(
                UnitConverter::convert($rightValue, $right->unit, $left->unit),
            );
        }

        return abs($leftValue - $rightValue) < 0.00000000001;
    }

    private function areStringsEqual(StringNode $left, StringNode $right): bool
    {
        $leftNormalized  = strtolower(trim($left->value));
        $rightNormalized = strtolower(trim($right->value));

        return $leftNormalized === $rightNormalized;
    }

    private function areColorsEqual(ColorNode $left, ColorNode $right): bool
    {
        $leftRgb  = $this->resolveNamedColorToRgb($left);
        $rightRgb = $this->resolveNamedColorToRgb($right);

        if ($leftRgb === null || $rightRgb === null) {
            return strtolower($left->value) === strtolower($right->value);
        }

        return $this->areRgbColorsEqual($leftRgb, $rightRgb);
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

        $nameLower = strtolower($left->name);

        if (! $this->hasNoneChannel($left) && ! $this->hasNoneChannel($right) && $nameLower !== 'color') {
            $leftRgb  = $this->resolveNamedColorToRgb($left);
            $rightRgb = $this->resolveNamedColorToRgb($right);

            if ($leftRgb !== null && $rightRgb !== null) {
                return $this->areRgbColorsEqual($leftRgb, $rightRgb);
            }
        }

        return false;
    }

    private function hasNoneChannel(FunctionNode $function): bool
    {
        foreach ($function->arguments as $argument) {
            if ($argument instanceof ListNode) {
                foreach ($argument->items as $item) {
                    if ($this->isNoneChannelNode($item)) {
                        return true;
                    }
                }
            } elseif ($this->isNoneChannelNode($argument)) {
                return true;
            }
        }

        return false;
    }

    private function isNoneChannelNode(AstNode $node): bool
    {
        return $node instanceof StringNode
            && ! $node->quoted
            && strtolower(trim($node->value)) === 'none';
    }

    private function hasSignificantMissingChannel(FunctionNode $function): bool
    {
        $name = strtolower($function->name);

        if (! in_array($name, ['hsl', 'hsla', 'hwb'], true)) {
            return $name !== 'color' && $this->hasNoneChannel($function);
        }

        $arguments = $function->arguments;

        if (count($arguments) !== 1 || ! $arguments[0] instanceof ListNode) {
            return $this->hasNoneChannel($function);
        }

        $items = $arguments[0]->items;

        $valueOf = static function (int $index) use ($items): ?float {
            $item = $items[$index] ?? null;

            if (! $item instanceof NumberNode) {
                return null;
            }

            return (float) $item->value;
        };

        foreach ($items as $index => $item) {
            if (! $this->isNoneChannelNode($item)) {
                continue;
            }

            if ($name === 'hsl' || $name === 'hsla') {
                $isPowerless = match ($index) {
                    0       => $valueOf(1) === 0.0 || $valueOf(2) === 0.0 || $valueOf(2) === 100.0,
                    1       => $valueOf(2) === 0.0 || $valueOf(2) === 100.0,
                    2       => $valueOf(1) === 0.0,
                    default => false,
                };
            } else {
                $whiteness = $valueOf(1);
                $blackness = $valueOf(2);

                $isPowerless = match ($index) {
                    0       => $whiteness !== null && $blackness !== null && $whiteness + $blackness >= 100.0,
                    default => false,
                };
            }

            if (! $isPowerless) {
                return true;
            }
        }

        return false;
    }

    private function areFunctionRefsEqual(FunctionReference $left, FunctionReference $right): bool
    {
        if ($left->lockedDefinition !== null && $right->lockedDefinition !== null) {
            return $left->lockedDefinition === $right->lockedDefinition;
        }

        if ($left->lockedDefinition === null && $right->lockedDefinition === null) {
            return $left->name === $right->name && $left->module === $right->module;
        }

        return false;
    }

    private function areMixinRefsEqual(MixinReference $left, MixinReference $right): bool
    {
        if ($left->lockedDefinition !== null && $right->lockedDefinition !== null) {
            return $left->lockedDefinition === $right->lockedDefinition;
        }

        if ($left->lockedDefinition === null && $right->lockedDefinition === null) {
            return $left->name === $right->name;
        }

        return false;
    }

    private function areModuleRefsEqual(ModuleReference $left, ModuleReference $right): bool
    {
        if ($left->builtinName !== null || $right->builtinName !== null) {
            return $left->builtinName === $right->builtinName;
        }

        return $left->scope !== null && $left->scope === $right->scope;
    }

    private function areColorsCrossType(AstNode $left, AstNode $right): bool
    {
        if (
            ($left instanceof FunctionNode && $this->hasSignificantMissingChannel($left))
            || ($right instanceof FunctionNode && $this->hasSignificantMissingChannel($right))
        ) {
            return false;
        }

        $leftRgb  = $this->resolveNamedColorToRgb($left);
        $rightRgb = $this->resolveNamedColorToRgb($right);

        if ($leftRgb === null || $rightRgb === null) {
            return false;
        }

        return $this->areRgbColorsEqual($leftRgb, $rightRgb);
    }

    private function resolveNamedColorToRgb(AstNode $node): ?RgbColor
    {
        if ($node instanceof ColorNode) {
            $literalParser = new LiteralParser();
            $parsed        = $literalParser->toRgb($node->value);

            if ($parsed === null) {
                return null;
            }

            return RgbChannelScale::toByte($parsed);
        }

        if ($node instanceof FunctionNode) {
            $converter = new CssColorFunctionConverter();
            $rgba      = $converter->tryConvertToRgba($node);

            if ($rgba === null) {
                return null;
            }

            return new RgbColor(
                r: $rgba->rValue() * 255.0,
                g: $rgba->gValue() * 255.0,
                b: $rgba->bValue() * 255.0,
                a: $rgba->a,
            );
        }

        return null;
    }

    private function areRgbColorsEqual(RgbColor $left, RgbColor $right): bool
    {
        $epsilon = 0.000000001;

        return abs($left->rValue() - $right->rValue()) < $epsilon
            && abs($left->gValue() - $right->gValue()) < $epsilon
            && abs($left->bValue() - $right->bValue()) < $epsilon
            && abs($left->a - $right->a) < $epsilon;
    }

    private function compareNumbers(NumberNode $left, string $operator, NumberNode $right): bool
    {
        $leftValue  = $this->normalizeNumberPrecision((float) $left->value);
        $rightValue = $this->normalizeNumberPrecision((float) $right->value);

        if (! UnitConverter::compatible($left->unit, $right->unit)) {
            throw new IncompatibleUnitsException(
                (string) new SassNumber($left->value, $left->unit),
                (string) new SassNumber($right->value, $right->unit),
            );
        }

        if ($left->unit !== $right->unit) {
            $rightValue = $this->normalizeNumberPrecision(
                UnitConverter::convert($rightValue, $right->unit, $left->unit),
            );
        }

        return match ($operator) {
            '>='    => $leftValue >= $rightValue,
            '<='    => $leftValue <= $rightValue,
            '>'     => $leftValue > $rightValue,
            '<'     => $leftValue < $rightValue,
            default => false,
        };
    }

    private function normalizeNumberPrecision(float $value): float
    {
        return round($value, 11);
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
