<?php

declare(strict_types=1);

use Bugo\SCSS\Output\ValueSerializer;
use Bugo\SCSS\Values\ColorComparison;
use Bugo\SCSS\Values\EqualityProfile;
use Bugo\SCSS\Values\SassColor;
use Bugo\SCSS\Values\SassCssFunction;
use Bugo\SCSS\Values\SassList;
use Bugo\SCSS\Values\SassMap;
use Bugo\SCSS\Values\SassNumber;
use Bugo\SCSS\Values\SassString;
use Bugo\SCSS\Values\ValueEquality;

describe(ColorComparison::class, function () {
    it(
        'compares computed colors by their complete origin regardless of the output function name',
        function () {
            $computed = new SassColor(
                'rgb',
                [255.0, 0.0, 0.0],
                0.5,
                representation: new SassCssFunction('color-mix', [
                    new SassString('display-only'),
                ]),
            );

            $equivalent = new SassColor(
                'rgb',
                [255.0, 0.0, 0.0],
                0.5,
            );

            expect(ColorComparison::equals($computed, $equivalent))->toBeTrue()
                ->and(ColorComparison::equals($equivalent, $computed))->toBeTrue();
        },
    );

    it(
        'compares native channel data consistently in all equality profiles',
        function (SassColor $left, SassColor $right, bool $expected) {
            expect(ColorComparison::equals($left, $right))->toBe($expected);

            foreach (EqualityProfile::cases() as $profile) {
                expect(ValueEquality::equals($left, $right, $profile))->toBe($expected)
                    ->and(ValueEquality::equals($right, $left, $profile))->toBe($expected);
            }
        },
    )->with([
        'literal hints ignored'              => [
            new SassColor(
                'rgb',
                [255.0, 0.0, 0.0],
                representation: 'red',
            ),
            new SassColor(
                'rgb',
                [255.0, 0.0, 0.0],
                representation: '#F00',
            ),
            true,
        ],
        'different alpha'                    => [
            new SassColor('rgb', [255.0, 0.0, 0.0]),
            new SassColor(
                'rgb',
                [255.0, 0.0, 0.0],
                0.5,
            ),
            false,
        ],
        'missing alpha'                      => [
            new SassColor(
                'rgb',
                [0.0, 0.0, 0.0],
                null,
            ),
            new SassColor(
                'rgb',
                [0.0, 0.0, 0.0],
                0.0,
            ),
            false,
        ],
        'same missing alpha'                 => [
            new SassColor(
                'rgb',
                [0.0, 0.0, 0.0],
                null,
            ),
            new SassColor(
                'rgb',
                [0.0, 0.0, 0.0],
                null,
            ),
            true,
        ],
        'missing red'                        => [
            new SassColor('rgb', [null, 0.0, 0.0]),
            new SassColor('rgb', [0.0, 0.0, 0.0]),
            false,
        ],
        'same missing red'                   => [
            new SassColor('rgb', [null, 0.0, 0.0]),
            new SassColor('rgb', [null, 0.0, 0.0]),
            true,
        ],
        'legacy cross space'                 => [
            new SassColor('hsl', [0.0, 100.0, 50.0]),
            new SassColor('rgb', [255.0, 0.0, 0.0]),
            true,
        ],
        'legacy case insensitive spaces'     => [
            new SassColor('HSL', [0.0, 100.0, 50.0]),
            new SassColor('RGB', [255.0, 0.0, 0.0]),
            true,
        ],
        'missing legacy hue converted'       => [
            new SassColor('hsl', [null, 100.0, 50.0]),
            new SassColor('rgb', [255.0, 0.0, 0.0]),
            true,
        ],
        'missing hwb hue converted'          => [
            new SassColor('hwb', [null, 0.0, 0.0]),
            new SassColor('rgb', [255.0, 0.0, 0.0]),
            true,
        ],
        'rgb missing not filled'             => [
            new SassColor('rgb', [null, 0.0, 0.0]),
            new SassColor('hsl', [0.0, 0.0, 0.0]),
            false,
        ],
        'missing saturation converted'       => [
            new SassColor('hsl', [0.0, null, 50.0]),
            new SassColor('rgb', [127.5, 127.5, 127.5]),
            true,
        ],
        'cross alpha conversion'             => [
            new SassColor(
                'hsl',
                [0.0, 100.0, 50.0],
                null,
            ),
            new SassColor(
                'rgb',
                [255.0, 0.0, 0.0],
                null,
            ),
            false,
        ],
        'hue wrap'                           => [
            new SassColor('oklch', [0.5, 0.1, 360.0]),
            new SassColor('oklch', [0.5, 0.1, 0.0]),
            true,
        ],
        'powerless hue retained'             => [
            new SassColor('hsl', [120.0, 0.0, 50.0]),
            new SassColor('hsl', [0.0, 0.0, 50.0]),
            false,
        ],
        'powerless polar hue retained'       => [
            new SassColor('lch', [50.0, 0.0, 120.0]),
            new SassColor('lch', [50.0, 0.0, 0.0]),
            false,
        ],
        'powerless missing hue retained'     => [
            new SassColor('oklch', [0.5, 0.0, null]),
            new SassColor('oklch', [0.5, 0.0, 0.0]),
            false,
        ],
        'modern space distinct'              => [
            new SassColor('srgb', [1.0, 0.0, 0.0]),
            new SassColor('rgb', [255.0, 0.0, 0.0]),
            false,
        ],
        'modern spaces distinct'             => [
            new SassColor('srgb', [1.0, 0.0, 0.0]),
            new SassColor('display-p3', [1.0, 0.0, 0.0]),
            false,
        ],
        'xyz alias'                          => [
            new SassColor('xyz', [0.1, 0.2, 0.3]),
            new SassColor('xyz-d65', [0.1, 0.2, 0.3]),
            true,
        ],
        'xyz alias case insensitive'         => [
            new SassColor('XYZ', [0.1, 0.2, 0.3]),
            new SassColor('XYZ-D65', [0.1, 0.2, 0.3]),
            true,
        ],
        'fuzzy channels'                     => [
            new SassColor('srgb', [0.000000000004, 0.0, 0.0]),
            new SassColor('srgb', [0.0, 0.0, 0.0]),
            true,
        ],
        'different rounded channels'         => [
            new SassColor('srgb', [0.000000000006, 0.0, 0.0]),
            new SassColor('srgb', [0.0, 0.0, 0.0]),
            false,
        ],
        'different rounded adjacent buckets' => [
            new SassColor('srgb', [0.000000000044, 0.0, 0.0]),
            new SassColor('srgb', [0.000000000051, 0.0, 0.0]),
            false,
        ],
        'byte tolerance'                     => [
            new SassColor('rgb', [0.0000000001, 0.0, 0.0]),
            new SassColor('rgb', [0.0, 0.0, 0.0]),
            false,
        ],
        'same infinity'                      => [
            new SassColor('lab', [50.0, INF, 0.0]),
            new SassColor('lab', [50.0, INF, 0.0]),
            true,
        ],
        'nan'                                => [
            new SassColor('lab', [50.0, NAN, 0.0]),
            new SassColor('lab', [50.0, NAN, 0.0]),
            false,
        ],
        'modern missing'                     => [
            new SassColor('srgb', [null, 0.0, 0.0]),
            new SassColor('srgb', [0.0, 0.0, 0.0]),
            false,
        ],
    ]);

    it('uses color identity in immutable map and list operations', function () {
        $key     = new SassColor('hsl', [0.0, 100.0, 50.0]);
        $alias   = new SassColor(
            'rgb',
            [255.0, 0.0, 0.0],
            representation: '#f00',
        );
        $value   = new SassNumber(1);
        $map     = new SassMap([['key' => $key, 'value' => $value]]);
        $updated = $map->withValue($alias, new SassNumber(2));

        expect($map->get($alias))->toBe($value)
            ->and($updated->pairs)->toHaveCount(1)
            ->and($updated->pairs[0]['key'])->toBe($key)
            ->and($map->get($key))->toBe($value)
            ->and((new SassList([$key]))->indexOf($alias))->toBe(1)
            ->and(ValueEquality::equals(
                $key,
                new SassString('red'),
                EqualityProfile::Comparison,
            ), )->toBeFalse()
            ->and(ValueEquality::equals(
                $key,
                new SassNumber(255),
                EqualityProfile::MapKey,
            ), )->toBeFalse();
    });

    it(
        'preserves precise origin rgb channels without using the displayed representation',
        function () {
            $color = new SassColor(
                'hwb',
                [0.0, 0.0, 0.0],
                originColorSpace: 'hwb',
                originSrgbChannels: [0.1234567890123, -0.2, 1.5],
                representation: new SassCssFunction('hsl'),
            );

            $equivalent = new SassColor('rgb', [0.1234567890123 * 255.0, -51.0, 382.5]);

            expect(ColorComparison::equals($color, $equivalent))->toBeTrue()
                ->and($color->originSrgbChannels)->toBe([0.1234567890123, -0.2, 1.5])
                ->and($color->channels)->toBe([0.0, 0.0, 0.0]);
        },
    );

    it(
        'converts original native channels while retaining the computed output hint',
        function () {
            $value = new SassColor(
                'hwb',
                [120.0, 60.0, 40.0],
                originSrgbChannels: [0.6, 0.6, 0.6],
                representation: new SassCssFunction('hsl', [
                    new SassNumber(180),
                    new SassNumber(0, '%'),
                    new SassNumber(60, '%'),
                ]),
            );

            expect($value->space)->toBe('hwb')
                ->and($value->channels)->toBe([120.0, 60.0, 40.0])
                ->and($value->representation)->toBeInstanceOf(SassCssFunction::class)
                ->and((new ValueSerializer())->serialize($value))->toBe('hsl(180, 0%, 60%)')
                ->and(
                    ColorComparison::equals($value, new SassColor('hwb', [0.0, 60.0, 40.0])),
                )->toBeFalse();
        },
    );

    it('keeps the literal output hint independent of native color equality', function () {
        $value = new SassColor(
            'hwb',
            [210.0, 0.0, 60.0],
            originSrgbChannels: [0.0, 0.2, 0.4],
            representation: '#003366',
        );

        expect($value->space)->toBe('hwb')
            ->and($value->channels)->toBe([210.0, 0.0, 60.0])
            ->and($value->representation)->toBe('#003366')
            ->and((new ValueSerializer())->serialize($value))->toBe('#003366')
            ->and(
                ColorComparison::equals($value, new SassColor('rgb', [0.0, 51.0, 102.0])),
            )->toBeTrue();
    });

    it('reads a slash-separated CSS color without losing its alpha', function () {
        $call = new SassCssFunction('rgb', [new SassList([
            new SassList([new SassNumber(20), new SassNumber(40), new SassNumber(60)]),
            new SassNumber(0.5),
        ], 'slash')]);
        $color = (new \Bugo\SCSS\Builtins\Color\Conversion\ColorValueConverter())->fromFunction(
            $call,
        );

        expect($color)->toBeInstanceOf(SassColor::class)
            ->and($color->channels)->toBe([20.0, 40.0, 60.0])
            ->and($color->alpha)->toBe(0.5);
    });
});
