<?php

declare(strict_types=1);

use Bugo\SCSS\Exceptions\InvalidColorChannelsException;
use Bugo\SCSS\Exceptions\UnsupportedColorSpaceException;
use Bugo\SCSS\Values\SassColor;
use Bugo\SCSS\Values\SassCssFunction;

use const NAN as FLOAT_NAN;

describe('Ready color mixing', function () {
    it('uses the legacy alpha weighting and returns RGB for legacy inputs', function () {
        $first  = new SassColor(
            'hsl',
            [0.0, 100.0, 50.0],
            0.2,
        );
        $second = new SassColor(
            'rgb',
            [0.0, 0.0, 255.0],
            0.8,
        );
        $result = $first->mix($second);

        expect($result->space)->toBe('rgb')
            ->and($result->channels[0])->toBeCloseTo(51.0)
            ->and($result->channels[1])->toBe(0.0)
            ->and($result->channels[2])->toBe(204.0)
            ->and($result->alpha)->toBe(0.5);
    });

    it(
        'handles the exact legacy alpha endpoint singularities',
        function (float $weight, float $alpha1, float $alpha2, array $expected) {
            $result = (new SassColor(
                'rgb',
                [255.0, 0.0, 0.0],
                $alpha1,
            ))
                ->mix(new SassColor('hwb', [240.0, 0.0, 0.0], $alpha2), $weight);

            expect($result->channels)->toBe($expected);
        },
    )->with([[0.0, 1.0, 0.0, [0.0, 0.0, 255.0]], [100.0, 0.0, 1.0, [255.0, 0.0, 0.0]]]);

    it('resolves missing legacy components to zero', function () {
        $result = (new SassColor(
            'rgb',
            [null, 20.0, null],
            null,
        ))
            ->mix(new SassColor('rgb', [10.0, null, 30.0], null));

        expect($result->channels)->toBe([5.0, 10.0, 15.0])
            ->and($result->alpha)->toBe(0.0);
    });

    it('preserves identity and all hints only for explicit endpoints', function () {
        $hint  = new SassCssFunction('color', []);
        $first = new SassColor(
            'lab',
            [null, null, null],
            null,
            'srgb',
            [0.1, 0.2, 0.3],
            $hint,
        );
        $other = new SassColor(
            'hsl',
            [
                10.0,
                20.0,
                30.0,
            ],
            0.5,
            representation: 'hsl(10 20% 30% / .5)',
        );

        expect($first->mix($other, 100.0, 'oklch'))->toBe($first)
            ->and($first->mix($other, 0.0, 'oklch'))->toBe($other)
            ->and($first->mix($other, 1e-12, 'oklch'))->toBe($other)
            ->and($other->mix($other, 100.0))->not->toBe($other);
    });

    it('keeps native space and clears stale presentation after processing', function () {
        $hint     = new SassCssFunction('color', []);
        $first    = new SassColor(
            'XYZ-D65',
            [0.0, 0.0, 0.0],
            0.7,
            'srgb',
            [
                0.2,
                0.4,
                0.6,
            ],
            $hint,
        );
        $second   = new SassColor(
            'rgb',
            [204.0, 153.0, 102.0],
            0.2,
        );
        $snapshot = serialize([$first, $second]);
        $result   = $first->mix(
            $second,
            25.0,
            'rgb',
        );

        expect($result->space)->toBe('XYZ-D65')
            ->and($result->channels[0])->toBeGreaterThan(0.0)
            ->and($result->alpha)->toBeCloseTo(0.325)
            ->and($result->representation)->toBeNull()
            ->and($result->originColorSpace)->toBeNull()
            ->and($result->originSrgbChannels)->toBeNull()
            ->and(serialize([$first, $second]))->toBe($snapshot);
    });

    it('carries forward missing channels and uses original nullable alpha', function () {
        $first  = new SassColor(
            'oklch',
            [null, 0.2, null],
            null,
        );
        $second = new SassColor(
            'oklch',
            [0.6, null, 350.0],
            null,
        );
        $result = $first->mix(
            $second,
            25.0,
            'oklch',
        );

        expect($result->channels)->toBe([0.6, 0.2, 350.0])
            ->and($result->alpha)->toBeNull()
            ->and((new SassColor(
                'lab',
                [null, null, null],
                null,
            ))->mix(
                new SassColor(
                    'lab',
                    [null, null, null],
                    null,
                ),
                space: 'lab',
            )->channels, )
            ->toBe([null, null, null]);
    });

    it(
        'preserves a present powerless hue for same-space interpolation',
        function (string $space, array $first, array $second, array $expected) {
            $result = (new SassColor($space, $first))->mix(
                new SassColor($space, $second),
                space: $space,
            );

            expect($result->channels)->toBe($expected);
        },
    )->with([
        ['hsl', [20.0, 0.0, 40.0], [100.0, 0.0, 60.0], [60.0, 0.0, 50.0]],
        ['oklch', [0.4, 0.0, 20.0], [0.6, 0.0, 100.0], [0.5, 0.0, 60.0]],
        ['hwb', [20.0, 80.0, 80.0], [100.0, 60.0, 60.0], [60.0, 70.0, 70.0]],
    ]);

    it(
        'normalizes interpolation construction without changing raw input channels',
        function (string $space, array $channels, array $expected) {
            $color  = new SassColor($space, $channels);
            $result = $color->mix($color, space: $space);

            expect($result->channels)->toBe($expected);
        },
    )->with([
        ['hsl', [30.0, -20.0, 40.0], [210.0, 20.0, 40.0]],
        ['lch', [50.0, -20.0, 30.0], [50.0, 20.0, 210.0]],
        ['lch', [50.0, -20.0, 0.0], [50.0, 20.0, 0.0]],
        ['oklch', [0.6, 0.2, INF], [0.6, 0.2, 0.0]],
        ['lab', [50.0, FLOAT_NAN, -0.0], [50.0, 0.0, 0.0]],
    ]);

    it('keeps IEEE division at zero alpha and normalizes constructed NaN', function () {
        $first       = new SassColor(
            'rgb',
            [0.0, 10.0, 20.0],
            0.0,
        );
        $second      = new SassColor(
            'rgb',
            [0.0, 30.0, 40.0],
            0.0,
        );
        $transparent = $first->mix($second, space: 'rgb');
        $missing     = (new SassColor(
            'rgb',
            [10.0, 20.0, 30.0],
            null,
        ))->mix(
            $second,
            space: 'rgb',
        );

        expect($transparent->channels)->toBe([0.0, 0.0, 0.0])
            ->and($transparent->alpha)->toBe(0.0)
            ->and($missing->channels)->toBe([INF, INF, INF])
            ->and($missing->alpha)->toBe(0.0);
    });

    it('uses both precise origins during cross-space mixing', function () {
        $first  = new SassColor(
            'hsl',
            [0.0, 0.0, 0.0],
            originSrgbChannels: [1.0, 0.0, 0.0],
        );
        $second = new SassColor(
            'hwb',
            [0.0, 100.0, 0.0],
            originSrgbChannels: [0.0, 0.0, 1.0],
        );
        $result = $first->mix($second);

        expect($result->channels)->toBe([127.5, 0.0, 127.5]);
    });

    it(
        'rejects unknown spaces before endpoint shortcuts',
        function (string $first, string $second, string $space) {
            expect(fn() => (new SassColor($first, [0.0, 0.0, 0.0]))->mix(
                new SassColor($second, [
                    0.0,
                    0.0,
                    0.0,
                ]),
                0.0,
                $space,
            ), )
                ->toThrow(UnsupportedColorSpaceException::class);
        },
    )->with([['unknown', 'rgb', 'rgb'], ['rgb', 'unknown', 'rgb'], ['rgb', 'rgb', 'unknown']]);

    it(
        'rejects invalid weights for both mixing algorithms',
        function (float $weight, ?string $space) {
            $color = new SassColor('rgb', [0.0, 0.0, 0.0]);

            expect(fn() => $color->mix($color, $weight, $space))->toThrow(
                InvalidColorChannelsException::class,
            );
        },
    )->with([-1.0, 101.0, FLOAT_NAN, INF])->with([null, 'rgb']);

    it('requires a method for either modern input', function (string $first, string $second) {
        expect(fn() => (new SassColor($first, [0.0, 0.0, 0.0]))->mix(new SassColor($second, [
            0.0,
            0.0,
            0.0,
        ])), )
            ->toThrow(InvalidColorChannelsException::class);
    })->with([['lab', 'rgb'], ['rgb', 'lab']]);

    it(
        'validates hue methods before endpoint shortcuts',
        function (?string $space, string $hue) {
            $color = new SassColor('rgb', [0.0, 0.0, 0.0]);

            expect(fn() => $color->mix($color, 0.0, $space, $hue))->toThrow(
                InvalidColorChannelsException::class,
            );
        },
    )->with([[null, 'shorter'], ['rgb', 'shorter'], ['hsl', 'unknown']]);
});
