<?php

declare(strict_types=1);

use Bugo\SCSS\Exceptions\UnknownColorChannelException;
use Bugo\SCSS\Values\ColorModifier;
use Bugo\SCSS\Values\LegacyColorModifier;

describe('Legacy color adjustments', function () {
    it(
        'wraps hue outside the native interval',
        function (float $hue, float $amount, float $expected) {
            [$channels, $alpha] = (new LegacyColorModifier())->adjust(
                'hsl',
                [$hue, 50.0, 40.0],
                0.7,
                'hue',
                $amount,
            );

            expect($channels)->toBe([$expected, 50.0, 40.0])
                ->and($alpha)->toBe(0.7);
        },
    )->with([[350.0, 20.0, 10.0], [5.0, -10.0, 355.0]]);

    it('retains tiny native hue without unnecessary normalization', function () {
        [$channels] = (new LegacyColorModifier())->adjust(
            'hsl',
            [1e-13, 50.0, 40.0],
            1.0,
            'hue',
            0.0,
        );

        expect($channels[0])->toBe(1e-13);
    });

    it('uses precise srgb only when a color conversion is required', function () {
        [$channels, $alpha] = (new LegacyColorModifier())->adjust(
            'hwb',
            [210.0, 20.0, 40.0],
            0.7,
            'hue',
            10.0,
            [1.0, 0.0, 0.0],
        );

        expect($channels[0])->toBeCloseTo(10.0)
            ->and($channels[1])->toBeCloseTo(0.0)
            ->and($channels[2])->toBeCloseTo(0.0)
            ->and($alpha)->toBe(0.7);
    });

    it('rejects channels outside the legacy adjustment contract', function () {
        expect(fn() => (new LegacyColorModifier())->adjust(
            'hsl',
            [
                210.0,
                50.0,
                40.0,
            ],
            1.0,
            'red',
            10.0,
        ), )
            ->toThrow(UnknownColorChannelException::class);
    });

    it(
        'clamps legacy saturation and lightness including out of range sources',
        function (string $channel, float $old, float $amount, float $expected) {
            $input = $channel === 'saturation' ? [210.0, $old, 40.0] : [210.0, 50.0, $old];

            [$channels, $alpha] = (new LegacyColorModifier())->adjust(
                'hsl',
                $input,
                0.7,
                $channel,
                $amount,
            );

            expect($channels[$channel === 'saturation' ? 1 : 2])->toBe($expected)
                ->and($alpha)->toBe(0.7);
        },
    )->with(['saturation', 'lightness'])->with([
        [50.0, 10.0, 60.0],
        [50.0, 100.0, 100.0],
        [50.0, -100.0, 0.0],
        [150.0, 10.0, 100.0],
        [-20.0, -10.0, 0.0],
        [50.0, INF, 100.0],
        [50.0, -INF, 0.0],
    ]);

    it(
        'preserves the different modern adjustment policy for out of range channels',
        function () {
            $input = [210.0, 50.0, 150.0];

            [$legacy] = (new LegacyColorModifier())->adjust(
                'hsl',
                $input,
                1.0,
                'lightness',
                10.0,
            );
            [$modern] = (new ColorModifier())->modify(
                'hsl',
                $input,
                1.0,
                ['lightness' => 10.0],
                'adjust',
            );

            expect($legacy)->toBe([210.0, 50.0, 100.0])
                ->and($modern)->toBe([210.0, 50.0, 160.0])
                ->and($input)->toBe([210.0, 50.0, 150.0]);
        },
    );

    it(
        'fills missing hsl channels and alpha before the legacy adjustment',
        function (string $channel, array $expected) {
            expect((new LegacyColorModifier())->adjust(
                'hsl',
                [null, null, null],
                null,
                $channel,
                10.0,
            ), )
                ->toBe([$expected, 0.0]);
        },
    )->with([
        ['hue', [10.0, 0.0, 0.0]],
        ['saturation', [0.0, 10.0, 0.0]],
        ['lightness', [0.0, 0.0, 10.0]],
    ]);

    it(
        'changes alpha without a color round trip or precise srgb substitution',
        function (string $space) {
            [$channels, $alpha] = (new LegacyColorModifier())->adjust(
                $space,
                [null, 150.0, -20.0],
                null,
                'alpha',
                0.2,
                [1.0, 0.0, 0.0],
            );

            expect($channels)->toBe([0.0, 150.0, -20.0])
                ->and($alpha)->toBe(0.2);
        },
    )->with(['rgb', 'hsl', 'hwb']);

    it(
        'preserves legacy alpha clamping for finite and non finite amounts',
        function (float $amount, float $expected) {
            [$channels, $alpha] = (new LegacyColorModifier())->adjust(
                'rgb',
                [10.0, 20.0, 30.0],
                0.7,
                'alpha',
                $amount,
            );

            expect($channels)->toBe([10.0, 20.0, 30.0])
                ->and($alpha)->toBe($expected);
        },
    )->with([[0.0, 0.7], [1.0, 1.0], [-1.0, 0.0], [INF, 1.0], [-INF, 0.0]]);

    it(
        'preserves raw nan for bounded channels before result normalization',
        function (string $channel, int $index) {
            [$channels, $alpha] = (new LegacyColorModifier())->adjust(
                'hsl',
                [210.0, 50.0, 40.0],
                0.7,
                $channel,
                NAN,
            );

            expect($index === 3 ? $alpha : $channels[$index])->toBeNan();
        },
    )->with([['saturation', 1], ['lightness', 2], ['alpha', 3]]);

    it(
        'preserves the raw non finite hue result before result normalization',
        function (float $amount) {
            [$channels, $alpha] = (new LegacyColorModifier())->adjust(
                'hsl',
                [210.0, 50.0, 40.0],
                0.7,
                'hue',
                $amount,
            );

            expect($channels[0])->toBeNan()
                ->and($channels[1])->toBe(50.0)
                ->and($channels[2])->toBe(40.0)
                ->and($alpha)->toBe(0.7);
        },
    )->with([INF, -INF, NAN]);
});
