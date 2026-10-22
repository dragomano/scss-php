<?php

declare(strict_types=1);

namespace Bugo\SCSS\Builtins\Color\Support;

use Bugo\SCSS\Exceptions\InvalidColorChannelsException;
use Bugo\SCSS\Exceptions\MissingFunctionArgumentsException;
use Bugo\SCSS\Exceptions\UnknownColorChannelException;
use Bugo\SCSS\Exceptions\UnsupportedColorSpaceException;
use Bugo\SCSS\Nodes\AstNode;
use Bugo\SCSS\Nodes\NumberNode;
use Bugo\SCSS\Nodes\StringNode;
use Bugo\SCSS\Values\AstValueInspector;

use function strtolower;

final readonly class ColorModificationArguments
{
    public static function space(AstNode $node, string $context): string
    {
        if (! $node instanceof StringNode) {
            throw new MissingFunctionArgumentsException($context, 'string arguments');
        }

        if ($node->quoted) {
            throw InvalidColorChannelsException::quotedSpace();
        }

        $space = ColorChannelSchema::canonicalSpace($node->value);

        if (! isset(ColorChannelSchema::SPACE_CHANNEL_TYPES[$space])) {
            throw new UnsupportedColorSpaceException($space, $context);
        }

        return $space;
    }

    /**
     * @param array<string, AstNode> $named
     * @return array<string, ?float>
     */
    public static function parse(
        array $named,
        string $space,
        string $mode,
        string $context,
    ): array {
        $schema = new ColorChannelSchema();
        $types  = ColorChannelSchema::SPACE_CHANNEL_TYPES[$space];
        $values = [];

        foreach ($named as $name => $node) {
            $channel = strtolower($name);
            $index   = $schema->indexForSpace($space, $channel);

            if ($index === null) {
                throw new UnknownColorChannelException($space, $channel);
            }

            $type = $index === 3 ? 'alpha' : $types[$index];

            if ($mode === 'scale' && $type === 'hue') {
                throw InvalidColorChannelsException::notScalable($channel);
            }

            if (
                $mode === 'change'
                && $node instanceof StringNode
                && ! $node->quoted
                && AstValueInspector::isNoneKeyword($node)
            ) {
                $values[$channel] = null;

                continue;
            }

            if (! $node instanceof NumberNode) {
                throw new MissingFunctionArgumentsException($context, 'number arguments');
            }

            $values[$channel] = ColorChannelDecoder::decodeModification(
                $node->value,
                $node->unit,
                $type,
                $channel,
                $mode,
                $space,
            );
        }

        return $values;
    }
}
