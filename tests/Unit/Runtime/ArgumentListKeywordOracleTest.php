<?php

declare(strict_types=1);

use Bugo\SCSS\Output\NumberSerializer;
use Bugo\SCSS\Output\ValueSerializer;
use Bugo\SCSS\Runtime\ArgumentListKeywordAccess;
use Bugo\SCSS\Values\CalculationOperator;
use Bugo\SCSS\Values\EqualityProfile;
use Bugo\SCSS\Values\SassArgumentList;
use Bugo\SCSS\Values\SassBoolean;
use Bugo\SCSS\Values\SassCalculation;
use Bugo\SCSS\Values\SassCalculationOperation;
use Bugo\SCSS\Values\SassColor;
use Bugo\SCSS\Values\SassList;
use Bugo\SCSS\Values\SassMap;
use Bugo\SCSS\Values\SassNull;
use Bugo\SCSS\Values\SassNumber;
use Bugo\SCSS\Values\SassString;
use Bugo\SCSS\Values\SassValueType;
use Bugo\SCSS\Values\ValueEquality;

describe('Argument list keyword oracle', function () {
    it(
        'preserves the keyword names order values and positional metadata observed in Dart',
        function (SassArgumentList $args, array $expected) {
            $snapshot     = serialize($args);
            $access       = new ArgumentListKeywordAccess();
            $serializer   = new ValueSerializer(numberSerializer: new NumberSerializer(
                inspect: true,
            ));
            $map          = $access->keywords($args);
            $observations = [
                'arglist',
                (string) count($args->items),
                $args->separator,
                $args->bracketed ? 'true' : 'false',
                'map',
                (string) count($map->pairs),
            ];

            foreach ($map->pairs as $pair) {
                expect($pair['key'])->toBeInstanceOf(SassString::class);

                /** @var SassString $key */
                $key = $pair['key'];

                expect($key->quoted)->toBeFalse()->and($pair['value'])->toBe(
                    $args->keywords[$key->value],
                );

                $observations[] = 'string';
                $observations[] = $serializer->serialize($key->withQuotes(true));
                $value          = $pair['value'];
                $observations[] = SassValueType::fromValue($value)->value;

                if ($value instanceof SassList) {
                    $observations[] = (string) count($value->items);
                    $observations[] = $value->separator;
                    $observations[] = $value->bracketed ? 'true' : 'false';

                    foreach ($value->items as $item) {
                        $observations[] = SassValueType::fromValue($item)->value;
                        $observations[] = $serializer->serialize($item);
                    }
                } else {
                    $observations[] = $serializer->serialize($value);
                }
            }

            expect($observations)->toBe($expected)->and(serialize($args))->toBe($snapshot)
                ->and($access->wereAccessed($args))->toBeTrue()->and(
                    $access->unusedKeywordNames($args),
                )->toBe(
                    [],
                );
        },
    )->with([
        'empty' => [fn() => new SassArgumentList(
            [],
            'comma',
            false,
            [],
        ), [
            'arglist',
            '0',
            'comma',
            'false',
            'map',
            '0',
        ]],
        'positionals only' => [fn() => new SassArgumentList(
            [
                new SassNumber(1, 'px'),
                new SassString('a', true),
            ],
            'comma',
            false,
            [],
        ), ['arglist', '2', 'comma', 'false', 'map', '0']],
        'space spread' => [fn() => new SassArgumentList(
            [
                new SassNumber(1, null),
                new SassNumber(2, null),
            ],
            'space',
            false,
            [],
        ), ['arglist', '2', 'space', 'false', 'map', '0']],
        'slash spread' => [fn() => new SassArgumentList(
            [
                new SassNumber(1, null),
                new SassNumber(2, null),
            ],
            'slash',
            false,
            [],
        ), ['arglist', '2', 'slash', 'false', 'map', '0']],
        'underscore direct' => [fn() => new SassArgumentList(
            [],
            'comma',
            false,
            ['raw-name' => SassNull::instance(), 'Case-Name' => new SassNumber(
                2,
                null,
            )],
        ), [
            'arglist',
            '0',
            'comma',
            'false',
            'map',
            '2',
            'string',
            '"raw-name"',
            'null',
            'null',
            'string',
            '"Case-Name"',
            'number',
            '2',
        ]],
        'order direct' => [fn() => new SassArgumentList(
            [
                new SassNumber(9, 'px'),
            ],
            'comma',
            false,
            ['third' => new SassNumber(
                3,
                null,
            ), 'first' => new SassNumber(1, null), 'second' => new SassNumber(2, null)],
        ), [
            'arglist',
            '1',
            'comma',
            'false',
            'map',
            '3',
            'string',
            '"third"',
            'number',
            '3',
            'string',
            '"first"',
            'number',
            '1',
            'string',
            '"second"',
            'number',
            '2',
        ]],
        'null distinction direct' => [fn() => new SassArgumentList(
            [],
            'comma',
            false,
            ['nothing' => SassNull::instance(), 'literal' => new SassString(
                'null',
                true,
            )],
        ), [
            'arglist',
            '0',
            'comma',
            'false',
            'map',
            '2',
            'string',
            '"nothing"',
            'null',
            'null',
            'string',
            '"literal"',
            'string',
            '"null"',
        ]],
        'precision direct' => [fn() => new SassArgumentList(
            [],
            'comma',
            false,
            ['exact' => new SassNumber(
                1.123456789123,
                'px',
            ), 'nan' => new SassNumber(NAN, null)],
        ), [
            'arglist',
            '0',
            'comma',
            'false',
            'map',
            '2',
            'string',
            '"exact"',
            'number',
            '1.123456789123px',
            'string',
            '"nan"',
            'number',
            'calc(NaN)',
        ]],
        'nested direct' => [fn() => new SassArgumentList(
            [],
            'comma',
            false,
            ['nested' => new SassList(
                [new SassNumber(1, null), SassNull::instance()],
                'comma',
                true,
            ), 'mapping' => new SassMap([['key' => new SassString(
                'a',
                true,
            ), 'value' => new SassString('b', true)]])],
        ), [
            'arglist',
            '0',
            'comma',
            'false',
            'map',
            '2',
            'string',
            '"nested"',
            'list',
            '2',
            'comma',
            'true',
            'number',
            '1',
            'null',
            'null',
            'string',
            '"mapping"',
            'map',
            '("a": "b")',
        ]],
        'typed direct' => [fn() => new SassArgumentList(
            [],
            'comma',
            false,
            ['flag' => SassBoolean::fromBool(false), 'color' => new SassColor(
                'rgb',
                [255.0, 0.0, 0.0],
                representation: 'red',
            ), 'calculation' => new SassCalculation(
                'calc',
                [
                    new SassCalculationOperation(
                        CalculationOperator::Add,
                        new SassNumber(
                            1,
                            'px',
                        ),
                        new SassNumber(2, '%'),
                    ),

                ],
            )],
        ), [
            'arglist',
            '0',
            'comma',
            'false',
            'map',
            '3',
            'string',
            '"flag"',
            'bool',
            'false',
            'string',
            '"color"',
            'color',
            'red',
            'string',
            '"calculation"',
            'calculation',
            'calc(1px + 2%)',
        ]],
        'underscore map' => [fn() => new SassArgumentList(
            [],
            'comma',
            false,
            ['raw_name' => SassNull::instance(), 'Case_Name' => new SassNumber(
                2,
                null,
            )],
        ), [
            'arglist',
            '0',
            'comma',
            'false',
            'map',
            '2',
            'string',
            '"raw_name"',
            'null',
            'null',
            'string',
            '"Case_Name"',
            'number',
            '2',
        ]],
        'order map' => [fn() => new SassArgumentList(
            [
                new SassNumber(9, 'px'),
            ],
            'comma',
            false,
            ['third' => new SassNumber(
                3,
                null,
            ), 'first' => new SassNumber(1, null), 'second' => new SassNumber(2, null)],
        ), [
            'arglist',
            '1',
            'comma',
            'false',
            'map',
            '3',
            'string',
            '"third"',
            'number',
            '3',
            'string',
            '"first"',
            'number',
            '1',
            'string',
            '"second"',
            'number',
            '2',
        ]],
        'null distinction map' => [fn() => new SassArgumentList(
            [],
            'comma',
            false,
            ['nothing' => SassNull::instance(), 'literal' => new SassString(
                'null',
                true,
            )],
        ), [
            'arglist',
            '0',
            'comma',
            'false',
            'map',
            '2',
            'string',
            '"nothing"',
            'null',
            'null',
            'string',
            '"literal"',
            'string',
            '"null"',
        ]],
        'precision map' => [fn() => new SassArgumentList(
            [],
            'comma',
            false,
            ['exact' => new SassNumber(
                1.123456789123,
                'px',
            ), 'nan' => new SassNumber(NAN, null)],
        ), [
            'arglist',
            '0',
            'comma',
            'false',
            'map',
            '2',
            'string',
            '"exact"',
            'number',
            '1.123456789123px',
            'string',
            '"nan"',
            'number',
            'calc(NaN)',
        ]],
        'nested map' => [fn() => new SassArgumentList(
            [],
            'comma',
            false,
            ['nested' => new SassList(
                [new SassNumber(1, null), SassNull::instance()],
                'comma',
                true,
            ), 'mapping' => new SassMap([['key' => new SassString(
                'a',
                true,
            ), 'value' => new SassString('b', true)]])],
        ), [
            'arglist',
            '0',
            'comma',
            'false',
            'map',
            '2',
            'string',
            '"nested"',
            'list',
            '2',
            'comma',
            'true',
            'number',
            '1',
            'null',
            'null',
            'string',
            '"mapping"',
            'map',
            '("a": "b")',
        ]],
        'typed map' => [fn() => new SassArgumentList(
            [],
            'comma',
            false,
            ['flag' => SassBoolean::fromBool(false), 'color' => new SassColor(
                'rgb',
                [255.0, 0.0, 0.0],
                representation: 'red',
            ), 'calculation' => new SassCalculation(
                'calc',
                [
                    new SassCalculationOperation(
                        CalculationOperator::Add,
                        new SassNumber(
                            1,
                            'px',
                        ),
                        new SassNumber(2, '%'),
                    ),

                ],
            )],
        ), [
            'arglist',
            '0',
            'comma',
            'false',
            'map',
            '3',
            'string',
            '"flag"',
            'bool',
            'false',
            'string',
            '"color"',
            'color',
            'red',
            'string',
            '"calculation"',
            'calculation',
            'calc(1px + 2%)',
        ]],
        'literal name \'1\'' => [fn() => new SassArgumentList(
            [],
            'comma',
            false,
            ['1' => new SassString(
                'same',
                true,
            )],
        ), [
            'arglist',
            '0',
            'comma',
            'false',
            'map',
            '1',
            'string',
            '"1"',
            'string',
            '"same"',
        ]],
        'literal name \'-1\'' => [fn() => new SassArgumentList(
            [],
            'comma',
            false,
            ['-1' => new SassString(
                'same',
                true,
            )],
        ), [
            'arglist',
            '0',
            'comma',
            'false',
            'map',
            '1',
            'string',
            '"-1"',
            'string',
            '"same"',
        ]],
        'literal name \'01\'' => [fn() => new SassArgumentList(
            [],
            'comma',
            false,
            ['01' => new SassString(
                'same',
                true,
            )],
        ), [
            'arglist',
            '0',
            'comma',
            'false',
            'map',
            '1',
            'string',
            '"01"',
            'string',
            '"same"',
        ]],
        'literal name \'\'' => [fn() => new SassArgumentList(
            [],
            'comma',
            false,
            ['' => new SassString(
                'same',
                true,
            )],
        ), [
            'arglist',
            '0',
            'comma',
            'false',
            'map',
            '1',
            'string',
            '""',
            'string',
            '"same"',
        ]],
        'literal name \'with space\'' => [fn() => new SassArgumentList(
            [],
            'comma',
            false,
            ['with space' => new SassString(
                'same',
                true,
            )],
        ), [
            'arglist',
            '0',
            'comma',
            'false',
            'map',
            '1',
            'string',
            '"with space"',
            'string',
            '"same"',
        ]],
        'literal name \'λ色\'' => [fn() => new SassArgumentList(
            [],
            'comma',
            false,
            ['λ色' => new SassString(
                'same',
                true,
            )],
        ), [
            'arglist',
            '0',
            'comma',
            'false',
            'map',
            '1',
            'string',
            '"λ色"',
            'string',
            '"same"',
        ]],
        'literal name \'quote"name\'' => [fn() => new SassArgumentList(
            [],
            'comma',
            false,
            ['quote"name' => new SassString(
                'same',
                true,
            )],
        ), [
            'arglist',
            '0',
            'comma',
            'false',
            'map',
            '1',
            'string',
            '\'quote"name\'',
            'string',
            '"same"',
        ]],
        'literal name \'path\\\\name\'' => [fn() => new SassArgumentList(
            [],
            'comma',
            false,
            ['path\\name' => new SassString(
                'same',
                true,
            )],
        ), [
            'arglist',
            '0',
            'comma',
            'false',
            'map',
            '1',
            'string',
            '"path\\\\name"',
            'string',
            '"same"',
        ]],
        'literal name \'+1\'' => [fn() => new SassArgumentList(
            [],
            'comma',
            false,
            ['+1' => new SassString(
                'same',
                true,
            )],
        ), [
            'arglist',
            '0',
            'comma',
            'false',
            'map',
            '1',
            'string',
            '"+1"',
            'string',
            '"same"',
        ]],
        'literal name \'1.0\'' => [fn() => new SassArgumentList(
            [],
            'comma',
            false,
            ['1.0' => new SassString(
                'same',
                true,
            )],
        ), [
            'arglist',
            '0',
            'comma',
            'false',
            'map',
            '1',
            'string',
            '"1.0"',
            'string',
            '"same"',
        ]],
        'literal name \'--custom\'' => [fn() => new SassArgumentList(
            [],
            'comma',
            false,
            ['--custom' => new SassString(
                'same',
                true,
            )],
        ), [
            'arglist',
            '0',
            'comma',
            'false',
            'map',
            '1',
            'string',
            '"--custom"',
            'string',
            '"same"',
        ]],
        'literal name \'a/b\'' => [fn() => new SassArgumentList(
            [],
            'comma',
            false,
            ['a/b' => new SassString(
                'same',
                true,
            )],
        ), [
            'arglist',
            '0',
            'comma',
            'false',
            'map',
            '1',
            'string',
            '"a/b"',
            'string',
            '"same"',
        ]],
        'literal aliases' => [fn() => new SassArgumentList(
            [],
            'comma',
            false,
            ['a_b' => new SassNumber(
                1,
                null,
            ), 'a-b' => new SassNumber(2, null)],
        ), [
            'arglist',
            '0',
            'comma',
            'false',
            'map',
            '2',
            'string',
            '"a_b"',
            'number',
            '1',
            'string',
            '"a-b"',
            'number',
            '2',
        ]],
    ]);

    it(
        'provides the end-of-call keyword decision observed in Dart without putting state in the value',
        function (array $actions, bool $hasKeywords, bool $accepted) {
            $access     = new ArgumentListKeywordAccess();
            $serializer = new ValueSerializer();
            $args       = new SassArgumentList([
                new SassNumber(1),
            ], keywords: $hasKeywords ? ['unused' => new SassNumber(1)] : []);
            $snapshot   = serialize($args);
            $inner      = null;

            foreach ($actions as $action) {
                match ($action) {
                    'read',
                    'alias-read'     => $access->keywords($args),
                    'length'         => count($args->items),
                    'inspect'        => $serializer->serialize($args),
                    'type'           => SassValueType::fromValue($args),
                    'equality'       => ValueEquality::equals(
                        $args,
                        new SassList(),
                        EqualityProfile::Comparison,
                    ),
                    'forward',
                    'forward-formal' => $access->markAccessed($args),
                    'inner-read'     => $access->keywords($inner),
                };

                if ($action === 'forward') {
                    $inner = new SassArgumentList($args->items, keywords: $args->keywords);
                }
            }

            $canReturn = $access->unusedKeywordNames(
                $args,
            ) === [] && ($inner === null || $access->unusedKeywordNames(
                $inner,
            ) === []);

            expect($canReturn)->toBe($accepted)->and(serialize($args))->toBe($snapshot);
        },
    )->with([
        'ignored'            => [[], true, false],
        'length'             => [['length'], true, false],
        'inspect'            => [['inspect'], true, false],
        'type'               => [['type'], true, false],
        'equality'           => [['equality'], true, false],
        'read'               => [['read'], true, true],
        'repeat read'        => [['read', 'read'], true, true],
        'alias'              => [['alias-read'], true, true],
        'nested alias'       => [['alias-read'], true, true],
        'spread read'        => [['forward', 'inner-read'], true, true],
        'spread ignored'     => [['forward'], true, false],
        'spread formal'      => [['forward-formal'], true, true],
        'return before read' => [[], true, false],
        'unexecuted read'    => [[], true, false],
        'executed read'      => [['read'], true, true],
        'empty ignored'      => [[], false, true],
        'empty read'         => [['read'], false, true],
        'empty forwarded'    => [['forward'], false, true],
    ]);
});
