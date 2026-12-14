<?php

declare(strict_types=1);

namespace Bugo\SCSS\Values;

use Bugo\SCSS\Builtins\Color\Conversion\DartColorMath;
use Bugo\SCSS\Builtins\Color\Support\ColorChannelSchema;
use Bugo\SCSS\Exceptions\UnsupportedColorSpaceException;

use function in_array;

final class ColorGamut
{
    public const array UNBOUNDED_SPACES = ['xyz', 'xyz-d50', 'lab', 'lch', 'oklab', 'oklch'];

    /**
     * @param array{0: ?float, 1: ?float, 2: ?float} $channels
     * @param array{0: float, 1: float, 2: float}|null $originSrgbChannels
     */
    public static function contains(
        string $source,
        array $channels,
        ?string $space = null,
        ?array $originSrgbChannels = null,
    ): bool {
        $source = ColorChannelSchema::canonicalSpace($source);
        $target = ColorChannelSchema::canonicalSpace($space ?? $source);

        if (! isset(ColorChannelSchema::SPACE_CHANNEL_TYPES[$source])) {
            throw new UnsupportedColorSpaceException($source, 'is-in-gamut');
        }

        if (! isset(ColorChannelSchema::SPACE_CHANNEL_TYPES[$target])) {
            throw new UnsupportedColorSpaceException($target, 'is-in-gamut');
        }

        if (in_array($target, self::UNBOUNDED_SPACES, true)) {
            return true;
        }

        $gamut = match ($target) {
            'hsl',
            'hwb'   => 'rgb',
            default => $target,
        };

        if ($source !== $gamut) {
            $channels = (new DartColorMath())->convert(
                $originSrgbChannels === null ? ($source === 'xyz' ? 'xyz-d65' : $source) : 'srgb',
                $gamut,
                $originSrgbChannels ?? $channels,
            );
        }

        return self::containsChannels($gamut, $channels);
    }

    /**
     * @param array<int, ?float> $channels
     */
    public static function containsChannels(string $space, array $channels): bool
    {
        $max = match ($space) {
            'rgb'        => 255.0,
            'hsl', 'hwb' => 100.0,
            default      => 1.0,
        };

        $math = new DartColorMath();

        foreach ($channels as $index => $channel) {
            if (
                $channel === null
                || (
                    $index === 0
                    && (
                        $space === 'hsl'
                        || $space === 'hwb'
                    )
                )
            ) {
                continue;
            }

            if (
                ! $math->fuzzyEquals($channel, 0.0)
                && ! $math->fuzzyEquals($channel, $max)
                && (
                    $channel < 0.0
                    || $channel > $max
                )
            ) {
                return false;
            }
        }

        return true;
    }
}
