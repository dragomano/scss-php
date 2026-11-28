<?php

declare(strict_types=1);

use Bugo\SCSS\Exceptions\UnsupportedColorSpaceException;
use Bugo\SCSS\Values\ColorGamut;
use Bugo\SCSS\Values\SassColor;
use Bugo\SCSS\Values\SassCssFunction;

describe('Color gamut', function () {
    it(
        'checks raw bounds with missing channels and the existing fuzzy tolerance',
        function (string $space, array $channels, bool $expected) {
            $actual = ColorGamut::containsChannels($space, $channels);

            if ($expected) {
                expect($actual)->toBeTrue();
            } else {
                expect($actual)->toBeFalse();
            }
        },
    )->with([
        ['rgb', [0.0, 255.0, null], true],
        ['rgb', [-1e-12, 255.0 + 1e-12, null], true],
        ['rgb', [-1e-8, 100.0, 255.0], false],
        ['rgb', [0.0, 100.0, 255.0 + 1e-8], false],
        ['hsl', [0.0, 50.0, 100.0], true],
        ['hsl', [300.0, 50.0, 100.0], true],
        ['hwb', [300.0, 20.0, 40.0], true],
        ['hsl', [300.0, 150.0, 40.0], false],
        ['hwb', [0.0, 50.0, 101.0], false],
        ['srgb', [0.0, 1.0, null], true],
        ['display-p3', [0.0, 1.0 + 1e-8, null], false],
        ['srgb', [NAN, 0.0, 1.0], true],
        ['srgb', [INF, 0.0, 1.0], false],
    ]);

    it(
        'uses the RGB gamut for HSL and HWB rather than bounding the hue',
        function (string $space, array $channels, bool $expected) {
            $color = new SassColor($space, $channels);

            expect($color->isInGamut())->toBe($expected)
                ->and($color->isInGamut('hsl'))->toBe($expected)
                ->and($color->isInGamut('hwb'))->toBe($expected)
                ->and($color->channels)->toBe($channels);
        },
    )->with([
        ['hsl', [300.0, 50.0, 50.0], true],
        ['hsl', [210.0, 150.0, 40.0], false],
        ['hwb', [300.0, 20.0, 40.0], true],
        ['hwb', [210.0, -20.0, 10.0], false],
    ]);

    it('ignores alpha and presentation while preserving the input object', function () {
        $hint     = new SassCssFunction('color', []);
        $color    = new SassColor(
            'srgb',
            [null, 0.2, 1.2],
            null,
            representation: $hint,
        );
        $snapshot = serialize($color);

        expect($color->isInGamut())->toBeFalse()
            ->and($color->isInGamut('lab'))->toBeTrue()
            ->and($color->isInGamut('XYZ-D65'))->toBeTrue()
            ->and(serialize($color))->toBe($snapshot)
            ->and($color->representation)->toBe($hint);
    });

    it('uses precise original sRGB only when converting to another gamut', function () {
        $converted = new SassColor(
            'hsl',
            [0.0, 0.0, 50.0],
            0.9999995,
            originSrgbChannels: [
                1.2,
                0.2,
                0.3,
            ],
        );
        $native    = new SassColor(
            'rgb',
            [51.0, 102.0, 153.0],
            originSrgbChannels: [
                1.2,
                0.2,
                0.3,
            ],
        );
        $xyz       = new SassColor('xyz-d65', [0.1, 0.2, 0.3]);

        expect($converted->isInGamut('rgb'))->toBeFalse()
            ->and($converted->alpha)->toBe(0.9999995)
            ->and($native->isInGamut())->toBeTrue()
            ->and($xyz->isInGamut('srgb'))->toBeFalse();
    });

    it(
        'validates unsupported source and target spaces before accepting missing channels',
        function () {
            $missing = new SassColor(
                'srgb',
                [null, null, null],
                null,
            );

            expect(fn() => $missing->isInGamut('unknown'))->toThrow(
                UnsupportedColorSpaceException::class,
            )
                ->and(fn() => (new SassColor('unknown', [null, null, null]))->isInGamut('lab'))
                ->toThrow(UnsupportedColorSpaceException::class);
        },
    );
});
