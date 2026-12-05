<?php

declare(strict_types=1);

use Bugo\SCSS\Builtins\Color\Conversion\DartColorMath;
use Bugo\SCSS\Exceptions\UnsupportedColorSpaceException;
use Bugo\SCSS\Values\SassColor;
use Bugo\SCSS\Values\SassCssFunction;

use const INF as FLOAT_INF;
use const NAN as FLOAT_NAN;

describe('Color conversion', function () {
    it(
        'converts numeric channels to every supported space',
        function (string $space, array $expected) {
            $source = new SassColor(
                'rgb',
                [51.0, 102.0, 153.0],
                0.7,
            );
            $result = $source->toSpace($space);

            expect($result->space)->toBe($space === 'xyz-d65' ? 'xyz' : $space)
                ->and($result->alpha)->toBe(0.7);

            foreach ($expected as $index => $channel) {
                expect($result->channels[$index])->toBeCloseTo($channel, 1e-8);
            }
        },
    )->with([
        ['rgb', [51.0, 102.0, 153.0]],
        ['hsl', [210.0, 50.0, 40.0]],
        ['hwb', [210.0, 20.0, 40.0]],
        ['lab', [41.5208239274, -4.5730899326, -33.4941945924]],
        ['lch', [41.5208239274, 33.8049437646, 262.2252620788]],
        ['oklab', [0.49931445584499995, -0.0330434876, -0.0929665921]],
        ['oklch', [0.49931445584499995, 0.0986643771, 250.4330574202]],
        ['srgb', [0.2, 0.4, 0.6]],
        ['srgb-linear', [0.0331047666, 0.1328683216, 0.3185467781]],
        ['display-p3', [0.2498513331, 0.3952400722, 0.5840337708]],
        ['display-p3-linear', [0.0508165917, 0.1295567503, 0.3002280326]],
        ['a98-rgb', [0.2814316253, 0.3994051501, 0.5878866513]],
        ['prophoto-rgb', [0.2876613559, 0.3195515327, 0.5045379079]],
        ['rec2020', [0.3460272802, 0.4247406336, 0.6034416216]],
        ['xyz', [0.1186553058, 0.1250592561, 0.3192661072]],
        ['xyz-d50', [0.1111874591, 0.121927404, 0.2408340301]],
        ['xyz-d65', [0.1186553058, 0.1250592561, 0.3192661072]],
    ]);

    it(
        'normalizes NaN at the destination construction boundary without changing raw RGB conversion',
        function () {
            $input    = new SassColor(
                'hsl',
                [30.0, FLOAT_INF, FLOAT_INF],
                0.0,
            );
            $snapshot = serialize($input);
            $rgb      = $input->toSpace('rgb');
            $srgb     = $input->toSpace('srgb');

            foreach ($rgb->channels as $channel) {
                expect($channel)->toBeNan();
            }

            expect($srgb->channels)->toBe([0.0, 0.0, 0.0])
                ->and($srgb->alpha)->toBe(0.0)
                ->and(serialize($input))->toBe($snapshot);
        },
    );

    it('distinguishes a normalized NaN chroma from an originally powerless hue', function () {
        $nan   = (new SassColor('oklab', [FLOAT_NAN, FLOAT_NAN, FLOAT_NAN]))->toSpace('oklch');
        $black = (new SassColor('oklab', [0.0, 0.0, 0.0]))->toSpace('oklch');

        expect($nan->channels)->toBe([0.0, 0.0, 0.0])
            ->and($nan->isMissing('hue'))->toBeFalse()
            ->and($black->channels)->toBe([0.0, 0.0, null])
            ->and($black->isMissing('hue'))->toBeTrue();
    });

    it(
        'carries missing components through conversion without changing the source',
        function (string $space, array $channels, string $target, array $expected) {
            $source = new SassColor(
                $space,
                $channels,
                0.7,
            );
            $result = $source->toSpace($target);

            foreach ($expected as $index => $channel) {
                if ($channel === null) {
                    expect($result->channels[$index])->toBeNull();
                } else {
                    expect($result->channels[$index])->toBeCloseTo($channel, 1e-8);
                }
            }

            expect($source->channels)->toBe($channels)
                ->and($source->space)->toBe($space)
                ->and($result->alpha)->toBe(0.7);
        },
    )->with([
        ['rgb', [null, 102.0, 153.0], 'display-p3', [null, 0.3936449151, 0.5835319538]],
        ['srgb', [0.2, null, 0.6], 'xyz-d50', [0.0600130245, null, 0.2279349975]],
        ['srgb', [null, null, null], 'hwb', [0.0, 0.0, 0.0]],
        ['srgb', [null, null, null], 'oklab', [null, null, null]],
        ['hsl', [null, null, 40.0], 'lab', [43.192289563, null, null]],
        ['hsl', [210.0, null, null], 'hwb', [0.0, 0.0, 0.0]],
        ['hwb', [210.0, null, null], 'hsl', [210.0, 0.0, 0.0]],
        ['hwb', [210.0, null, null], 'lch', [null, null, 277.0122823985]],
        ['hwb', [210.0, null, null], 'oklch', [null, null, 256.2152237377]],
        ['lab', [50.0, null, null], 'oklch', [0.568965517241, null, null]],
        ['oklab', [0.5, null, null], 'lch', [42.0, null, null]],
        ['lch', [null, 20.0, 30.0], 'lab', [null, null, null]],
        ['lch', [null, 20.0, 30.0], 'oklab', [null, 0.4083922377, 0.0807817404]],
        ['lch', [null, null, 30.0], 'hwb', [0.0, 0.0, 0.0]],
        ['lch', [50.0, null, null], 'lab', [50.0, null, null]],
        ['oklch', [0.5, null, null], 'lab', [42.0, null, null]],
        ['oklch', [0.5, 0.1, null], 'lch', [40.7423531284, 32.8495186995, null]],
        ['oklch', [0.5, 0.1, null], 'hsl', [0.0, 32.9368992579, 42.5671479185]],
        ['lch', [0.0, 20.0, 30.0], 'lab', [0.0, null, null]],
        ['oklch', [0.0, 0.1, 30.0], 'oklab', [0.0, 0.0866025404, 0.05]],
        ['hsl', [30.0, 0.0, 50.0], 'lch', [53.3889647411, 0.0, null]],
        ['rgb', [128.0, 128.0, 128.0], 'oklch', [0.599870805622, 0.0, null]],
    ]);

    it('preserves missing channels and output hints when the space is unchanged', function () {
        $hint  = new SassCssFunction('hsl', []);
        $color = new SassColor(
            'hsl',
            [30.0, null, 50.0],
            null,
            'hsl',
            [0.5, 0.5, 0.5],
            $hint,
        );

        expect($color->toSpace('hsl'))->toBe($color)
            ->and($color->toSpace('HSL'))->toBe($color)
            ->and($color->isMissing('saturation'))->toBeTrue()
            ->and($color->isMissing('alpha'))->toBeTrue()
            ->and($color->channels[0])->toBe(30.0)
            ->and($color->representation)->toBe($hint);
    });

    it('canonicalizes xyz aliases without performing a conversion', function () {
        $color  = new SassColor(
            'xyz-d65',
            [0.1, null, 0.3],
            null,
            'xyz-d65',
            [
                0.1,
                0.2,
                0.3,
            ],
            'hint',
        );
        $result = $color->toSpace('XYZ');

        expect($result->space)->toBe('xyz')
            ->and($result->channels)->toBe($color->channels)
            ->and($result->alpha)->toBeNull()
            ->and($result->originColorSpace)->toBe('xyz-d65')
            ->and($result->originSrgbChannels)->toBe([0.1, 0.2, 0.3])
            ->and($result->representation)->toBe('hint')
            ->and($result->toSpace('XYZ-D65'))->toBe($result)
            ->and($color->space)->toBe('xyz-d65');
    });

    it(
        'fills missing alpha only when converting to a different space',
        function (string $space) {
            $source = new SassColor(
                'oklch',
                [0.5, 0.1, null],
                null,
            );
            $result = $source->toSpace($space);

            expect($result->alpha)->toBe(0.0)
                ->and($result->isMissing('alpha'))->toBeFalse()
                ->and($source->alpha)->toBeNull()
                ->and($source->toSpace('oklch'))->toBe($source);
        },
    )->with(['rgb', 'hsl', 'hwb', 'srgb', 'lab', 'lch', 'oklab', 'xyz']);

    it('uses precise srgb origins and drops stale metadata after conversion', function () {
        $source = new SassColor(
            'hwb',
            [210.0, 20.0, 40.0],
            0.3,
            'hwb',
            [
                1.2,
                -0.1,
                0.5,
            ],
            '#369',
        );
        $result = $source->toSpace('rgb');

        expect($result->channels)->toBe([306.0, -25.5, 127.5])
            ->and($result->alpha)->toBe(0.3)
            ->and($result->originColorSpace)->toBeNull()
            ->and($result->originSrgbChannels)->toBeNull()
            ->and($result->representation)->toBeNull()
            ->and($source->representation)->toBe('#369')
            ->and($source->channels)->toBe([210.0, 20.0, 40.0]);
    });

    it(
        'converts between srgb and display-p3 with Sass channel precision',
        function (string $space, string $target, array $channels): void {
            $source   = new SassColor($space, $channels, 0.37);
            $result   = $source->toSpace($target);
            $expected = (new DartColorMath())->convertNumeric($space, $target, $channels);

            expect($result->space)->toBe($target)
                ->and($result->alpha)->toBe(0.37);

            foreach (['red', 'green', 'blue'] as $index => $channel) {
                expect($result->channels[$index])->toBeCloseTo($expected[$index], 1e-10)
                    ->and($source->channel($channel, $target)->value)
                    ->toBeCloseTo($expected[$index], 1e-10);
            }
        },
    )->with([
        'srgb in gamut'       => ['srgb', 'display-p3', [0.2, 0.4, 0.6]],
        'display-p3 red'      => ['display-p3', 'srgb', [1.0, 0.0, 0.0]],
        'extended srgb'       => ['srgb', 'display-p3', [-1.0, 0.4, 2.0]],
        'extended display-p3' => ['display-p3', 'srgb', [-1.0, 0.4, 2.0]],
        'srgb transfer'       => ['srgb', 'display-p3', [0.040449, 0.04045, -0.040451]],
        'display-p3 transfer' => ['display-p3', 'srgb', [0.040449, 0.04045, -0.040451]],
    ]);

    it(
        'keeps Sass precision for large extended rgb channels',
        function (string $space, string $target): void {
            $channels = [-999999.0, 0.0, 0.0];
            $result   = (new SassColor($space, $channels, 0.5))->toSpace($target);
            $expected = (new DartColorMath())->convertNumeric($space, $target, $channels);

            expect($result->channels)->toBe($expected);
        },
    )->with([
        'srgb to display-p3' => ['srgb', 'display-p3'],
        'display-p3 to srgb' => ['display-p3', 'srgb'],
    ]);

    it('uses the precise srgb origin for display-p3', function (): void {
        $origin   = [1.1, -0.2, 0.3];
        $source   = new SassColor('hwb', [210.0, 20.0, 40.0], 0.4, 'hwb', $origin);
        $result   = $source->toSpace('display-p3');
        $expected = (new DartColorMath())->convertNumeric('srgb', 'display-p3', $origin);

        expect($result->alpha)->toBe(0.4)
            ->and($result->originSrgbChannels)->toBeNull();

        foreach ($expected as $index => $channel) {
            expect($result->channels[$index])->toBeCloseTo($channel, 1e-10);
        }
    });

    it('retains out of gamut channels through round trips', function () {
        $source    = new SassColor(
            'display-p3',
            [1.2, -0.1, 0.5],
            0.1234567890123,
        );
        $converted = $source->toSpace('srgb');
        $restored  = $converted->toSpace('display-p3');

        expect($converted->channels[0])->toBeGreaterThan(1.0)
            ->and($converted->channels[1])->toBeLessThan(0.0)
            ->and($converted->alpha)->toBe(0.1234567890123);

        foreach ($source->channels as $index => $channel) {
            expect($restored->channels[$index])->toBeCloseTo($channel, 1e-10);
        }
    });

    it('rejects unsupported source and target spaces', function () {
        $color = new SassColor('rgb', [1.0, 2.0, 3.0]);

        expect(fn() => $color->toSpace('unknown'))->toThrow(
            UnsupportedColorSpaceException::class,
        )
            ->and(fn() => (new SassColor('unknown', [1.0, 2.0, 3.0]))->toSpace('rgb'))->toThrow(
                UnsupportedColorSpaceException::class,
            );
    });

    it(
        'preserves missing components and alpha in a same-space component conversion',
        function () {
            $result = \Bugo\SCSS\Values\ColorConversion::convertComponents(
                'xyz-d65',
                [null, 0.25, 0.75],
                null,
                'xyz',
            );

            expect($result)->toBe([[null, 0.25, 0.75], null]);
        },
    );
});
