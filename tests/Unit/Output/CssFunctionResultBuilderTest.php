<?php

declare(strict_types=1);

use Bugo\SCSS\Builtins\Color\Conversion\ColorValueConverter;
use Bugo\SCSS\Exceptions\InvalidCssValueException;
use Bugo\SCSS\Output\CssFunctionResultBuilder;
use Bugo\SCSS\Output\ValueSerializer;
use Bugo\SCSS\Output\ValueSerializerInterface;
use Bugo\SCSS\Style;
use Bugo\SCSS\Values\CalculationOperator;
use Bugo\SCSS\Values\SassArgumentList;
use Bugo\SCSS\Values\SassBoolean;
use Bugo\SCSS\Values\SassCalculation;
use Bugo\SCSS\Values\SassCalculationSequence;
use Bugo\SCSS\Values\SassColor;
use Bugo\SCSS\Values\SassCssFunction;
use Bugo\SCSS\Values\SassFunctionRef;
use Bugo\SCSS\Values\SassList;
use Bugo\SCSS\Values\SassMap;
use Bugo\SCSS\Values\SassMixin;
use Bugo\SCSS\Values\SassModule;
use Bugo\SCSS\Values\SassNull;
use Bugo\SCSS\Values\SassNumber;
use Bugo\SCSS\Values\SassSlashOperator;
use Bugo\SCSS\Values\SassString;
use Bugo\SCSS\Values\SassValue;

describe(CssFunctionResultBuilder::class, function () {
    it(
        'prepares scalar and list arguments before creating a semantic string',
        function (array $arguments, string $expected) {
            $snapshot = serialize($arguments);
            $result   = (new CssFunctionResultBuilder())->build('foo', $arguments);

            expect($result->value)->toBe($expected)
                ->and($result->quoted)->toBeFalse()
                ->and(serialize($arguments))->toBe($snapshot);
        },
    )->with([
        'no arguments'     => [fn() => [], 'foo()'],
        'null'             => [fn() => [SassNull::instance()], 'foo()'],
        'null first'       => [fn() => [SassNull::instance(), new SassNumber(2)], 'foo(, 2)'],
        'null last'        => [fn() => [new SassNumber(2), SassNull::instance()], 'foo(2, )'],
        'booleans'         => [fn() => [
            SassBoolean::fromBool(true),
            SassBoolean::fromBool(false),
        ], 'foo(true, false)'],
        'numbers'          => [fn() => [
            new SassNumber(0.5, 'px'),
            new SassNumber(1, '%'),
        ], 'foo(0.5px, 1%)'],
        'precision'        => [fn() => [new SassNumber(1.1234567890123)], 'foo(1.123456789)'],
        'non-finite'       => [fn() => [
            new SassNumber(INF),
            new SassNumber(NAN, 'px'),
        ], 'foo(calc(infinity), calc(NaN * 1px))'],
        'empty strings'    => [fn() => [
            new SassString(''),
            new SassString('', true),
        ], 'foo(, "")'],
        'quoting'          => [fn() => [
            new SassString('a', true),
            new SassString('a'),
        ], 'foo("a", a)'],
        'quote choice'     => [fn() => [new SassString('say "hi"', true)], 'foo(\'say "hi"\')'],
        'unicode'          => [fn() => [new SassString('😀é', true)], 'foo("😀é")'],
        'opaque text'      => [fn() => [
            new SassString('1px + -2px'),
            new SassString('null'),
        ], 'foo(1px + -2px, null)'],
        'comma list'       => [fn() => [
            new SassList([new SassString('a'), new SassString('b')], 'comma'),
        ], 'foo(a, b)'],
        'bracketed list'   => [fn() => [
            new SassList(
                [new SassNumber(1), new SassNumber(2)],
                'comma',
                true,
            ),
        ], 'foo([1, 2])'],
        'slash list'       => [fn() => [
            new SassList([new SassNumber(1), new SassNumber(2)], 'slash'),
        ], 'foo(1 / 2)'],
        'literal slash'    => [fn() => [
            new SassList([new SassString('a'), new SassString('/'), new SassString('b')]),
        ], 'foo(a / b)'],
        'bracketed empty'  => [fn() => [new SassList([], bracketed: true)], 'foo([])'],
        'nested null'      => [fn() => [
            new SassList([SassNull::instance(), new SassString('null')]),
        ], 'foo(null)'],
        'compound number' => [fn() => [new SassNumber(1, 'px*s')], 'foo(calc(1px * 1s))'],
        'inverse number'  => [fn() => [
            new SassList([new SassNumber(1, '/px')]),
        ], 'foo(calc(1 / 1px))'],
        'nested grouping'  => [fn() => [
            new SassList([
                new SassList([new SassNumber(1), new SassNumber(2)], 'comma'),
                new SassString('a'),
            ]),
        ], 'foo(1, 2 a)'],
    ]);

    it(
        'rejects invalid CSS values before stringification',
        function (array $arguments, string $message) {
            expect(fn() => (new CssFunctionResultBuilder())->build('foo', $arguments))
                ->toThrow(InvalidCssValueException::class, $message);
        },
    )->with([
        'empty list'        => [fn() => [new SassList()], "() isn't a valid CSS value."],
        'empty map alias'   => [fn() => [new SassMap([])], "() isn't a valid CSS value."],
        'map'               => [fn() => [new SassMap([['key' => new SassString(
            'a',
        ), 'value' => new SassNumber(
            1,
        )]])], 'Maps are not valid CSS values.'],
        'nested map'        => [fn() => [new SassList([new SassMap([['key' => new SassString(
            'a',
        ), 'value' => new SassNumber(
            1,
        )]])], bracketed: true)], 'Maps are not valid CSS values.'],
        'nested empty list' => [fn() => [
            new SassList([new SassList()]),
        ], "() isn't a valid CSS value."],
        'nested empty map'  => [fn() => [
            new SassList([new SassMap([])], bracketed: true),
        ], "() isn't a valid CSS value."],
        'function ref'      => [fn() => [
            new SassFunctionRef('foo'),
        ], 'Callable and module values are not valid CSS values.'],
        'mixin ref'         => [fn() => [
            new SassMixin('foo'),
        ], 'Callable and module values are not valid CSS values.'],
        'module ref'        => [fn() => [
            new SassModule(builtinName: 'math'),
        ], 'Callable and module values are not valid CSS values.'],
    ]);

    it('keeps unprepared families behind an explicit guard', function (SassValue $value) {
        expect(fn() => (new CssFunctionResultBuilder())->build('foo', [new SassList([$value])]))
            ->toThrow(LogicException::class, 'Canonical CSS argument is not prepared:');
    })->with([
        'calculation sequence' => [fn() => new SassCalculation('calc', [
            new SassCalculationSequence([CalculationOperator::Add]),
        ])],
        'arglist'              => [fn() => new SassArgumentList([
            new SassNumber(1),
        ], keywords: ['a' => new SassNumber(2)])],
        'slash token'          => [fn() => new SassSlashOperator()],
        'operator'             => [fn() => CalculationOperator::Divide],
        'unknown'              => [fn() => new class implements SassValue {}],
    ]);

    it('fixes canonical style without changing display style or the input', function () {
        $serializer = new ValueSerializer();
        $builder    = new CssFunctionResultBuilder($serializer);
        $arguments  = [new SassNumber(0.5, 'px')];

        expect($builder->build('Foo', $arguments)->value)->toBe('Foo(0.5px)')
            ->and($serializer->serialize(new SassCssFunction(
                'Foo',
                $arguments,
            ), Style::COMPRESSED), )->toBe('Foo(.5px)')
            ->and($builder->build('Foo', $arguments)->value)->toBe('Foo(0.5px)');
    });

    it(
        'preserves literal color spelling while preparing canonical CSS arguments',
        function (string $literal, string $expected) {
            $color = (new ColorValueConverter())->fromLiteral($literal);

            expect($color)->toBeInstanceOf(SassColor::class);

            /** @var SassColor $color */
            $snapshot = serialize($color);
            $result   = (new CssFunctionResultBuilder())->build('foo', [$color]);

            expect($result->value)->toBe($expected)
                ->and($result->quoted)->toBeFalse()
                ->and(serialize($color))->toBe($snapshot);
        },
    )->with([
        ['red', 'foo(red)'],
        ['RED', 'foo(RED)'],
        ['  ReD  ', 'foo(ReD)'],
        ['transparent', 'foo(transparent)'],
        ['#f00', 'foo(#f00)'],
        ['#F00', 'foo(#F00)'],
        ['#ff0000', 'foo(#ff0000)'],
        ['#FF0000', 'foo(#FF0000)'],
        ['#1234', 'foo(rgba(17, 34, 51, 0.2666666667))'],
        ['#12345678', 'foo(rgba(18, 52, 86, 0.4705882353))'],
        ['#0000', 'foo(rgba(0, 0, 0, 0))'],
        ['#ffffff00', 'foo(rgba(255, 255, 255, 0))'],
        ['#ff0000ff', 'foo(red)'],
        ['#00ffffff', 'foo(aqua)'],
        ['#000000ff', 'foo(black)'],
        ['#123f', 'foo(#112233)'],
        ['  #123456ff  ', 'foo(#123456)'],
    ]);

    it(
        'retains literal color semantics in nested lists without changing display output',
        function () {
            $color      = new SassColor(
                'rgb',
                [255.0, 0.0, 0.0],
                representation: '#ff0000ff',
            );
            $arguments  = [
                new SassList(
                    [
                        $color,
                        SassNull::instance(),
                        new SassString('null'),
                    ],
                    'comma',
                    true,
                ),
            ];
            $serializer = new ValueSerializer();
            $builder    = new CssFunctionResultBuilder($serializer);

            expect($builder->build('foo', $arguments)->value)->toBe('foo([red, null])')
                ->and($serializer->serialize(new SassCssFunction('foo', [$color])))->toBe(
                    'foo(rgba(255, 0, 0, 1))',
                )
                ->and($builder->build('foo', [$color])->value)->toBe('foo(red)');
        },
    );

    it('rejects invalid color hints before serialization', function (SassColor $color) {
        expect(fn() => (new CssFunctionResultBuilder())->build('foo', [new SassList([$color])]))
            ->toThrow(LogicException::class, 'Canonical CSS argument is not prepared:');
    })->with([
        'incomplete function'         => [fn() => new SassColor(
            'rgb',
            [
                1.0,
                2.0,
                3.0,
            ],
            representation: 'rgb(1 2 3',
        )],
        'missing opening parenthesis' => [fn() => new SassColor(
            'rgb',
            [
                1.0,
                2.0,
                3.0,
            ],
            representation: 'rgb 1 2 3)',
        )],
        'invalid hex'                 => [fn() => new SassColor(
            'rgb',
            [
                1.0,
                2.0,
                3.0,
            ],
            representation: '#zzzzzz',
        )],
        'invalid name'                => [fn() => new SassColor(
            'rgb',
            [
                1.0,
                2.0,
                3.0,
            ],
            representation: 'never-a-color',
        )],
    ]);

    it('validates the whole argument tree before calling the atomic serializer', function () {
        $serializer = new class implements ValueSerializerInterface {
            public array $calls = [];

            public function serialize(SassValue $value, Style $style = Style::EXPANDED): string
            {
                $this->calls[] = [$value, $style];

                return 'atomic';
            }

            public function serializeCalculationOperand(
                SassNumber $number,
                Style $style = Style::EXPANDED,
                bool $canonicalArgument = false,
            ): string {
                throw new LogicException('Calculation operands must not be serialized.');
            }
        };

        $builder = new CssFunctionResultBuilder($serializer);
        $number  = new SassNumber(0.5);
        $string  = new SassString('a');

        expect(fn() => $builder->build('foo', [
            $number,
            new SassList([new SassMap([])]),
            new SassMap([]),
        ]), )
            ->toThrow(InvalidCssValueException::class)
            ->and($serializer->calls)->toBe([])
            ->and($builder->build(
                'foo',
                [new SassList([$number, $string]), SassNull::instance()],
            )->value, )->toBe('foo(atomic atomic, )')
            ->and($serializer->calls)->toBe(
                [[$number, Style::EXPANDED], [$string, Style::EXPANDED]],
            );
    });
});
