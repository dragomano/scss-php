<?php

declare(strict_types=1);

use Bugo\SCSS\Builtins\Color\Conversion\ColorValueConverter;
use Bugo\SCSS\Exceptions\UnknownColorChannelException;
use Bugo\SCSS\Exceptions\UnsupportedColorSpaceException;
use Bugo\SCSS\Values\SassColor;
use Bugo\SCSS\Values\SassCssFunction;
use Bugo\SCSS\Values\SassNumber;
use Bugo\SCSS\Values\SassString;

describe('Color channels', function () {
    it('normalizes hwb proportions before preserving native channels', function () {
        $color = (new ColorValueConverter())->fromFunction(new SassCssFunction('hwb', [
            new SassNumber(30), new SassNumber(70, '%'), new SassNumber(50, '%'),
        ]));

        $missing = (new ColorValueConverter())->fromFunction(new SassCssFunction('hwb', [
            new SassNumber(30), new SassString('none'), new SassNumber(120, '%'),
        ]));

        expect($color)->toBeInstanceOf(SassColor::class)
            ->and($missing)->toBeInstanceOf(SassColor::class);

        /** @var SassColor $color */
        /** @var SassColor $missing */
        expect($color->channel('whiteness')->value)->toBeCloseTo(70.0 / 120.0 * 100.0)
            ->and($color->channel('blackness')->value)->toBeCloseTo(50.0 / 120.0 * 100.0)
            ->and($missing->isMissing('whiteness'))->toBeTrue()
            ->and($missing->channel('blackness')->value)->toBe(100.0);
    });

    it(
        'reads native channels with Sass units and preserves the color',
        function (SassColor $color, string $channel, float $number, ?string $unit) {
            $before = $color->channels;
            $result = $color->channel($channel);

            expect($result->value)->toBeCloseTo($number)
                ->and($result->unit)->toBe($unit)
                ->and($color->channels)->toBe($before);
        },
    )->with([
        [new SassColor('rgb', [12.1234567890123, 2.0, 3.0]), 'red', 12.1234567890123, null],
        [new SassColor('hsl', [-30.0, 0.0, 50.0]), 'hue', 330.0, 'deg'],
        [new SassColor('hwb', [30.0, 60.0, 40.0]), 'whiteness', 60.0, '%'],
        [new SassColor('oklab', [0.5, -0.2, 0.3]), 'lightness', 50.0, '%'],
        [new SassColor('lab', [50.0, -20.0, 30.0]), 'lightness', 50.0, '%'],
        [new SassColor('oklch', [0.5, 0.1, null]), 'hue', 0.0, 'deg'],
        [new SassColor('display-p3', [null, 0.2, 0.3]), 'red', 0.0, null],
        [new SassColor('xyz-d50', [0.1, null, 0.3]), 'y', 0.0, null],
        [new SassColor('xyz-d65', [0.1, 0.2, 0.3]), 'z', 0.3, null],
        [new SassColor(
            'rgb',
            [null, null, null],
            null,
        ), 'alpha', 0.0, null],
        [
            new SassColor(
                'srgb',
                [0.1, 0.2, 0.3],
                0.1234567890123,
            ),
            'alpha',
            0.1234567890123,
            null,
        ],
    ]);

    it('keeps missing channels distinct from zero and default alpha', function () {
        $color = new SassColor(
            'display-p3',
            [null, 0.0, 0.2],
            null,
        );

        expect($color->isMissing('red'))->toBeTrue()
            ->and($color->isMissing('green'))->toBeFalse()
            ->and($color->isMissing('alpha'))->toBeTrue()
            ->and((new SassColor('rgb', [0.0, 0.0, 0.0]))->isMissing('alpha'))->toBeFalse();
    });

    it(
        'detects only powerless hue with the native missing and precision rules',
        function (SassColor $color, string $channel, bool $powerless) {
            expect($color->isPowerless($channel))->toBe($powerless);
        },
    )->with([
        [new SassColor('hsl', [30.0, null, 50.0]), 'hue', true],
        [new SassColor('hsl', [30.0, 0.0000001, 50.0]), 'hue', false],
        [new SassColor('hsl', [30.0, 9e-12, 50.0]), 'hue', false],
        [new SassColor('hsl', [30.0, 1e-12, 50.0]), 'hue', true],
        [new SassColor('hwb', [30.0, null, 100.0]), 'hue', true],
        [new SassColor('hwb', [30.0, 10.0, 20.0]), 'hue', false],
        [new SassColor('hwb', [30.0, 0.0, 99.999999999991]), 'hue', false],
        [new SassColor('hwb', [30.0, 0.0, 99.999999999999]), 'hue', true],
        [new SassColor('hwb', [30.0, 70.0, 70.0]), 'hue', true],
        [new SassColor('lch', [50.0, null, 30.0]), 'hue', true],
        [new SassColor('lch', [50.0, 0.0000001, 30.0]), 'hue', false],
        [new SassColor('oklch', [0.5, 0.0, 30.0]), 'hue', true],
        [new SassColor('oklab', [0.5, 0.0, 0.0]), 'a', false],
        [new SassColor('lab', [50.0, 0.0, 0.0]), 'b', false],
        [new SassColor('rgb', [0.0, 0.0, 0.0]), 'red', false],
    ]);

    it('shares numeric conversion while retaining native and missing hue', function () {
        $gray    = new SassColor('rgb', [128.0, 128.0, 128.0]);
        $missing = new SassColor(
            'oklch',
            [0.5, 0.1, null],
            null,
        );

        expect($gray->channel('hue', 'lch')->value)->toBe(0.0)
            ->and($gray->channel('hue', 'oklch')->value)->toBe(0.0)
            ->and($gray->isPowerless('hue', 'hwb'))->toBeTrue()
            ->and($missing->channel('hue', 'hsl')->value)->toBe(0.0)
            ->and($missing->channel('alpha', 'srgb')->value)->toBe(0.0)
            ->and($missing->isMissing('hue'))->toBeTrue()
            ->and($missing->channels)->toBe([0.5, 0.1, null]);
    });

    it('uses precise source srgb only when converting to a different space', function () {
        $color = new SassColor(
            'hwb',
            [210.0, 0.0, 60.0],
            originSrgbChannels: [
                0.1234567890123,
                -0.2,
                1.5,
            ],
        );

        expect($color->channel('whiteness')->value)->toBe(0.0)
            ->and($color->channel('green', 'rgb')->value)->toBeCloseTo(-51.0)
            ->and($color->channel('blue', 'srgb')->value)->toBe(1.5)
            ->and($color->channel('red', 'rgb')->value)->toBeCloseTo(0.1234567890123 * 255.0);
    });

    it('converts xyz aliases without changing the native space or missing state', function () {
        $color = new SassColor('xyz', [0.1, null, 0.3]);

        expect($color->channel('x', 'xyz-d65')->value)->toBe(0.1)
            ->and($color->channel('red', 'srgb')->value)->toBeFloat()
            ->and($color->space)->toBe('xyz')
            ->and($color->isMissing('y'))->toBeTrue();
    });

    it('rejects unknown spaces and channel names in every operation', function () {
        $color = new SassColor('rgb', [1.0, 2.0, 3.0]);

        expect(fn() => $color->channel('red', 'unknown'))->toThrow(
            UnsupportedColorSpaceException::class,
        )
            ->and(fn() => $color->channel('x'))->toThrow(UnknownColorChannelException::class)
            ->and(fn() => $color->channel('red', 'xyz'))->toThrow(
                UnknownColorChannelException::class,
            )
            ->and(fn() => $color->isMissing('Red'))->toThrow(
                UnknownColorChannelException::class,
            )
            ->and(fn() => $color->isPowerless('hue'))->toThrow(
                UnknownColorChannelException::class,
            );
    });
});
