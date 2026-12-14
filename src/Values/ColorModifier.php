<?php

declare(strict_types=1);

namespace Bugo\SCSS\Values;

use Bugo\SCSS\Builtins\Color\Conversion\DartColorMath;
use Bugo\SCSS\Builtins\Color\Support\ColorChannelDecoder;
use Bugo\SCSS\Builtins\Color\Support\ColorChannelSchema;
use Bugo\SCSS\Exceptions\InvalidColorChannelsException;
use Bugo\SCSS\Exceptions\UnknownColorChannelException;
use Bugo\SCSS\Exceptions\UnsupportedColorSpaceException;
use LogicException;

use function array_key_exists;
use function array_keys;
use function fmod;
use function in_array;
use function max;
use function min;

use const INF;

final readonly class ColorModifier
{
    private const array RANGES = [
        'byte'         => [0.0, 255.0],
        'unit01'       => [0.0, 1.0],
        'percent'      => [0.0, 100.0],
        'percent-flex' => [0.0, 100.0],
        'percent-sat'  => [0.0, 100.0],
        'fraction01'   => [0.0, 1.0],
        'lab-ab'       => [-125.0, 125.0],
        'oklab-ab'     => [-0.4, 0.4],
        'lch-c'        => [0.0, 150.0],
        'oklch-c'      => [0.0, 0.4],
        'alpha'        => [0.0, 1.0],
    ];

    private const array BOUNDS = [
        'byte'        => [0.0, 255.0],
        'percent'     => [0.0, 100.0],
        'percent-sat' => [0.0, INF],
        'fraction01'  => [0.0, 1.0],
        'lch-c'       => [0.0, INF],
        'oklch-c'     => [0.0, INF],
    ];

    public function __construct(private DartColorMath $math = new DartColorMath()) {}

    /** @param list<string> $channels */
    public function resolveSpace(
        string $source,
        array $channels,
        ?string $space = null,
        string $context = 'color',
    ): string {
        $source = $this->requireSpace($source, $context);

        if ($space !== null) {
            return $this->requireSpace($space, $context);
        }

        if (ColorChannelSchema::isLegacySpace($source)) {
            foreach ($channels as $channel) {
                if (in_array(
                    $channel,
                    ['red', 'green', 'blue'],
                    true,
                )) {
                    return 'rgb';
                }

                if ($channel === 'saturation' || $channel === 'lightness') {
                    return 'hsl';
                }

                if ($channel === 'whiteness' || $channel === 'blackness') {
                    return 'hwb';
                }
            }

            if (in_array('hue', $channels, true)) {
                return 'hsl';
            }
        }

        return $source;
    }

    /**
     * @param array{0: ?float, 1: ?float, 2: ?float} $channels
     * @param array<string, ?float> $provided Native channel units; scale amounts are percentages.
     * @param array{0: float, 1: float, 2: float}|null $originSrgbChannels
     * @return array{array{0: ?float, 1: ?float, 2: ?float}, ?float}
     */
    public function modify(
        string $source,
        array $channels,
        ?float $alpha,
        array $provided,
        string $mode,
        ?string $space = null,
        ?array $originSrgbChannels = null,
    ): array {
        if (! in_array(
            $mode,
            ['change', 'adjust', 'scale'],
            true,
        )) {
            throw new LogicException('Unknown color modification mode.');
        }

        $source = $this->requireSpace($source, $mode . '-color');
        $target = $this->resolveSpace(
            $source,
            array_keys($provided),
            $space,
            $mode . '-color',
        );

        if ($source !== $target) {
            if ($space === null && ColorChannelSchema::isLegacySpace($source)) {
                [$channels, $alpha] = ColorConversion::convertComponents(
                    $source,
                    $channels,
                    $alpha,
                    $target,
                    $originSrgbChannels,
                );
            } else {
                $channels = ColorConversion::convertChannels(
                    $source,
                    $channels,
                    $target,
                    $originSrgbChannels,
                );

                $alpha ??= 0.0;
            }
        }

        $schema = new ColorChannelSchema();
        $types  = ColorChannelSchema::SPACE_CHANNEL_TYPES[$target];

        foreach ($provided as $name => $amount) {
            $index = $schema->indexForSpace($target, $name);

            if ($index === null) {
                throw new UnknownColorChannelException($target, $name);
            }

            $old  = $index === 3 ? $alpha : $channels[$index];
            $type = $index === 3 ? 'alpha' : $types[$index];

            if ($amount === null) {
                if ($mode !== 'change') {
                    throw InvalidColorChannelsException::channelType('color', $name, 'none');
                }

                $result = null;
            } else {
                if ($mode !== 'change' && $old === null) {
                    throw InvalidColorChannelsException::modifiedMissingChannel($name);
                }

                if ($mode === 'scale') {
                    if ($type === 'hue') {
                        throw InvalidColorChannelsException::notScalable($name);
                    }

                    $amount = ColorChannelDecoder::requireRange(
                        $name,
                        $amount,
                        '%',
                        -100.0,
                        100.0,
                    );
                } elseif ($type === 'alpha' && $mode === 'change') {
                    $amount = ColorChannelDecoder::requireRange($name, $amount, null, 0.0, 1.0);
                }

                if (
                    $type === 'hue'
                    && (
                        $mode === 'adjust'
                        || $target === 'lch'
                        || $target === 'oklch'
                    )
                ) {
                    $amount = fmod($amount, 360.0);
                }

                $result = match ($mode) {
                    'change' => $amount,
                    'adjust' => $this->adjust($old, $amount, $type),
                    default  => $this->scale($old, $amount, $type),
                };

                if ($index === 3) {
                    $result = ColorChannelDecoder::clamp($result, 1.0);
                }
            }

            if ($index === 3) {
                $alpha = $result;
            } else {
                $channels[$index] = $result;
            }
        }

        if ($mode === 'change') {
            if (! array_key_exists('alpha', $provided)) {
                $alpha ??= 0.0;
            }

            if ($target === 'hwb' && $channels[1] !== null && $channels[2] !== null) {
                [$channels[1], $channels[2]] = ColorChannelDecoder::normalizeHwb(
                    $channels[1],
                    $channels[2],
                );
            }
        }

        if ($mode !== 'change' || $target !== 'rgb') {
            $channels = ColorChannelDecoder::normalizeColorChannels(
                $target,
                $channels,
                $this->math,
            );
        }

        return $source === $target
            ? [$channels, $alpha]
            : ColorConversion::convertComponents($target, $channels, $alpha, $source);
    }

    private function requireSpace(string $space, string $context): string
    {
        $canonical = ColorChannelSchema::canonicalSpace($space);

        if (! isset(ColorChannelSchema::SPACE_CHANNEL_TYPES[$canonical])) {
            throw new UnsupportedColorSpaceException($space, $context);
        }

        return $canonical;
    }

    private function adjust(float $old, float $amount, string $type): float
    {
        $result = $old + $amount;
        $bounds = self::BOUNDS[$type] ?? null;

        if ($bounds !== null) {
            [$min, $max] = $bounds;

            if ($result < $min) {
                $result = $old < $min ? max($old, $result) : $min;
            }

            if ($result > $max) {
                $result = $old > $max ? min($old, $result) : $max;
            }
        }

        return $result;
    }

    private function scale(float $old, float $percentage, string $type): float
    {
        [$min, $max] = self::RANGES[$type];

        $factor = $percentage / 100.0;

        return match (true) {
            $factor === 0.0 => $old,
            $factor > 0.0   => $old >= $max ? $old : $old + ($max - $old) * $factor,
            default         => $old <= $min ? $old : $old + ($old - $min) * $factor,
        };
    }
}
