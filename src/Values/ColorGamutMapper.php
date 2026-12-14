<?php

declare(strict_types=1);

namespace Bugo\SCSS\Values;

use Bugo\SCSS\Builtins\Color\Conversion\DartColorMath;
use Bugo\SCSS\Builtins\Color\Support\ColorChannelSchema;
use Bugo\SCSS\Exceptions\UnsupportedColorSpaceException;
use Bugo\SCSS\Exceptions\UnsupportedColorValueException;

use function in_array;
use function max;
use function min;
use function sqrt;
use function strtolower;

/**
 * @phpstan-type ChannelVector array{0: ?float, 1: ?float, 2: ?float}
 * @psalm-type ChannelVector = array{0: ?float, 1: ?float, 2: ?float}
 */
final readonly class ColorGamutMapper
{
    private const float LOCAL_MINDE_JND = 0.02;

    private const float LOCAL_MINDE_EPSILON = 0.0001;

    public function __construct(private DartColorMath $math = new DartColorMath()) {}

    /**
     * @param ChannelVector $channels
     * @param array{0: float, 1: float, 2: float}|null $originSrgbChannels
     * @return array{ChannelVector, ?float, bool}
     */
    public function map(
        string $source,
        array $channels,
        ?float $alpha,
        ?string $target = null,
        string $method = 'local-minde',
        ?array $originSrgbChannels = null,
    ): array {
        $method = strtolower($method);

        if (! in_array(
            $method,
            ['clip', 'local-minde'],
            true,
        )) {
            throw new UnsupportedColorValueException(
                "Unknown gamut mapping method \"$method\".",
            );
        }

        $source = $this->requireSpace($source);
        $target = $this->requireSpace($target ?? $source);

        if (in_array($target, ColorGamut::UNBOUNDED_SPACES, true)) {
            return [$channels, $alpha, false];
        }

        if (
            $alpha === null
            && (
                $source !== $target
                || (
                    $method === 'local-minde'
                    && ! ColorGamut::contains($source, $channels, $target, $originSrgbChannels)
                )
            )
        ) {
            $alpha = 0.0;
        }

        $working = $source === $target
            ? $channels
            : $this->math->convert(
                $originSrgbChannels === null ? ($source === 'xyz' ? 'xyz-d65' : $source) : 'srgb',
                $target,
                $originSrgbChannels ?? $channels,
            );

        $working = [$working[0], $working[1], $working[2]];

        $before  = $working;

        $working = $method === 'clip'
            ? $this->clip($target, $working)
            : $this->localMinde($target, $working);

        $isPolar = $source === 'lch' || $source === 'oklch';

        $powerlessHue = $isPolar
            && $channels[1] !== null
            && $this->math->fuzzyEquals($channels[1], 0.0);

        $legacyMissing = ColorChannelSchema::isLegacySpace($source)
            && ($working[0] === null || $working[1] === null || $working[2] === null
                || ($source !== $target && in_array(null, $channels, true)));

        if (! $powerlessHue && ! $legacyMissing && $this->unchanged($before, $working)) {
            return [$channels, $alpha, false];
        }

        if ($target !== $source) {
            $working = $this->math->convert(
                $target,
                $source === 'xyz' ? 'xyz-d65' : $source,
                $working,
            );

            if (ColorChannelSchema::isLegacySpace($source)) {
                $working = [$working[0] ?? 0.0, $working[1] ?? 0.0, $working[2] ?? 0.0];
            }
        }

        if (
            $powerlessHue
            || (
                $isPolar
                && $working[1] !== null
                && $this->math->fuzzyEquals($working[1], 0.0)
            )
        ) {
            $working[2] = null;
        }

        return [[$working[0], $working[1], $working[2]], $alpha, true];
    }

    private function requireSpace(string $space): string
    {
        $canonical = ColorChannelSchema::canonicalSpace($space);

        if (! isset(ColorChannelSchema::SPACE_CHANNEL_TYPES[$canonical])) {
            throw new UnsupportedColorSpaceException($space, 'to-gamut');
        }

        return $canonical;
    }

    /**
     * @param ChannelVector $channels
     * @return ChannelVector
     */
    private function clip(string $space, array $channels): array
    {
        $max = match ($space) {
            'rgb'        => 255.0,
            'hsl', 'hwb' => 100.0,
            default      => 1.0,
        };

        foreach ($channels as $i => $channel) {
            if ($channel === null || ($i === 0 && ($space === 'hsl' || $space === 'hwb'))) {
                continue;
            }

            $channels[$i] = min(max($channel, 0.0), $max);
        }

        return $channels;
    }

    /**
     * @param ChannelVector $channels
     * @return ChannelVector
     */
    private function localMinde(string $space, array $channels): array
    {
        if (ColorGamut::containsChannels($space, $channels)) {
            return $channels;
        }

        $numeric = [$channels[0] ?? 0.0, $channels[1] ?? 0.0, $channels[2] ?? 0.0];

        $originOklch = $this->math->convertNumeric($space, 'oklch', $numeric);

        [$lightness, , $hue] = $originOklch;

        if ($lightness >= 1.0 || $this->math->fuzzyEquals($lightness, 1.0)) {
            return match ($space) {
                'hsl'   => [null, 0.0, 100.0],
                'hwb'   => [null, 100.0, 0.0],
                'rgb'   => [255.0, 255.0, 255.0],
                default => [1.0, 1.0, 1.0],
            };
        }

        if ($lightness <= 0.0 || $this->math->fuzzyEquals($lightness, 0.0)) {
            return match ($space) {
                'hsl'   => [null, 0.0, 0.0],
                'hwb'   => [null, 0.0, 100.0],
                default => [0.0, 0.0, 0.0],
            };
        }

        $clipped = $this->clip($space, $channels);

        if ($this->deltaEOk($space, $clipped, $numeric) < self::LOCAL_MINDE_JND) {
            return $clipped;
        }

        $minChroma  = 0.0;
        $maxChroma  = max(0.0, $originOklch[1]);
        $minInGamut = true;

        while ($maxChroma - $minChroma > self::LOCAL_MINDE_EPSILON) {
            $chroma = ($minChroma + $maxChroma) / 2.0;

            $current = $this->math->convertNumeric(
                'oklch',
                $space,
                [
                    $lightness,
                    $chroma,
                    $hue,
                ],
            );

            if ($minInGamut && ColorGamut::containsChannels($space, $current)) {
                $minChroma = $chroma;

                continue;
            }

            $clipped = $this->clip($space, $current);
            $deltaE  = $this->deltaEOk($space, $clipped, $current);

            if ($deltaE < self::LOCAL_MINDE_JND) {
                if (self::LOCAL_MINDE_JND - $deltaE < self::LOCAL_MINDE_EPSILON) {
                    return $clipped;
                }

                $minInGamut = false;
                $minChroma  = $chroma;
            } else {
                $maxChroma = $chroma;
            }
        }

        return $clipped;
    }

    /**
     * @param ChannelVector $channels1
     * @param array{0: float, 1: float, 2: float} $channels2
     */
    private function deltaEOk(string $space, array $channels1, array $channels2): float
    {
        $lab1 = $this->math->convertNumeric(
            $space,
            'oklab',
            [
                $channels1[0] ?? 0.0,
                $channels1[1] ?? 0.0,
                $channels1[2] ?? 0.0,
            ],
        );

        $lab2 = $this->math->convertNumeric($space, 'oklab', $channels2);

        $d0 = $lab1[0] - $lab2[0];
        $d1 = $lab1[1] - $lab2[1];
        $d2 = $lab1[2] - $lab2[2];

        return sqrt($d0 * $d0 + $d1 * $d1 + $d2 * $d2);
    }

    /**
     * @param ChannelVector $left
     * @param ChannelVector $right
     */
    private function unchanged(array $left, array $right): bool
    {
        foreach ([0, 1, 2] as $i) {
            /** @var float|null $leftValue */
            $leftValue = $left[$i] ?? null;

            /** @var float|null $rightValue */
            $rightValue = $right[$i] ?? null;

            if ($leftValue === null || $rightValue === null) {
                if ($leftValue !== null || $rightValue !== null) {
                    return false;
                }

                continue;
            }

            if (! $this->math->fuzzyEquals($leftValue, $rightValue)) {
                return false;
            }
        }

        return true;
    }
}
