<?php

declare(strict_types=1);

use Bugo\SCSS\Builtins\Color\Support\ColorChannelDecoder;
use Bugo\SCSS\Exceptions\InvalidColorChannelsException;
use Bugo\SCSS\Exceptions\UnsupportedColorSpaceException;
use Bugo\SCSS\Values\ColorInterpolation;
use Bugo\SCSS\Values\ColorInverter;
use Bugo\SCSS\Values\SassColor;
use Bugo\SCSS\Values\SassCssFunction;

use const INF as FLOAT_INF;
use const NAN as FLOAT_NAN;

describe('Color inversion', function () {
    it(
        'inverts native components without mutating the input or keeping stale metadata',
        function (string $space, array $channels, array $expected) {
            $hint     = new SassCssFunction('color', []);
            $color    = new SassColor(
                $space,
                $channels,
                null,
                'srgb',
                [0.2, 0.4, 0.6],
                $hint,
            );
            $snapshot = serialize($color);
            $result   = $color->invert(space: $space);

            expect($result->space)->toBe($space)
                ->and($result->channels)->toBe($expected)
                ->and($result->alpha)->toBe(0.0)
                ->and($result->representation)->toBeNull()
                ->and($result->originColorSpace)->toBeNull()
                ->and($result->originSrgbChannels)->toBeNull()
                ->and(serialize($color))->toBe($snapshot);
        },
    )->with([
        ['rgb', [51.0, 102.0, 153.0], [204.0, 153.0, 102.0]],
        ['hsl', [210.0, null, 40.0], [30.0, null, 60.0]],
        ['hwb', [300.0, null, 40.0], [120.0, 40.0, null]],
        ['lab', [50.0, 10.0, -20.0], [50.0, -10.0, 20.0]],
        ['oklab', [0.6, 0.1, -0.2], [0.4, -0.1, 0.2]],
        ['lch', [50.0, 0.0, 30.0], [50.0, 0.0, 210.0]],
        ['oklch', [0.6, null, 350.0], [0.4, null, 170.0]],
        ['srgb', [1.2, -0.1, 0.4], [-0.19999999999999996, 1.1, 0.6]],
        ['XYZ-D65', [0.1, 0.2, 0.3], [0.9, 0.8, 0.7]],
    ]);

    it(
        'uses the shorter hue arc and preserves the direction of an exact half turn',
        function (string $space, array $channels, float $weight, array $expected) {
            $result = (new SassColor($space, $channels, 0.7))->invert($weight, $space);

            foreach ($expected as $index => $channel) {
                expect($result->channels[$index])->toBeCloseTo($channel);
            }

            expect($result->alpha)->toBe(0.7);
        },
    )->with([
        ['hsl', [210.0, 50.0, 40.0], 25.0, [165.0, 50.0, 45.0]],
        ['hsl', [350.0, 50.0, 40.0], 25.0, [305.0, 50.0, 45.0]],
        ['hwb', [300.0, 20.0, 40.0], 50.0, [210.0, 30.0, 30.0]],
        ['lch', [50.0, 0.0, 30.0], 25.0, [50.0, 0.0, 75.0]],
        ['oklch', [0.6, 0.2, 350.0], 50.0, [0.5, 0.2, 260.0]],
    ]);

    it(
        'keeps original space and uses precise source components during conversion',
        function () {
            $input    = new SassColor(
                'display-p3',
                [0.0, 0.0, 0.0],
                originSrgbChannels: [
                    0.2,
                    0.4,
                    0.6,
                ],
            );
            $result   = $input->invert(space: 'rgb');
            $expected = (new SassColor('srgb', [0.8, 0.6, 0.4]))->toSpace('display-p3');

            expect($result->space)->toBe('display-p3')
                ->and($result->originSrgbChannels)->toBeNull();

            foreach ($expected->channels as $index => $channel) {
                expect($result->channels[$index])->toBeCloseTo($channel);
            }
        },
    );

    it('retains every hint and identity only for an explicit zero weight', function () {
        $hint  = new SassCssFunction('color', []);
        $input = new SassColor(
            'lab',
            [null, null, null],
            null,
            'srgb',
            [0.2, 0.4, 0.6],
            $hint,
        );

        expect($input->invert(0.0, 'rgb'))->toBe($input)
            ->and($input->representation)->toBe($hint)
            ->and($input->alpha)->toBeNull()
            ->and(fn() => $input->invert(0.0))->toThrow(InvalidColorChannelsException::class);
    });

    it(
        'rejects missing modified channels even if their hue is powerless',
        function (string $space, array $channels) {
            expect(fn() => (new SassColor($space, $channels))->invert(space: $space))
                ->toThrow(InvalidColorChannelsException::class, 'missing color channel');
        },
    )->with([
        ['rgb', [null, 20.0, 30.0]],
        ['hsl', [null, 0.0, 40.0]],
        ['hsl', [210.0, 50.0, null]],
        ['hwb', [null, 20.0, 40.0]],
        ['lab', [50.0, null, 20.0]],
        ['oklch', [0.6, 0.0, null]],
    ]);

    it(
        'validates source and target before any missing or zero-weight shortcut',
        function (string $source, ?string $target) {
            expect(fn() => (new SassColor($source, [null, null, null]))->invert(0.0, $target))
                ->toThrow(UnsupportedColorSpaceException::class);
        },
    )->with([['unknown', 'rgb'], ['rgb', 'unknown']]);

    it('rejects out-of-range and non-finite weights', function (float $weight) {
        expect(fn() => (new SassColor('rgb', [51.0, 102.0, 153.0]))->invert($weight))
            ->toThrow(InvalidColorChannelsException::class, '$weight:');
    })->with([-1.0, 101.0, FLOAT_INF, -FLOAT_INF, FLOAT_NAN]);

    it('keeps implicit legacy inversion distinct from explicit RGB interpolation', function () {
        $input    = new SassColor(
            'hsl',
            [120.0, 0.0, 40.0],
            null,
        );
        $implicit = $input->invert(25.0);
        $explicit = $input->invert(space: 'rgb');

        expect($implicit->space)->toBe('hsl')
            ->and($implicit->channels[0])->toBeNull()
            ->and($implicit->channels[1])->toBe(0.0)
            ->and($implicit->channels[2])->toBeCloseTo(45.0)
            ->and($implicit->alpha)->toBe(0.0)
            ->and($explicit->channels[0])->toBe(0.0)
            ->and($explicit->channels[2])->toBeCloseTo(60.0)
            ->and($explicit->alpha)->toBe(0.0);
    });

    it('preserves IEEE results of partial inversion with missing alpha', function () {
        $rgb = (new SassColor('rgb', [51.0, 102.0, 153.0], null))->invert(25.0, 'rgb');
        $hwb = (new SassColor('hwb', [300.0, 20.0, 40.0], null))->invert(25.0, 'hwb');

        expect($rgb->channels)->toBe([FLOAT_INF, FLOAT_INF, FLOAT_INF])
            ->and($rgb->alpha)->toBe(0.0)
            ->and($hwb->channels)->toBe([255.0, FLOAT_INF, FLOAT_INF])
            ->and($hwb->alpha)->toBe(0.0);
    });

    it(
        'retains infinite Lab components without bypassing the OKLab conversion path',
        function () {
            $lab   = (new SassColor('lab', [50.0, 10.0, 20.0], null))->invert(25.0, 'lch');
            $oklab = (new SassColor('oklab', [0.6, 0.1, 0.2], null))->invert(25.0, 'oklch');

            expect($lab->channels)->toBe([FLOAT_INF, -FLOAT_INF, FLOAT_INF])
                ->and($lab->alpha)->toBe(0.0)
                ->and($oklab->alpha)->toBe(0.0);

            foreach ($oklab->channels as $channel) {
                expect($channel)->toBeNan();
            }
        },
    );

    it(
        'uses converted hue rounding before selecting an interpolation arc',
        function (
            string $space,
            array $channels,
            string $target,
            float $weight,
            array $expected,
        ) {
            $color    = new SassColor($space, $channels);
            $snapshot = serialize($color);
            $result   = $color->invert($weight, $target);

            foreach ($expected as $index => $channel) {
                expect($result->channels[$index])->toBeCloseTo($channel, 1e-9);
            }

            expect($result->space)->toBe($space)
                ->and($result->alpha)->toBe(1.0)
                ->and(serialize($color))->toBe($snapshot);
        },
    )->with([
        [
            'display-p3',
            [1.0, 0.0, 0.0],
            'oklch',
            25.0,
            [0.8009191479, -0.1511804176, 0.6179589654],
        ],
        [
            'display-p3',
            [1.0, 0.0, 0.0],
            'oklch',
            50.0,
            [0.4629433294, -0.1240030436, 0.9040639837],
        ],
        [
            'a98-rgb',
            [0.9, -0.4, 0.2],
            'oklch',
            25.0,
            [0.6735153110, -0.3285203664, 0.8026853829],
        ],
        ['hsl', [210.0, 50.0, 40.0], 'hwb', 25.0, [165.0, 44.4444444444, 45.0]],
    ]);

    it('normalizes NaN generated by zero-alpha interpolation before conversion', function () {
        $result = (new SassColor('oklch', [null, 0.0, null], null))->invert(25.0, 'srgb');
        $legacy = (new SassColor('rgb', [10.0, 20.0, 30.0], null))->invert(25.0, 'display-p3');

        expect($result->channels)->toBe([0.0, 0.0, null])
            ->and($result->alpha)->toBe(0.0)
            ->and($legacy->channels)->toBe([0.0, 0.0, 0.0])
            ->and($legacy->alpha)->toBe(0.0);
    });

    it(
        'preserves missing alpha and carries forward the other available component during interpolation',
        function () {
            [$channels, $alpha] = ColorInterpolation::interpolate(
                [null, 0.2, null],
                null,
                [0.8, null, null],
                null,
                null,
                null,
                0.25,
            );

            expect($channels)->toBe([0.8, 0.2, null])
                ->and($alpha)->toBeNull();
        },
    );

    it(
        'supports directional hue arcs at the shared numeric boundary',
        function (float $first, float $second, string $method, float $expected) {
            [$channels] = ColorInterpolation::interpolate(
                [$first, 50.0, 40.0],
                1.0,
                [$second, 50.0, 40.0],
                1.0,
                0,
                $method,
                0.5,
            );

            expect($channels[0])->toBeCloseTo($expected);
        },
    )->with([
        [0.0, 180.0, 'shorter', 90.0],
        [0.0, 180.00000000000003, 'shorter', 270.0],
        [180.00000000000003, 0.0, 'shorter', 270.0],
        [30.0, 350.0, 'shorter', 370.0],
        [350.0, 30.0, 'shorter', 370.0],
        [30.0, 350.0, 'decreasing', 370.0],
        [350.0, 30.0, 'decreasing', 190.0],
        [30.0, 350.0, 'increasing', 190.0],
        [350.0, 30.0, 'increasing', 370.0],
        [30.0, 60.0, 'longer', 225.0],
        [60.0, 30.0, 'longer', 225.0],
    ]);

    it(
        'shares primitive components with ready results and normalizes only at emission',
        function () {
            [$channels, $alpha, $changed] = (new ColorInverter())->invert(
                'rgb',
                [51.0, 102.0, 153.0],
                0.7,
                25.0,
                'hwb',
            );

            $result = (new SassColor('rgb', [51.0, 102.0, 153.0], 0.7))->invert(25.0, 'hwb');

            expect($changed)->toBeTrue()
                ->and($result->channels)->toBe(ColorChannelDecoder::normalizeModifiedChannels(
                    'rgb',
                    $channels,
                    true,
                ), )
                ->and($result->alpha)->toBe($alpha);
        },
    );
});
