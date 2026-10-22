<?php

declare(strict_types=1);

namespace Bugo\SCSS\Builtins\Color\Support;

use Bugo\SCSS\Exceptions\InvalidColorChannelsException;
use Bugo\SCSS\Nodes\AstNode;
use Bugo\SCSS\Nodes\BooleanNode;
use Bugo\SCSS\Nodes\ColorNode;
use Bugo\SCSS\Nodes\FunctionNode;
use Bugo\SCSS\Nodes\ListNode;
use Bugo\SCSS\Nodes\MapNode;
use Bugo\SCSS\Nodes\NamedArgumentNode;
use Bugo\SCSS\Nodes\NullNode;
use Bugo\SCSS\Nodes\NumberNode;
use Bugo\SCSS\Nodes\StringNode;
use Bugo\SCSS\Runtime\ColorFunctionValue;
use Bugo\SCSS\Values\AstValueInspector;
use Bugo\SCSS\Values\NumberArithmetic;
use Bugo\SCSS\Values\SassCalculation;
use Bugo\SCSS\Values\SlashList;

use function array_key_last;
use function array_slice;
use function array_splice;
use function array_values;
use function count;
use function in_array;
use function max;
use function str_contains;
use function str_starts_with;
use function strtolower;

final readonly class ColorChannelList
{
    private const SPECIAL_NUMBER_FUNCTIONS = ['var', 'env', 'attr', 'calc', 'clamp', 'min', 'max'];

    public static function preservesCallAlpha(string $function, int $argumentCount): bool
    {
        return ModernColorArguments::supportsFunction($function)
            || ($argumentCount === 1 && LegacyColorArguments::supportsFunction($function));
    }

    public static function preserveAlpha(AstNode $input): AstNode
    {
        if ($input instanceof NamedArgumentNode) {
            return new NamedArgumentNode($input->name, self::preserveAlpha($input->value));
        }

        if (! $input instanceof ListNode || $input->separator !== 'space' || $input->bracketed) {
            return $input;
        }

        $items = array_values($input->items);

        for ($index = count($items) - 1; $index >= 0; $index--) {
            $item = $items[$index];

            if (! $item instanceof StringNode || $item->quoted || $item->value !== '/') {
                continue;
            }

            if ($index === count($items) - 1) {
                throw InvalidColorChannelsException::missingAlpha();
            }

            if ($index !== count($items) - 2) {
                return $input;
            }

            return new ListNode([
                new ListNode(array_slice($items, 0, $index), 'space'),
                $items[$index + 1],
            ], 'slash', parenthesized: $input->parenthesized, isComputed: $input->isComputed);
        }

        return $input;
    }

    public static function canExpandChannels(AstNode $node): bool
    {
        if ($node instanceof ColorFunctionValue) {
            return false;
        }

        if ($node instanceof FunctionNode) {
            return in_array(strtolower($node->name), ['var', 'attr'], true);
        }

        if (! $node instanceof StringNode || $node->quoted) {
            return false;
        }

        $value = strtolower($node->value);

        return str_starts_with($value, 'var(') || str_starts_with($value, 'attr(');
    }

    public static function unwrapCssSingleton(AstNode $node): AstNode
    {
        return self::visibleCssOperand($node) ?? $node;
    }

    /**
     * @param list<AstNode> $items
     * @return list<AstNode>
     */
    public static function unwrapSlashChannel(array $items, ?AstNode $alpha): array
    {
        if ($alpha === null || $items === []) {
            return $items;
        }

        $index = array_key_last($items);
        $last  = $items[$index];

        if ($last instanceof ListNode) {
            $operand = self::unwrapCssSingleton($last);

            if ($operand !== $last) {
                $items[$index] = $operand;
            }
        }

        return $items;
    }

    public static function symbolicDivisionUnit(AstNode $channel, ?AstNode $alpha): ?string
    {
        if ($alpha === null) {
            return null;
        }

        $channelOperand = $channel instanceof ListNode ? self::unwrapCssSingleton($channel) : $channel;
        $alphaOperand   = $alpha instanceof ListNode ? self::unwrapCssSingleton($alpha) : $alpha;
        $hasListChannel = $channelOperand !== $channel && $channelOperand instanceof NumberNode;
        $hasListAlpha   = $alphaOperand   !== $alpha && $alphaOperand instanceof NumberNode;

        if ($channelOperand instanceof NumberNode) {
            $channel = $channelOperand;
        }

        if ($alphaOperand instanceof NumberNode) {
            $alpha = $alphaOperand;
        }

        if ($channel instanceof NumberNode && $alpha instanceof NumberNode) {
            if (! $hasListChannel && ! $hasListAlpha) {
                return null;
            }

            $numbers = [$channel, $alpha];
        } elseif ($channel instanceof NumberNode) {
            $numbers = [$channel];
        } elseif ($alpha instanceof NumberNode) {
            $numbers = [$alpha];
        } else {
            return null;
        }

        $productUnit = null;

        foreach ($numbers as $number) {
            $other = $channel === $number ? $alpha : $channel;

            $isSymbolic = $other instanceof StringNode
                || $other instanceof BooleanNode
                || $other instanceof NullNode
                || $other instanceof ListNode
                || $other instanceof MapNode
                || $other instanceof FunctionNode
                || (($hasListChannel || $hasListAlpha) && $other instanceof NumberNode)
                || ($other instanceof ColorNode && $channel === $number);

            if (
                ! $isSymbolic
                || ($other instanceof ColorFunctionValue && $channel !== $number)
            ) {
                continue;
            }

            $unit = $number->unit;

            if ($unit === null) {
                continue;
            }

            if (str_contains($unit, '/')) {
                return $unit;
            }

            if (str_contains($unit, '*')) {
                $productUnit = $unit;
            }
        }

        return $productUnit;
    }

    public static function isSpecialNumberNode(AstNode $node): bool
    {
        if ($node instanceof ColorFunctionValue) {
            return false;
        }

        $operand = SlashList::divisionLeftOperand($node);

        if ($operand !== null) {
            return self::isSpecialNumberNode($operand);
        }

        if ($node instanceof FunctionNode) {
            return in_array(strtolower($node->name), self::SPECIAL_NUMBER_FUNCTIONS, true)
                || self::isCssIfFunction($node);
        }

        if ($node instanceof StringNode && ! $node->quoted) {
            $value = strtolower($node->value);

            foreach (self::SPECIAL_NUMBER_FUNCTIONS as $function) {
                if (str_starts_with($value, $function . '(')) {
                    return true;
                }
            }

            return self::isCssIfFunction($node);
        }

        return false;
    }

    public static function isSpecialChannelNode(AstNode $node): bool
    {
        return self::isSpecialNumberNode($node)
            || ($node instanceof FunctionNode && ! $node instanceof ColorFunctionValue
                && SassCalculation::isCalculationFunctionName($node->name));
    }

    public static function isCssIfFunction(AstNode $node): bool
    {
        if ($node instanceof ColorFunctionValue) {
            return false;
        }

        if ($node instanceof FunctionNode) {
            return strtolower($node->name) === 'if' && $node->modernSyntax;
        }

        return $node instanceof StringNode
            && ! $node->quoted
            && str_starts_with(strtolower($node->value), 'if(');
    }

    public static function isVarNode(AstNode $node): bool
    {
        if ($node instanceof ColorFunctionValue) {
            return false;
        }

        if (
            $node instanceof ListNode
            && $node->separator === 'space'
            && ! $node->bracketed
            && count($node->items) === 1
        ) {
            return self::isVarNode(array_values($node->items)[0]);
        }

        $operand = SlashList::divisionLeftOperand($node);

        if ($operand !== null) {
            return self::isVarNode($operand);
        }

        if ($node instanceof FunctionNode) {
            return strtolower($node->name) === 'var';
        }

        return $node instanceof StringNode
            && ! $node->quoted
            && str_starts_with(strtolower($node->value), 'var(');
    }

    public static function isMissingChannelNode(AstNode $node): bool
    {
        return $node instanceof StringNode
            && ! $node->quoted
            && AstValueInspector::isNoneKeyword($node);
    }

    public static function collapseDivision(AstNode $input): AstNode
    {
        if (
            ! $input instanceof ListNode
            || $input->separator !== 'space'
            || $input->bracketed
        ) {
            return $input;
        }

        $items       = array_values($input->items);
        $changed     = false;
        $hasDivision = false;

        foreach ($items as $position => $item) {
            if ($item instanceof ListNode) {
                $resolved = self::collapseDivision($item);

                if ($resolved !== $item) {
                    $items[$position] = $resolved;
                    $changed          = true;
                }
            } elseif ($item instanceof StringNode && ! $item->quoted && $item->value === '/') {
                $hasDivision = true;
            }
        }

        if (! $changed && ! $hasDivision) {
            return $input;
        }

        $index = 0;

        while ($index < count($items) - 2) {
            $left     = $items[$index];
            $operator = $items[$index + 1];
            $right    = $items[$index + 2];

            if (
                ! $operator instanceof StringNode
                || $operator->quoted
                || $operator->value !== '/'
                || ! $left instanceof NumberNode
                || ! $right instanceof NumberNode
            ) {
                $index++;

                continue;
            }

            [$value, $unit] = NumberArithmetic::calculate(
                $left->value,
                $left->unit,
                '/',
                $right->value,
                $right->unit,
                true,
            );

            array_splice($items, $index, 3, [new NumberNode($value, $unit)]);

            $changed = true;
            $index   = max(0, $index - 1);
        }

        if (! $changed) {
            return $input;
        }

        return count($items) === 1
            ? $items[0]
            : new ListNode(
                $items,
                $input->separator,
                $input->bracketed,
                $input->parenthesized,
                $input->isComputed,
            );
    }

    private static function visibleCssOperand(AstNode $node): ?AstNode
    {
        if (
            $node instanceof NullNode
            || ($node instanceof MapNode && $node->isEmptyList)
            || ($node instanceof StringNode && ! $node->quoted && $node->value === '')
        ) {
            return null;
        }

        if (! $node instanceof ListNode || $node->bracketed) {
            return $node;
        }

        $single = null;

        foreach ($node->items as $item) {
            $visible = self::visibleCssOperand($item);

            if ($visible === null) {
                continue;
            }

            if ($single !== null) {
                return $node;
            }

            $single = $visible;
        }

        return $single;
    }
}
