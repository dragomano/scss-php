<?php

declare(strict_types=1);

use Bugo\SCSS\Output\ValueInspector;
use Bugo\SCSS\Values\CalculationOperator;
use Bugo\SCSS\Values\NumberArithmetic;
use Bugo\SCSS\Values\SassArgumentList;
use Bugo\SCSS\Values\SassBoolean;
use Bugo\SCSS\Values\SassCalculation;
use Bugo\SCSS\Values\SassCalculationOperation;
use Bugo\SCSS\Values\SassColor;
use Bugo\SCSS\Values\SassFunctionRef;
use Bugo\SCSS\Values\SassList;
use Bugo\SCSS\Values\SassMap;
use Bugo\SCSS\Values\SassMixin;
use Bugo\SCSS\Values\SassModule;
use Bugo\SCSS\Values\SassNull;
use Bugo\SCSS\Values\SassNumber;
use Bugo\SCSS\Values\SassString;

describe('Ready value inspection oracle', function () {
    it(
        'preserves Sass inspection text without computing or changing values',
        function (Closure $create, string $expected) {
            $value = $create();

            expect((new ValueInspector())->inspect($value))->toBe($expected);
        },
    )->with([
        'atom-0'               => [fn() => new SassNumber(1, 'px'), '1px'],
        'atom-1'               => [fn() => SassNull::instance(), 'null'],
        'atom-2'               => [fn() => new SassString('null', true), '"null"'],
        'atom-3'               => [fn() => SassBoolean::fromBool(true), 'true'],
        'atom-4'               => [fn() => new SassString('a b', true), '"a b"'],
        'atom-5'               => [fn() => new SassString('a b'), 'a b'],
        'string-6'             => [fn() => new SassString(''), ''],
        'string-7'             => [fn() => new SassString('', true), '""'],
        'string-8'             => [fn() => new SassString('a'), 'a'],
        'string-9'             => [fn() => new SassString('a', true), '"a"'],
        'string-10'            => [fn() => new SassString('a b'), 'a b'],
        'string-11'            => [fn() => new SassString('a b', true), '"a b"'],
        'string-12'            => [fn() => new SassString(' x '), ' x '],
        'string-13'            => [fn() => new SassString(' x ', true), '" x "'],
        'string-14'            => [fn() => new SassString('é_日本'), 'é_日本'],
        'string-15'            => [fn() => new SassString('é_日本', true), '"é_日本"'],
        'string-16'            => [fn() => new SassString('a"b'), 'a"b'],
        'string-17'            => [fn() => new SassString('a"b', true), '\'a"b\''],
        'string-18'            => [fn() => new SassString('a"b\'c'), 'a"b\'c'],
        'string-19'            => [fn() => new SassString('a"b\'c', true), '"a\\"b\'c"'],
        'string-20'            => [fn() => new SassString('a\\b'), 'a\\b'],
        'string-21'            => [fn() => new SassString('a\\b', true), '"a\\\\b"'],
        'string-22'            => [fn() => new SassString("a\nb"), 'a b'],
        'string-23'            => [fn() => new SassString("a\nb", true), '"a\\a b"'],
        'string-24'            => [fn() => new SassString("a\rb"), "a\rb"],
        'string-25'            => [fn() => new SassString("a\rb", true), '"a\\d b"'],
        'string-26'            => [fn() => new SassString("a\r\nb"), "a\r b"],
        'string-27'            => [fn() => new SassString("a\r\nb", true), '"a\\d\\a b"'],
        'string-28'            => [fn() => new SassString("a\tb"), "a\tb"],
        'string-29'            => [fn() => new SassString("a\tb", true), "\"a\tb\""],
        'string-30'            => [fn() => new SassString('1 / 2'), '1 / 2'],
        'string-31'            => [fn() => new SassString('1 / 2', true), '"1 / 2"'],
        'string-32'            => [fn() => new SassString('null'), 'null'],
        'string-33'            => [fn() => new SassString('null', true), '"null"'],
        'string-34'            => [fn() => new SassString('(x)'), '(x)'],
        'string-35'            => [fn() => new SassString('(x)', true), '"(x)"'],
        'string-36'            => [fn() => new SassString(' '), ' '],
        'string-37'            => [fn() => new SassString(' ', true), '" "'],
        'number-38'            => [fn() => new SassNumber(1.00000000001), '1.00000000001'],
        'number-39'            => [fn() => new SassNumber(
            0.12345678901234566,
        ), '0.12345678901234566'],
        'number-40'            => [fn() => new SassNumber(NAN), 'calc(NaN)'],
        'number-41'            => [fn() => new SassNumber(INF), 'calc(infinity)'],
        'number-42'            => [fn() => new SassNumber(-INF), 'calc(-infinity)'],
        'number-43'            => [fn() => new SassNumber(NumberArithmetic::signedZero(
            true,
        )), '-0'],
        'list-44'              => [fn() => new SassList(
            [],
            'space',
            false,
        ), '()'],
        'list-45'              => [fn() => new SassList(
            [
                new SassNumber(1, 'px'),
            ],
            'space',
            false,
        ), '1px'],
        'list-46'              => [fn() => new SassList(
            [
                new SassNumber(1, 'px'),
                SassNull::instance(),
            ],
            'space',
            false,
        ), '1px null'],
        'list-47'              => [fn() => new SassList(
            [
                new SassNumber(1, 'px'),
                SassNull::instance(),
                new SassString('null', true),
            ],
            'space',
            false,
        ), '1px null "null"'],
        'list-48'              => [fn() => new SassList(
            [],
            'space',
            true,
        ), '[]'],
        'list-49'              => [fn() => new SassList(
            [
                new SassNumber(1, 'px'),
            ],
            'space',
            true,
        ), '[1px]'],
        'list-50'              => [fn() => new SassList(
            [
                new SassNumber(1, 'px'),
                SassNull::instance(),
            ],
            'space',
            true,
        ), '[1px null]'],
        'list-51'              => [fn() => new SassList(
            [
                new SassNumber(1, 'px'),
                SassNull::instance(),
                new SassString('null', true),
            ],
            'space',
            true,
        ), '[1px null "null"]'],
        'list-52'              => [fn() => new SassList(
            [],
            'comma',
            false,
        ), '()'],
        'list-53'              => [fn() => new SassList(
            [
                new SassNumber(1, 'px'),
            ],
            'comma',
            false,
        ), '(1px,)'],
        'list-54'              => [fn() => new SassList(
            [
                new SassNumber(1, 'px'),
                SassNull::instance(),
            ],
            'comma',
            false,
        ), '1px, null'],
        'list-55'              => [fn() => new SassList(
            [
                new SassNumber(1, 'px'),
                SassNull::instance(),
                new SassString('null', true),
            ],
            'comma',
            false,
        ), '1px, null, "null"'],
        'list-56'              => [fn() => new SassList(
            [],
            'comma',
            true,
        ), '[]'],
        'list-57'              => [fn() => new SassList(
            [
                new SassNumber(1, 'px'),
            ],
            'comma',
            true,
        ), '[1px,]'],
        'list-58'              => [fn() => new SassList(
            [
                new SassNumber(1, 'px'),
                SassNull::instance(),
            ],
            'comma',
            true,
        ), '[1px, null]'],
        'list-59'              => [fn() => new SassList(
            [
                new SassNumber(1, 'px'),
                SassNull::instance(),
                new SassString('null', true),
            ],
            'comma',
            true,
        ), '[1px, null, "null"]'],
        'list-60'              => [fn() => new SassList(
            [],
            'slash',
            false,
        ), '()'],
        'list-61'              => [fn() => new SassList(
            [
                new SassNumber(1, 'px'),
            ],
            'slash',
            false,
        ), '(1px/)'],
        'list-62'              => [fn() => new SassList(
            [
                new SassNumber(1, 'px'),
                SassNull::instance(),
            ],
            'slash',
            false,
        ), '1px / null'],
        'list-63'              => [fn() => new SassList(
            [
                new SassNumber(1, 'px'),
                SassNull::instance(),
                new SassString('null', true),
            ],
            'slash',
            false,
        ), '1px / null / "null"'],
        'list-64'              => [fn() => new SassList(
            [],
            'slash',
            true,
        ), '[]'],
        'list-65'              => [fn() => new SassList(
            [
                new SassNumber(1, 'px'),
            ],
            'slash',
            true,
        ), '[1px/]'],
        'list-66'              => [fn() => new SassList(
            [
                new SassNumber(1, 'px'),
                SassNull::instance(),
            ],
            'slash',
            true,
        ), '[1px / null]'],
        'list-67'              => [fn() => new SassList(
            [
                new SassNumber(1, 'px'),
                SassNull::instance(),
                new SassString('null', true),
            ],
            'slash',
            true,
        ), '[1px / null / "null"]'],
        'nested-68'            => [fn() => new SassList(
            [
                new SassList(
                    [],
                    'space',
                    false,
                ),
                new SassNumber(1, 'px'),
            ],
            'space',
            false,
        ), '() 1px'],
        'nested-69'            => [fn() => new SassList(
            [
                new SassList(
                    [new SassNumber(1, 'px')],
                    'space',
                    false,
                ),
                new SassNumber(1, 'px'),
            ],
            'space',
            false,
        ), '1px 1px'],
        'nested-70'            => [fn() => new SassList(
            [
                new SassList(
                    [new SassNumber(1, 'px'), SassNull::instance()],
                    'space',
                    false,
                ),
                new SassNumber(1, 'px'),
            ],
            'space',
            false,
        ), '(1px null) 1px'],
        'nested-71'            => [fn() => new SassList(
            [
                new SassList(
                    [
                        new SassNumber(1, 'px'),
                        SassNull::instance(),
                        new SassString('null', true),
                    ],
                    'space',
                    false,
                ),
                new SassNumber(1, 'px'),
            ],
            'space',
            false,
        ), '(1px null "null") 1px'],
        'nested-72'            => [fn() => new SassList(
            [
                new SassList(
                    [],
                    'space',
                    true,
                ),
                new SassNumber(1, 'px'),
            ],
            'space',
            false,
        ), '[] 1px'],
        'nested-73'            => [fn() => new SassList(
            [
                new SassList(
                    [new SassNumber(1, 'px')],
                    'space',
                    true,
                ),
                new SassNumber(1, 'px'),
            ],
            'space',
            false,
        ), '[1px] 1px'],
        'nested-74'            => [fn() => new SassList(
            [
                new SassList(
                    [new SassNumber(1, 'px'), SassNull::instance()],
                    'space',
                    true,
                ),
                new SassNumber(1, 'px'),
            ],
            'space',
            false,
        ), '[1px null] 1px'],
        'nested-75'            => [fn() => new SassList(
            [
                new SassList(
                    [
                        new SassNumber(1, 'px'),
                        SassNull::instance(),
                        new SassString('null', true),
                    ],
                    'space',
                    true,
                ),
                new SassNumber(1, 'px'),
            ],
            'space',
            false,
        ), '[1px null "null"] 1px'],
        'nested-76'            => [fn() => new SassList(
            [
                new SassList(
                    [],
                    'comma',
                    false,
                ),
                new SassNumber(1, 'px'),
            ],
            'space',
            false,
        ), '() 1px'],
        'nested-77'            => [fn() => new SassList(
            [
                new SassList(
                    [new SassNumber(1, 'px')],
                    'comma',
                    false,
                ),
                new SassNumber(1, 'px'),
            ],
            'space',
            false,
        ), '(1px,) 1px'],
        'nested-78'            => [fn() => new SassList(
            [
                new SassList(
                    [new SassNumber(1, 'px'), SassNull::instance()],
                    'comma',
                    false,
                ),
                new SassNumber(1, 'px'),
            ],
            'space',
            false,
        ), '(1px, null) 1px'],
        'nested-79'            => [fn() => new SassList(
            [
                new SassList(
                    [
                        new SassNumber(1, 'px'),
                        SassNull::instance(),
                        new SassString('null', true),
                    ],
                    'comma',
                    false,
                ),
                new SassNumber(1, 'px'),
            ],
            'space',
            false,
        ), '(1px, null, "null") 1px'],
        'nested-80'            => [fn() => new SassList(
            [
                new SassList(
                    [],
                    'comma',
                    true,
                ),
                new SassNumber(1, 'px'),
            ],
            'space',
            false,
        ), '[] 1px'],
        'nested-81'            => [fn() => new SassList(
            [
                new SassList(
                    [new SassNumber(1, 'px')],
                    'comma',
                    true,
                ),
                new SassNumber(1, 'px'),
            ],
            'space',
            false,
        ), '[1px,] 1px'],
        'nested-82'            => [fn() => new SassList(
            [
                new SassList(
                    [new SassNumber(1, 'px'), SassNull::instance()],
                    'comma',
                    true,
                ),
                new SassNumber(1, 'px'),
            ],
            'space',
            false,
        ), '[1px, null] 1px'],
        'nested-83'            => [fn() => new SassList(
            [
                new SassList(
                    [
                        new SassNumber(1, 'px'),
                        SassNull::instance(),
                        new SassString('null', true),
                    ],
                    'comma',
                    true,
                ),
                new SassNumber(1, 'px'),
            ],
            'space',
            false,
        ), '[1px, null, "null"] 1px'],
        'nested-84'            => [fn() => new SassList(
            [
                new SassList(
                    [],
                    'slash',
                    false,
                ),
                new SassNumber(1, 'px'),
            ],
            'space',
            false,
        ), '() 1px'],
        'nested-85'            => [fn() => new SassList(
            [
                new SassList(
                    [new SassNumber(1, 'px')],
                    'slash',
                    false,
                ),
                new SassNumber(1, 'px'),
            ],
            'space',
            false,
        ), '(1px/) 1px'],
        'nested-86'            => [fn() => new SassList(
            [
                new SassList(
                    [new SassNumber(1, 'px'), SassNull::instance()],
                    'slash',
                    false,
                ),
                new SassNumber(1, 'px'),
            ],
            'space',
            false,
        ), '(1px / null) 1px'],
        'nested-87'            => [fn() => new SassList(
            [
                new SassList(
                    [
                        new SassNumber(1, 'px'),
                        SassNull::instance(),
                        new SassString('null', true),
                    ],
                    'slash',
                    false,
                ),
                new SassNumber(1, 'px'),
            ],
            'space',
            false,
        ), '(1px / null / "null") 1px'],
        'nested-88'            => [fn() => new SassList(
            [
                new SassList(
                    [],
                    'slash',
                    true,
                ),
                new SassNumber(1, 'px'),
            ],
            'space',
            false,
        ), '[] 1px'],
        'nested-89'            => [fn() => new SassList(
            [
                new SassList(
                    [new SassNumber(1, 'px')],
                    'slash',
                    true,
                ),
                new SassNumber(1, 'px'),
            ],
            'space',
            false,
        ), '[1px/] 1px'],
        'nested-90'            => [fn() => new SassList(
            [
                new SassList(
                    [new SassNumber(1, 'px'), SassNull::instance()],
                    'slash',
                    true,
                ),
                new SassNumber(1, 'px'),
            ],
            'space',
            false,
        ), '[1px / null] 1px'],
        'nested-91'            => [fn() => new SassList(
            [
                new SassList(
                    [
                        new SassNumber(1, 'px'),
                        SassNull::instance(),
                        new SassString('null', true),
                    ],
                    'slash',
                    true,
                ),
                new SassNumber(1, 'px'),
            ],
            'space',
            false,
        ), '[1px / null / "null"] 1px'],
        'nested-92'            => [fn() => new SassList(
            [
                new SassList(
                    [],
                    'space',
                    false,
                ),
                new SassNumber(1, 'px'),
            ],
            'comma',
            false,
        ), '(), 1px'],
        'nested-93'            => [fn() => new SassList(
            [
                new SassList(
                    [new SassNumber(1, 'px')],
                    'space',
                    false,
                ),
                new SassNumber(1, 'px'),
            ],
            'comma',
            false,
        ), '1px, 1px'],
        'nested-94'            => [fn() => new SassList(
            [
                new SassList(
                    [new SassNumber(1, 'px'), SassNull::instance()],
                    'space',
                    false,
                ),
                new SassNumber(1, 'px'),
            ],
            'comma',
            false,
        ), '1px null, 1px'],
        'nested-95'            => [fn() => new SassList(
            [
                new SassList(
                    [
                        new SassNumber(1, 'px'),
                        SassNull::instance(),
                        new SassString('null', true),
                    ],
                    'space',
                    false,
                ),
                new SassNumber(1, 'px'),
            ],
            'comma',
            false,
        ), '1px null "null", 1px'],
        'nested-96'            => [fn() => new SassList(
            [
                new SassList(
                    [],
                    'space',
                    true,
                ),
                new SassNumber(1, 'px'),
            ],
            'comma',
            false,
        ), '[], 1px'],
        'nested-97'            => [fn() => new SassList(
            [
                new SassList(
                    [new SassNumber(1, 'px')],
                    'space',
                    true,
                ),
                new SassNumber(1, 'px'),
            ],
            'comma',
            false,
        ), '[1px], 1px'],
        'nested-98'            => [fn() => new SassList(
            [
                new SassList(
                    [new SassNumber(1, 'px'), SassNull::instance()],
                    'space',
                    true,
                ),
                new SassNumber(1, 'px'),
            ],
            'comma',
            false,
        ), '[1px null], 1px'],
        'nested-99'            => [fn() => new SassList(
            [
                new SassList(
                    [
                        new SassNumber(1, 'px'),
                        SassNull::instance(),
                        new SassString('null', true),
                    ],
                    'space',
                    true,
                ),
                new SassNumber(1, 'px'),
            ],
            'comma',
            false,
        ), '[1px null "null"], 1px'],
        'nested-100'           => [fn() => new SassList(
            [
                new SassList(
                    [],
                    'comma',
                    false,
                ),
                new SassNumber(1, 'px'),
            ],
            'comma',
            false,
        ), '(), 1px'],
        'nested-101'           => [fn() => new SassList(
            [
                new SassList(
                    [new SassNumber(1, 'px')],
                    'comma',
                    false,
                ),
                new SassNumber(1, 'px'),
            ],
            'comma',
            false,
        ), '(1px,), 1px'],
        'nested-102'           => [fn() => new SassList(
            [
                new SassList(
                    [new SassNumber(1, 'px'), SassNull::instance()],
                    'comma',
                    false,
                ),
                new SassNumber(1, 'px'),
            ],
            'comma',
            false,
        ), '(1px, null), 1px'],
        'nested-103'           => [fn() => new SassList(
            [
                new SassList(
                    [
                        new SassNumber(1, 'px'),
                        SassNull::instance(),
                        new SassString('null', true),
                    ],
                    'comma',
                    false,
                ),
                new SassNumber(1, 'px'),
            ],
            'comma',
            false,
        ), '(1px, null, "null"), 1px'],
        'nested-104'           => [fn() => new SassList(
            [
                new SassList(
                    [],
                    'comma',
                    true,
                ),
                new SassNumber(1, 'px'),
            ],
            'comma',
            false,
        ), '[], 1px'],
        'nested-105'           => [fn() => new SassList(
            [
                new SassList(
                    [new SassNumber(1, 'px')],
                    'comma',
                    true,
                ),
                new SassNumber(1, 'px'),
            ],
            'comma',
            false,
        ), '[1px,], 1px'],
        'nested-106'           => [fn() => new SassList(
            [
                new SassList(
                    [new SassNumber(1, 'px'), SassNull::instance()],
                    'comma',
                    true,
                ),
                new SassNumber(1, 'px'),
            ],
            'comma',
            false,
        ), '[1px, null], 1px'],
        'nested-107'           => [fn() => new SassList(
            [
                new SassList(
                    [
                        new SassNumber(1, 'px'),
                        SassNull::instance(),
                        new SassString('null', true),
                    ],
                    'comma',
                    true,
                ),
                new SassNumber(1, 'px'),
            ],
            'comma',
            false,
        ), '[1px, null, "null"], 1px'],
        'nested-108'           => [fn() => new SassList(
            [
                new SassList(
                    [],
                    'slash',
                    false,
                ),
                new SassNumber(1, 'px'),
            ],
            'comma',
            false,
        ), '(), 1px'],
        'nested-109'           => [fn() => new SassList(
            [
                new SassList(
                    [new SassNumber(1, 'px')],
                    'slash',
                    false,
                ),
                new SassNumber(1, 'px'),
            ],
            'comma',
            false,
        ), '(1px/), 1px'],
        'nested-110'           => [fn() => new SassList(
            [
                new SassList(
                    [new SassNumber(1, 'px'), SassNull::instance()],
                    'slash',
                    false,
                ),
                new SassNumber(1, 'px'),
            ],
            'comma',
            false,
        ), '1px / null, 1px'],
        'nested-111'           => [fn() => new SassList(
            [
                new SassList(
                    [
                        new SassNumber(1, 'px'),
                        SassNull::instance(),
                        new SassString('null', true),
                    ],
                    'slash',
                    false,
                ),
                new SassNumber(1, 'px'),
            ],
            'comma',
            false,
        ), '1px / null / "null", 1px'],
        'nested-112'           => [fn() => new SassList(
            [
                new SassList(
                    [],
                    'slash',
                    true,
                ),
                new SassNumber(1, 'px'),
            ],
            'comma',
            false,
        ), '[], 1px'],
        'nested-113'           => [fn() => new SassList(
            [
                new SassList(
                    [new SassNumber(1, 'px')],
                    'slash',
                    true,
                ),
                new SassNumber(1, 'px'),
            ],
            'comma',
            false,
        ), '[1px/], 1px'],
        'nested-114'           => [fn() => new SassList(
            [
                new SassList(
                    [new SassNumber(1, 'px'), SassNull::instance()],
                    'slash',
                    true,
                ),
                new SassNumber(1, 'px'),
            ],
            'comma',
            false,
        ), '[1px / null], 1px'],
        'nested-115'           => [fn() => new SassList(
            [
                new SassList(
                    [
                        new SassNumber(1, 'px'),
                        SassNull::instance(),
                        new SassString('null', true),
                    ],
                    'slash',
                    true,
                ),
                new SassNumber(1, 'px'),
            ],
            'comma',
            false,
        ), '[1px / null / "null"], 1px'],
        'nested-116'           => [fn() => new SassList(
            [
                new SassList(
                    [],
                    'space',
                    false,
                ),
                new SassNumber(1, 'px'),
            ],
            'slash',
            false,
        ), '() / 1px'],
        'nested-117'           => [fn() => new SassList(
            [
                new SassList(
                    [new SassNumber(1, 'px')],
                    'space',
                    false,
                ),
                new SassNumber(1, 'px'),
            ],
            'slash',
            false,
        ), '1px / 1px'],
        'nested-118'           => [fn() => new SassList(
            [
                new SassList(
                    [new SassNumber(1, 'px'), SassNull::instance()],
                    'space',
                    false,
                ),
                new SassNumber(1, 'px'),
            ],
            'slash',
            false,
        ), '1px null / 1px'],
        'nested-119'           => [fn() => new SassList(
            [
                new SassList(
                    [
                        new SassNumber(1, 'px'),
                        SassNull::instance(),
                        new SassString('null', true),
                    ],
                    'space',
                    false,
                ),
                new SassNumber(1, 'px'),
            ],
            'slash',
            false,
        ), '1px null "null" / 1px'],
        'nested-120'           => [fn() => new SassList(
            [
                new SassList(
                    [],
                    'space',
                    true,
                ),
                new SassNumber(1, 'px'),
            ],
            'slash',
            false,
        ), '[] / 1px'],
        'nested-121'           => [fn() => new SassList(
            [
                new SassList(
                    [new SassNumber(1, 'px')],
                    'space',
                    true,
                ),
                new SassNumber(1, 'px'),
            ],
            'slash',
            false,
        ), '[1px] / 1px'],
        'nested-122'           => [fn() => new SassList(
            [
                new SassList(
                    [new SassNumber(1, 'px'), SassNull::instance()],
                    'space',
                    true,
                ),
                new SassNumber(1, 'px'),
            ],
            'slash',
            false,
        ), '[1px null] / 1px'],
        'nested-123'           => [fn() => new SassList(
            [
                new SassList(
                    [
                        new SassNumber(1, 'px'),
                        SassNull::instance(),
                        new SassString('null', true),
                    ],
                    'space',
                    true,
                ),
                new SassNumber(1, 'px'),
            ],
            'slash',
            false,
        ), '[1px null "null"] / 1px'],
        'nested-124'           => [fn() => new SassList(
            [
                new SassList(
                    [],
                    'comma',
                    false,
                ),
                new SassNumber(1, 'px'),
            ],
            'slash',
            false,
        ), '() / 1px'],
        'nested-125'           => [fn() => new SassList(
            [
                new SassList(
                    [new SassNumber(1, 'px')],
                    'comma',
                    false,
                ),
                new SassNumber(1, 'px'),
            ],
            'slash',
            false,
        ), '(1px,) / 1px'],
        'nested-126'           => [fn() => new SassList(
            [
                new SassList(
                    [new SassNumber(1, 'px'), SassNull::instance()],
                    'comma',
                    false,
                ),
                new SassNumber(1, 'px'),
            ],
            'slash',
            false,
        ), '(1px, null) / 1px'],
        'nested-127'           => [fn() => new SassList(
            [
                new SassList(
                    [
                        new SassNumber(1, 'px'),
                        SassNull::instance(),
                        new SassString('null', true),
                    ],
                    'comma',
                    false,
                ),
                new SassNumber(1, 'px'),
            ],
            'slash',
            false,
        ), '(1px, null, "null") / 1px'],
        'nested-128'           => [fn() => new SassList(
            [
                new SassList(
                    [],
                    'comma',
                    true,
                ),
                new SassNumber(1, 'px'),
            ],
            'slash',
            false,
        ), '[] / 1px'],
        'nested-129'           => [fn() => new SassList(
            [
                new SassList(
                    [new SassNumber(1, 'px')],
                    'comma',
                    true,
                ),
                new SassNumber(1, 'px'),
            ],
            'slash',
            false,
        ), '[1px,] / 1px'],
        'nested-130'           => [fn() => new SassList(
            [
                new SassList(
                    [new SassNumber(1, 'px'), SassNull::instance()],
                    'comma',
                    true,
                ),
                new SassNumber(1, 'px'),
            ],
            'slash',
            false,
        ), '[1px, null] / 1px'],
        'nested-131'           => [fn() => new SassList(
            [
                new SassList(
                    [
                        new SassNumber(1, 'px'),
                        SassNull::instance(),
                        new SassString('null', true),
                    ],
                    'comma',
                    true,
                ),
                new SassNumber(1, 'px'),
            ],
            'slash',
            false,
        ), '[1px, null, "null"] / 1px'],
        'nested-132'           => [fn() => new SassList(
            [
                new SassList(
                    [],
                    'slash',
                    false,
                ),
                new SassNumber(1, 'px'),
            ],
            'slash',
            false,
        ), '() / 1px'],
        'nested-133'           => [fn() => new SassList(
            [
                new SassList(
                    [new SassNumber(1, 'px')],
                    'slash',
                    false,
                ),
                new SassNumber(1, 'px'),
            ],
            'slash',
            false,
        ), '(1px/) / 1px'],
        'nested-134'           => [fn() => new SassList(
            [
                new SassList(
                    [new SassNumber(1, 'px'), SassNull::instance()],
                    'slash',
                    false,
                ),
                new SassNumber(1, 'px'),
            ],
            'slash',
            false,
        ), '(1px / null) / 1px'],
        'nested-135'           => [fn() => new SassList(
            [
                new SassList(
                    [
                        new SassNumber(1, 'px'),
                        SassNull::instance(),
                        new SassString('null', true),
                    ],
                    'slash',
                    false,
                ),
                new SassNumber(1, 'px'),
            ],
            'slash',
            false,
        ), '(1px / null / "null") / 1px'],
        'nested-136'           => [fn() => new SassList(
            [
                new SassList(
                    [],
                    'slash',
                    true,
                ),
                new SassNumber(1, 'px'),
            ],
            'slash',
            false,
        ), '[] / 1px'],
        'nested-137'           => [fn() => new SassList(
            [
                new SassList(
                    [new SassNumber(1, 'px')],
                    'slash',
                    true,
                ),
                new SassNumber(1, 'px'),
            ],
            'slash',
            false,
        ), '[1px/] / 1px'],
        'nested-138'           => [fn() => new SassList(
            [
                new SassList(
                    [new SassNumber(1, 'px'), SassNull::instance()],
                    'slash',
                    true,
                ),
                new SassNumber(1, 'px'),
            ],
            'slash',
            false,
        ), '[1px / null] / 1px'],
        'nested-139'           => [fn() => new SassList(
            [
                new SassList(
                    [
                        new SassNumber(1, 'px'),
                        SassNull::instance(),
                        new SassString('null', true),
                    ],
                    'slash',
                    true,
                ),
                new SassNumber(1, 'px'),
            ],
            'slash',
            false,
        ), '[1px / null / "null"] / 1px'],
        'map-value-140'        => [fn() => new SassMap([['key' => new SassString(
            'key',
        ), 'value' => new SassList(
            [],
            'space',
            false,
        )]]), '(key: ())'],
        'map-key-141'          => [fn() => new SassMap([['key' => new SassList(
            [],
            'space',
            false,
        ), 'value' => new SassString('value')]]), '((): value)'],
        'map-value-142'        => [fn() => new SassMap([['key' => new SassString(
            'key',
        ), 'value' => new SassList(
            [new SassNumber(1, 'px')],
            'space',
            false,
        )]]), '(key: 1px)'],
        'map-key-143'          => [fn() => new SassMap([['key' => new SassList([
            new SassNumber(1, 'px'),
        ], 'space', false), 'value' => new SassString('value')]]), '(1px: value)'],
        'map-value-144'        => [fn() => new SassMap([['key' => new SassString(
            'key',
        ), 'value' => new SassList(
            [new SassNumber(1, 'px'), SassNull::instance()],
            'space',
            false,
        )]]), '(key: 1px null)'],
        'map-key-145'          => [fn() => new SassMap([['key' => new SassList([
            new SassNumber(1, 'px'),
            SassNull::instance(),
        ], 'space', false), 'value' => new SassString('value')]]), '(1px null: value)'],
        'map-value-146'        => [fn() => new SassMap([['key' => new SassString(
            'key',
        ), 'value' => new SassList(
            [new SassNumber(1, 'px'), SassNull::instance(), new SassString('null', true)],
            'space',
            false,
        )]]), '(key: 1px null "null")'],
        'map-key-147'          => [fn() => new SassMap([['key' => new SassList([
            new SassNumber(1, 'px'),
            SassNull::instance(),
            new SassString('null', true),
        ], 'space', false), 'value' => new SassString(
            'value',
        )]]), '(1px null "null": value)'],
        'map-value-148'        => [fn() => new SassMap([['key' => new SassString(
            'key',
        ), 'value' => new SassList(
            [],
            'space',
            true,
        )]]), '(key: [])'],
        'map-key-149'          => [fn() => new SassMap([['key' => new SassList(
            [],
            'space',
            true,
        ), 'value' => new SassString('value')]]), '([]: value)'],
        'map-value-150'        => [fn() => new SassMap([['key' => new SassString(
            'key',
        ), 'value' => new SassList(
            [new SassNumber(1, 'px')],
            'space',
            true,
        )]]), '(key: [1px])'],
        'map-key-151'          => [fn() => new SassMap([['key' => new SassList([
            new SassNumber(1, 'px'),
        ], 'space', true), 'value' => new SassString('value')]]), '([1px]: value)'],
        'map-value-152'        => [fn() => new SassMap([['key' => new SassString(
            'key',
        ), 'value' => new SassList(
            [new SassNumber(1, 'px'), SassNull::instance()],
            'space',
            true,
        )]]), '(key: [1px null])'],
        'map-key-153'          => [fn() => new SassMap([['key' => new SassList([
            new SassNumber(1, 'px'),
            SassNull::instance(),
        ], 'space', true), 'value' => new SassString('value')]]), '([1px null]: value)'],
        'map-value-154'        => [fn() => new SassMap([['key' => new SassString(
            'key',
        ), 'value' => new SassList(
            [new SassNumber(1, 'px'), SassNull::instance(), new SassString('null', true)],
            'space',
            true,
        )]]), '(key: [1px null "null"])'],
        'map-key-155'          => [fn() => new SassMap([['key' => new SassList([
            new SassNumber(1, 'px'),
            SassNull::instance(),
            new SassString('null', true),
        ], 'space', true), 'value' => new SassString(
            'value',
        )]]), '([1px null "null"]: value)'],
        'map-value-156'        => [fn() => new SassMap([['key' => new SassString(
            'key',
        ), 'value' => new SassList(
            [],
            'comma',
            false,
        )]]), '(key: (()))'],
        'map-key-157'          => [fn() => new SassMap([['key' => new SassList(
            [],
            'comma',
            false,
        ), 'value' => new SassString('value')]]), '((()): value)'],
        'map-value-158'        => [fn() => new SassMap([['key' => new SassString(
            'key',
        ), 'value' => new SassList(
            [new SassNumber(1, 'px')],
            'comma',
            false,
        )]]), '(key: ((1px,)))'],
        'map-key-159'          => [fn() => new SassMap([['key' => new SassList([
            new SassNumber(1, 'px'),
        ], 'comma', false), 'value' => new SassString('value')]]), '(((1px,)): value)'],
        'map-value-160'        => [fn() => new SassMap([['key' => new SassString(
            'key',
        ), 'value' => new SassList(
            [new SassNumber(1, 'px'), SassNull::instance()],
            'comma',
            false,
        )]]), '(key: (1px, null))'],
        'map-key-161'          => [fn() => new SassMap([['key' => new SassList([
            new SassNumber(1, 'px'),
            SassNull::instance(),
        ], 'comma', false), 'value' => new SassString('value')]]), '((1px, null): value)'],
        'map-value-162'        => [fn() => new SassMap([['key' => new SassString(
            'key',
        ), 'value' => new SassList(
            [new SassNumber(1, 'px'), SassNull::instance(), new SassString('null', true)],
            'comma',
            false,
        )]]), '(key: (1px, null, "null"))'],
        'map-key-163'          => [fn() => new SassMap([['key' => new SassList([
            new SassNumber(1, 'px'),
            SassNull::instance(),
            new SassString('null', true),
        ], 'comma', false), 'value' => new SassString(
            'value',
        )]]), '((1px, null, "null"): value)'],
        'map-value-164'        => [fn() => new SassMap([['key' => new SassString(
            'key',
        ), 'value' => new SassList(
            [],
            'comma',
            true,
        )]]), '(key: [])'],
        'map-key-165'          => [fn() => new SassMap([['key' => new SassList(
            [],
            'comma',
            true,
        ), 'value' => new SassString('value')]]), '([]: value)'],
        'map-value-166'        => [fn() => new SassMap([['key' => new SassString(
            'key',
        ), 'value' => new SassList(
            [new SassNumber(1, 'px')],
            'comma',
            true,
        )]]), '(key: [1px,])'],
        'map-key-167'          => [fn() => new SassMap([['key' => new SassList([
            new SassNumber(1, 'px'),
        ], 'comma', true), 'value' => new SassString('value')]]), '([1px,]: value)'],
        'map-value-168'        => [fn() => new SassMap([['key' => new SassString(
            'key',
        ), 'value' => new SassList(
            [new SassNumber(1, 'px'), SassNull::instance()],
            'comma',
            true,
        )]]), '(key: [1px, null])'],
        'map-key-169'          => [fn() => new SassMap([['key' => new SassList([
            new SassNumber(1, 'px'),
            SassNull::instance(),
        ], 'comma', true), 'value' => new SassString('value')]]), '([1px, null]: value)'],
        'map-value-170'        => [fn() => new SassMap([['key' => new SassString(
            'key',
        ), 'value' => new SassList(
            [new SassNumber(1, 'px'), SassNull::instance(), new SassString('null', true)],
            'comma',
            true,
        )]]), '(key: [1px, null, "null"])'],
        'map-key-171'          => [fn() => new SassMap([['key' => new SassList([
            new SassNumber(1, 'px'),
            SassNull::instance(),
            new SassString('null', true),
        ], 'comma', true), 'value' => new SassString(
            'value',
        )]]), '([1px, null, "null"]: value)'],
        'map-value-172'        => [fn() => new SassMap([['key' => new SassString(
            'key',
        ), 'value' => new SassList(
            [],
            'slash',
            false,
        )]]), '(key: ())'],
        'map-key-173'          => [fn() => new SassMap([['key' => new SassList(
            [],
            'slash',
            false,
        ), 'value' => new SassString('value')]]), '((): value)'],
        'map-value-174'        => [fn() => new SassMap([['key' => new SassString(
            'key',
        ), 'value' => new SassList(
            [new SassNumber(1, 'px')],
            'slash',
            false,
        )]]), '(key: (1px/))'],
        'map-key-175'          => [fn() => new SassMap([['key' => new SassList([
            new SassNumber(1, 'px'),
        ], 'slash', false), 'value' => new SassString('value')]]), '((1px/): value)'],
        'map-value-176'        => [fn() => new SassMap([['key' => new SassString(
            'key',
        ), 'value' => new SassList(
            [new SassNumber(1, 'px'), SassNull::instance()],
            'slash',
            false,
        )]]), '(key: 1px / null)'],
        'map-key-177'          => [fn() => new SassMap([['key' => new SassList([
            new SassNumber(1, 'px'),
            SassNull::instance(),
        ], 'slash', false), 'value' => new SassString('value')]]), '(1px / null: value)'],
        'map-value-178'        => [fn() => new SassMap([['key' => new SassString(
            'key',
        ), 'value' => new SassList(
            [new SassNumber(1, 'px'), SassNull::instance(), new SassString('null', true)],
            'slash',
            false,
        )]]), '(key: 1px / null / "null")'],
        'map-key-179'          => [fn() => new SassMap([['key' => new SassList([
            new SassNumber(1, 'px'),
            SassNull::instance(),
            new SassString('null', true),
        ], 'slash', false), 'value' => new SassString(
            'value',
        )]]), '(1px / null / "null": value)'],
        'map-value-180'        => [fn() => new SassMap([['key' => new SassString(
            'key',
        ), 'value' => new SassList(
            [],
            'slash',
            true,
        )]]), '(key: [])'],
        'map-key-181'          => [fn() => new SassMap([['key' => new SassList(
            [],
            'slash',
            true,
        ), 'value' => new SassString('value')]]), '([]: value)'],
        'map-value-182'        => [fn() => new SassMap([['key' => new SassString(
            'key',
        ), 'value' => new SassList(
            [new SassNumber(1, 'px')],
            'slash',
            true,
        )]]), '(key: [1px/])'],
        'map-key-183'          => [fn() => new SassMap([['key' => new SassList([
            new SassNumber(1, 'px'),
        ], 'slash', true), 'value' => new SassString('value')]]), '([1px/]: value)'],
        'map-value-184'        => [fn() => new SassMap([['key' => new SassString(
            'key',
        ), 'value' => new SassList(
            [new SassNumber(1, 'px'), SassNull::instance()],
            'slash',
            true,
        )]]), '(key: [1px / null])'],
        'map-key-185'          => [fn() => new SassMap([['key' => new SassList([
            new SassNumber(1, 'px'),
            SassNull::instance(),
        ], 'slash', true), 'value' => new SassString('value')]]), '([1px / null]: value)'],
        'map-value-186'        => [fn() => new SassMap([['key' => new SassString(
            'key',
        ), 'value' => new SassList(
            [new SassNumber(1, 'px'), SassNull::instance(), new SassString('null', true)],
            'slash',
            true,
        )]]), '(key: [1px / null / "null"])'],
        'map-key-187'          => [fn() => new SassMap([['key' => new SassList([
            new SassNumber(1, 'px'),
            SassNull::instance(),
            new SassString('null', true),
        ], 'slash', true), 'value' => new SassString(
            'value',
        )]]), '([1px / null / "null"]: value)'],
        'empty-map'            => [fn() => new SassMap([]), '()'],
        'null-map'             => [fn() => new SassMap(
            [['key' => SassNull::instance(), 'value' => SassNull::instance()], ['key' => new SassString(
                'null',
                true,
            ), 'value' => new SassString('null', true)]],
        ), '(null: null, "null": "null")'],
        'args-empty'           => [fn() => new SassArgumentList(
            [],
            'comma',
            false,
            [],
        ), '()'],
        'args-single-keywords' => [fn() => new SassArgumentList(
            [
                new SassNumber(1, 'px'),
            ],
            'comma',
            false,
            ['raw-name' => new SassNumber(3)],
        ), '(1px,)'],
        'args-two'             => [fn() => new SassArgumentList(
            [
                new SassNumber(1, 'px'),
                SassNull::instance(),
            ],
            'comma',
            false,
            [],
        ), '1px, null'],
        'function'             => [fn() => new SassFunctionRef(
            'round',
            css: false,
        ), 'get-function("round")'],
        'css-reference'        => [fn() => new SassFunctionRef(
            'CUSTOM',
            css: true,
        ), 'get-function("CUSTOM")'],
        'mixin'                => [fn() => new SassMixin('meta.apply'), 'get-mixin("apply")'],
        'module'               => [fn() => new SassModule(
            builtinName: 'math',
        ), 'get-module("math")'],
        'p3'                   => [fn() => new SassColor(
            'display-p3',
            [
                0.1,
                0.2,
                0.3,
            ],
            0.5,
        ), 'color(display-p3 0.1 0.2 0.3 / 0.5)'],
        'missing-color'        => [fn() => new SassColor(
            'display-p3',
            [
                null,
                0.2,
                0.3,
            ],
            null,
        ), 'color(display-p3 none 0.2 0.3 / none)'],
        'calculation'          => [fn() => new SassCalculation('calc', [
            new SassCalculationOperation(
                CalculationOperator::Add,
                new SassNumber(
                    1,
                    'px',
                ),
                new SassString('var(--x)'),
            ),
        ]), 'calc(1px + var(--x))'],
    ]);
});
