<?php

declare(strict_types=1);

namespace Bugo\SCSS\Builtins\Color\Support;

use Bugo\SCSS\Builtins\Color\Conversion\DartColorMath;
use Bugo\SCSS\Exceptions\InvalidColorChannelsException;
use Bugo\SCSS\Exceptions\UnsupportedColorSpaceException;
use Bugo\SCSS\Values\ColorComparison;

use function abs;
use function in_array;
use function is_finite;
use function is_nan;
use function max;
use function min;

use const M_PI;

final readonly class ColorChannelDecoder
{
    public static function supportsUnit(?string $unit, string $type): bool
    {
        return $unit === null || $unit === '' || ($type === 'hue'
            ? in_array(
                $unit,
                ['deg', 'rad', 'grad', 'turn'],
                true,
            )
            : $unit === '%');
    }

    public static function decodeModification(
        int|float $value,
        ?string $unit,
        string $type,
        string $channel,
        string $mode,
        string $space,
    ): float {
        if ($mode === 'scale') {
            if ($type === 'hue') {
                throw InvalidColorChannelsException::notScalable($channel);
            }

            if ($unit !== '%') {
                throw InvalidColorChannelsException::channelUnit(
                    $channel,
                    $value,
                    $unit,
                    'unit "%"',
                );
            }

            return self::requireRange($channel, $value, $unit, -100.0, 100.0);
        }

        if ($type === 'alpha') {
            if ($mode === 'adjust') {
                return self::decode((float) $value, $unit, 'alpha-adjust');
            }

            $bounded = self::requireRange(
                $channel,
                $value,
                $unit,
                0.0,
                $unit === '%' ? 100.0 : 1.0,
            );

            return self::decode($bounded, $unit, 'alpha');
        }

        $allowsLegacyUnit = (
            $space === 'hsl'
                && ($type === 'hue' || $type === 'percent-sat' || $type === 'percent-flex')
        )
            || ($space === 'hwb' && $type === 'hue');

        $requiresPercentage = $space === 'hwb' && $type === 'percent-flex';

        if (
            ! $allowsLegacyUnit
            && ($requiresPercentage ? $unit !== '%' : ! self::supportsUnit($unit, $type))
        ) {
            throw InvalidColorChannelsException::channelUnit(
                $channel,
                $value,
                $unit,
                $requiresPercentage
                    ? 'unit "%"'
                    : ($type === 'hue' ? 'an angle or no units' : 'unit "%" or no units'),
            );
        }

        return self::decode((float) $value, $unit, $type);
    }

    public static function decodeConstructor(
        int|float $value,
        ?string $unit,
        string $type,
        string $channel,
    ): float {
        if (! self::supportsUnit($unit, $type)) {
            throw InvalidColorChannelsException::channelUnit(
                $channel,
                $value,
                $unit,
                $type === 'hue' ? 'an angle or no units' : 'unit "%" or no units',
            );
        }

        $decoded = self::decode((float) $value, $unit, $type);

        return $decoded === 0.0 ? 0.0 : $decoded;
    }

    public static function clamp(float $value, float $maximum): float
    {
        return is_nan($value) ? 0.0 : max(0.0, min($maximum, $value));
    }

    public static function normalizeChannelValue(float $value): float
    {
        if (is_nan($value)) {
            return 0.0;
        }

        return $value === 0.0 ? 0.0 : $value;
    }

    public static function decodeHwbConstructorChannel(
        int|float $value,
        ?string $unit,
        string $channel,
    ): float {
        if ($unit !== '%') {
            throw InvalidColorChannelsException::channelUnit(
                $channel,
                $value,
                $unit,
                'unit "%"',
            );
        }

        $value = (float) $value;

        return self::normalizeChannelValue($value);
    }

    public static function normalizeAlpha(?float $alpha): ?float
    {
        if ($alpha === null) {
            return null;
        }

        if (is_nan($alpha) || $alpha < 0.0 || ColorComparison::channelEquals($alpha, 0.0)) {
            return 0.0;
        }

        return $alpha > 1.0 || ColorComparison::channelEquals($alpha, 1.0) ? 1.0 : $alpha;
    }

    public static function normalizeHue(float $hue): float
    {
        if (! is_finite($hue)) {
            return 0.0;
        }

        return $hue < 0.0 || $hue >= 360.0 ? (new DartColorMath())->normalizeHue($hue) : $hue;
    }

    /** @return array{float, float} */
    public static function normalizeHwb(float $whiteness, float $blackness): array
    {
        $sum = $whiteness + $blackness;

        if ($sum > 100.0) {
            $whiteness = ($whiteness / $sum) * 100.0;
            $blackness = ($blackness / $sum) * 100.0;
            $whiteness = is_nan($whiteness) ? 0.0 : $whiteness;
            $blackness = is_nan($blackness) ? 0.0 : $blackness;
        }

        return [$whiteness, $blackness];
    }

    /**
     * @param array{0: ?float, 1: ?float, 2: ?float} $channels
     * @return array{0: ?float, 1: ?float, 2: ?float}
     */
    public static function normalizeConstructorChannels(
        string $space,
        array $channels,
    ): array {
        if (! isset(ColorChannelSchema::SPACE_CHANNEL_TYPES[$space])) {
            throw new UnsupportedColorSpaceException($space, 'color');
        }

        foreach ($channels as $index => $channel) {
            if ($channel === 0.0) {
                $channels[$index] = 0.0;
            }
        }

        if ($space === 'rgb') {
            foreach ($channels as $index => $channel) {
                if ($channel !== null) {
                    $channels[$index] = self::clamp($channel, 255.0);
                }
            }

            return [$channels[0], $channels[1], $channels[2]];
        }

        if ($space === 'hsl') {
            return [
                $channels[0] === null ? null : self::normalizeHue($channels[0]),
                $channels[1] === null ? null : self::normalizeHslSaturation($channels[1]),
                $channels[2] === null ? null : (is_nan($channels[2]) ? 0.0 : $channels[2]),
            ];
        }

        if ($space === 'hwb') {
            $channels    = self::normalizeNaNChannels($channels);
            $channels[0] = $channels[0] === null ? null : self::normalizeHue($channels[0]);

            if ($channels[1] !== null && $channels[2] !== null) {
                [$channels[1], $channels[2]] = self::normalizeHwb($channels[1], $channels[2]);
            }

            return [$channels[0], $channels[1], $channels[2]];
        }

        $channels = self::normalizeModifiedChannels($space, $channels);

        if (
            isset($channels[0])
            && (
                $space === 'lab'
                || $space === 'lch'
                || $space === 'oklab'
                || $space === 'oklch'
            )
        ) {
            $maximum = $space === 'lab' || $space === 'lch' ? 100.0 : 1.0;

            $channels[0] = max(0.0, min($maximum, $channels[0]));
        }

        if (isset($channels[1]) && ($space === 'lch' || $space === 'oklch')) {
            $channels[1] = max(0.0, $channels[1]);
        }

        return $channels;
    }

    public static function normalizeHslSaturation(float $saturation): float
    {
        return is_nan($saturation) ? 0.0 : max(0.0, $saturation);
    }

    /**
     * @param array{0: ?float, 1: ?float, 2: ?float} $channels
     * @return array{0: ?float, 1: ?float, 2: ?float}
     */
    public static function normalizeModifiedChannels(
        string $space,
        array $channels,
        bool $preserveNonFinite = false,
    ): array {
        if (! $preserveNonFinite && $space !== 'rgb') {
            $channels = self::normalizeNaNChannels($channels);
        }

        if ($space === 'hsl' && $channels[1] !== null && $channels[1] < 0.0) {
            $channels[1] = abs($channels[1]);

            if ($channels[0] !== null) {
                $channels[0] += 180.0;
            }
        }

        $hueIndex = (new ColorChannelSchema())->indexForSpace($space, 'hue');

        if ($hueIndex !== null && isset($channels[$hueIndex])) {
            $channels[$hueIndex] = self::normalizeHue($channels[$hueIndex]);
        }

        if (
            $space === 'hwb'
            && (
                ! $preserveNonFinite
                || (is_finite($channels[1] ?? 0.0) && is_finite($channels[2] ?? 0.0))
            )
        ) {
            [$white, $black] = self::normalizeHwb($channels[1] ?? 0.0, $channels[2] ?? 0.0);

            $channels[1] = $channels[1] === null ? null : $white;
            $channels[2] = $channels[2] === null ? null : $black;
        }

        return [$channels[0], $channels[1], $channels[2]];
    }

    /**
     * @param array{0: ?float, 1: ?float, 2: ?float} $channels
     * @return array{0: ?float, 1: ?float, 2: ?float}
     */
    public static function normalizeNaNChannels(array $channels): array
    {
        foreach ($channels as $index => $channel) {
            if ($channel !== null && is_nan($channel)) {
                $channels[$index] = 0.0;
            }
        }

        return $channels;
    }

    /** @param array{0: ?float, 1: ?float, 2: ?float} $channels */
    public static function hasPowerlessHue(string $space, array $channels): bool
    {
        if ($space === 'hwb') {
            $sum = ($channels[1] ?? 0.0) + ($channels[2] ?? 0.0);

            return $sum > 100.0 || ColorComparison::channelEquals($sum, 100.0);
        }

        return ColorComparison::channelEquals($channels[1] ?? 0.0, 0.0);
    }

    public static function decode(float $value, ?string $unit, string $type): float
    {
        return match ($type) {
            'hue' => match ($unit) {
                'turn'  => $value * 360.0,
                'rad'   => $value * (180.0 / M_PI),
                'grad'  => $value * 0.9,
                default => $value,
            },
            'byte' => $unit === '%' ? $value * 2.55 : $value,
            'unit01',
            'fraction01',
            'alpha' => $unit === '%' ? $value / 100.0 : $value,
            'percent',
            'percent-flex',
            'percent-sat',
            'alpha-adjust' => $value,
            'lab-ab'       => $unit === '%' ? $value * 1.25 : $value,
            'oklab-ab',
            'oklch-c' => $unit === '%' ? $value * 0.004 : $value,
            'lch-c'   => $unit === '%' ? $value * 1.5 : $value,
            default   => throw new UnsupportedColorSpaceException($type, 'color'),
        };
    }

    public static function requireRange(
        string $channel,
        int|float $value,
        ?string $unit,
        float $minimum,
        float $maximum,
    ): float {
        $number = (float) $value;

        if (
            is_nan($number)
            || (
                $number < $minimum
                && ! ColorComparison::channelEquals($number, $minimum)
            )
            || (
                $number > $maximum
                && ! ColorComparison::channelEquals($number, $maximum)
            )
        ) {
            throw InvalidColorChannelsException::channelRange(
                $channel,
                $value,
                $unit,
                $minimum,
                $maximum,
            );
        }

        return max($minimum, min($maximum, $number));
    }

    /**
     * @param array{0: ?float, 1: ?float, 2: ?float} $channels
     * @return array{0: ?float, 1: ?float, 2: ?float}
     */
    public static function normalizeColorChannels(
        string $space,
        array $channels,
        DartColorMath $math,
    ): array {
        $hueIndex  = (new ColorChannelSchema())->indexForSpace($space, 'hue');
        $invertHue = false;

        if (in_array(
            $space,
            ['hsl', 'lch', 'oklch'],
            true,
        ) && $channels[1] !== null) {
            $invertHue   = $channels[1] < 0.0 && ! $math->fuzzyEquals($channels[1], 0.0);
            $channels[1] = abs($channels[1]);
        }

        $channels = self::normalizeNaNChannels($channels);

        if ($hueIndex !== null && isset($channels[$hueIndex])) {
            $channels[$hueIndex] = $channels[$hueIndex] === 0.0 || ! is_finite(
                $channels[$hueIndex],
            )
                ? 0.0
                : $math->normalizeHue($channels[$hueIndex], $invertHue);
        }

        foreach ($channels as $index => $value) {
            if ($value === 0.0) {
                $channels[$index] = 0.0;
            }
        }

        return [$channels[0], $channels[1], $channels[2]];
    }
}
