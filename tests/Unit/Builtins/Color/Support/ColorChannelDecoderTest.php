<?php

declare(strict_types=1);

use Bugo\SCSS\Builtins\Color\Support\ColorChannelDecoder;
use Bugo\SCSS\Exceptions\InvalidColorChannelsException;

use const INF as FLOAT_INFINITY;
use const NAN as FLOAT_NAN;
use const PHP_INT_MAX as MAX_INTEGER;

describe('ColorChannelDecoder modification inputs', function () {
    it(
        'normalizes scalar channel values without clamping infinity or finite bounds',
        function (float $value, float $expected) {
            expect(ColorChannelDecoder::normalizeChannelValue($value))->toBe($expected);
        },
    )->with([
        [FLOAT_NAN, 0.0], [FLOAT_INFINITY, FLOAT_INFINITY], [-FLOAT_INFINITY, -FLOAT_INFINITY],
        [-0.0, 0.0], [0.0, 0.0], [-10.0, -10.0], [150.0, 150.0], [1e-309, 1e-309],
    ]);

    it('normalizes scalar negative zero to positive zero', function () {
        expect(fdiv(1.0, ColorChannelDecoder::normalizeChannelValue(-0.0)))->toBe(
            FLOAT_INFINITY,
        );
    });

    it(
        'decodes HWB constructor percentages with the existing non-finite and zero policy',
        function (int|float $value, float $expected) {
            expect(ColorChannelDecoder::decodeHwbConstructorChannel(
                $value,
                '%',
                'whiteness',
            ), )->toBe($expected);
        },
    )->with([[20, 20.0], [-20, -20.0], [FLOAT_NAN, 0.0], [FLOAT_INFINITY, FLOAT_INFINITY], [
        -FLOAT_INFINITY,
        -FLOAT_INFINITY,
    ]], );

    it(
        'drops the sign of constructor percentage zero and retains integer error payloads',
        function () {
            expect(fdiv(
                1.0,
                ColorChannelDecoder::decodeHwbConstructorChannel(
                    -0.0,
                    '%',
                    'blackness',
                ),
            ), )->toBe(FLOAT_INFINITY)
                ->and(fn() => ColorChannelDecoder::decodeHwbConstructorChannel(
                    MAX_INTEGER,
                    'px',
                    'blackness',
                ), )
                ->toThrow(
                    InvalidColorChannelsException::class,
                    '$blackness: Expected ' . MAX_INTEGER . 'px to have unit "%".',
                );
        },
    );

    it('clamps channel ranges without fuzzy alpha normalization', function () {
        expect(ColorChannelDecoder::clamp(FLOAT_NAN, 255.0))->toBe(0.0)
            ->and(ColorChannelDecoder::clamp(FLOAT_INFINITY, 255.0))->toBe(255.0)
            ->and(ColorChannelDecoder::clamp(-FLOAT_INFINITY, 1.0))->toBe(0.0)
            ->and(ColorChannelDecoder::clamp(0.9999999999, 1.0))->toBe(0.9999999999);
    });

    it(
        'decodes compatible channels and preserves accepted legacy units',
        function (
            float $value,
            ?string $unit,
            string $type,
            string $channel,
            string $mode,
            string $space,
            float $expected,
        ) {
            expect(ColorChannelDecoder::decodeModification(
                $value,
                $unit,
                $type,
                $channel,
                $mode,
                $space,
            ), )->toBe($expected);
        },
    )->with([
        [50.0, '%', 'byte', 'red', 'change', 'rgb', 127.49999999999999],
        [50.0, '%', 'unit01', 'red', 'adjust', 'display-p3', 0.5],
        [50.0, '%', 'percent', 'lightness', 'change', 'lab', 50.0],
        [50.0, '%', 'fraction01', 'lightness', 'change', 'oklab', 0.5],
        [10.0, '%', 'lab-ab', 'a', 'change', 'lab', 12.5],
        [10.0, '%', 'oklab-ab', 'a', 'change', 'oklab', 0.04],
        [10.0, '%', 'lch-c', 'chroma', 'adjust', 'lch', 15.0],
        [10.0, '%', 'oklch-c', 'chroma', 'adjust', 'oklch', 0.04],
        [0.5, 'turn', 'hue', 'hue', 'adjust', 'lch', 180.0],
        [100.0, 'grad', 'hue', 'hue', 'change', 'oklch', 90.0],
        [60.0, 'px', 'hue', 'hue', 'adjust', 'hsl', 60.0],
        [60.0, '%', 'hue', 'hue', 'change', 'hwb', 60.0],
        [10.0, 'px', 'percent-sat', 'saturation', 'change', 'hsl', 10.0],
        [10.0, null, 'percent-flex', 'lightness', 'adjust', 'hsl', 10.0],
        [20.0, '%', 'percent-flex', 'whiteness', 'change', 'hwb', 20.0],
        [10.0, '%', 'alpha', 'alpha', 'adjust', 'rgb', 10.0],
        [10.0, 'px', 'alpha', 'alpha', 'adjust', 'rgb', 10.0],
        [0.5, 'deg', 'alpha', 'alpha', 'change', 'rgb', 0.5],
        [50.0, '%', 'alpha', 'alpha', 'change', 'rgb', 0.5],
        [1.000000000001, null, 'alpha', 'alpha', 'change', 'rgb', 1.0],
        [-0.000000000001, '', 'alpha', 'alpha', 'change', 'rgb', 0.0],
        [100.000000000001, '%', 'byte', 'red', 'scale', 'rgb', 100.0],
        [-100.000000000001, '%', 'alpha', 'alpha', 'scale', 'rgb', -100.0],
        [0.0, '%', 'unit01', 'red', 'scale', 'srgb', 0.0],
    ]);

    it(
        'rejects invalid units and out of range values before modification',
        function (
            float $value,
            ?string $unit,
            string $type,
            string $channel,
            string $mode,
            string $space,
            string $message,
        ) {
            expect(fn() => ColorChannelDecoder::decodeModification(
                $value,
                $unit,
                $type,
                $channel,
                $mode,
                $space,
            ), )
                ->toThrow(InvalidColorChannelsException::class, $message);
        },
    )->with([
        [
            10.0,
            'px',
            'byte',
            'red',
            'change',
            'rgb',
            '$red: Expected 10px to have unit "%" or no units.',
        ],
        [
            10.0,
            'deg',
            'percent',
            'lightness',
            'adjust',
            'lab',
            '$lightness: Expected 10deg to have unit "%" or no units.',
        ],
        [
            10.0,
            '%',
            'hue',
            'hue',
            'adjust',
            'lch',
            '$hue: Expected 10% to have an angle or no units.',
        ],
        [
            10.0,
            'px',
            'hue',
            'hue',
            'change',
            'oklch',
            '$hue: Expected 10px to have an angle or no units.',
        ],
        [
            20.0,
            null,
            'percent-flex',
            'whiteness',
            'adjust',
            'hwb',
            '$whiteness: Expected 20 to have unit "%".',
        ],
        [
            20.0,
            'px',
            'percent-flex',
            'blackness',
            'change',
            'hwb',
            '$blackness: Expected 20px to have unit "%".',
        ],
        [50.0, null, 'byte', 'red', 'scale', 'rgb', '$red: Expected 50 to have unit "%".'],
        [
            50.0,
            'deg',
            'alpha',
            'alpha',
            'scale',
            'rgb',
            '$alpha: Expected 50deg to have unit "%".',
        ],
        [
            101.0,
            '%',
            'percent-sat',
            'saturation',
            'scale',
            'hsl',
            '$saturation: Expected 101% to be within -100% and 100%.',
        ],
        [
            -101.0,
            '%',
            'alpha',
            'alpha',
            'scale',
            'rgb',
            '$alpha: Expected -101% to be within -100% and 100%.',
        ],
        [
            FLOAT_NAN,
            '%',
            'byte',
            'red',
            'scale',
            'rgb',
            '$red: Expected calc(NaN * 1%) to be within -100% and 100%.',
        ],
        [
            FLOAT_INFINITY,
            '%',
            'byte',
            'red',
            'scale',
            'rgb',
            '$red: Expected calc(infinity * 1%) to be within -100% and 100%.',
        ],
        [
            -FLOAT_INFINITY,
            '%',
            'byte',
            'red',
            'scale',
            'rgb',
            '$red: Expected calc(-infinity * 1%) to be within -100% and 100%.',
        ],
        [
            FLOAT_NAN,
            null,
            'alpha',
            'alpha',
            'change',
            'rgb',
            '$alpha: Expected calc(NaN) to be within 0 and 1.',
        ],
        [
            FLOAT_INFINITY,
            null,
            'alpha',
            'alpha',
            'change',
            'rgb',
            '$alpha: Expected calc(infinity) to be within 0 and 1.',
        ],
        [
            -FLOAT_INFINITY,
            null,
            'alpha',
            'alpha',
            'change',
            'rgb',
            '$alpha: Expected calc(-infinity) to be within 0 and 1.',
        ],
        [
            -0.1,
            null,
            'alpha',
            'alpha',
            'change',
            'rgb',
            '$alpha: Expected -0.1 to be within 0 and 1.',
        ],
        [
            1.1,
            null,
            'alpha',
            'alpha',
            'change',
            'rgb',
            '$alpha: Expected 1.1 to be within 0 and 1.',
        ],
        [
            110.0,
            '%',
            'alpha',
            'alpha',
            'change',
            'rgb',
            '$alpha: Expected 110% to be within 0% and 100%.',
        ],
        [10.0, '%', 'hue', 'hue', 'scale', 'hsl', '$hue: Channel isn\'t scalable.'],
    ]);

    it('retains the original integer in range errors', function () {
        expect(fn() => ColorChannelDecoder::decodeModification(
            MAX_INTEGER,
            '%',
            'byte',
            'red',
            'scale',
            'rgb',
        ), )
            ->toThrow(
                InvalidColorChannelsException::class,
                '$red: Expected ' . MAX_INTEGER . '% to be within -100% and 100%.',
            );
    });

    it('preserves non-finite hue until the operation has run', function () {
        expect(ColorChannelDecoder::decodeModification(
            FLOAT_INFINITY,
            'deg',
            'hue',
            'hue',
            'adjust',
            'hsl',
        ), )->toBe(FLOAT_INFINITY)
            ->and(is_nan(ColorChannelDecoder::decodeModification(
                FLOAT_NAN,
                null,
                'hue',
                'hue',
                'adjust',
                'lch',
            )), )->toBeTrue()
            ->and(ColorChannelDecoder::normalizeHue(210.0 + FLOAT_INFINITY))->toBe(0.0)
            ->and(ColorChannelDecoder::normalizeHue(FLOAT_NAN))->toBe(0.0)
            ->and(ColorChannelDecoder::normalizeHue(1e-13))->toBe(1e-13);
    });
});
