<?php

declare(strict_types=1);

namespace Bugo\SCSS\Values;

use Bugo\SCSS\Builtins\Color\Conversion\DartColorMath;
use Bugo\SCSS\Exceptions\UnknownColorChannelException;

use function max;
use function min;

final readonly class LegacyColorModifier
{
    public function __construct(private DartColorMath $math = new DartColorMath()) {}

    /**
     * @param array{0: ?float, 1: ?float, 2: ?float} $channels
     * @param array{0: float, 1: float, 2: float}|null $originSrgbChannels
     * @return array{array{0: ?float, 1: ?float, 2: ?float}, float}
     */
    public function adjust(
        string $space,
        array $channels,
        ?float $alpha,
        string $channel,
        float $amount,
        ?array $originSrgbChannels = null,
    ): array {
        $target   = $channel === 'alpha' ? $space : 'hsl';
        $channels = ColorConversion::convertChannels(
            $space,
            $channels,
            $target,
            $originSrgbChannels,
        );
        $channels = [$channels[0] ?? 0.0, $channels[1] ?? 0.0, $channels[2] ?? 0.0];
        $alpha  ??= 0.0;

        if ($channel === 'alpha') {
            return [$channels, max(0.0, min(1.0, $alpha + $amount))];
        }

        $index = match ($channel) {
            'hue'        => 0,
            'saturation' => 1,
            'lightness'  => 2,
            default      => throw new UnknownColorChannelException('hsl', $channel),
        };

        $value = $channels[$index] + $amount;

        $channels[$index] = $channel === 'hue'
            ? ($value < 0.0 || $value >= 360.0 ? $this->math->normalizeHue($value) : $value)
            : max(0.0, min(100.0, $value));

        return [ColorConversion::convertChannels('hsl', $channels, $space), $alpha];
    }
}
