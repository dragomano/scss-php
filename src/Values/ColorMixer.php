<?php

declare(strict_types=1);

namespace Bugo\SCSS\Values;

use Bugo\SCSS\Builtins\Color\Conversion\DartColorMath;
use Bugo\SCSS\Builtins\Color\Support\ColorChannelDecoder;
use Bugo\SCSS\Builtins\Color\Support\ColorChannelSchema;
use Bugo\SCSS\Exceptions\InvalidColorChannelsException;
use Bugo\SCSS\Exceptions\UnsupportedColorSpaceException;

use function fdiv;
use function in_array;
use function strtolower;

final readonly class ColorMixer
{
    public function __construct(private DartColorMath $math = new DartColorMath()) {}

    /**
     * @param array{0: ?float, 1: ?float, 2: ?float} $first
     * @param array{0: ?float, 1: ?float, 2: ?float} $second
     * @param array{0: float, 1: float, 2: float}|null $firstSrgb
     * @param array{0: float, 1: float, 2: float}|null $secondSrgb
     * @return array{string, array{0: ?float, 1: ?float, 2: ?float}, ?float, ?bool} Last value selects an unchanged operand (true: first, false: second).
     */
    public function mix(
        string $firstSpace,
        array $first,
        ?float $firstAlpha,
        string $secondSpace,
        array $second,
        ?float $secondAlpha,
        float $weight = 50.0,
        ?string $space = null,
        ?string $hue = null,
        ?array $firstSrgb = null,
        ?array $secondSrgb = null,
    ): array {
        $source   = $this->requireSpace($firstSpace);
        $other    = $this->requireSpace($secondSpace);
        $target   = $space  === null ? null : $this->requireSpace($space);
        $hueIndex = $target === null ? null : (new ColorChannelSchema())->indexForSpace(
            $target,
            'hue',
        );

        if ($hue !== null) {
            $hue = strtolower($hue);

            if ($hueIndex === null || ! in_array(
                $hue,
                ['shorter', 'longer', 'increasing', 'decreasing'],
                true,
            )) {
                throw InvalidColorChannelsException::mixMethod();
            }
        }

        $weight = ColorChannelDecoder::requireRange('weight', $weight, '%', 0.0, 100.0) / 100.0;

        if ($target === null) {
            if (! ColorChannelSchema::isLegacySpace($source)
                || ! ColorChannelSchema::isLegacySpace($other)
            ) {
                throw InvalidColorChannelsException::mixMethodRequired();
            }

            return $this->legacy(
                $source,
                $first,
                $firstAlpha,
                $other,
                $second,
                $secondAlpha,
                $weight,
                $firstSrgb,
                $secondSrgb,
            );
        }

        if ($this->math->fuzzyEquals($weight, 0.0)) {
            return [$secondSpace, $second, $secondAlpha, false];
        }

        if ($this->math->fuzzyEquals($weight, 1.0)) {
            return [$firstSpace, $first, $firstAlpha, true];
        }

        $workingFirst = $source === $target
            ? $first
            : ColorConversion::convertChannels($source, $first, $target, $firstSrgb);

        $workingSecond = $other === $target
            ? $second
            : ColorConversion::convertChannels($other, $second, $target, $secondSrgb);

        [$channels, $alpha] = ColorInterpolation::interpolate(
            $workingFirst,
            $firstAlpha,
            $workingSecond,
            $secondAlpha,
            $hueIndex,
            $hue,
            $weight,
        );

        $channels = ColorChannelDecoder::normalizeColorChannels(
            $target,
            $channels,
            $this->math,
        );

        if ($target !== $source) {
            [$channels, $alpha] = ColorConversion::convertComponents(
                $target,
                $channels,
                $alpha,
                $source,
            );
        }

        return [$firstSpace, $channels, $alpha, null];
    }

    private function requireSpace(string $space): string
    {
        $canonical = ColorChannelSchema::canonicalSpace($space);

        if (! isset(ColorChannelSchema::SPACE_CHANNEL_TYPES[$canonical])) {
            throw new UnsupportedColorSpaceException($space, 'mix');
        }

        return $canonical;
    }

    /**
     * @param array{0: ?float, 1: ?float, 2: ?float} $first
     * @param array{0: ?float, 1: ?float, 2: ?float} $second
     * @param array{0: float, 1: float, 2: float}|null $firstSrgb
     * @param array{0: float, 1: float, 2: float}|null $secondSrgb
     * @return array{string, array{0: ?float, 1: ?float, 2: ?float}, float, null}
     */
    private function legacy(
        string $source,
        array $first,
        ?float $firstAlpha,
        string $other,
        array $second,
        ?float $secondAlpha,
        float $weight,
        ?array $firstSrgb,
        ?array $secondSrgb,
    ): array {
        $first = $source === 'rgb' ? $first : ColorConversion::convertChannels(
            $source,
            $first,
            'rgb',
            $firstSrgb,
        );

        $second = $other === 'rgb' ? $second : ColorConversion::convertChannels(
            $other,
            $second,
            'rgb',
            $secondSrgb,
        );

        $alpha1     = $firstAlpha ?? 0.0;
        $alpha2     = $secondAlpha ?? 0.0;
        $normalized = $weight * 2.0 - 1.0;
        $distance   = $alpha1 - $alpha2;

        $combined = $normalized * $distance === -1.0
            ? $normalized
            : fdiv($normalized + $distance, 1.0 + $normalized * $distance);

        $weight1 = ($combined + 1.0) / 2.0;
        $weight2 = 1.0 - $weight1;

        $mix = static fn(?float $a, ?float $b): float
            => ($a ?? 0.0) * $weight1 + ($b ?? 0.0) * $weight2;

        return [
            'rgb',
            [
                $mix($first[0], $second[0]),
                $mix($first[1], $second[1]),
                $mix($first[2], $second[2]),
            ],
            $alpha1 * $weight + $alpha2 * (1.0 - $weight),
            null,
        ];
    }
}
