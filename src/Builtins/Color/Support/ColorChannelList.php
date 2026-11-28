<?php

declare(strict_types=1);

namespace Bugo\SCSS\Builtins\Color\Support;

use Bugo\SCSS\Exceptions\InvalidColorChannelsException;
use Bugo\SCSS\Nodes\AstNode;
use Bugo\SCSS\Nodes\ListNode;
use Bugo\SCSS\Nodes\NamedArgumentNode;
use Bugo\SCSS\Nodes\StringNode;

use function array_slice;
use function array_values;
use function count;

final readonly class ColorChannelList
{
    public static function preservesCallAlpha(string $function, int $argumentCount): bool
    {
        $space = ColorChannelSchema::spaceForFunction($function);

        return $space !== null && ($argumentCount === 1 || ! ColorChannelSchema::isLegacySpace(
            $space,
        ));
    }

    public static function preserveAlpha(AstNode $input): AstNode
    {
        if ($input instanceof NamedArgumentNode) {
            return new NamedArgumentNode($input->name, self::preserveAlpha($input->value));
        }

        if (! $input instanceof ListNode || ! $input->isUnbracketedSpaceSeparated()) {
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

            return new ListNode(
                [
                    new ListNode(array_slice($items, 0, $index), 'space'),
                    $items[$index + 1],
                ],
                'slash',
                parenthesized: $input->parenthesized,
                isComputed: $input->isComputed,
            );
        }

        return $input;
    }
}
