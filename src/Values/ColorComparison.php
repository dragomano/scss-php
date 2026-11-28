<?php

declare(strict_types=1);

namespace Bugo\SCSS\Values;

use Bugo\SCSS\Builtins\Color\Conversion\DartColorMath;
use Bugo\SCSS\Builtins\Color\Support\ColorChannelSchema;

use function abs;
use function round;

final class ColorComparison
{
    public static function equals(SassColor $left, SassColor $right): bool
    {
        if (! self::channelEquals($left->alpha, $right->alpha)) {
            return false;
        }

        $leftSpace  = ColorChannelSchema::canonicalSpace($left->space);
        $rightSpace = ColorChannelSchema::canonicalSpace($right->space);

        if ($leftSpace === $rightSpace) {
            return self::channelsEqual($left->channels, $right->channels, $leftSpace);
        }

        if (
            ! ColorChannelSchema::isLegacySpace($leftSpace)
            || ! ColorChannelSchema::isLegacySpace($rightSpace)
        ) {
            return false;
        }

        return self::channelEquals(
            $leftSpace === 'rgb' ? $left->alpha : ($left->alpha ?? 0.0),
            $rightSpace === 'rgb' ? $right->alpha : ($right->alpha ?? 0.0),
        )
            && self::channelsEqual(
                self::rgbChannels($left),
                self::rgbChannels($right),
                'rgb',
            );
    }

    public static function same(SassColor $left, SassColor $right): bool
    {
        return self::sameRgba(self::rgbaForSameness($left), self::rgbaForSameness($right));
    }

    /**
     * @param array{float, float, float, float} $left RGB bytes and alpha.
     * @param array{float, float, float, float} $right RGB bytes and alpha.
     */
    public static function sameRgba(array $left, array $right): bool
    {
        return abs($left[0] - $right[0]) < 0.000001
            && abs($left[1] - $right[1]) < 0.000001
            && abs($left[2] - $right[2]) < 0.000001
            && abs($left[3] - $right[3]) < 0.000001;
    }

    public static function channelEquals(?float $left, ?float $right): bool
    {
        if ($left === $right) {
            return true;
        }

        return $left !== null && $right !== null
            && abs($left - $right) <= 1e-11
            && round($left * 1e11) === round($right * 1e11);
    }

    /**
     * @param array{0: ?float, 1: ?float, 2: ?float} $left
     * @param array{0: ?float, 1: ?float, 2: ?float} $right
     */
    private static function channelsEqual(array $left, array $right, string $space): bool
    {
        $hueIndex = match ($space) {
            'hsl', 'hwb'   => 0,
            'lch', 'oklch' => 2,
            default        => null,
        };

        foreach ($left as $index => $channel) {
            $other = $right[$index];

            if ($index === $hueIndex) {
                $math    = new DartColorMath();
                $channel = $channel === null ? null : $math->normalizeHue($channel);
                $other   = $other   === null ? null : $math->normalizeHue($other);
            }

            if (! self::channelEquals($channel, $other)) {
                return false;
            }
        }

        return true;
    }

    /** @return array{0: ?float, 1: ?float, 2: ?float} */
    private static function rgbChannels(SassColor $color): array
    {
        $space = ColorChannelSchema::canonicalSpace($color->space);

        if ($space === 'rgb') {
            return $color->channels;
        }

        if ($color->originSrgbChannels !== null) {
            return [
                $color->originSrgbChannels[0] * 255.0,
                $color->originSrgbChannels[1] * 255.0,
                $color->originSrgbChannels[2] * 255.0,
            ];
        }

        $channels = (new DartColorMath())->convert($space, 'rgb', $color->channels);

        return [$channels[0] ?? null, $channels[1] ?? null, $channels[2] ?? null];
    }

    /** @return array{float, float, float, float} */
    private static function rgbaForSameness(SassColor $color): array
    {
        $channels = ColorConversion::numericChannels(
            $color->space,
            $color->channels,
            'srgb',
            $color->originSrgbChannels,
        );

        return [
            $channels[0] * 255.0,
            $channels[1] * 255.0,
            $channels[2] * 255.0,
            $color->alpha ?? 0.0,
        ];
    }
}
