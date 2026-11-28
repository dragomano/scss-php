<?php

declare(strict_types=1);

use Bugo\SCSS\Exceptions\UnsupportedColorSpaceException;
use Bugo\SCSS\Exceptions\UnsupportedColorValueException;
use Bugo\SCSS\Values\ColorGamutMapper;
use Bugo\SCSS\Values\SassColor;
use Bugo\SCSS\Values\SassCssFunction;

describe('Color gamut mapping', function () {
    it(
        'clips native components without mutating the source or retaining stale hints',
        function (string $space, array $input, array $expected) {
            $hint     = new SassCssFunction('color', []);
            $color    = new SassColor(
                $space,
                $input,
                null,
                'srgb',
                representation: $hint,
            );
            $snapshot = serialize($color);
            $result   = $color->toGamut(method: 'clip');

            expect($result->space)->toBe($space)
                ->and($result->channels)->toBe($expected)
                ->and($result->alpha)->toBeNull()
                ->and($result->representation)->toBeNull()
                ->and($result->originColorSpace)->toBeNull()
                ->and($result->originSrgbChannels)->toBeNull()
                ->and(serialize($color))->toBe($snapshot)
                ->and($color->representation)->toBe($hint);
        },
    )->with([
        ['rgb', [300.0, null, -20.0], [255.0, null, 0.0]],
        ['srgb', [1.2, -0.1, null], [1.0, 0.0, null]],
        ['hsl', [300.0, 150.0, 40.0], [300.0, 100.0, 40.0]],
        ['hwb', [300.0, -20.0, 40.0], [300.0, 0.0, 40.0]],
        ['HSL', [730.0, 150.0, 40.0], [10.0, 100.0, 40.0]],
        ['hwb', [210.0, 150.0, 150.0], [210.0, 50.0, 50.0]],
    ]);

    it(
        'keeps identity and all metadata for unchanged channels and alpha',
        function (string $space, array $channels, ?string $target, string $method) {
            $hint  = new SassCssFunction('color', []);
            $color = new SassColor(
                $space,
                $channels,
                0.9999995,
                'rgb',
                representation: $hint,
            );

            expect($color->toGamut($target, $method))->toBe($color)
                ->and($color->representation)->toBe($hint);
        },
    )->with([
        ['hsl', [300.0, 50.0, 40.0], null, 'clip'],
        ['hwb', [300.0, 20.0, 40.0], null, 'local-minde'],
        ['RGB', [10.0, 20.0, 30.0], 'rgb', 'CLIP'],
        ['srgb', [1.0 + 1e-12, 0.2, 0.3], null, 'clip'],
        ['xyz-d65', [100.0, -100.0, null], 'XYZ', 'local-minde'],
        ['lab', [200.0, 10.0, 20.0], 'oklch', 'clip'],
    ]);

    it(
        'changes only alpha for an unchanged color converted through another bounded space',
        function () {
            $srgb     = [0.2, 0.4, 0.6];
            $hint     = new SassCssFunction('hsl', []);
            $color    = new SassColor(
                'hsl',
                [210.0, 50.0, 40.0],
                null,
                'rgb',
                $srgb,
                $hint,
            );
            $snapshot = serialize($color);
            $result   = $color->toGamut('display-p3', 'clip');

            expect($result->channels)->toBe($color->channels)
                ->and($result->alpha)->toBe(0.0)
                ->and($result->originColorSpace)->toBe('rgb')
                ->and($result->originSrgbChannels)->toBe($srgb)
                ->and($result->representation)->toBeNull()
                ->and(serialize($color))->toBe($snapshot);
        },
    );

    it(
        'uses precise original sRGB during conversion and discards the hint after mapping',
        function () {
            $color  = new SassColor(
                'display-p3',
                [0.0, 0.0, 0.0],
                originSrgbChannels: [
                    1.2,
                    -0.1,
                    0.4,
                ],
            );
            $result = $color->toGamut('srgb', 'clip');

            expect($result)->not->toBe($color)
                ->and($result->channels[0])->toBeGreaterThan(0.9)
                ->and($result->originSrgbChannels)->toBeNull()
                ->and($result->isInGamut('srgb'))->toBeTrue()
                ->and($color->originSrgbChannels)->toBe([1.2, -0.1, 0.4]);
        },
    );

    it(
        'maps local-minde lightness boundaries to native white or black',
        function (string $space, array $channels, array $expected, ?float $alpha) {
            $result = (new SassColor(
                $space,
                $channels,
                null,
            ))->toGamut();

            expect($result->space)->toBe($space)
                ->and($result->channels)->toBe($expected)
                ->and($result->alpha)->toBe($alpha);
        },
    )->with([
        ['srgb', [2.0, 2.0, 2.0], [1.0, 1.0, 1.0], 0.0],
        ['rgb', [510.0, 510.0, 510.0], [255.0, 255.0, 255.0], 0.0],
        ['hsl', [210.0, 0.0, 120.0], [null, 0.0, 100.0], 0.0],
        ['hwb', [210.0, 150.0, 0.0], [null, 100.0, 0.0], null],
        ['srgb', [-1.0, -1.0, -1.0], [0.0, 0.0, 0.0], 0.0],
        ['hsl', [210.0, 0.0, -10.0], [null, 0.0, 0.0], 0.0],
        ['hwb', [210.0, 0.0, 150.0], [null, 0.0, 100.0], null],
    ]);

    it('uses the same primitive result for compiler components and ready colors', function () {
        $channels = [0.9, -0.2, -0.1];

        [$mapped, $alpha, $changed] = (new ColorGamutMapper())->map(
            'display-p3',
            $channels,
            null,
            'hsl',
        );

        $result = (new SassColor('display-p3', $channels, null))->toGamut('hsl');

        expect($changed)->toBeTrue()
            ->and($result->channels)->toBe($mapped)
            ->and($result->alpha)->toBe($alpha)
            ->and($mapped[0])->toBeCloseTo(0.7868736729)
            ->and($mapped[1])->toBeCloseTo(0.1659994780)
            ->and($mapped[2])->toBeCloseTo(0.1553233755);
    });

    it('preserves powerless polar hue on returning from a bounded space', function () {
        $result = (new SassColor('oklch', [0.6, 0.0, 240.0], null))->toGamut('srgb', 'clip');

        expect($result->space)->toBe('oklch')
            ->and($result->channels[0])->toBeCloseTo(0.6)
            ->and($result->channels[1])->toBeCloseTo(0.0)
            ->and($result->channels[2])->toBeNull()
            ->and($result->alpha)->toBe(0.0);
    });

    it(
        'validates method and both spaces before accepting missing or unbounded input',
        function () {
            $missing = new SassColor(
                'srgb',
                [null, null, null],
                null,
            );

            expect(fn() => $missing->toGamut('lab', 'unknown'))->toThrow(
                UnsupportedColorValueException::class,
            )
                ->and(fn() => $missing->toGamut('unknown'))->toThrow(
                    UnsupportedColorSpaceException::class,
                )
                ->and(fn() => (new SassColor('unknown', [null, null, null]))->toGamut('lab'))
                ->toThrow(UnsupportedColorSpaceException::class);
        },
    );
});
