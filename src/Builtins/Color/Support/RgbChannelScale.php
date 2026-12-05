<?php

declare(strict_types=1);

namespace Bugo\SCSS\Builtins\Color\Support;

use Bugo\Iris\Spaces\RgbColor;

final class RgbChannelScale
{
    public static function toNormalized(
        float $red,
        float $green,
        float $blue,
        float $alpha = 1.0,
    ): RgbColor {
        return new RgbColor(r: $red / 255.0, g: $green / 255.0, b: $blue / 255.0, a: $alpha);
    }

    /** @return array{0: float, 1: float, 2: float} */
    public static function toByteChannels(RgbColor $rgb): array
    {
        return [$rgb->rValue() * 255.0, $rgb->gValue() * 255.0, $rgb->bValue() * 255.0];
    }
}
