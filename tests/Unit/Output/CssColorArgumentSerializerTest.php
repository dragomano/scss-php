<?php

declare(strict_types=1);

use Bugo\SCSS\Exceptions\UnsupportedColorSpaceException;
use Bugo\SCSS\Output\CssFunctionResultBuilder;
use Bugo\SCSS\Output\ValueSerializer;
use Bugo\SCSS\Output\ValueSerializerInterface;
use Bugo\SCSS\Style;
use Bugo\SCSS\Values\SassColor;
use Bugo\SCSS\Values\SassCssFunction;
use Bugo\SCSS\Values\SassFunctionRef;
use Bugo\SCSS\Values\SassList;
use Bugo\SCSS\Values\SassNull;
use Bugo\SCSS\Values\SassNumber;
use Bugo\SCSS\Values\SassString;
use Bugo\SCSS\Values\SassValue;

describe('Canonical CSS color arguments', function () {
    it(
        'prepares native channels without changing color metadata',
        function (SassColor $color, string $expected) {
            $snapshot = serialize($color);
            $result   = (new CssFunctionResultBuilder())->build('foo', [$color]);

            expect($result->value)->toBe($expected)
                ->and($result->quoted)->toBeFalse()
                ->and(serialize($color))->toBe($snapshot);
        },
    )->with([
        'computed rgb'       => [fn() => new SassColor('rgb', [255.0, 0.0, 0.0]), 'foo(red)'],
        'constructor rgb'    => [fn() => new SassColor(
            'rgb',
            [
                255.0,
                0.0,
                0.0,
            ],
            representation: new SassCssFunction('rgb'),
        ), 'foo(rgb(255, 0, 0))'],
        'computed hex'       => [fn() => new SassColor('rgb', [1.0, 2.0, 3.0]), 'foo(#010203)'],
        'fractional rgb'     => [fn() => new SassColor('rgb', [
            127.5,
            0.0,
            127.5,
        ]), 'foo(rgb(50%, 0%, 50%))'],
        'rgba'               => [fn() => new SassColor(
            'rgb',
            [
                1.0,
                2.0,
                3.0,
            ],
            0.5,
        ), 'foo(rgba(1, 2, 3, 0.5))'],
        'fractional rgba'    => [fn() => new SassColor(
            'rgb',
            [
                127.5,
                0.0,
                127.5,
            ],
            0.5,
        ), 'foo(rgba(50%, 0%, 50%, 0.5))'],
        'missing rgb'        => [fn() => new SassColor(
            'rgb',
            [
                null,
                2.0,
                3.0,
            ],
            0.5,
        ), 'foo(rgb(none 2 3 / 0.5))'],
        'missing rgb alpha'  => [fn() => new SassColor(
            'rgb',
            [
                1.0,
                2.0,
                3.0,
            ],
            null,
        ), 'foo(rgb(1 2 3 / none))'],
        'near opaque rgba'   => [fn() => new SassColor(
            'rgb',
            [
                1.0,
                2.0,
                3.0,
            ],
            0.99999999999,
        ), 'foo(rgba(1, 2, 3, 1))'],
        'missing near alpha' => [fn() => new SassColor(
            'rgb',
            [
                null,
                null,
                null,
            ],
            0.99999999999,
        ), 'foo(rgb(none none none / 1))'],
        'tiny fractional'    => [fn() => new SassColor(
            'rgb',
            [
                1e-13,
                0.0,
                0.0,
            ],
            0.5,
        ), 'foo(rgba(0%, 0%, 0%, 0.5))'],
        'tiny negative'      => [fn() => new SassColor(
            'rgb',
            [
                -1e-13,
                0.0,
                0.0,
            ],
            0.5,
        ), 'foo(rgba(0%, 0%, 0%, 0.5))'],
        'epsilon boundary'   => [fn() => new SassColor('rgb', [
            1e-11,
            0.0,
            0.0,
        ]), 'foo(rgb(0%, 0%, 0%))'],
        'missing negative l' => [fn() => new SassColor(
            'lch',
            [
                -9e-9,
                0.0,
                null,
            ],
            0.5,
        ), 'foo(lch(from black -0.000000009% 0 none / 0.5))'],
        'hsl'                => [fn() => new SassColor('hsl', [
            120.0,
            50.0,
            25.0,
        ]), 'foo(hsl(120, 50%, 25%))'],
        'hsla'               => [fn() => new SassColor(
            'hsl',
            [
                120.0,
                50.0,
                25.0,
            ],
            0.5,
        ), 'foo(hsla(120, 50%, 25%, 0.5))'],
        'missing hsl'        => [fn() => new SassColor('hsl', [
            120.0,
            null,
            25.0,
        ]), 'foo(hsl(120deg none 25%))'],
        'missing hsl alpha'  => [fn() => new SassColor(
            'hsl',
            [
                null,
                50.0,
                25.0,
            ],
            null,
        ), 'foo(hsl(none 50% 25% / none))'],
        'out of range hsl'   => [fn() => new SassColor('hsl', [
            120.0,
            150.0,
            125.0,
        ]), 'foo(hsl(120, 150%, 125%))'],
        'hwb literal'        => [fn() => new SassColor('hwb', [120.0, 0.0, 0.0]), 'foo(lime)'],
        'hwb hsl'            => [fn() => new SassColor('hwb', [
            120.0,
            10.0,
            20.0,
        ]), 'foo(hsl(120, 77.7777777778%, 45%))'],
        'hwb hsla'           => [fn() => new SassColor(
            'hwb',
            [
                120.0,
                0.0,
                0.0,
            ],
            0.5,
        ), 'foo(hsla(120, 100%, 50%, 0.5))'],
        'missing hwb'        => [fn() => new SassColor('hwb', [
            120.0,
            null,
            20.0,
        ]), 'foo(hwb(120deg none 20%))'],
        'missing hwb alpha'  => [fn() => new SassColor(
            'hwb',
            [
                120.0,
                10.0,
                20.0,
            ],
            null,
        ), 'foo(hwb(120deg 10% 20% / none))'],
        'hwb precise origin' => [fn() => new SassColor(
            'hwb',
            [
                0.0,
                0.0,
                0.0,
            ],
            originSrgbChannels: [1.0, 0.0, 0.0],
        ), 'foo(red)'],
        'lab'                => [fn() => new SassColor('lab', [
            50.0,
            10.0,
            20.0,
        ]), 'foo(lab(50% 10 20))'],
        'lch'                => [fn() => new SassColor('lch', [
            50.0,
            10.0,
            20.0,
        ]), 'foo(lch(50% 10 20deg))'],
        'oklab'              => [fn() => new SassColor('oklab', [
            0.5,
            0.1,
            0.2,
        ]), 'foo(oklab(50% 0.1 0.2))'],
        'oklch'              => [fn() => new SassColor('oklch', [
            0.5,
            0.1,
            20.0,
        ]), 'foo(oklch(50% 0.1 20deg))'],
        'missing modern'     => [fn() => new SassColor(
            'oklch',
            [
                null,
                0.1,
                null,
            ],
            null,
        ), 'foo(oklch(none 0.1 none / none))'],
        'generic'            => [fn() => new SassColor('display-p3', [
            1.2,
            -0.1,
            0.2,
        ]), 'foo(color(display-p3 1.2 -0.1 0.2))'],
        'generic alias'      => [fn() => new SassColor('XYZ-D65', [
            0.1,
            0.2,
            0.3,
        ]), 'foo(color(xyz 0.1 0.2 0.3))'],
        'missing generic'    => [fn() => new SassColor(
            'srgb',
            [
                null,
                0.2,
                0.3,
            ],
            null,
        ), 'foo(color(srgb none 0.2 0.3 / none))'],
        'signed zeros'       => [fn() => new SassColor('oklab', [
            -0.0,
            0.0,
            -0.0,
        ]), 'foo(oklab(0% 0 0))'],
    ]);

    it('preserves out of gamut RGB by projecting it to HSL', function () {
        $color = (new SassColor('display-p3', [1.0, 0.0, 0.0]))->toSpace('rgb');

        expect((new CssFunctionResultBuilder())->build('foo', [$color])->value)
            ->toBe('foo(hsl(356.5173401072, 152.3457440386%, 43.3162194433%))');
    });

    it(
        'preserves out of range modern lightness using a CSS color mix',
        function (string $space) {
            $color    = (new SassColor('display-p3', [-1.0, -0.5, 0.25], 0.5))->toSpace($space);
            $snapshot = serialize($color);

            expect((new CssFunctionResultBuilder())->build('foo', [$color])->value)
                ->toBe(
                    "foo(color-mix(in $space, color(xyz -0.5333502446 -0.3730012582 0.0434556861 / 0.5) 100%, black))",
                )
                ->and(serialize($color))->toBe($snapshot);
        },
    )->with(['lab', 'lch', 'oklab', 'oklch']);

    it('uses zero for missing alpha when extended color syntax converts to XYZ', function () {
        $color = (new SassColor('display-p3', [-1.0, -0.5, 0.25], 0.5))->toSpace('lab')->change(
            ['alpha' => null],
        );

        expect((new CssFunctionResultBuilder())->build('foo', [$color])->value)
            ->toBe(
                'foo(color-mix(in lab, color(xyz -0.5333502446 -0.3730012582 0.0434556861 / 0) 100%, black))',
            )
            ->and($color->alpha)->toBeNull();
    });

    it('retains missing components in relative extended color syntax', function () {
        $color    = (new SassColor(
            'display-p3',
            [-1.0, -0.5, 0.25],
            0.5,
        ))->toSpace('lab')->change(['a' => null, 'alpha' => null]);
        $snapshot = serialize($color);

        expect((new CssFunctionResultBuilder())->build('foo', [$color])->value)
            ->toBe('foo(lab(from black -348.6518113623% none -641.2268876565 / none))')
            ->and(serialize($color))->toBe($snapshot);
    });

    it('does not traverse or execute the representation of a computed color', function () {
        $color     = new SassColor(
            'lab',
            [
                50.0,
                10.0,
                20.0,
            ],
            representation: new SassCssFunction(
                'opaque-hint',
                [new SassFunctionRef('never-execute')],
            ),
        );
        $arguments = [
            new SassList(
                [$color, SassNull::instance(), new SassString('null')],
                'comma',
                true,
            ),
        ];

        expect((new CssFunctionResultBuilder())->build('Foo', $arguments)->value)->toBe(
            'Foo([lab(50% 10 20), null])',
        );
    });

    it('keeps display color output separate from canonical argument text', function () {
        $serializer = new ValueSerializer();
        $color      = new SassColor('oklab', [0.5, 0.1, 0.2]);
        $builder    = new CssFunctionResultBuilder($serializer);

        expect($serializer->serialize($color, Style::COMPRESSED))->toBe('oklab(50% .1 .2)')
            ->and($builder->build('foo', [$color])->value)->toBe('foo(oklab(50% 0.1 0.2))')
            ->and($color->channels)->toBe([0.5, 0.1, 0.2]);
    });

    it('rejects an unknown semantic color space', function () {
        expect(fn() => (new CssFunctionResultBuilder())->build('foo', [
            new SassColor('unknown-space', [1.0, 2.0, 3.0]),
        ]), )
            ->toThrow(UnsupportedColorSpaceException::class);
    });

    it(
        'prepares non-finite channels without changing their native values',
        function (SassColor $color, string $expected) {
            $snapshot = serialize($color);

            expect((new CssFunctionResultBuilder())->build('foo', [$color])->value)->toBe(
                $expected,
            )
                ->and(serialize($color))->toBe($snapshot);
        },
    )->with([
        'red NaN' => [fn() => new SassColor('rgb', [NAN, 2.0, 3.0]), 'foo(hsl(0, 0%, 0%))'],
        'green NaN' => [fn() => new SassColor(
            'rgb',
            [
                1.0,
                NAN,
                3.0,
            ],
            0.5,
        ), 'foo(hsla(0, 0%, 0%, 0.5))'],
        'blue NaN' => [fn() => new SassColor('rgb', [1.0, 2.0, NAN]), 'foo(hsl(0, 0%, 0%))'],
        'rgb missing alpha' => [fn() => new SassColor(
            'rgb',
            [
                NAN,
                INF,
                -INF,
            ],
            null,
        ), 'foo(rgb(calc(NaN) calc(infinity) calc(-infinity) / none))'],
        'rgb missing channel' => [fn() => new SassColor('rgb', [
            null,
            NAN,
            3.0,
        ]), 'foo(rgb(none calc(NaN) 3))'],
        'rgb infinity' => [fn() => new SassColor('rgb', [
            INF,
            2.0,
            3.0,
        ]), 'foo(hsl(0, 0%, calc(infinity * 1%)))'],
        'hsl NaN' => [fn() => new SassColor('hsl', [NAN, NAN, NAN]), 'foo(hsl(0, 0%, 0%))'],
        'hsl infinity' => [fn() => new SassColor('hsl', [
            INF,
            INF,
            -INF,
        ]), 'foo(hsl(0, calc(infinity * 1%), calc(-infinity * 1%)))'],
        'hwb infinity' => [fn() => new SassColor('hwb', [
            120.0,
            -INF,
            20.0,
        ]), 'foo(hsl(0, 0%, 0%))'],
        'missing hwb' => [fn() => new SassColor('hwb', [
            null,
            -INF,
            NAN,
        ]), 'foo(hwb(none calc(-infinity * 1%) 0%))'],
        'lab NaN lightness' => [fn() => new SassColor('lab', [
            NAN,
            1.0,
            2.0,
        ]), 'foo(color-mix(in lab, color(xyz 0 0 0) 100%, black))'],
        'oklab NaN lightness' => [fn() => new SassColor(
            'oklab',
            [
                NAN,
                NAN,
                NAN,
            ],
            0.5,
        ), 'foo(color-mix(in oklab, color(xyz 0 0 0 / 0.5) 100%, black))'],
        'missing lab' => [fn() => new SassColor('lab', [
            NAN,
            null,
            2.0,
        ]), 'foo(lab(from black calc(NaN * 1%) none 2))'],
        'modern infinity' => [fn() => new SassColor('srgb', [
            INF,
            -INF,
            NAN,
        ]), 'foo(color(srgb calc(infinity) calc(-infinity) 0))'],
    ]);

    it(
        'uses functional string hints only to retain constructor provenance',
        function (string $hint) {
            $color    = new SassColor(
                'rgb',
                [1.0, 2.0, 3.0],
                representation: $hint,
            );
            $snapshot = serialize($color);

            expect((new CssFunctionResultBuilder())->build('foo', [$color])->value)->toBe(
                'foo(rgb(1, 2, 3))',
            )
                ->and(serialize($color))->toBe($snapshot);
        },
    )->with([
        'rgb(1 2 3)',
        ' RGB(99 88 77) ',
        'hsl(120 50% 25%)',
        'color(display-p3 1 0 0)',
        'opaque-hint(never-execute())',
    ], );

    it('uses native space and channels with a functional string hint', function () {
        $color = new SassColor(
            'oklab',
            [0.5, 0.1, 0.2],
            representation: 'rgb(255 0 0)',
        );

        expect((new CssFunctionResultBuilder())->build('foo', [new SassList([$color])])->value)
            ->toBe('foo(oklab(50% 0.1 0.2))');
    });

    it('uses native channels when a precision hint is non-finite', function (float $channel) {
        $color    = new SassColor(
            'hwb',
            [0.0, 0.0, 0.0],
            originSrgbChannels: [
                $channel,
                0.0,
                0.0,
            ],
        );
        $snapshot = serialize($color);

        expect((new CssFunctionResultBuilder())->build('foo', [$color])->value)->toBe(
            'foo(red)',
        )
            ->and(serialize($color))->toBe($snapshot);
    })->with([NAN, INF, -INF]);

    it('checks native color readiness before serializing any argument', function () {
        $serializer = new class implements ValueSerializerInterface {
            public int $calls = 0;

            public function serialize(SassValue $value, Style $style = Style::EXPANDED): string
            {
                $this->calls++;

                return 'literal';
            }

            public function serializeCalculationOperand(
                SassNumber $number,
                Style $style = Style::EXPANDED,
                bool $canonicalArgument = false,
            ): string {
                throw new LogicException('Unexpected calculation operand.');
            }
        };

        $builder    = new CssFunctionResultBuilder($serializer);
        $literal    = new SassColor(
            'rgb',
            [17.0, 34.0, 51.0],
            0.5,
            representation: '#1238',
        );
        $unprepared = new SassColor(
            'srgb',
            [INF, 0.0, 0.0],
            representation: 'not-a-color',
        );

        expect(
            fn() => $builder->build('foo', [$literal, new SassList([$unprepared])]),
        )->toThrow(
            LogicException::class,
        )
            ->and($serializer->calls)->toBe(0);
    });
});
