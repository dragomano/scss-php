<?php

declare(strict_types=1);

use Bugo\Iris\Spaces\RgbColor;
use Bugo\SCSS\Builtins\Color\Support\RgbChannelScale;

describe('RgbChannelScale', function (): void {
    it('converts byte channels to normalized RGB and preserves alpha', function (): void {
        $normalized = RgbChannelScale::toNormalized(51.0, 102.0, 153.0, 0.5);

        expect($normalized->rValue())->toBe(0.2)
            ->and($normalized->gValue())->toBe(0.4)
            ->and($normalized->bValue())->toBe(0.6)
            ->and($normalized->a)->toBe(0.5);
    });

    it('preserves fractional and extended values when scaling to bytes', function (): void {
        $rgb = new RgbColor(r: -0.5, g: 0.125, b: 1.25, a: 0.5);

        expect(RgbChannelScale::toByteChannels($rgb))->toBe([-127.5, 31.875, 318.75]);
    });

    it('round-trips extended byte channels with default alpha', function (): void {
        $normalized = RgbChannelScale::toNormalized(-63.75, 95.625, 286.875);

        expect($normalized->rValue())->toBe(-0.25)
            ->and($normalized->gValue())->toBe(0.375)
            ->and($normalized->bValue())->toBe(1.125)
            ->and($normalized->a)->toBe(1.0);

        expect(RgbChannelScale::toByteChannels($normalized))->toBe([-63.75, 95.625, 286.875]);
    });
});
