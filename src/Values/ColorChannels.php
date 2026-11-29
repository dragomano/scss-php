<?php

declare(strict_types=1);

namespace Bugo\SCSS\Values;

use Bugo\SCSS\Builtins\Color\Conversion\DartColorMath;
use Bugo\SCSS\Builtins\Color\Support\ColorChannelDecoder;
use Bugo\SCSS\Builtins\Color\Support\ColorChannelSchema;
use Bugo\SCSS\Exceptions\UnknownColorChannelException;
use Bugo\SCSS\Exceptions\UnsupportedColorSpaceException;

final class ColorChannels
{
    /**
     * @param array{0: ?float, 1: ?float, 2: ?float} $channels
     * @param array{0: float, 1: float, 2: float}|null $originSrgbChannels
     * @return array{float, ?string}
     */
    public static function read(
        string $space,
        array $channels,
        ?float $alpha,
        string $channel,
        ?string $targetSpace = null,
        ?array $originSrgbChannels = null,
    ): array {
        $targetSpace ??= $space;

        $index = self::index($targetSpace, $channel);

        if ($index === 3) {
            return [$alpha ?? 0.0, null];
        }

        $converted = ColorConversion::convertChannels(
            $space,
            $channels,
            $targetSpace,
            $originSrgbChannels,
        );
        $value     = $converted[$index] ?? 0.0;
        $type      = ColorChannelSchema::SPACE_CHANNEL_TYPES[ColorChannelSchema::canonicalSpace(
            $targetSpace,
        )][$index];

        if ($type === 'hue') {
            return [(new DartColorMath())->normalizeHue($value), 'deg'];
        }

        return match ($type) {
            'fraction01'  => [$value * 100.0, '%'],
            'percent',
            'percent-flex',
            'percent-sat' => [$value, '%'],
            default       => [$value, null],
        };
    }

    public static function isMissing(SassColor $color, string $channel): bool
    {
        $index = self::index($color->space, $channel);

        return $index === 3 ? $color->alpha === null : $color->channels[$index] === null;
    }

    public static function isPowerless(
        SassColor $color,
        string $channel,
        ?string $space = null,
    ): bool {
        $space ??= $color->space;

        self::index($space, $channel);

        if ($channel !== 'hue') {
            return false;
        }

        $channels = ColorConversion::convertChannels(
            $color->space,
            $color->channels,
            $space,
            $color->originSrgbChannels,
        );

        return ColorChannelDecoder::hasPowerlessHue(
            ColorChannelSchema::canonicalSpace($space),
            $channels,
        );
    }

    /**
     * @param string $space
     * @param string $channel
     * @return 0|1|2|3
     */
    private static function index(string $space, string $channel): int
    {
        $space = ColorChannelSchema::canonicalSpace($space);

        if (! isset(ColorChannelSchema::SPACE_CHANNEL_TYPES[$space])) {
            throw new UnsupportedColorSpaceException($space, 'channel');
        }

        $index = (new ColorChannelSchema())->indexForSpace($space, $channel);

        if ($index === null) {
            throw new UnknownColorChannelException($space, $channel);
        }

        return $index;
    }
}
