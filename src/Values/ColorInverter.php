<?php

declare(strict_types=1);

namespace Bugo\SCSS\Values;

use Bugo\SCSS\Builtins\Color\Conversion\DartColorMath;
use Bugo\SCSS\Builtins\Color\Support\ColorChannelDecoder;
use Bugo\SCSS\Builtins\Color\Support\ColorChannelSchema;
use Bugo\SCSS\Exceptions\InvalidColorChannelsException;
use Bugo\SCSS\Exceptions\UnsupportedColorSpaceException;

use function fmod;

final readonly class ColorInverter
{
    public function __construct(private DartColorMath $math = new DartColorMath()) {}

    /**
     * @param array{0: ?float, 1: ?float, 2: ?float} $channels
     * @param array{0: float, 1: float, 2: float}|null $originSrgbChannels
     * @return array{array{0: ?float, 1: ?float, 2: ?float}, ?float, bool}
     */
    public function invert(
        string $source,
        array $channels,
        ?float $alpha,
        float $weight = 100.0,
        ?string $space = null,
        ?array $originSrgbChannels = null,
    ): array {
        $source   = $this->requireSpace($source);
        $explicit = $space !== null;

        if (! $explicit && ! ColorChannelSchema::isLegacySpace($source)) {
            throw InvalidColorChannelsException::invertSpaceRequired();
        }

        $space = $this->requireSpace($space ?? 'rgb');

        $weight = ColorChannelDecoder::requireRange('weight', $weight, '%', 0.0, 100.0) / 100.0;

        if ($explicit && $this->math->fuzzyEquals($weight, 0.0)) {
            return [$channels, $alpha, false];
        }

        $working = $source === $space
            ? $channels
            : ColorConversion::convertChannels($source, $channels, $space, $originSrgbChannels);

        $inverted = $working;
        $types    = ColorChannelSchema::SPACE_CHANNEL_TYPES[$space];
        $names    = (new ColorChannelSchema())->channelNamesForSpace($space);

        foreach ($types as $index => $type) {
            if (($space === 'hsl' || $space === 'lch' || $space === 'oklch') && $index === 1) {
                continue;
            }

            if ($space === 'hwb' && $index !== 0) {
                $inverted[$index] = $working[3 - $index];

                continue;
            }

            $value = $working[$index];

            if ($value === null) {
                throw InvalidColorChannelsException::modifiedMissingChannel($names[$index]);
            }

            $inverted[$index] = match ($type) {
                'hue'          => $this->math->normalizeHue(fmod($value + 180.0, 360.0)),
                'lab-ab',
                'oklab-ab'     => -$value,
                'byte'         => 255.0 - $value,
                'percent',
                'percent-flex' => 100.0 - $value,
                default        => 1.0 - $value,
            };
        }

        if (! $explicit) {
            foreach ($inverted as $index => $value) {
                $inverted[$index] = $value === null ? null : $value * $weight + ($working[$index] ?? 0.0) * (1.0 - $weight);
            }

            return [
                $source === $space ? $inverted : ColorConversion::convertChannels(
                    $space,
                    $inverted,
                    $source,
                ),
                $alpha ?? 0.0,
                true,
            ];
        }

        $resultAlpha = $alpha ?? 0.0;

        if (! $this->math->fuzzyEquals($weight, 1.0)) {
            [$inverted, $resultAlpha] = ColorInterpolation::interpolate(
                $working,
                $alpha,
                $inverted,
                $resultAlpha,
                (new ColorChannelSchema())->indexForSpace($space, 'hue'),
                null,
                1.0 - $weight,
            );
        }

        $inverted = ColorChannelDecoder::normalizeNaNChannels($inverted);

        if ($source === $space) {
            return [$inverted, $resultAlpha, true];
        }

        [$result, $resultAlpha] = ColorConversion::convertComponents(
            $space,
            $inverted,
            $resultAlpha,
            $source,
        );

        return [$result, $resultAlpha, true];
    }

    private function requireSpace(string $space): string
    {
        $canonical = ColorChannelSchema::canonicalSpace($space);

        if (! isset(ColorChannelSchema::SPACE_CHANNEL_TYPES[$canonical])) {
            throw new UnsupportedColorSpaceException($space, 'invert');
        }

        return $canonical;
    }
}
