<?php

declare(strict_types=1);

namespace Bugo\SCSS\Builtins\Color\Support;

use Bugo\SCSS\Exceptions\DeferToCssFunctionException;
use Bugo\SCSS\Exceptions\InvalidColorChannelsException;
use Bugo\SCSS\Exceptions\MissingFunctionArgumentsException;
use Bugo\SCSS\Exceptions\UnsupportedColorSpaceException;
use Bugo\SCSS\Nodes\AstNode;
use Bugo\SCSS\Nodes\NumberNode;
use Bugo\SCSS\Nodes\StringNode;
use Bugo\SCSS\Values\CssValueValidator;

use function array_key_first;
use function array_slice;
use function array_values;
use function count;
use function in_array;
use function str_contains;

final readonly class ModernColorArguments
{
    public static function supportsFunction(string $name): bool
    {
        return in_array($name, ['lab', 'lch', 'oklab', 'oklch', 'color'], true);
    }

    /**
     * @param array<int, AstNode> $positional
     * @param array<string, AstNode> $named
     */
    public static function bind(
        string $name,
        array $positional,
        array $named,
        string $context,
    ): AstNode {
        $parameter = $name === 'color' ? 'description' : 'channels';

        if (count($positional) > 1) {
            throw InvalidColorChannelsException::constructorArguments(count($positional));
        }

        $input = $positional[0] ?? $named[$parameter] ?? null;

        if ($input === null) {
            throw MissingFunctionArgumentsException::required($context, $parameter);
        }

        if (isset($positional[0], $named[$parameter])) {
            throw InvalidColorChannelsException::duplicateArgument($parameter);
        }

        unset($named[$parameter]);

        if ($named !== []) {
            throw InvalidColorChannelsException::unknownArgument(array_key_first($named));
        }

        return $input;
    }

    /**
     * @param array<int, AstNode> $items
     * @return array{string, array{0: ?float, 1: ?float, 2: ?float}, ?float}
     */
    public static function decode(
        string $name,
        array $items,
        ?AstNode $alphaNode,
        string $context,
    ): array {
        $originalAlpha = $alphaNode;

        $alphaNode = $alphaNode === null
            ? null
            : ColorChannelList::unwrapCssSingleton($alphaNode);

        $space = $name;
        $items = array_values($items);

        $symbolicUnit = $items === []
            ? null
            : ColorChannelList::symbolicDivisionUnit($items[count($items) - 1], $originalAlpha);

        $items     = ColorChannelList::unwrapSlashChannel($items, $originalAlpha);
        $arguments = $alphaNode === null ? $items : [...$items, $alphaNode];

        if ($symbolicUnit !== null && str_contains($symbolicUnit, '/')) {
            self::deferToCss($arguments, $context);
        }

        $description = $items[0] ?? null;

        $hasExpandableDescription = ($name === 'color' || count($items) === 1)
            && $description !== null
            && (ColorChannelList::canExpandChannels($description) || ColorChannelList::isCssIfFunction($description));

        if (count($items) === 1 && $hasExpandableDescription) {
            self::deferToCss($arguments, $context);
        }

        if ($name === 'color') {
            if (! $hasExpandableDescription) {
                if (! $description instanceof StringNode || $description->quoted) {
                    throw new MissingFunctionArgumentsException(
                        $context,
                        'an unquoted color space name',
                    );
                }

                $space = ColorChannelSchema::canonicalSpace($description->value);

                if (! in_array($space, ColorChannelSchema::GENERIC_COLOR_SPACES, true)) {
                    throw new UnsupportedColorSpaceException($space, $context);
                }

            }

            $items = array_slice($items, 1);
        }

        if ($items === []) {
            throw InvalidColorChannelsException::constructorChannels($space, 0);
        }

        $hasSpecialChannel = false;
        $lastIndex         = count($items) - 1;

        foreach ($items as $index => $item) {
            if ($item instanceof NumberNode || ColorChannelList::isMissingChannelNode($item)) {
                continue;
            }

            $isSpecial = $alphaNode !== null && $index === $lastIndex
                ? ColorChannelList::isSpecialNumberNode($item)
                : ColorChannelList::isSpecialChannelNode($item);

            if (! $isSpecial) {
                throw new MissingFunctionArgumentsException($context, 'number arguments');
            }

            $hasSpecialChannel = true;
        }

        if (
            $alphaNode !== null
            && (ColorChannelList::isSpecialNumberNode($alphaNode)
            || (
                $symbolicUnit !== null
                && (
                    $alphaNode instanceof NumberNode
                    || ColorChannelList::isMissingChannelNode($alphaNode)
                )
            ))
        ) {
            self::deferToCss($arguments, $context);
        }

        $alpha = $alphaNode === null
            ? 1.0
            : ColorChannelDecoder::normalizeAlpha(
                self::channel($alphaNode, 'alpha', 'alpha', $context),
            );

        if ($hasSpecialChannel || ($name === 'color' && $hasExpandableDescription)) {
            self::deferToCss($arguments, $context);
        }

        if (count($items) !== 3) {
            throw InvalidColorChannelsException::constructorChannels($space, count($items));
        }

        $types    = ColorChannelSchema::SPACE_CHANNEL_TYPES[$space];
        $channels = [];
        $names    = (new ColorChannelSchema())->channelNamesForSpace($space);

        foreach ($types as $index => $type) {
            $channels[] = self::channel($items[$index], $type, $names[$index], $context);
        }

        return [
            $space,
            ColorChannelDecoder::normalizeConstructorChannels($space, [$channels[0], $channels[1], $channels[2]]),
            $alpha,
        ];
    }

    /** @param array<int, AstNode> $arguments */
    private static function deferToCss(array $arguments, string $context): never
    {
        CssValueValidator::validateArguments($arguments);

        throw new DeferToCssFunctionException(
            $context . ' should be emitted as a CSS function.',
        );
    }

    private static function channel(
        AstNode $node,
        string $type,
        string $channel,
        string $context,
    ): ?float {
        if (ColorChannelList::isMissingChannelNode($node)) {
            return null;
        }

        if (! $node instanceof NumberNode) {
            throw new MissingFunctionArgumentsException($context, 'number arguments');
        }

        return ColorChannelDecoder::decodeConstructor(
            $node->value,
            $node->unit,
            $type,
            $channel,
        );
    }
}
