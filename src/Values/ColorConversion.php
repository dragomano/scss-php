<?php

declare(strict_types=1);

namespace Bugo\SCSS\Values;

use Bugo\Iris\SpaceRouter;
use Bugo\SCSS\Builtins\Color\Conversion\DartColorMath;
use Bugo\SCSS\Builtins\Color\Support\ColorChannelDecoder;
use Bugo\SCSS\Builtins\Color\Support\ColorChannelSchema;
use Bugo\SCSS\Exceptions\UnsupportedColorSpaceException;

use function abs;
use function in_array;

/**
 * @phpstan-type ColorComponents array{array{0: ?float, 1: ?float, 2: ?float}, ?float}
 * @psalm-type ColorComponents = array{array{0: ?float, 1: ?float, 2: ?float}, ?float}
 */
final class ColorConversion
{
    private const float MAX_IRIS_RGB_CHANNEL_MAGNITUDE = 2.0;

    public static function toSpace(SassColor $color, string $space): SassColor
    {
        $space  = self::requireSpace($space);
        $source = self::requireSpace($color->space);

        if ($color->space === $space) {
            return $color;
        }

        if ($source === $space) {
            return new SassColor(
                $space,
                $color->channels,
                $color->alpha,
                $color->originColorSpace,
                $color->originSrgbChannels,
                $color->representation,
            );
        }

        [$channels, $alpha] = self::convertComponents(
            $source,
            $color->channels,
            $color->alpha,
            $space,
            $color->originSrgbChannels,
        );

        return new SassColor($space, $channels, $alpha);
    }

    /**
     * @param array{0: ?float, 1: ?float, 2: ?float} $channels
     * @param array{0: float, 1: float, 2: float}|null $originSrgbChannels
     * @return ColorComponents
     */
    public static function convertComponents(
        string $space,
        array $channels,
        ?float $alpha,
        string $target,
        ?array $originSrgbChannels = null,
    ): array {
        $space    = self::requireSpace($space);
        $target   = self::requireSpace($target);
        $channels = self::convertChannels($space, $channels, $target, $originSrgbChannels);

        if ($space === $target) {
            return [$channels, $alpha];
        }

        if (ColorChannelSchema::isLegacySpace($target)) {
            $channels = [$channels[0] ?? 0.0, $channels[1] ?? 0.0, $channels[2] ?? 0.0];
        }

        return [$channels, $alpha ?? 0.0];
    }

    /**
     * @param array{0: ?float, 1: ?float, 2: ?float} $channels
     * @param array{0: float, 1: float, 2: float}|null $originSrgbChannels
     * @return array{float, float, float}
     */
    public static function numericChannels(
        string $space,
        array $channels,
        string $target,
        ?array $originSrgbChannels = null,
    ): array {
        $channels = self::convertChannels(
            $space,
            [$channels[0] ?? 0.0, $channels[1] ?? 0.0, $channels[2] ?? 0.0],
            $target,
            $originSrgbChannels,
        );

        return [$channels[0] ?? 0.0, $channels[1] ?? 0.0, $channels[2] ?? 0.0];
    }

    /**
     * @param array{0: ?float, 1: ?float, 2: ?float} $channels
     * @param array{0: float, 1: float, 2: float}|null $originSrgbChannels
     * @return array{0: ?float, 1: ?float, 2: ?float}
     */
    public static function convertChannels(
        string $space,
        array $channels,
        string $target,
        ?array $originSrgbChannels = null,
    ): array {
        $space  = self::requireSpace($space);
        $target = self::requireSpace($target);

        if ($space === $target) {
            return $channels;
        }

        if ($channels === [null, null, null]) {
            return $channels;
        }

        $mathSpace    = $originSrgbChannels === null ? $space : 'srgb';
        $mathChannels = $originSrgbChannels ?? $channels;
        $red          = $mathChannels[0] ?? 0.0;
        $green        = $mathChannels[1] ?? 0.0;
        $blue         = $mathChannels[2] ?? 0.0;
        $math         = new DartColorMath();
        $spaces       = [$mathSpace, $target];

        // Large extended RGB channels can expose rounding differences from Sass's direct matrices.
        if (
            in_array($spaces, [['srgb', 'display-p3'], ['display-p3', 'srgb']], true)
            && abs($red) <= self::MAX_IRIS_RGB_CHANNEL_MAGNITUDE
            && abs($green) <= self::MAX_IRIS_RGB_CHANNEL_MAGNITUDE
            && abs($blue) <= self::MAX_IRIS_RGB_CHANNEL_MAGNITUDE
        ) {
            $router = new SpaceRouter();
            $result = $router->convertChannels($mathSpace, $target, $red, $green, $blue);
        } else {
            $result = $math->convertNumeric(
                $mathSpace === 'xyz' ? 'xyz-d65' : $mathSpace,
                $target === 'xyz' ? 'xyz-d65' : $target,
                $mathChannels,
            );
        }

        $hueIndex = (new ColorChannelSchema())->indexForSpace($target, 'hue');

        if (
            $hueIndex !== null
            && ColorChannelDecoder::hasPowerlessHue(
                $target,
                [$result[0], $result[1], $result[2]],
            )
        ) {
            $result[$hueIndex] = null;
        }

        foreach (self::missingChannels($space, $channels, $target) as $index => $missing) {
            if ($missing) {
                $result[$index] = null;
            }
        }

        if (
            $target !== 'lab'
            && $target !== 'oklab'
            && (
                $target !== 'rgb'
                || ! in_array(
                    $mathSpace,
                    ['srgb', 'srgb-linear', 'hsl', 'hwb'],
                    true,
                )
            )
        ) {
            $result = ColorChannelDecoder::normalizeNaNChannels(
                [$result[0], $result[1], $result[2]],
            );
        }

        if (($target === 'hsl' || $target === 'hwb') && $result[0] !== null) {
            $result[0] = $math->normalizeHue($result[0]);
        }

        return [$result[0], $result[1], $result[2]];
    }

    private static function requireSpace(string $space): string
    {
        $canonical = ColorChannelSchema::canonicalSpace($space);

        if (! isset(ColorChannelSchema::SPACE_CHANNEL_TYPES[$canonical])) {
            throw new UnsupportedColorSpaceException($space, 'to-space');
        }

        return $canonical;
    }

    /**
     * @param array{0: ?float, 1: ?float, 2: ?float} $channels
     * @return array{bool, bool, bool}
     */
    private static function missingChannels(
        string $space,
        array $channels,
        string $target,
    ): array {
        [$lightness, $chroma, $hue, $a, $b] = match ($space) {
            'hsl'   => [
                $channels[2] === null,
                $channels[1] === null,
                $channels[0] === null,
                false,
                false,
            ],
            'hwb'   => [false, false, $channels[0] === null, false, false],
            'lab',
            'oklab' => [
                $channels[0] === null,
                false,
                false,
                $channels[1] === null,
                $channels[2] === null,
            ],
            'lch',
            'oklch' => [
                $channels[0] === null,
                $channels[1] === null,
                $channels[2] === null,
                false,
                false,
            ],
            default => [false, false, false, false, false],
        };

        if ($a && $b) {
            $chroma = true;
            $hue    = true;
        } elseif ($chroma && $hue) {
            $a = true;
            $b = true;
        }

        if ($space === 'hwb' && $channels[1] === null && $channels[2] === null) {
            return match ($target) {
                'hsl'          => [$hue, true, true],
                'lch', 'oklch' => [true, true, $hue],
                default        => [false, false, false],
            };
        }

        if (
            $space === 'lch'
            && $target === 'lab'
            && ColorComparison::channelEquals($channels[0] ?? 0.0, 0.0)
        ) {
            $a = true;
            $b = true;
        }

        return match ($target) {
            'hsl'   => [$hue, $chroma, $lightness],
            'hwb'   => [$hue, $chroma && $lightness, $chroma && $lightness],
            'lab',
            'oklab' => [$lightness, $a, $b],
            'lch',
            'oklch' => [$lightness, $chroma, $hue],
            default => in_array(
                $space,
                ['hsl', 'hwb', 'lab', 'lch', 'oklab', 'oklch'],
                true,
            )
                ? [false, false, false]
                : [$channels[0] === null, $channels[1] === null, $channels[2] === null],
        };
    }
}
