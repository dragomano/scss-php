<?php

declare(strict_types=1);

namespace Bugo\SCSS\Builtins\Color\Support;

use Bugo\SCSS\Exceptions\InvalidColorChannelsException;
use Bugo\SCSS\Exceptions\MissingFunctionArgumentsException;
use Bugo\SCSS\Nodes\AstNode;
use Bugo\SCSS\Nodes\NumberNode;

use function array_key_first;
use function count;
use function in_array;

final readonly class LegacyColorArguments
{
    public static function supportsFunction(string $name): bool
    {
        return in_array($name, ['rgb', 'rgba', 'hsl', 'hsla', 'hwb'], true);
    }

    /**
     * @param array<int, AstNode> $positional
     * @param array<string, AstNode> $named
     * @return list<AstNode>
     */
    public static function bind(
        string $name,
        array $positional,
        array $named,
        string $context,
        bool $channelsOnly = false,
    ): array {
        $count = count($positional) + count($named);
        $isRgb = $name === 'rgb' || $name === 'rgba';

        if (! $channelsOnly && $count >= 3) {
            $names = match ($name) {
                'rgb',
                'rgba'  => ['red', 'green', 'blue', 'alpha'],
                'hwb'   => ['hue', 'whiteness', 'blackness', 'alpha'],
                default => ['hue', 'saturation', 'lightness', 'alpha'],
            };

            $required = 3;
        } elseif (! $channelsOnly && $isRgb && $count === 2) {
            $names    = ['color', 'alpha'];
            $required = 2;
        } elseif (! $channelsOnly && ($name === 'hsl' || $name === 'hsla') && $count === 2) {
            $names    = ['hue', 'saturation'];
            $required = 2;
        } else {
            $names    = ['channels'];
            $required = 1;
        }

        if (count($positional) > count($names)) {
            throw InvalidColorChannelsException::constructorArguments(
                count($positional),
                count($names),
            );
        }

        $arguments = [];

        foreach ($names as $index => $parameter) {
            if (isset($positional[$index], $named[$parameter])) {
                throw InvalidColorChannelsException::duplicateArgument($parameter);
            }

            $input = $positional[$index] ?? $named[$parameter] ?? null;

            if ($input === null && $index < $required) {
                throw MissingFunctionArgumentsException::required($context, $parameter);
            }

            if ($input !== null) {
                $arguments[] = $input;
            }

            unset($named[$parameter]);
        }

        if ($named !== []) {
            throw InvalidColorChannelsException::unknownArgument(array_key_first($named));
        }

        if (
            ($name === 'hsl' || $name === 'hsla')
            && count($arguments) === 2
            && ! ColorChannelList::canExpandChannels($arguments[0])
            && ! ColorChannelList::canExpandChannels($arguments[1])
        ) {
            throw MissingFunctionArgumentsException::required($context, 'lightness');
        }

        return $arguments;
    }

    public static function rgbChannel(AstNode $node, string $channel, string $context): float
    {
        return self::boundedNumber($node, 'byte', $channel, $context, 255.0);
    }

    public static function alpha(?AstNode $node, string $context): float
    {
        return $node === null
            ? 1.0
            : self::boundedNumber($node, 'alpha', 'alpha', $context, 1.0);
    }

    public static function hwbChannel(AstNode $node, string $channel, string $context): float
    {
        $number = self::number($node, $context);

        return ColorChannelDecoder::decodeHwbConstructorChannel(
            $number->value,
            $number->unit,
            $channel,
        );
    }

    private static function boundedNumber(
        AstNode $node,
        string $type,
        string $channel,
        string $context,
        float $maximum,
    ): float {
        $number = self::number($node, $context);

        return ColorChannelDecoder::clamp(
            ColorChannelDecoder::decodeConstructor(
                $number->value,
                $number->unit,
                $type,
                $channel,
            ),
            $maximum,
        );
    }

    private static function number(AstNode $node, string $context): NumberNode
    {
        if (! $node instanceof NumberNode) {
            throw new MissingFunctionArgumentsException($context, 'number arguments');
        }

        return $node;
    }
}
