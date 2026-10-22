<?php

declare(strict_types=1);

namespace Bugo\SCSS\Output;

use function count;
use function in_array;

final class SlashOperatorCompactor
{
    /**
     * @param array<int, bool> $isOperator
     * @param list<string> $items
     * @return list<string>
     */
    public static function compact(array $isOperator, array $items): array
    {
        $count = count($items);

        if ($count < 3) {
            return $items;
        }

        if (! in_array(true, $isOperator, true)) {
            return $items;
        }

        $result   = [];
        $current  = '';
        $previous = null;

        foreach ($items as $index => $item) {
            if ($previous !== null && ! ($isOperator[$index] || $isOperator[$previous])) {
                $result[] = $current;
                $current  = $item;
            } else {
                $current .= $item;
            }

            $previous = $index;
        }

        $result[] = $current;

        return $result;
    }
}
