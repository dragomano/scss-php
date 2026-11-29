<?php

declare(strict_types=1);

use Bugo\SCSS\Values\CalculationOperator;
use Bugo\SCSS\Values\EqualityProfile;
use Bugo\SCSS\Values\SassArgumentList;
use Bugo\SCSS\Values\SassBoolean;
use Bugo\SCSS\Values\SassCalculationGroup;
use Bugo\SCSS\Values\SassCalculationOperation;
use Bugo\SCSS\Values\SassCalculationSequence;
use Bugo\SCSS\Values\SassCssFunction;
use Bugo\SCSS\Values\SassList;
use Bugo\SCSS\Values\SassMap;
use Bugo\SCSS\Values\SassNull;
use Bugo\SCSS\Values\SassNumber;
use Bugo\SCSS\Values\SassSlashOperator;
use Bugo\SCSS\Values\SassString;
use Bugo\SCSS\Values\SassValue;
use Bugo\SCSS\Values\ValueEquality;

describe(ValueEquality::class, function () {
    it(
        'preserves the comparison map-key and list-index profiles',
        function (SassValue $left, SassValue $right, array $expected) {
            foreach (EqualityProfile::cases() as $index => $profile) {
                expect(ValueEquality::equals($left, $right, $profile))->toBe($expected[$index]);
            }
        },
    )->with([
        'booleans'                     => [fn() => SassBoolean::fromBool(
            true,
        ), fn() => SassBoolean::fromBool(
            true,
        ), [
            true,
            true,
            true,
        ]],
        'different booleans'           => [fn() => SassBoolean::fromBool(
            false,
        ), fn() => SassBoolean::fromBool(
            true,
        ), [
            false,
            false,
            false,
        ]],
        'nulls'                        => [fn() => SassNull::instance(), fn() => SassNull::instance(), [
            true,
            true,
            true,
        ]],
        'null text'                    => [fn() => SassNull::instance(), new SassString(
            'null',
        ), [
            false,
            false,
            false,
        ]],
        'false text'                   => [fn() => SassBoolean::fromBool(false), new SassString(
            'false',
        ), [
            false,
            false,
            false,
        ]],
        'numeric text'                 => [
            new SassNumber(1),
            new SassString('1'),
            [false, false, false],
        ],
        'quoting'                      => [
            new SassString('a', true),
            new SassString('a'),
            [true, true, true],
        ],
        'case and whitespace'          => [
            new SassString(' A ', true),
            new SassString('a'),
            [false, false, false],
        ],
        'case'                         => [
            new SassString('A'),
            new SassString('a'),
            [false, false, false],
        ],
        'leading whitespace'           => [
            new SassString(' a'),
            new SassString('a'),
            [false, false, false],
        ],
        'trailing whitespace'          => [
            new SassString('a '),
            new SassString('a'),
            [false, false, false],
        ],
        'internal whitespace'          => [
            new SassString('a  b'),
            new SassString('a b'),
            [false, false, false],
        ],
        'unicode case'                 => [
            new SassString('😀A'),
            new SassString('😀a'),
            [false, false, false],
        ],
        'unicode normalization'        => [
            new SassString('é'),
            new SassString("e\u{0301}"),
            [false, false, false],
        ],
        'different strings'            => [
            new SassString('a'),
            new SassString('b'),
            [false, false, false],
        ],
        'int and float'                => [
            new SassNumber(1),
            new SassNumber(1.0),
            [true, true, true],
        ],
        'precision'                    => [
            new SassNumber(1.0000000000001),
            new SassNumber(1),
            [true, false, false],
        ],
        'converted units'              => [
            new SassNumber(1, 'in'),
            new SassNumber(96, 'px'),
            [true, false, true],
        ],
        'incompatible units'           => [
            new SassNumber(1, 'px'),
            new SassNumber(1, 's'),
            [false, false, false],
        ],
        'missing unit'                 => [
            new SassNumber(1),
            new SassNumber(1, 'px'),
            [false, false, false],
        ],
        'missing unit on right'        => [
            new SassNumber(1, 'px'),
            new SassNumber(1),
            [false, false, false],
        ],
        'empty unit'                   => [
            new SassNumber(1),
            new SassNumber(1, ''),
            [false, false, false],
        ],
        'infinity'                     => [
            new SassNumber(INF),
            new SassNumber(INF),
            [true, true, true],
        ],
        'negative infinity'            => [
            new SassNumber(-INF),
            new SassNumber(-INF),
            [true, true, true],
        ],
        'converted infinity'           => [
            new SassNumber(INF, 'in'),
            new SassNumber(INF, 'px'),
            [true, false, true],
        ],
        'opposite infinities'          => [
            new SassNumber(-INF),
            new SassNumber(INF),
            [false, false, false],
        ],
        'nan'                          => [
            new SassNumber(NAN),
            new SassNumber(NAN),
            [false, false, false],
        ],
        'signed zero'                  => [
            new SassNumber(fdiv(0.0, -1.0)),
            new SassNumber(fdiv(0.0, 1.0)),
            [true, true, true],
        ],
        'single separator'             => [
            new SassList([new SassString('a')], 'space'),
            new SassList([new SassString('a')], 'comma'),
            [false, true, true],
        ],
        'empty separator'              => [
            new SassList([], 'space'),
            new SassList([], 'comma'),
            [false, true, true],
        ],
        'multiple separator'           => [
            new SassList([new SassNumber(1), new SassNumber(2)], 'space'),
            new SassList([new SassNumber(1), new SassNumber(2)], 'comma'),
            [false, false, false],
        ],
        'brackets'                     => [
            new SassList(
                [],
                'space',
                true,
            ),
            new SassList(),
            [false, false, false],
        ],
        'list length'                  => [
            new SassList([new SassNumber(1)]),
            new SassList(),
            [false, false, false],
        ],
        'list mismatch'                => [
            new SassList([new SassNumber(1)]),
            new SassList([new SassNumber(2)]),
            [false, false, false],
        ],
        'nested unit conversion'       => [
            new SassList([new SassNumber(1, 'in')]),
            new SassList([new SassNumber(96, 'px')]),
            [true, false, false],
        ],
        'empty maps'                   => [
            new SassMap([]),
            new SassMap([]),
            [true, true, true],
        ],
        'empty map and list'           => [new SassMap([]), new SassList(), [true, true, true]],
        'empty bracketed list and map' => [
            new SassList(
                [],
                'slash',
                true,
            ),
            new SassMap([]),
            [true, true, true],
        ],
        'nonempty list and empty map'  => [
            new SassList([new SassNumber(1)]),
            new SassMap([]),
            [false, false, false],
        ],
        'nonempty map and empty list'  => [new SassMap([['key' => new SassString(
            'a',
        ), 'value' => new SassNumber(
            1,
        )]]), new SassList(), [
            false,
            false,
            false,
        ]],
        'arglist keywords excluded'    => [fn() => new SassArgumentList([
            new SassNumber(1),
        ], keywords: ['a' => new SassNumber(2)]), fn() => new SassArgumentList([
            new SassNumber(1),
        ], keywords: ['b' => new SassNumber(3)]), [true, true, true]],
        'arglist differing contents'   => [fn() => new SassArgumentList([
            new SassNumber(1),
        ]), fn() => new SassArgumentList([new SassNumber(2)]), [false, false, false]],
        'map length'                   => [new SassMap([['key' => new SassString(
            'a',
        ), 'value' => new SassNumber(
            1,
        )]]), new SassMap(
            [

            ],
        ), [
            false,
            false,
            false,
        ]],
        'map keys'                     => [new SassMap([['key' => new SassString(
            'a',
        ), 'value' => new SassNumber(
            1,
        )]]), new SassMap([['key' => new SassString(
            'b',
        ), 'value' => new SassNumber(
            1,
        )]]), [
            false,
            false,
            false,
        ]],
        'map values'                   => [new SassMap([['key' => new SassString(
            'a',
        ), 'value' => new SassNumber(
            1,
        )]]), new SassMap([['key' => new SassString(
            'a',
        ), 'value' => new SassNumber(
            2,
        )]]), [
            false,
            false,
            false,
        ]],
        'string map key case'          => [new SassMap([['key' => new SassString(
            'A',
        ), 'value' => new SassNumber(
            1,
        )]]), new SassMap([['key' => new SassString(
            'a',
        ), 'value' => new SassNumber(
            1,
        )]]), [
            false,
            false,
            false,
        ]],
        'nested string case'           => [new SassList([new SassMap([['key' => new SassString(
            'key',
        ), 'value' => new SassString(
            'A',
        )]])]), new SassList([new SassMap([['key' => new SassString(
            'key',
        ), 'value' => new SassString(
            'a',
        )]])]), [
            false,
            false,
            false,
        ]],
        'map identity'                 => [new SassMap([['key' => new SassString(
            'a',
        ), 'value' => new SassNumber(
            1,
        )]]), new SassMap([['key' => new SassString(
            'a',
            true,
        ), 'value' => new SassNumber(1.0)]]), [true, true, true]],
        'map order'                    => [
            new SassMap([['key' => new SassString('a'), 'value' => new SassNumber(
                1,
            )], ['key' => new SassString(
                'b',
            ), 'value' => new SassNumber(
                2,
            )]]),
            new SassMap([['key' => new SassString('b'), 'value' => new SassNumber(
                2,
            )], ['key' => new SassString(
                'a',
            ), 'value' => new SassNumber(
                1,
            )]]),
            [true, false, false],
        ],
    ]);

    it(
        'compares ready CSS function names and their nested arguments in each profile',
        function (EqualityProfile $profile) {
            $left = new SassCssFunction('custom', [new SassList([new SassNumber(1, 'px')])]);
            $same = new SassCssFunction('custom', [new SassList([new SassNumber(1, 'px')])]);
            $differentValue = new SassCssFunction('custom', [
                new SassList([new SassNumber(2, 'px')]),
            ]);
            $differentName = new SassCssFunction('other', $left->arguments);

            expect(ValueEquality::equals($left, $same, $profile))->toBeTrue()
                ->and(ValueEquality::equals($left, $differentValue, $profile))->toBeFalse()
                ->and(ValueEquality::equals($left, $differentName, $profile))->toBeFalse();
        },
    )->with(EqualityProfile::cases());

    it(
        'does not guess equality from incomplete semantic metadata',
        function (SassValue $value) {
            expect(fn() => ValueEquality::equals($value, $value, EqualityProfile::Comparison))
                ->toThrow(LogicException::class, 'Unsupported Sass equality value:')
                ->and(fn() => ValueEquality::equals(
                    new SassString('name'),
                    $value,
                    EqualityProfile::MapKey,
                ), )
                ->toThrow(LogicException::class, 'Unsupported Sass equality value:');
        },
    )->with([
        'calculation operation' => [
            new SassCalculationOperation(
                CalculationOperator::Add,
                new SassNumber(1),
                new SassNumber(2),
            ),
        ],
        'calculation group'     => [new SassCalculationGroup(new SassNumber(1))],
        'calculation sequence'  => [new SassCalculationSequence()],
        'calculation operator'  => [CalculationOperator::Add],
        'slash token'           => [new SassSlashOperator()],
        'unknown'               => [new class implements SassValue {}],
    ]);
});
