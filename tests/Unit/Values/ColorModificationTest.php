<?php

declare(strict_types=1);

use Bugo\SCSS\Exceptions\InvalidColorChannelsException;
use Bugo\SCSS\Exceptions\UnknownColorChannelException;
use Bugo\SCSS\Exceptions\UnsupportedColorSpaceException;
use Bugo\SCSS\Values\ColorModifier;
use Bugo\SCSS\Values\SassColor;
use Bugo\SCSS\Values\SassCssFunction;

use const NAN as FLOAT_NAN;

describe('Ready color modification', function () {
    it(
        'modifies native components without mutating inputs or retaining stale hints',
        function (string $mode, array $amounts, array $expected) {
            $color    = new SassColor(
                'rgb',
                [10.0, 20.0, 30.0],
                0.7,
                'srgb',
                [
                    0.1,
                    0.2,
                    0.3,
                ],
                new SassCssFunction('color', []),
            );
            $snapshot = serialize($color);
            $result   = $color->$mode($amounts);

            expect($result->space)->toBe('rgb')
                ->and($result->channels)->toBe($expected)
                ->and($result->alpha)->toBe(0.7)
                ->and($result->originColorSpace)->toBeNull()
                ->and($result->originSrgbChannels)->toBeNull()
                ->and($result->representation)->toBeNull()
                ->and(serialize($color))->toBe($snapshot);
        },
    )->with([
        ['change', ['red' => 40.0], [40.0, 20.0, 30.0]],
        ['adjust', ['red' => 10.0], [20.0, 20.0, 30.0]],
        ['scale', ['red' => 50.0], [132.5, 20.0, 30.0]],
    ]);

    it('infers legacy spaces from channel names and retains native result space', function () {
        $color  = new SassColor('rgb', [255.0, 0.0, 0.0]);
        $result = $color->change(['hue' => 120.0]);
        $schema = new ColorModifier();

        expect($result->space)->toBe('rgb')
            ->and($result->channels)->toBe([0.0, 255.0, 0.0])
            ->and($schema->resolveSpace('hsl', ['red']))->toBe('rgb')
            ->and($schema->resolveSpace('rgb', ['lightness']))->toBe('hsl')
            ->and($schema->resolveSpace('rgb', ['blackness']))->toBe('hwb')
            ->and($schema->resolveSpace('rgb', ['hue']))->toBe('hsl')
            ->and($schema->resolveSpace('LAB', ['alpha']))->toBe('lab')
            ->and($schema->resolveSpace('rgb', ['red'], 'XYZ-D65'))->toBe('xyz');
    });

    it(
        'distinguishes implicit legacy missing conversion from explicit space selection',
        function () {
            $color    = new SassColor(
                'hsl',
                [null, null, null],
                null,
            );
            $implicit = $color->adjust(['red' => 10.0]);

            expect($implicit->space)->toBe('hsl')
                ->and($implicit->alpha)->toBe(0.0)
                ->and(fn() => $color->adjust(['red' => 10.0], 'rgb'))->toThrow(
                    InvalidColorChannelsException::class,
                );
        },
    );

    it(
        'uses precise origins for cross-space processing and resolves converted alpha',
        function () {
            $color  = new SassColor(
                'hsl',
                [0.0, 0.0, 0.0],
                null,
                originSrgbChannels: [
                    1.0,
                    0.0,
                    0.0,
                ],
            );
            $result = $color->adjust(['green' => 255.0], 'rgb');

            expect($result->channels[0])->toBeCloseTo(60.0)
                ->and($result->channels[1])->toBeCloseTo(100.0)
                ->and($result->channels[2])->toBeCloseTo(50.0)
                ->and($result->alpha)->toBe(0.0);
        },
    );

    it('resolves omitted change alpha and permits explicit missing alpha', function () {
        $color = new SassColor(
            'oklch',
            [null, 0.0, 30.0],
            null,
        );

        expect($color->change([])->alpha)->toBe(0.0)
            ->and($color->change(['alpha' => null])->alpha)->toBeNull()
            ->and($color->adjust([])->alpha)->toBeNull()
            ->and($color->scale([])->alpha)->toBeNull()
            ->and($color->change([])->channels)->toBe([null, 0.0, 30.0]);
    });

    it(
        'rejects adjusting or scaling missing components including alpha at zero amount',
        function (string $mode, string $channel) {
            $color = new SassColor(
                'rgb',
                [null, 20.0, 30.0],
                null,
            );

            expect(fn() => $color->$mode([$channel => 0.0]))->toThrow(
                InvalidColorChannelsException::class,
            );
        },
    )->with(['adjust', 'scale'])->with(['red', 'alpha']);

    it('keeps missing changes and rejects missing adjustment amounts', function () {
        $color = new SassColor('lab', [50.0, 10.0, 20.0]);

        expect($color->change(['a' => null])->channels)->toBe([50.0, null, 20.0])
            ->and(fn() => (new ColorModifier())->modify(
                'lab',
                $color->channels,
                1.0,
                ['a' => null],
                'adjust',
            ), )
            ->toThrow(InvalidColorChannelsException::class);
    });

    it(
        'applies clamping relative to the original out-of-range value',
        function (float $old, float $amount, float $expected) {
            $result = (new SassColor('rgb', [$old, 0.0, 0.0]))->adjust(['red' => $amount]);

            expect($result->channels[0])->toBe($expected);
        },
    )->with([
        [300.0, 10.0, 300.0], [300.0, -10.0, 290.0],
        [250.0, 10.0, 255.0], [-10.0, -5.0, -10.0],
        [-10.0, 5.0, -5.0], [10.0, -20.0, 0.0],
    ]);

    it('keeps unbounded channels and normalizes negative polar chroma', function () {
        $hsl = (new SassColor('hsl', [20.0, 10.0, 30.0]))->adjust(['lightness' => 200.0]);
        $lab = (new SassColor('lab', [50.0, 10.0, 20.0]))->adjust(
            ['lightness' => 200.0, 'a' => 200.0],
        );
        $lch = (new SassColor('lch', [50.0, 20.0, 30.0]))->change(['chroma' => -20.0]);

        expect($hsl->channels)->toBe([20.0, 10.0, 230.0])
            ->and($lab->channels)->toBe([100.0, 210.0, 20.0])
            ->and($lch->channels)->toBe([50.0, 20.0, 210.0]);
    });

    it(
        'scales towards channel bounds while preserving already exceeded bounds',
        function (float $old, float $amount, float $expected) {
            $result = (new SassColor('rgb', [$old, 0.0, 0.0]))->scale(['red' => $amount]);

            expect($result->channels[0])->toBe($expected);
        },
    )->with(
        [[20.0, 0.0, 20.0], [20.0, -50.0, 10.0], [300.0, 50.0, 300.0], [-10.0, -50.0, -10.0]],
    );

    it(
        'normalizes HWB proportions for change and preserves them for adjust and scale',
        function () {
            $color = new SassColor('hwb', [30.0, 60.0, 60.0]);

            expect($color->change([])->channels)->toBe([30.0, 50.0, 50.0])
                ->and($color->adjust([])->channels)->toBe([30.0, 60.0, 60.0])
                ->and($color->scale([])->channels)->toBe([30.0, 60.0, 60.0]);
        },
    );

    it('preserves raw RGB change NaN and normalizes constructed adjustment NaN', function () {
        $color = new SassColor('rgb', [10.0, 20.0, 30.0]);

        expect($color->change(['red' => FLOAT_NAN])->channels[0])->toBeNan()
            ->and($color->adjust(['red' => FLOAT_NAN])->channels[0])->toBe(0.0)
            ->and($color->adjust(['alpha' => FLOAT_NAN])->alpha)->toBe(0.0)
            ->and(
                (new SassColor('lch', [50.0, 20.0, 30.0]))->change(['hue' => INF])->channels[2],
            )->toBe(
                0.0,
            );
    });

    it('validates native channels ranges and mode through the public owner', function () {
        $color = new SassColor('rgb', [10.0, 20.0, 30.0]);

        expect(fn() => $color->change(['bogus' => 1.0]))->toThrow(
            UnknownColorChannelException::class,
        )
            ->and(fn() => $color->scale(['hue' => 0.0], 'hsl'))->toThrow(
                InvalidColorChannelsException::class,
            )
            ->and(fn() => $color->scale(['red' => 101.0]))->toThrow(
                InvalidColorChannelsException::class,
            )
            ->and(fn() => $color->change(['alpha' => 2.0]))->toThrow(
                InvalidColorChannelsException::class,
            )
            ->and(fn() => $color->change([], 'unknown'))->toThrow(
                UnsupportedColorSpaceException::class,
            )
            ->and(fn() => (new SassColor('unknown', [0.0, 0.0, 0.0]))->change([]))->toThrow(
                UnsupportedColorSpaceException::class,
            )
            ->and(fn() => (new ColorModifier())->modify(
                'rgb',
                $color->channels,
                1.0,
                [],
                'unknown',
            ), )->toThrow(LogicException::class);
    });
});
