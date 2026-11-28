<?php

declare(strict_types=1);

namespace Bugo\SCSS\Values;

use Bugo\SCSS\Nodes\AstNode;
use Bugo\SCSS\Nodes\ListNode;
use Bugo\SCSS\Nodes\StringNode;

use function array_values;
use function count;
use function trim;

final class SlashList
{
    public static function divisionLeftOperand(AstNode $input): ?AstNode
    {
        if (
            ! $input instanceof ListNode
            || ! $input->isUnbracketedSpaceSeparated()
            || count($input->items) < 3
            || count($input->items) % 2 === 0
        ) {
            return null;
        }

        $items = array_values($input->items);

        for ($index = 1; $index < count($items); $index += 2) {
            $operator = $items[$index];

            if (
                ! $operator instanceof StringNode
                || $operator->quoted
                || $operator->value !== '/'
            ) {
                return null;
            }
        }

        return $items[0];
    }

    public static function isDivisionOperator(?SassValue $value): bool
    {
        return $value instanceof SassSlashOperator
            || ($value instanceof SassString && $value->value === '/');
    }

    public static function isValueToken(SassValue $value): bool
    {
        return $value instanceof SassSlashOperator
            || ($value instanceof SassString && ! $value->quoted && trim(
                $value->value,
            ) === '/');
    }

    public static function containsToken(ListNode $value, bool $topLevelOnly = false): bool
    {
        if ($value->separator !== 'space' || count($value->items) < 3) {
            return false;
        }

        foreach ($value->items as $index => $item) {
            if ($topLevelOnly && $index % 2 !== 0) {
                continue;
            }

            if ($item instanceof StringNode && trim($item->value) === '/') {
                return true;
            }
        }

        return false;
    }
}
