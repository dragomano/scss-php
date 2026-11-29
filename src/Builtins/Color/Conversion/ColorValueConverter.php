<?php

declare(strict_types=1);

namespace Bugo\SCSS\Builtins\Color\Conversion;

use Bugo\Iris\LiteralParser;
use Bugo\SCSS\Builtins\Color\Support\ColorChannelDecoder;
use Bugo\SCSS\Builtins\Color\Support\ColorChannelSchema;
use Bugo\SCSS\Builtins\Color\Support\RgbChannelScale;
use Bugo\SCSS\Parser\Support\CssColorLiteral;
use Bugo\SCSS\Values\SassColor;
use Bugo\SCSS\Values\SassCssFunction;
use Bugo\SCSS\Values\SassList;
use Bugo\SCSS\Values\SassNumber;
use Bugo\SCSS\Values\SassSlashOperator;
use Bugo\SCSS\Values\SassString;
use Bugo\SCSS\Values\SassValue;

use function array_merge;
use function array_pop;
use function array_shift;
use function array_slice;
use function count;
use function strtolower;

final readonly class ColorValueConverter
{
    public function __construct(private LiteralParser $literalParser = new LiteralParser()) {}

    public function fromLiteral(string $literal): ?SassColor
    {
        $hex = CssColorLiteral::toHex($literal);

        if ($hex === null) {
            return null;
        }

        $parsed = $this->literalParser->toRgb($hex);

        if ($parsed === null) {
            return null;
        }

        $rgb = RgbChannelScale::toByte($parsed);

        return new SassColor(
            'rgb',
            [$rgb->rValue(), $rgb->gValue(), $rgb->bValue()],
            $rgb->a,
            representation: $literal,
        );
    }

    public function fromFunction(SassCssFunction $function): ?SassColor
    {
        $space = ColorChannelSchema::spaceForFunction($function->name);

        if ($space === null) {
            return null;
        }

        $items = $function->arguments;
        $first = $items[0] ?? null;

        if (count($items) === 1 && $first instanceof SassList && ! $first->bracketed) {
            if ($first->separator === 'space') {
                $items = $first->items;
            } elseif ($first->separator === 'slash' && count($first->items) === 2) {
                [$channels, $alpha] = $first->items;

                if (
                    $channels instanceof SassList
                    && $channels->isUnbracketedSpaceSeparated()
                ) {
                    $items = [...$channels->items, new SassSlashOperator(), $alpha];
                }
            }
        }

        if ($space === 'color') {
            $spaceName = array_shift($items);

            if (! $spaceName instanceof SassString || $spaceName->quoted) {
                return null;
            }

            $space = strtolower($spaceName->value);

            if (! ColorChannelSchema::isGenericSpace($space)) {
                return null;
            }

            $space = $space === 'xyz-d65' ? 'xyz' : $space;
        }

        $types = ColorChannelSchema::SPACE_CHANNEL_TYPES[$space];

        $tail = $items[2] ?? null;

        if (
            count($items) === 3
            && $tail instanceof SassList
            && $tail->isUnbracketedSpaceSeparated()
            && count($tail->items) === 3
            && $this->isSlash($tail->items[1])
        ) {
            $items = array_merge(array_slice($items, 0, 2), $tail->items);
        }

        $alphaNode = null;

        if (count($items) === 5 && $this->isSlash($items[3])) {
            $alphaNode = array_pop($items);

            array_pop($items);
        } elseif (count($items) === 4) {
            $alphaNode = array_pop($items);
        }

        if (count($items) !== 3) {
            return null;
        }

        $channels = [];

        foreach ($types as $index => $type) {
            $item = $items[$index];

            if (! $this->isChannel($item, $type)) {
                return null;
            }

            $channels[] = $this->channel($item, $type);
        }

        if ($alphaNode !== null && ! $this->isChannel($alphaNode, 'alpha')) {
            return null;
        }

        [$firstChannel, $secondChannel, $thirdChannel] = $channels;

        if ($space === 'hwb') {
            [$whiteness, $blackness] = ColorChannelDecoder::normalizeHwb(
                $secondChannel ?? 0.0,
                $thirdChannel ?? 0.0,
            );

            $secondChannel = $secondChannel === null ? null : $whiteness;
            $thirdChannel  = $thirdChannel === null ? null : $blackness;
        } elseif ($space !== 'rgb' && $space !== 'hsl') {
            [$firstChannel, $secondChannel, $thirdChannel] = ColorChannelDecoder::normalizeConstructorChannels(
                $space,
                [$firstChannel, $secondChannel, $thirdChannel],
            );
        }

        return new SassColor(
            $space,
            [$firstChannel, $secondChannel, $thirdChannel],
            $alphaNode === null ? 1.0 : $this->channel($alphaNode, 'alpha'),
            representation: $function,
        );
    }

    private function isSlash(SassValue $value): bool
    {
        return $value instanceof SassSlashOperator
            || ($value instanceof SassString && ! $value->quoted && $value->value === '/');
    }

    private function isChannel(SassValue $value, string $type): bool
    {
        if ($value instanceof SassString) {
            return ! $value->quoted && strtolower($value->value) === 'none';
        }

        if (! $value instanceof SassNumber) {
            return false;
        }

        return ColorChannelDecoder::supportsUnit($value->unit, $type);
    }

    private function channel(SassValue $value, string $type): ?float
    {
        return $value instanceof SassNumber
            ? ColorChannelDecoder::decode((float) $value->value, $value->unit, $type)
            : null;
    }
}
