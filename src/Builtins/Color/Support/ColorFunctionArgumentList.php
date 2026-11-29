<?php

declare(strict_types=1);

namespace Bugo\SCSS\Builtins\Color\Support;

use Bugo\SCSS\Nodes\AstNode;
use Bugo\SCSS\Nodes\FunctionNode;
use Bugo\SCSS\Nodes\ListNode;
use Bugo\SCSS\Nodes\StringNode;

use function array_slice;
use function count;

final readonly class ColorFunctionArgumentList
{
    /**
     * @return array<int, AstNode>
     */
    public function expandArguments(FunctionNode $function): array
    {
        if (
            count($function->arguments) === 1
            && $function->arguments[0] instanceof ListNode
            && $function->arguments[0]->separator === 'space'
        ) {
            return $function->arguments[0]->items;
        }

        return $function->arguments;
    }

    /**
     * @param array<int, AstNode> $items
     * @return array{0: array<int, AstNode>, 1: ?AstNode}
     */
    public function splitChannelsAndAlpha(array $items, bool $allowFourthAsAlpha = true): array
    {
        $channels      = [];
        $alpha         = null;
        $separatorSeen = false;

        foreach ($items as $item) {
            if ($separatorSeen) {
                $alpha = $item;

                break;
            }

            if ($item instanceof StringNode && $item->value === '/') {
                $separatorSeen = true;

                continue;
            }

            if ($item instanceof ListNode && ! $item->bracketed && count($item->items) === 3) {
                $triple = $item->items;

                if ($triple[1] instanceof StringNode && $triple[1]->value === '/') {
                    $channels[]    = $triple[0];
                    $alpha         = $triple[2];
                    $separatorSeen = true;

                    continue;
                }
            }

            $channels[] = $item;
        }

        if ($allowFourthAsAlpha && ! $separatorSeen && count($channels) > 3) {
            $alpha    = $channels[3];
            $channels = array_slice($channels, 0, 3);
        }

        return [$channels, $alpha];
    }
}
