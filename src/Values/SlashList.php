<?php

declare(strict_types=1);

namespace Bugo\SCSS\Values;

use Bugo\SCSS\Nodes\ListNode;
use Bugo\SCSS\Nodes\StringNode;

use function count;
use function trim;

final class SlashList
{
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
