<?php

declare(strict_types=1);

use Bugo\SCSS\Exceptions\UnsupportedColorSpaceException;
use Bugo\SCSS\Values\SassColor;

use const INF as FLOAT_INFINITY;
use const NAN as FLOAT_NAN;

describe('Color construction', function () {
    it('normalizes native constructor channels while preserving missing values', function (
        string $space,
        array $channels,
        ?float $alpha,
        array $expected,
        ?float $expectedAlpha,
    ) {
        $snapshot = serialize($channels);
        $result   = SassColor::fromChannels(
            $space,
            $channels,
            $alpha,
        );

        expect($result->channels)->toBe($expected)
            ->and($result->alpha)->toBe($expectedAlpha)
            ->and($result->originColorSpace)->toBeNull()
            ->and($result->originSrgbChannels)->toBeNull()
            ->and($result->representation)->toBeNull()
            ->and(serialize($channels))->toBe($snapshot);
    })->with([
        ['rgb', [-20.0, 300.0, null], null, [0.0, 255.0, null], null],
        [
            'rgb',
            [FLOAT_NAN, FLOAT_INFINITY, -FLOAT_INFINITY],
            FLOAT_NAN,
            [0.0, 255.0, 0.0],
            0.0,
        ],
        ['hsl', [380.0, -50.0, 150.0], 2.0, [20.0, 0.0, 150.0], 1.0],
        ['hsl', [null, -50.0, null], null, [null, 0.0, null], null],
        ['hsl', [FLOAT_NAN, FLOAT_NAN, FLOAT_NAN], 0.7, [0.0, 0.0, 0.0], 0.7],
        [
            'hsl',
            [FLOAT_INFINITY, FLOAT_INFINITY, -FLOAT_INFINITY],
            0.7,
            [0.0, FLOAT_INFINITY, -FLOAT_INFINITY],
            0.7,
        ],
        ['hwb', [-20.0, 80.0, 80.0], null, [340.0, 50.0, 50.0], null],
        ['hwb', [null, 80.0, 80.0], 0.7, [null, 50.0, 50.0], 0.7],
        ['hwb', [210.0, null, 120.0], 0.7, [210.0, null, 120.0], 0.7],
        ['hwb', [210.0, 120.0, null], 0.7, [210.0, 120.0, null], 0.7],
        ['hwb', [210.0, FLOAT_NAN, 80.0], 0.7, [210.0, 0.0, 80.0], 0.7],
        ['hwb', [210.0, -FLOAT_INFINITY, 40.0], 0.7, [210.0, -FLOAT_INFINITY, 40.0], 0.7],
        ['hwb', [210.0, FLOAT_INFINITY, 40.0], 0.7, [210.0, 0.0, 0.0], 0.7],
        ['lab', [150.0, -200.0, 200.0], 0.7, [100.0, -200.0, 200.0], 0.7],
        ['lab', [-20.0, null, null], null, [0.0, null, null], null],
        ['lch', [50.0, -20.0, 380.0], 0.7, [50.0, 0.0, 20.0], 0.7],
        ['oklab', [1.5, FLOAT_NAN, -0.5], 0.7, [1.0, 0.0, -0.5], 0.7],
        ['oklch', [-0.2, -0.1, -20.0], 0.7, [0.0, 0.0, 340.0], 0.7],
        ['oklch', [null, null, null], null, [null, null, null], null],
        ['srgb', [-0.2, 1.4, FLOAT_NAN], 0.7, [-0.2, 1.4, 0.0], 0.7],
        ['display-p3', [null, 1.4, 0.2], -1.0, [null, 1.4, 0.2], 0.0],
        [
            'xyz-d50',
            [FLOAT_INFINITY, null, -0.2],
            FLOAT_INFINITY,
            [FLOAT_INFINITY, null, -0.2],
            1.0,
        ],
    ]);

    it(
        'canonicalizes space names and defaults alpha without adding origin metadata',
        function () {
            $result = SassColor::fromChannels('XYZ-D65', [0.1, 0.2, 0.3]);

            expect($result->space)->toBe('xyz')->and($result->alpha)->toBe(1.0)
                ->and($result->channels)->toBe([0.1, 0.2, 0.3]);
        },
    );

    it('rejects an unsupported constructor space', function () {
        expect(fn() => SassColor::fromChannels('unknown', [0.0, 0.0, 0.0]))
            ->toThrow(UnsupportedColorSpaceException::class);
    });

    it('normalizes constructor zero without changing the raw data contract', function () {
        $raw         = new SassColor('hsl', [-0.0, -20.0, 150.0]);
        $constructed = SassColor::fromChannels('hsl', [-0.0, -20.0, 150.0]);

        expect(fdiv(1.0, $raw->channels[0]))->toBe(-FLOAT_INFINITY)
            ->and($raw->channels)->toBe([-0.0, -20.0, 150.0])
            ->and(fdiv(1.0, $constructed->channels[0]))->toBe(FLOAT_INFINITY)
            ->and($constructed->channels)->toBe([0.0, 0.0, 150.0])
            ->and((new SassColor('rgb', [-20.0, 300.0, null]))->channels)->toBe(
                [-20.0, 300.0, null],
            );
    });

    it('preserves normalized native values through queries and later conversions', function () {
        $color = SassColor::fromChannels(
            'hwb',
            [null, 80.0, 80.0],
            null,
        );

        expect($color->isMissing('hue'))->toBeTrue()
            ->and($color->channel('whiteness')->value)->toBe(50.0)
            ->and($color->channel('alpha')->value)->toBe(0.0)
            ->and($color->isMissing('alpha'))->toBeTrue()
            ->and($color->toSpace('rgb')->channels)->toBe([127.5, 127.5, 127.5])
            ->and($color->toSpace('rgb')->alpha)->toBe(0.0)
            ->and($color->alpha)->toBeNull();
    });
});
