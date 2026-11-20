<?php

declare(strict_types=1);

namespace Bugo\SCSS\Builtins\Color\Conversion;

use Bugo\Iris\LiteralParser;
use Bugo\SCSS\Builtins\Color\Support\ColorChannelDecoder;
use Bugo\SCSS\Builtins\Color\Support\ColorChannelSchema;
use Bugo\SCSS\Builtins\Color\Support\RgbChannelScale;
use Bugo\SCSS\Parser\Support\CssNamedColors;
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
use function ctype_xdigit;
use function in_array;
use function str_starts_with;
use function strlen;
use function strtolower;
use function trim;

final readonly class ColorValueConverter
{
    public function __construct(private LiteralParser $literalParser = new LiteralParser()) {}

    public function fromLiteral(string $literal): ?SassColor
    {
        $hex = self::literalHex($literal);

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
            [
                $rgb->rValue(),
                $rgb->gValue(),
                $rgb->bValue(),
            ],
            $rgb->a,
            representation: $literal,
        );
    }

    public static function isLiteral(string $literal): bool
    {
        return self::literalHex($literal) !== null;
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

                if ($channels instanceof SassList && ! $channels->bracketed && $channels->separator === 'space') {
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

            if (! in_array($space, ColorChannelSchema::GENERIC_COLOR_SPACES, true)) {
                return null;
            }

            $space = $space === 'xyz-d65' ? 'xyz' : $space;
        }

        $types = ColorChannelSchema::SPACE_CHANNEL_TYPES[$space];

        $tail = $items[2] ?? null;

        if (count($items) === 3 && $tail instanceof SassList && ! $tail->bracketed
            && $tail->separator === 'space' && count($tail->items) === 3 && $this->isSlash($tail->items[1])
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

    private static function literalHex(string $literal): ?string
    {
        $normalized = strtolower(trim($literal));
        $hex        = CssNamedColors::NAMED_HEX[$normalized] ?? $normalized;

        if (! str_starts_with($hex, '#') || ! in_array(strlen($hex), [4, 5, 7, 9], true)) {
            return null;
        }

        for ($index = 1, $length = strlen($hex); $index < $length; $index++) {
            if ($hex[$index] >= "\x80" || ! ctype_xdigit($hex[$index])) {
                return null;
            }
        }

        return $hex;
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
