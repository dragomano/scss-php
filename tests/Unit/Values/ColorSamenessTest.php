<?php

declare(strict_types=1);

use Bugo\SCSS\Values\ColorComparison;
use Bugo\SCSS\Values\ColorConversion;
use Bugo\SCSS\Values\SassColor;
use Bugo\SCSS\Values\SassCssFunction;

use const INF as FLOAT_INFINITY;
use const NAN as FLOAT_NAN;

describe('Color sameness', function () {
    it(
        'uses the strict rgb byte and alpha tolerance independently for each component',
        function (int $index, float $difference, bool $expected) {
            $left          = [0.0, 0.0, 0.0, 0.0];
            $right         = $left;
            $right[$index] = $difference;

            expect(ColorComparison::sameRgba($left, $right))->toBe($expected)
                ->and(ColorComparison::sameRgba($right, $left))->toBe($expected);
        },
    )->with([0, 1, 2, 3])->with([[0.0000009, true], [0.000001, false], [0.0000011, false]]);

    it('does not shortcut identical non finite rgba components', function (float $channel) {
        expect(
            ColorComparison::sameRgba([$channel, 0.0, 0.0, 1.0], [$channel, 0.0, 0.0, 1.0]),
        )->toBeFalse();
    })->with([FLOAT_INFINITY, -FLOAT_INFINITY, FLOAT_NAN]);

    it('keeps the numeric rgba comparison unbounded', function () {
        expect(
            ColorComparison::sameRgba([-20.0, 300.0, 0.0, 2.0], [-20.0, 300.0, 0.0, 2.0]),
        )->toBeTrue()
            ->and(
                ColorComparison::sameRgba([-20.0, 300.0, 0.0, 2.0], [0.0, 255.0, 0.0, 1.0]),
            )->toBeFalse();
    });

    it(
        'compares ready colors without adopting equality policies',
        function (SassColor $left, SassColor $right) {
            $snapshot = serialize([$left, $right]);

            expect($left->same($right))->toBeTrue()
                ->and($right->same($left))->toBeTrue()
                ->and(ColorComparison::equals($left, $right))->toBeFalse()
                ->and(serialize([$left, $right]))->toBe($snapshot);
        },
    )->with([
        'modern cross space' => [
            new SassColor('rgb', [0.0, 51.0, 102.0]),
            new SassColor('srgb', [0.0, 0.2, 0.4]),
        ],
        'missing component'  => [
            new SassColor('srgb', [null, 0.2, 0.4]),
            new SassColor('srgb', [0.0, 0.2, 0.4]),
        ],
        'missing alpha'      => [
            new SassColor(
                'rgb',
                [0.0, 51.0, 102.0],
                null,
            ),
            new SassColor(
                'rgb',
                [0.0, 51.0, 102.0],
                0.0,
            ),
        ],
        'powerless hue'      => [
            new SassColor('hsl', [120.0, 0.0, 50.0]),
            new SassColor('hsl', [0.0, 0.0, 50.0]),
        ],
        'byte tolerance'     => [
            new SassColor('srgb', [0.0000009 / 255.0, 0.0, 0.0]),
            new SassColor('srgb', [0.0, 0.0, 0.0]),
        ],
    ]);

    it(
        'compares every rgb and alpha component of ready colors',
        function (array $channels, float $alpha) {
            expect((new SassColor(
                'rgb',
                [10.0, 20.0, 30.0],
                0.7,
            ))->same(new SassColor(
                'rgb',
                $channels,
                $alpha,
            )), )->toBeFalse();
        },
    )->with([
        [[11.0, 20.0, 30.0], 0.7],
        [[10.0, 21.0, 30.0], 0.7],
        [[10.0, 20.0, 31.0], 0.7],
        [[10.0, 20.0, 30.0], 0.8],
    ]);

    it('uses precise srgb for a conversion and ignores presentation data', function () {
        $left = new SassColor(
            'hwb',
            [210.0, 20.0, 40.0],
            0.7,
            'hwb',
            [
                1.0,
                0.0,
                0.0,
            ],
            new SassCssFunction('calc'),
        );

        expect($left->same(new SassColor('rgb', [255.0, 0.0, 0.0], 0.7)))->toBeTrue()
            ->and($left->same(new SassColor('rgb', [0.0, 51.0, 102.0], 0.7)))->toBeFalse()
            ->and($left->channels)->toBe([210.0, 20.0, 40.0])
            ->and($left->originSrgbChannels)->toBe([1.0, 0.0, 0.0]);
    });

    it('keeps same space channels ahead of a stale precise hint', function () {
        $left = new SassColor(
            'srgb',
            [0.0, 0.2, 0.4],
            0.7,
            originSrgbChannels: [
                1.0,
                0.0,
                0.0,
            ],
        );

        expect($left->same(new SassColor('rgb', [0.0, 51.0, 102.0], 0.7)))->toBeTrue();
    });

    it(
        'fills numeric missing values before conversion and powerless results afterwards',
        function () {
            expect(ColorConversion::numericChannels('rgb', [null, null, null], 'hsl'))->toBe(
                [0.0, 0.0, 0.0],
            )
                ->and(ColorConversion::numericChannels(
                    'hsl',
                    [null, 100.0, 50.0],
                    'srgb',
                ), )->toBe([1.0, 0.0, 0.0]);
        },
    );

    it(
        'retains non finite same space numeric channels without an identity shortcut',
        function (float $channel) {
            $left = new SassColor('srgb', [$channel, 0.0, 0.0]);

            expect($left->same($left))->toBeFalse();
        },
    )->with([FLOAT_INFINITY, -FLOAT_INFINITY, FLOAT_NAN]);
});
