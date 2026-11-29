<?php

declare(strict_types=1);

use Bugo\SCSS\Output\CssFunctionResultBuilder;
use Bugo\SCSS\Output\ValueSerializer;
use Bugo\SCSS\Values\EqualityProfile;
use Bugo\SCSS\Values\SassCssFunction;
use Bugo\SCSS\Values\SassList;
use Bugo\SCSS\Values\SassMap;
use Bugo\SCSS\Values\SassNull;
use Bugo\SCSS\Values\SassNumber;
use Bugo\SCSS\Values\SassSlashOperator;
use Bugo\SCSS\Values\SassString;
use Bugo\SCSS\Values\SassValue;
use Bugo\SCSS\Values\StringConcatenation;
use Bugo\SCSS\Values\ValueEquality;

describe('Prepared CSS result operations', function () {
    it(
        'uses string operations and equality without comparing structural arguments',
        function (
            SassValue $inputLeft,
            SassValue $inputRight,
            bool $expected,
            array $operations,
        ) {
            $builder = new CssFunctionResultBuilder();
            $prepare = static fn(SassValue $value): SassValue => $value instanceof SassCssFunction ? $builder->build(
                $value->name,
                $value->arguments,
            ) : $value;
            $before  = serialize([$inputLeft, $inputRight]);
            $left    = $prepare($inputLeft);
            $right   = $prepare($inputRight);

            foreach (EqualityProfile::cases() as $profile) {
                expect(ValueEquality::equals($left, $right, $profile))->toBe($expected)
                    ->and(ValueEquality::equals($right, $left, $profile))->toBe($expected);
            }

            $map        = new SassMap([['key' => $left, 'value' => new SassNumber(1)]]);
            $concat     = new StringConcatenation();
            $serializer = new ValueSerializer();

            expect($left)->toBeInstanceOf(SassString::class);
            /** @var SassString $left */
            expect($map->hasKey($right))->toBe($expected)
                ->and((new SassList([$left]))->indexOf($right) !== null)->toBe($expected)
                ->and($serializer->serialize($concat->apply(
                    $left,
                    '+',
                    new SassString('tail', true),
                ), ), )->toBe($operations[0])
                ->and($serializer->serialize($concat->apply(
                    new SassString('head', true),
                    '+',
                    $left,
                ), ), )->toBe($operations[1])
                ->and($serializer->serialize($concat->apply(
                    $left,
                    '-',
                    new SassString('tail', true),
                ), ), )->toBe($operations[2])
                ->and($left->length())->toBe($operations[3])
                ->and($left->quoted)->toBeFalse()
                ->and(serialize([$inputLeft, $inputRight]))->toBe($before);
        },
    )->with([
        '0: ready CSS foo' => [fn() => new SassCssFunction('foo', [
            new SassNumber(1, 'in'),
        ]), fn() => new SassCssFunction(
            'foo',
            [new SassNumber(96, 'px')],
        ), false, ['foo(1in)tail', '"headfoo(1in)"', 'foo(1in)-"tail"', 8]],
        '1: ready CSS foo' => [fn() => new SassCssFunction('foo', [
            new SassString('a', true),
        ]), fn() => new SassCssFunction(
            'foo',
            [new SassString('a')],
        ), false, ['foo("a")tail', '\'headfoo("a")\'', 'foo("a")-"tail"', 8]],
        '2: ready CSS foo' => [fn() => new SassCssFunction('foo', [
            SassNull::instance(),
        ]), fn() => new SassCssFunction(
            'foo',
            [],
        ), true, ['foo()tail', '"headfoo()"', 'foo()-"tail"', 5]],
        '3: ready CSS foo' => [fn() => new SassCssFunction('foo', [
            new SassNumber(-1.0 * 0.0, null),
        ]), fn() => new SassCssFunction(
            'foo',
            [new SassNumber(0, null)],
        ), false, ['foo(-0)tail', '"headfoo(-0)"', 'foo(-0)-"tail"', 7]],
        '4: ready CSS foo' => [fn() => new SassCssFunction('foo', [
            new SassString(' A '),
        ]), fn() => new SassCssFunction(
            'foo',
            [new SassString('a')],
        ), false, ['foo( A )tail', '"headfoo( A )"', 'foo( A )-"tail"', 8]],
        '5: ready CSS foo' => [fn() => new SassCssFunction('foo', [
            new SassNumber(NAN, null),
        ]), fn() => new SassCssFunction('foo', [new SassNumber(NAN, null)]), true, [
            'foo(calc(NaN))tail',
            '"headfoo(calc(NaN))"',
            'foo(calc(NaN))-"tail"',
            14,
        ]],
        '6: ready CSS foo' => [fn() => new SassCssFunction('foo', [
            new SassList(
                [
                    new SassString('a'),
                    new SassSlashOperator(),
                    new SassString('b'),
                ],
                'space',
                false,
            ),
        ]), fn() => new SassCssFunction(
            'foo',
            [new SassList(
                [new SassString('a'), new SassString('b')],
                'slash',
                false,
            )],
        ), false, ['foo(a/b)tail', '"headfoo(a/b)"', 'foo(a/b)-"tail"', 8]],
        '7: ready CSS Foo' => [fn() => new SassCssFunction('Foo', [
            new SassNumber(1, 'in'),
        ]), fn() => new SassCssFunction(
            'Foo',
            [new SassNumber(96, 'px')],
        ), false, ['Foo(1in)tail', '"headFoo(1in)"', 'Foo(1in)-"tail"', 8]],
        '8: ready CSS Foo' => [fn() => new SassCssFunction('Foo', [
            new SassString('a', true),
        ]), fn() => new SassCssFunction(
            'Foo',
            [new SassString('a')],
        ), false, ['Foo("a")tail', '\'headFoo("a")\'', 'Foo("a")-"tail"', 8]],
        '9: ready CSS Foo' => [fn() => new SassCssFunction('Foo', [
            SassNull::instance(),
        ]), fn() => new SassCssFunction(
            'Foo',
            [],
        ), true, ['Foo()tail', '"headFoo()"', 'Foo()-"tail"', 5]],
        '10: ready CSS Foo' => [fn() => new SassCssFunction('Foo', [
            new SassNumber(-1.0 * 0.0, null),
        ]), fn() => new SassCssFunction(
            'Foo',
            [new SassNumber(0, null)],
        ), false, ['Foo(-0)tail', '"headFoo(-0)"', 'Foo(-0)-"tail"', 7]],
        '11: ready CSS Foo' => [fn() => new SassCssFunction('Foo', [
            new SassString(' A '),
        ]), fn() => new SassCssFunction(
            'Foo',
            [new SassString('a')],
        ), false, ['Foo( A )tail', '"headFoo( A )"', 'Foo( A )-"tail"', 8]],
        '12: ready CSS Foo' => [fn() => new SassCssFunction('Foo', [
            new SassNumber(NAN, null),
        ]), fn() => new SassCssFunction('Foo', [new SassNumber(NAN, null)]), true, [
            'Foo(calc(NaN))tail',
            '"headFoo(calc(NaN))"',
            'Foo(calc(NaN))-"tail"',
            14,
        ]],
        '13: ready CSS Foo' => [fn() => new SassCssFunction('Foo', [
            new SassList(
                [
                    new SassString('a'),
                    new SassSlashOperator(),
                    new SassString('b'),
                ],
                'space',
                false,
            ),
        ]), fn() => new SassCssFunction(
            'Foo',
            [new SassList(
                [new SassString('a'), new SassString('b')],
                'slash',
                false,
            )],
        ), false, ['Foo(a/b)tail', '"headFoo(a/b)"', 'Foo(a/b)-"tail"', 8]],
        '14: ready CSS calc' => [fn() => new SassCssFunction('calc', [
            new SassNumber(1, 'in'),
        ]), fn() => new SassCssFunction(
            'calc',
            [new SassNumber(96, 'px')],
        ), false, ['calc(1in)tail', '"headcalc(1in)"', 'calc(1in)-"tail"', 9]],
        '15: ready CSS calc' => [fn() => new SassCssFunction('calc', [
            new SassString('a', true),
        ]), fn() => new SassCssFunction(
            'calc',
            [new SassString('a')],
        ), false, ['calc("a")tail', '\'headcalc("a")\'', 'calc("a")-"tail"', 9]],
        '16: ready CSS calc' => [fn() => new SassCssFunction('calc', [
            SassNull::instance(),
        ]), fn() => new SassCssFunction(
            'calc',
            [],
        ), true, ['calc()tail', '"headcalc()"', 'calc()-"tail"', 6]],
        '17: ready CSS calc' => [fn() => new SassCssFunction('calc', [
            new SassNumber(-1.0 * 0.0, null),
        ]), fn() => new SassCssFunction(
            'calc',
            [new SassNumber(0, null)],
        ), false, ['calc(-0)tail', '"headcalc(-0)"', 'calc(-0)-"tail"', 8]],
        '18: ready CSS calc' => [fn() => new SassCssFunction('calc', [
            new SassString(' A '),
        ]), fn() => new SassCssFunction(
            'calc',
            [new SassString('a')],
        ), false, ['calc( A )tail', '"headcalc( A )"', 'calc( A )-"tail"', 9]],
        '19: ready CSS calc' => [fn() => new SassCssFunction('calc', [
            new SassNumber(NAN, null),
        ]), fn() => new SassCssFunction('calc', [new SassNumber(NAN, null)]), true, [
            'calc(calc(NaN))tail',
            '"headcalc(calc(NaN))"',
            'calc(calc(NaN))-"tail"',
            15,
        ]],
        '20: ready CSS calc' => [fn() => new SassCssFunction('calc', [
            new SassList(
                [
                    new SassString('a'),
                    new SassSlashOperator(),
                    new SassString('b'),
                ],
                'space',
                false,
            ),
        ]), fn() => new SassCssFunction(
            'calc',
            [new SassList(
                [new SassString('a'), new SassString('b')],
                'slash',
                false,
            )],
        ), false, ['calc(a/b)tail', '"headcalc(a/b)"', 'calc(a/b)-"tail"', 9]],
        '21: ready CSS MIN' => [fn() => new SassCssFunction('MIN', [
            new SassNumber(1, 'in'),
        ]), fn() => new SassCssFunction(
            'MIN',
            [new SassNumber(96, 'px')],
        ), false, ['MIN(1in)tail', '"headMIN(1in)"', 'MIN(1in)-"tail"', 8]],
        '22: ready CSS MIN' => [fn() => new SassCssFunction('MIN', [
            new SassString('a', true),
        ]), fn() => new SassCssFunction(
            'MIN',
            [new SassString('a')],
        ), false, ['MIN("a")tail', '\'headMIN("a")\'', 'MIN("a")-"tail"', 8]],
        '23: ready CSS MIN' => [fn() => new SassCssFunction('MIN', [
            SassNull::instance(),
        ]), fn() => new SassCssFunction(
            'MIN',
            [],
        ), true, ['MIN()tail', '"headMIN()"', 'MIN()-"tail"', 5]],
        '24: ready CSS MIN' => [fn() => new SassCssFunction('MIN', [
            new SassNumber(-1.0 * 0.0, null),
        ]), fn() => new SassCssFunction(
            'MIN',
            [new SassNumber(0, null)],
        ), false, ['MIN(-0)tail', '"headMIN(-0)"', 'MIN(-0)-"tail"', 7]],
        '25: ready CSS MIN' => [fn() => new SassCssFunction('MIN', [
            new SassString(' A '),
        ]), fn() => new SassCssFunction(
            'MIN',
            [new SassString('a')],
        ), false, ['MIN( A )tail', '"headMIN( A )"', 'MIN( A )-"tail"', 8]],
        '26: ready CSS MIN' => [fn() => new SassCssFunction('MIN', [
            new SassNumber(NAN, null),
        ]), fn() => new SassCssFunction('MIN', [new SassNumber(NAN, null)]), true, [
            'MIN(calc(NaN))tail',
            '"headMIN(calc(NaN))"',
            'MIN(calc(NaN))-"tail"',
            14,
        ]],
        '27: ready CSS MIN' => [fn() => new SassCssFunction('MIN', [
            new SassList(
                [
                    new SassString('a'),
                    new SassSlashOperator(),
                    new SassString('b'),
                ],
                'space',
                false,
            ),
        ]), fn() => new SassCssFunction(
            'MIN',
            [new SassList(
                [new SassString('a'), new SassString('b')],
                'slash',
                false,
            )],
        ), false, ['MIN(a/b)tail', '"headMIN(a/b)"', 'MIN(a/b)-"tail"', 8]],
        '28: ready CSS color' => [fn() => new SassCssFunction('color', [
            new SassNumber(1, 'in'),
        ]), fn() => new SassCssFunction(
            'color',
            [new SassNumber(96, 'px')],
        ), false, ['color(1in)tail', '"headcolor(1in)"', 'color(1in)-"tail"', 10]],
        '29: ready CSS color' => [fn() => new SassCssFunction('color', [
            new SassString('a', true),
        ]), fn() => new SassCssFunction(
            'color',
            [new SassString('a')],
        ), false, ['color("a")tail', '\'headcolor("a")\'', 'color("a")-"tail"', 10]],
        '30: ready CSS color' => [fn() => new SassCssFunction('color', [
            SassNull::instance(),
        ]), fn() => new SassCssFunction(
            'color',
            [],
        ), true, ['color()tail', '"headcolor()"', 'color()-"tail"', 7]],
        '31: ready CSS color' => [fn() => new SassCssFunction('color', [
            new SassNumber(-1.0 * 0.0, null),
        ]), fn() => new SassCssFunction(
            'color',
            [new SassNumber(0, null)],
        ), false, ['color(-0)tail', '"headcolor(-0)"', 'color(-0)-"tail"', 9]],
        '32: ready CSS color' => [fn() => new SassCssFunction('color', [
            new SassString(' A '),
        ]), fn() => new SassCssFunction(
            'color',
            [new SassString('a')],
        ), false, ['color( A )tail', '"headcolor( A )"', 'color( A )-"tail"', 10]],
        '33: ready CSS color' => [fn() => new SassCssFunction('color', [
            new SassNumber(NAN, null),
        ]), fn() => new SassCssFunction('color', [new SassNumber(NAN, null)]), true, [
            'color(calc(NaN))tail',
            '"headcolor(calc(NaN))"',
            'color(calc(NaN))-"tail"',
            16,
        ]],
        '34: ready CSS color' => [fn() => new SassCssFunction('color', [
            new SassList(
                [
                    new SassString('a'),
                    new SassSlashOperator(),
                    new SassString('b'),
                ],
                'space',
                false,
            ),
        ]), fn() => new SassCssFunction(
            'color',
            [new SassList(
                [new SassString('a'), new SassString('b')],
                'slash',
                false,
            )],
        ), false, ['color(a/b)tail', '"headcolor(a/b)"', 'color(a/b)-"tail"', 10]],
        '35: ready CSS lab' => [fn() => new SassCssFunction('lab', [
            new SassNumber(1, 'in'),
        ]), fn() => new SassCssFunction(
            'lab',
            [new SassNumber(96, 'px')],
        ), false, ['lab(1in)tail', '"headlab(1in)"', 'lab(1in)-"tail"', 8]],
        '36: ready CSS lab' => [fn() => new SassCssFunction('lab', [
            new SassString('a', true),
        ]), fn() => new SassCssFunction(
            'lab',
            [new SassString('a')],
        ), false, ['lab("a")tail', '\'headlab("a")\'', 'lab("a")-"tail"', 8]],
        '37: ready CSS lab' => [fn() => new SassCssFunction('lab', [
            SassNull::instance(),
        ]), fn() => new SassCssFunction(
            'lab',
            [],
        ), true, ['lab()tail', '"headlab()"', 'lab()-"tail"', 5]],
        '38: ready CSS lab' => [fn() => new SassCssFunction('lab', [
            new SassNumber(-1.0 * 0.0, null),
        ]), fn() => new SassCssFunction(
            'lab',
            [new SassNumber(0, null)],
        ), false, ['lab(-0)tail', '"headlab(-0)"', 'lab(-0)-"tail"', 7]],
        '39: ready CSS lab' => [fn() => new SassCssFunction('lab', [
            new SassString(' A '),
        ]), fn() => new SassCssFunction(
            'lab',
            [new SassString('a')],
        ), false, ['lab( A )tail', '"headlab( A )"', 'lab( A )-"tail"', 8]],
        '40: ready CSS lab' => [fn() => new SassCssFunction('lab', [
            new SassNumber(NAN, null),
        ]), fn() => new SassCssFunction('lab', [new SassNumber(NAN, null)]), true, [
            'lab(calc(NaN))tail',
            '"headlab(calc(NaN))"',
            'lab(calc(NaN))-"tail"',
            14,
        ]],
        '41: ready CSS lab' => [fn() => new SassCssFunction('lab', [
            new SassList(
                [
                    new SassString('a'),
                    new SassSlashOperator(),
                    new SassString('b'),
                ],
                'space',
                false,
            ),
        ]), fn() => new SassCssFunction(
            'lab',
            [new SassList(
                [new SassString('a'), new SassString('b')],
                'slash',
                false,
            )],
        ), false, ['lab(a/b)tail', '"headlab(a/b)"', 'lab(a/b)-"tail"', 8]],
        '42: ready CSS url' => [fn() => new SassCssFunction('url', [
            new SassNumber(1, 'in'),
        ]), fn() => new SassCssFunction(
            'url',
            [new SassNumber(96, 'px')],
        ), false, ['url(1in)tail', '"headurl(1in)"', 'url(1in)-"tail"', 8]],
        '43: ready CSS url' => [fn() => new SassCssFunction('url', [
            new SassString('a', true),
        ]), fn() => new SassCssFunction(
            'url',
            [new SassString('a')],
        ), false, ['url("a")tail', '\'headurl("a")\'', 'url("a")-"tail"', 8]],
        '44: ready CSS url' => [fn() => new SassCssFunction('url', [
            SassNull::instance(),
        ]), fn() => new SassCssFunction(
            'url',
            [],
        ), true, ['url()tail', '"headurl()"', 'url()-"tail"', 5]],
        '45: ready CSS url' => [fn() => new SassCssFunction('url', [
            new SassNumber(-1.0 * 0.0, null),
        ]), fn() => new SassCssFunction(
            'url',
            [new SassNumber(0, null)],
        ), false, ['url(-0)tail', '"headurl(-0)"', 'url(-0)-"tail"', 7]],
        '46: ready CSS url' => [fn() => new SassCssFunction('url', [
            new SassString(' A '),
        ]), fn() => new SassCssFunction(
            'url',
            [new SassString('a')],
        ), false, ['url( A )tail', '"headurl( A )"', 'url( A )-"tail"', 8]],
        '47: ready CSS url' => [fn() => new SassCssFunction('url', [
            new SassNumber(NAN, null),
        ]), fn() => new SassCssFunction('url', [new SassNumber(NAN, null)]), true, [
            'url(calc(NaN))tail',
            '"headurl(calc(NaN))"',
            'url(calc(NaN))-"tail"',
            14,
        ]],
        '48: ready CSS url' => [fn() => new SassCssFunction('url', [
            new SassList(
                [
                    new SassString('a'),
                    new SassSlashOperator(),
                    new SassString('b'),
                ],
                'space',
                false,
            ),
        ]), fn() => new SassCssFunction(
            'url',
            [new SassList(
                [new SassString('a'), new SassString('b')],
                'slash',
                false,
            )],
        ), false, ['url(a/b)tail', '"headurl(a/b)"', 'url(a/b)-"tail"', 8]],
        '49: ready CSS 😀' => [fn() => new SassCssFunction('😀', [
            new SassNumber(1, 'in'),
        ]), fn() => new SassCssFunction(
            '😀',
            [new SassNumber(96, 'px')],
        ), false, ['😀(1in)tail', '"head😀(1in)"', '😀(1in)-"tail"', 6]],
        '50: ready CSS 😀' => [fn() => new SassCssFunction('😀', [
            new SassString('a', true),
        ]), fn() => new SassCssFunction(
            '😀',
            [new SassString('a')],
        ), false, ['😀("a")tail', '\'head😀("a")\'', '😀("a")-"tail"', 6]],
        '51: ready CSS 😀' => [fn() => new SassCssFunction('😀', [
            SassNull::instance(),
        ]), fn() => new SassCssFunction(
            '😀',
            [],
        ), true, ['😀()tail', '"head😀()"', '😀()-"tail"', 3]],
        '52: ready CSS 😀' => [fn() => new SassCssFunction('😀', [
            new SassNumber(-1.0 * 0.0, null),
        ]), fn() => new SassCssFunction(
            '😀',
            [new SassNumber(0, null)],
        ), false, ['😀(-0)tail', '"head😀(-0)"', '😀(-0)-"tail"', 5]],
        '53: ready CSS 😀' => [fn() => new SassCssFunction('😀', [
            new SassString(' A '),
        ]), fn() => new SassCssFunction(
            '😀',
            [new SassString('a')],
        ), false, ['😀( A )tail', '"head😀( A )"', '😀( A )-"tail"', 6]],
        '54: ready CSS 😀' => [fn() => new SassCssFunction('😀', [
            new SassNumber(NAN, null),
        ]), fn() => new SassCssFunction('😀', [new SassNumber(NAN, null)]), true, [
            '😀(calc(NaN))tail',
            '"head😀(calc(NaN))"',
            '😀(calc(NaN))-"tail"',
            12,
        ]],
        '55: ready CSS 😀' => [fn() => new SassCssFunction('😀', [
            new SassList(
                [
                    new SassString('a'),
                    new SassSlashOperator(),
                    new SassString('b'),
                ],
                'space',
                false,
            ),
        ]), fn() => new SassCssFunction(
            '😀',
            [new SassList(
                [new SassString('a'), new SassString('b')],
                'slash',
                false,
            )],
        ), false, ['😀(a/b)tail', '"head😀(a/b)"', '😀(a/b)-"tail"', 6]],
        '56: result string identity' => [fn() => new SassCssFunction('foo', [
            new SassNumber(1, null),
        ]), fn() => new SassString(
            'foo(1)',
            true,
        ), true, ['foo(1)tail', '"headfoo(1)"', 'foo(1)-"tail"', 6]],
        '57: result string identity' => [fn() => new SassCssFunction(
            'foo',
            [],
        ), fn() => new SassString('foo()'), true, [
            'foo()tail',
            '"headfoo()"',
            'foo()-"tail"',
            5,
        ]],
        '58: result string identity' => [fn() => new SassCssFunction('foo', [
            new SassCssFunction('bar', [new SassNumber(1, 'in')]),
        ]), fn() => new SassCssFunction(
            'foo',
            [new SassCssFunction('bar', [new SassNumber(96, 'px')])],
        ), false, [
            'foo(bar(1in))tail',
            '"headfoo(bar(1in))"',
            'foo(bar(1in))-"tail"',
            13,
        ]],
    ]);

    it('keeps construction independent of structural CSS equality', function () {
        $call  = new SassCssFunction('foo', [new SassNumber(1)]);
        $ready = (new CssFunctionResultBuilder())->build($call->name, $call->arguments);

        expect(ValueEquality::equals($call, $ready, EqualityProfile::Comparison))->toBeFalse()
            ->and(ValueEquality::equals(
                $ready,
                new SassString(
                    'foo(1)',
                    true,
                ),
                EqualityProfile::Comparison,
            ), )->toBeTrue();
    });
});
