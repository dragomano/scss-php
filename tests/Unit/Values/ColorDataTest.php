<?php

declare(strict_types=1);

use Bugo\Iris\LiteralParser;
use Bugo\SCSS\Builtins\Color\Conversion\ColorValueConverter;
use Bugo\SCSS\Builtins\Color\Support\ColorChannelDecoder;
use Bugo\SCSS\Builtins\Color\Support\ColorChannelSchema;
use Bugo\SCSS\Exceptions\UnsupportedColorSpaceException;
use Bugo\SCSS\Nodes\ColorNode;
use Bugo\SCSS\Nodes\StringNode;
use Bugo\SCSS\Output\ValueSerializer;
use Bugo\SCSS\Parser;
use Bugo\SCSS\Style;
use Bugo\SCSS\Values\SassColor;
use Bugo\SCSS\Values\SassCssFunction;
use Bugo\SCSS\Values\SassList;
use Bugo\SCSS\Values\SassNumber;
use Bugo\SCSS\Values\SassSlashOperator;
use Bugo\SCSS\Values\SassString;
use Bugo\SCSS\Values\ValueFactory;

describe('Color data', function () {
    it(
        'decodes literal colors into byte rgb channels and alpha',
        function (string $literal, array $channels, float $alpha) {
            $value = (new ValueFactory())->fromAst(new ColorNode($literal));

            expect($value)->toBeInstanceOf(SassColor::class);

            /** @var SassColor $value */
            expect($value->space)->toBe('rgb')
                ->and($value->alpha)->toBe($alpha)
                ->and($value->representation)->toBe($literal);

            foreach ($channels as $index => $channel) {
                expect($value->channels[$index])->toBeCloseTo($channel);
            }
        },
    )->with([
        ['#F00', [255.0, 0.0, 0.0], 1.0],
        ['#AABBCC', [170.0, 187.0, 204.0], 1.0],
        ['#0123', [0.0, 17.0, 34.0], 0.2],
        ['#98765432', [152.0, 118.0, 84.0], 50.0 / 255.0],
        [' RED ', [255.0, 0.0, 0.0], 1.0],
        ['transparent', [0.0, 0.0, 0.0], 0.0],
        ['rebeccapurple', [102.0, 51.0, 153.0], 1.0],
    ]);

    it(
        'does not invent channels for non-color or malformed literals',
        function (string $literal) {
            expect((new ColorValueConverter())->fromLiteral($literal))->toBeNull();
        },
    )->with(['currentColor', '#12', '#zzzz', '#zzzzzzzz', '#éé', 'var(--color)']);

    it(
        'classifies hex literals consistently in the parser and ready values',
        function (string $literal, bool $isColor) {
            $node = (new Parser())->parseInlineExpression($literal);
            $value = (new ColorValueConverter())->fromLiteral($literal);

            expect($node)->toBeInstanceOf($isColor ? ColorNode::class : StringNode::class)
                ->and($value instanceof SassColor)->toBe($isColor);
        },
    )->with([
        'mixed case with alpha' => ['#AbC8', true],
        'five digits'           => ['#abcde', false],
        'invalid hex character' => ['#12345x', false],
    ]);

    it('maps color aliases with the case rules of each consumer', function () {
        expect(ColorChannelSchema::spaceForFunction('RGBA'))->toBe('rgb')
            ->and(ColorChannelSchema::spaceForFunction('hsla', caseSensitive: true))->toBe(
                'hsl',
            )
            ->and(
                ColorChannelSchema::spaceForFunction('RGBA', caseSensitive: true),
            )->toBeNull();
    });

    it('handles an unavailable literal conversion without creating fake channels', function () {
        $parser = mock(LiteralParser::class);
        $parser->shouldReceive('toRgb')->once()->with('#123')->andReturnNull();

        expect((new ColorValueConverter($parser))->fromLiteral('#123'))->toBeNull();
    });

    it(
        'converts functional channels with the shared decoding rules',
        function (string $name, array $arguments, string $space, array $channels) {
            $value = (new ColorValueConverter())->fromFunction(
                new SassCssFunction($name, $arguments),
            );

            expect($value)->toBeInstanceOf(SassColor::class);

            /** @var SassColor $value */
            expect($value->space)->toBe($space)->and($value->alpha)->toBe(1.0);

            foreach ($channels as $index => $channel) {
                expect($value->channels[$index])->toBeCloseTo($channel);
            }
        },
    )->with([
        [
            'RGB',
            [new SassNumber(100, '%'), new SassNumber(0), new SassNumber(50, '%')],
            'rgb',
            [255.0, 0.0, 127.5],
        ],
        [
            'hsla',
            [new SassNumber(0.5, 'turn'), new SassNumber(25, '%'), new SassNumber(50, '%')],
            'hsl',
            [180.0, 25.0, 50.0],
        ],
        [
            'hwb',
            [new SassNumber(100, 'grad'), new SassNumber(25, '%'), new SassNumber(50, '%')],
            'hwb',
            [90.0, 25.0, 50.0],
        ],
        [
            'lab',
            [new SassNumber(50, '%'), new SassNumber(10, '%'), new SassNumber(-20, '%')],
            'lab',
            [50.0, 12.5, -25.0]],
        [
            'lch',
            [new SassNumber(50), new SassNumber(10, '%'), new SassNumber(1, 'rad')],
            'lch',
            [50.0, 15.0, 180.0 / M_PI],
        ],
        [
            'oklab',
            [new SassNumber(50, '%'), new SassNumber(10, '%'), new SassNumber(-20, '%')],
            'oklab',
            [0.5, 0.04, -0.08]],
        [
            'oklch',
            [new SassNumber(0.5), new SassNumber(10, '%'), new SassNumber(90, 'deg')],
            'oklch',
            [0.5, 0.04, 90.0],
        ],
        [
            'color',
            [
                new SassString('display-p3'),
                new SassNumber(10, '%'),
                new SassNumber(20, '%'),
                new SassNumber(30, '%'),
            ],
            'display-p3',
            [0.1, 0.2, 0.3],
        ],
        [
            'color',
            [
                new SassString('xyz-d65'),
                new SassNumber(0.1),
                new SassNumber(0.2),
                new SassNumber(0.3),
            ],
            'xyz',
            [0.1, 0.2, 0.3],
        ],
    ]);

    it(
        'keeps missing channels and missing alpha distinct from zero and default alpha',
        function () {
            $converter = new ColorValueConverter();

            $missing = $converter->fromFunction(new SassCssFunction('oklch', [
                new SassList([
                    new SassNumber(0.5),
                    new SassString('none'),
                    new SassString('NONE'),
                    new SassSlashOperator(),
                    new SassString('none'),
                ]),
            ]));

            $zero = $converter->fromFunction(new SassCssFunction('oklch', [
                new SassNumber(0.5),
                new SassNumber(0),
                new SassNumber(0),
            ]), );

            expect($missing)->toBeInstanceOf(SassColor::class)->and($zero)->toBeInstanceOf(
                SassColor::class,
            );

            /** @var SassColor $missing */
            /** @var SassColor $zero */
            expect($missing->channels)->toBe([0.5, null, null])
                ->and($missing->alpha)->toBeNull()
                ->and($zero->channels)->toBe([0.5, 0.0, 0.0])
                ->and($zero->alpha)->toBe(1.0);
        },
    );

    it('reads comma and explicit slash alpha without rounding channels', function () {
        $converter = new ColorValueConverter();
        $arguments = [new SassNumber(1.1234567890123), new SassNumber(2), new SassNumber(3)];
        $comma     = $converter->fromFunction(
            new SassCssFunction('rgba', [...$arguments, new SassNumber(12.34567890123, '%')]),
        );
        $slash     = $converter->fromFunction(new SassCssFunction('rgb', [
            ...$arguments,
            new SassString('/'),
            new SassNumber(0.1234567890123),
        ]), );

        expect($comma)->toBeInstanceOf(SassColor::class)->and($slash)->toBeInstanceOf(
            SassColor::class,
        );

        /** @var SassColor $comma */
        /** @var SassColor $slash */
        expect($comma->channels[0])->toBe(1.1234567890123)
            ->and($slash->channels[0])->toBe(1.1234567890123)
            ->and($comma->alpha)->toBeCloseTo(0.1234567890123)
            ->and($slash->alpha)->toBe(0.1234567890123);
    });

    it(
        'leaves unresolved relative and invalid channel shapes as css calls',
        function (string $name, array $arguments) {
            expect(
                (new ColorValueConverter())->fromFunction(
                    new SassCssFunction($name, $arguments),
                ),
            )->toBeNull();
        },
    )->with([
        ['custom', []],
        ['rgb', []],
        [
            'rgb',
            [new SassNumber(1),
                new SassNumber(2),
                new SassNumber(3),
                new SassNumber(4),
                new SassNumber(5),
            ]],
        [
            'rgb',
            [new SassCssFunction('var', [new SassString('--red')]),
                new SassNumber(2),
                new SassNumber(3),
            ]],
        ['rgb', [new SassString('none', true), new SassNumber(2), new SassNumber(3)]],
        ['rgb', [new SassNumber(1, 'px'), new SassNumber(2), new SassNumber(3)]],
        ['hsl', [new SassNumber(1, '%'), new SassNumber(2), new SassNumber(3)]],
        [
            'hsl',
            [new SassNumber(1, ''),
                new SassNumber(2),
                new SassNumber(3),
                new SassNumber(1, 'deg'),
            ]],
        [
            'rgb',
            [new SassList([
                new SassNumber(1),
                new SassNumber(2),
                new SassNumber(3),
            ], bracketed: true),
            ]],
        [
            'rgb',
            [new SassList([new SassNumber(1), new SassNumber(2), new SassNumber(3)], 'comma'),
            ]],
        ['color', [new SassNumber(1), new SassNumber(2), new SassNumber(3), new SassNumber(4)]],
        [
            'color',
            [new SassString('srgb', true),
                new SassNumber(2),
                new SassNumber(3),
                new SassNumber(4),
            ]],
        [
            'color',
            [new SassString('from'),
                new SassString('red'),
                new SassString('r'),
                new SassString('g'),
                new SassString('b'),
            ]],
        [
            'color',
            [new SassString('--custom'),
                new SassNumber(2),
                new SassNumber(3),
                new SassNumber(4),
            ]],
        [
            'color',
            [new SassString('hsl'),
                new SassNumber(2),
                new SassNumber(3),
                new SassNumber(4),
            ]],
        [
            'color',
            [new SassString('lab'),
                new SassNumber(2),
                new SassNumber(3),
                new SassNumber(4),
            ]],
    ]);

    it(
        'decodes a nested slash tail without losing missing channels or alpha',
        function (string $name, string $space, ?float $alpha) {
            $arguments = [new SassString('none'), new SassNumber(10), new SassList([
                new SassNumber(20), new SassSlashOperator(), $alpha === null ? new SassString(
                    'none',
                ) : new SassNumber(
                    $alpha,
                ),
            ])];

            if ($name === 'color') {
                array_unshift($arguments, new SassString($space));
            }

            $function = new SassCssFunction($name, [new SassList($arguments)]);
            $value    = (new ColorValueConverter())->fromFunction($function);

            expect($value)->toBeInstanceOf(SassColor::class);

            /** @var SassColor $value */
            expect($value->space)->toBe($space)
                ->and($value->channels)->toBe([null, 10.0, 20.0])
                ->and($value->alpha)->toBe($alpha)
                ->and($value->representation)->toBe($function);
        },
    )->with([
        ['lab', 'lab'], ['lch', 'lch'], ['oklab', 'oklab'], ['oklch', 'oklch'], [
            'color',
            'display-p3',
        ],
    ])->with([0.0, 0.7, null]);

    it(
        'rejects malformed nested slash tails without interpreting symbolic channels',
        function (SassList $tail) {
            $function = new SassCssFunction('lab', [
                new SassNumber(50),
                new SassNumber(10),
                $tail,
            ]);

            expect((new ColorValueConverter())->fromFunction($function))->toBeNull();
        },
    )->with([
        [
            new SassList([
                new SassNumber(20),
                new SassString('/'),
                new SassNumber(0.7),
            ], bracketed: true),
        ],
        [new SassList([new SassNumber(20), new SassString('/'), new SassNumber(0.7)], 'comma')],
        [new SassList([new SassNumber(20), new SassString('/')])],
        [new SassList([new SassNumber(20), new SassString('/', true), new SassNumber(0.7)])],
        [new SassList([new SassNumber(20), new SassString('+'), new SassNumber(0.7)])],
        [
            new SassList([
                new SassNumber(20),
                new SassString('/'),
                new SassCssFunction('var', [new SassString('--alpha')]),
            ]),
        ],
        [
            new SassList([
                new SassCssFunction('var', [new SassString('--b')]),
                new SassString('/'),
                new SassNumber(0.7),
            ]),
        ],
    ]);

    it(
        'normalizes ordinary modern color inputs without clamping raw color data',
        function (string $space, array $channels, array $expected) {
            $arguments = array_map(
                static fn(?float $value): SassNumber|SassString => $value === null ? new SassString(
                    'none',
                ) : new SassNumber(
                    $value,
                ),
                $channels,
            );

            $name = $space === 'display-p3' ? 'color' : $space;

            if ($name === 'color') {
                array_unshift($arguments, new SassString($space));
            }

            $value = (new ColorValueConverter())->fromFunction(
                new SassCssFunction($name, $arguments),
            );

            expect($value)->toBeInstanceOf(SassColor::class);

            /** @var SassColor $value */
            expect($value->channels)->toBe($expected)
                ->and((new SassColor($space, $channels))->channels)->toBe($channels);
        },
    )->with([
        ['lab', [-20.0, 10.0, 20.0], [0.0, 10.0, 20.0]],
        ['lab', [120.0, -200.0, 250.0], [100.0, -200.0, 250.0]],
        ['lch', [120.0, -10.0, -30.0], [100.0, 0.0, 330.0]],
        ['lch', [null, null, 450.0], [null, null, 90.0]],
        ['oklab', [-0.2, 0.5, -0.5], [0.0, 0.5, -0.5]],
        ['oklab', [1.2, 0.5, -0.5], [1.0, 0.5, -0.5]],
        ['oklch', [1.2, -0.1, 450.0], [1.0, 0.0, 90.0]],
        ['oklch', [0.5, 2.0, null], [0.5, 2.0, null]],
        ['display-p3', [1.2, -0.1, 0.5], [1.2, -0.1, 0.5]],
    ]);

    it(
        'keeps resolved css functions as css values even with numeric color arguments',
        function () {
            $value = new SassCssFunction('rgb', [
                new SassNumber(255),
                new SassNumber(0),
                new SassNumber(0),
            ]);

            expect($value)->toBeInstanceOf(SassCssFunction::class);
        },
    );

    it('preserves origin metadata and representation in the ready color', function () {
        $value = new SassColor(
            'hwb',
            [210.0, 20.0, 40.0],
            0.9999999,
            originColorSpace: 'hwb',
            originSrgbChannels: [0.1234567890123, -0.2, 1.5],
            representation: new SassCssFunction('hsl', [
                new SassNumber(200.1234567890123),
                new SassNumber(50, '%'),
                new SassNumber(40, '%'),
            ]),
        );

        expect($value->space)->toBe('hwb')
            ->and($value->originColorSpace)->toBe('hwb')
            ->and($value->originSrgbChannels)->toBe([0.1234567890123, -0.2, 1.5])
            ->and($value->channels)->toBe([210.0, 20.0, 40.0])
            ->and($value->alpha)->toBe(0.9999999)
            ->and((new ValueSerializer())->serialize($value))->toBe(
                'hsl(200.123456789, 50%, 40%)',
            );
    });

    it(
        'reads complete computed metadata without decoding the output arguments',
        function (string $outputName) {
            $value = new SassColor(
                'oklch',
                [
                    0.5,
                    null,
                    30.0,
                ],
                null,
                representation: new SassCssFunction(
                    $outputName,
                    [new SassString('display-only')],
                ),
            );

            expect($value->space)->toBe('oklch')
                ->and($value->channels)->toBe([0.5, null, 30.0])
                ->and($value->alpha)->toBeNull()
                ->and($value->isMissing('chroma'))->toBeTrue()
                ->and($value->isMissing('alpha'))->toBeTrue()
                ->and($value->representation)->toBeInstanceOf(SassCssFunction::class);
        },
    )->with(['hsl', 'calc', 'color-mix']);

    it(
        'normalizes semantic alpha with Sass bounds while preserving missing and channel data',
        function (?float $alpha, ?float $expected) {
            $channels = [300.1234567890123, null, -20.0];
            $color    = new SassColor(
                'rgb',
                $channels,
                $alpha,
            );

            expect($color->alpha)->toBe($expected)
                ->and($color->channels)->toBe($channels);
        },
    )->with([
        [null, null],
        [NAN, 0.0],
        [-INF, 0.0],
        [INF, 1.0],
        [-0.5, 0.0],
        [2.0, 1.0],
        [0.0, 0.0],
        [1e-12, 0.0],
        [9e-12, 9e-12],
        [0.123456789012345, 0.123456789012345],
        [0.9999999, 0.9999999],
        [0.999999999991, 0.999999999991],
        [0.999999999999, 1.0],
        [1.0, 1.0],
    ]);

    it('keeps opaque literal text separate from semantic colors', function (string $literal) {
        $value = (new ValueFactory())->fromAst(new ColorNode($literal));

        expect($value)->toBeInstanceOf(SassString::class)
            ->and((new ValueSerializer())->serialize($value))->toBe($literal);
    })->with(['var(--color)', '(red)']);

    it(
        'applies compressed output without changing semantic channel precision or missing flags',
        function () {
            $serializer = new ValueSerializer();
            $value      = new SassColor('rgb', [255.0, 0.0, 0.0]);
            $missing    = new SassColor(
                'rgb',
                [255.0, null, 0.0],
                null,
            );

            expect($serializer->serialize($value, Style::COMPRESSED))->toBe('#f00')
                ->and($serializer->serialize($missing, Style::COMPRESSED))->toBe(
                    'rgb(255 none 0 / none)',
                )
                ->and($value->channels)->toBe([255.0, 0.0, 0.0])
                ->and($missing->channels)->toBe([255.0, null, 0.0])
                ->and($missing->alpha)->toBeNull();
        },
    );

    it('keeps non-finite values signed zero and out-of-gamut channels in data', function () {
        $value = (new ColorValueConverter())->fromFunction(new SassCssFunction('rgb', [
            new SassNumber(fdiv(0.0, -1.0)), new SassNumber(NAN), new SassNumber(
                INF,
            ), new SassNumber(
                2.0,
            ),
        ]));

        expect($value)->toBeInstanceOf(SassColor::class);

        /** @var SassColor $value */
        expect(fdiv(1.0, $value->channels[0]))->toBe(-INF)
            ->and(is_nan($value->channels[1]))->toBeTrue()
            ->and($value->channels[2])->toBe(INF)
            ->and($value->alpha)->toBe(1.0);
    });

    it('uses the decoder as the sole numeric scaling owner', function () {
        expect(ColorChannelDecoder::decode(10.0, '%', 'alpha-adjust'))->toBe(10.0)
            ->and(fn() => ColorChannelDecoder::decode(10.0, '%', 'unknown'))->toThrow(
                UnsupportedColorSpaceException::class,
            );
    });

    it(
        'serializes semantic channels without needing a literal or AST',
        function (string $space, array $channels, ?float $alpha, string $expected) {
            $value = new SassColor(
                $space,
                $channels,
                $alpha,
            );

            expect((new ValueSerializer())->serialize($value))->toBe($expected);
        },
    )->with([
        ['rgb', [255.0, 0.0, 0.0], 1.0, 'red'],
        ['rgb', [null, 0.0, 0.0], null, 'rgb(none 0 0 / none)'],
        ['hsl', [200.0, 50.0, 40.0], 0.5, 'hsla(200, 50%, 40%, 0.5)'],
        ['hwb', [200.0, 20.0, 30.0], 1.0, 'hsl(200, 55.5555555556%, 45%)'],
        ['lab', [50.0, 12.5, -25.0], 1.0, 'lab(50% 12.5 -25)'],
        ['lch', [50.0, 20.0, null], 1.0, 'lch(50% 20 none)'],
        ['oklab', [0.5, 0.04, -0.08], 1.0, 'oklab(50% 0.04 -0.08)'],
        ['oklch', [0.5, null, 90.0], null, 'oklch(50% none 90deg / none)'],
        ['display-p3', [1.1, -0.2, 0.3], 0.25, 'color(display-p3 1.1 -0.2 0.3 / 0.25)'],
    ]);
});
