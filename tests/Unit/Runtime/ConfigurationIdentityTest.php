<?php

declare(strict_types=1);

use Bugo\SCSS\Output\ValueInspector;
use Bugo\SCSS\Output\ValueSerializer;
use Bugo\SCSS\Runtime\ArgumentListKeywordAccess;
use Bugo\SCSS\Runtime\BuiltinFunctionBinding;
use Bugo\SCSS\Runtime\CallableDefinition;
use Bugo\SCSS\Runtime\ConfigurationIdentity;
use Bugo\SCSS\Runtime\Scope;
use Bugo\SCSS\Values\CalculationOperator;
use Bugo\SCSS\Values\NumberArithmetic;
use Bugo\SCSS\Values\SassArgumentList;
use Bugo\SCSS\Values\SassBoolean;
use Bugo\SCSS\Values\SassCalculation;
use Bugo\SCSS\Values\SassCalculationGroup;
use Bugo\SCSS\Values\SassCalculationOperation;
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

describe('ConfigurationIdentity', function () {
    it('canonicalizes top-level names while preserving values and input order', function () {
        $number = new SassNumber(2, 'px');
        $null   = SassNull::instance();
        $input  = ['zeta' => $number, 'alpha' => $null];
        $keys   = new ConfigurationIdentity();

        expect($keys->key($input))->toBe($keys->key(['alpha' => $null, 'zeta' => $number]))
            ->and($keys->key([]))->not->toBe($keys->key(['alpha' => $null]))
            ->and($keys->key(['alpha' => $null]))->not->toBe($keys->key(['other' => $null]))
            ->and($input)->toBe(['zeta' => $number, 'alpha' => $null]);
    });

    it(
        'distinguishes payloads even when CSS or Sass equality would lose detail',
        function (Closure $create) {
            [$left, $right] = $create();

            $keys = new ConfigurationIdentity();

            expect($keys->key(['value' => $left]))->not->toBe($keys->key(['value' => $right]))
                ->and($keys->key(['value' => $left]))->toBe($keys->key(['value' => $left]));
        },
    )->with([
        'null and text'             => [fn() => [SassNull::instance(), new SassString('null')]],
        'boolean and number'        => [fn() => [
            SassBoolean::fromBool(false),
            new SassNumber(0),
        ]],
        'boolean values'            => [fn() => [
            SassBoolean::fromBool(false),
            SassBoolean::fromBool(true),
        ]],
        'integer and float payload' => [fn() => [new SassNumber(1), new SassNumber(1.0)]],
        'full precision'            => [fn() => [
            new SassNumber(1.00000000001),
            new SassNumber(1.00000000002),
        ]],
        'signed zero'               => [fn() => [
            new SassNumber(0.0),
            new SassNumber(NumberArithmetic::signedZero(true)),
        ]],
        'infinities'                => [fn() => [new SassNumber(INF), new SassNumber(-INF)]],
        'unit spelling'             => [fn() => [
            new SassNumber(1, 'in'),
            new SassNumber(96, 'px'),
        ]],
        'absent and empty unit'     => [fn() => [new SassNumber(1), new SassNumber(1, '')]],
        'ready CSS call'            => [fn() => [
            new SassCssFunction('custom'),
            new SassString('custom()'),
        ]],
        'quoted strings'            => [fn() => [
            new SassString('x'),
            new SassString('x', true),
        ]],
        'string metadata'           => [fn() => [
            new SassString('x'),
            new SassString('x', isSpecialString: true),
        ]],
        'number literal metadata'   => [fn() => [
            new SassNumber(1),
            new SassNumber(1, isLiteral: false),
        ]],
        'list grouping metadata'    => [fn() => [
            new SassList([new SassNumber(1)]),
            new SassList([new SassNumber(1)], parenthesized: 1),
        ]],
        'whitespace'                => [fn() => [new SassString(' x '), new SassString('x')]],
        'unicode and escape text'   => [fn() => [new SassString('é'), new SassString('\e9')]],
        'framing characters'        => [fn() => [
            new SassString("a\0b"),
            new SassString('a:3:{b}'),
        ]],
        'list separators'           => [fn() => [
            new SassList([new SassNumber(1)], 'space'),
            new SassList([new SassNumber(1)], 'comma'),
        ]],
        'list brackets'             => [fn() => [
            new SassList([], 'space'),
            new SassList(
                [],
                'space',
                true,
            ),
        ]],
        'list and map'              => [fn() => [new SassList(), new SassMap([])]],
        'arglist and list'          => [fn() => [
            new SassArgumentList(),
            new SassList([], 'comma'),
        ]],
        'arglist keyword names'     => [fn() => [new SassArgumentList(
            keywords: ['a_b' => new SassNumber(
                1,
            )],
        ), new SassArgumentList(keywords: ['a-b' => new SassNumber(
            1,
        )])]],
        'arglist keyword values'    => [fn() => [new SassArgumentList(
            keywords: ['a' => new SassNumber(
                1,
            )],
        ), new SassArgumentList(keywords: ['a' => new SassNumber(
            2,
        )])]],
        'map order'                 => [function () {
            $one = ['key' => new SassString('one'), 'value' => new SassNumber(1)];
            $two = ['key' => new SassString('two'), 'value' => new SassNumber(2)];

            return [new SassMap([$one, $two]), new SassMap([$two, $one])];
        }],
        'native color space'    => [fn() => [
            new SassColor('rgb', [1.0, 2.0, 3.0]),
            new SassColor('display-p3', [1.0, 2.0, 3.0]),
        ]],
        'missing color channel' => [fn() => [
            new SassColor('rgb', [null, 2.0, 3.0]),
            new SassColor('rgb', [0.0, 2.0, 3.0]),
        ]],
        'missing alpha'         => [fn() => [
            new SassColor(
                'rgb',
                [1.0, 2.0, 3.0],
                null,
            ),
            new SassColor(
                'rgb',
                [1.0, 2.0, 3.0],
                0.0,
            ),
        ]],
        'color origin space'    => [fn() => [
            new SassColor('rgb', [1.0, 2.0, 3.0]),
            new SassColor(
                'rgb',
                [1.0, 2.0, 3.0],
                originColorSpace: 'hsl',
            ),
        ]],
        'precise color origin'  => [fn() => [
            new SassColor('rgb', [1.0, 2.0, 3.0]),
            new SassColor(
                'rgb',
                [1.0, 2.0, 3.0],
                originSrgbChannels: [0.1, 0.2, 0.3],
            ),
        ]],
        'color spelling'        => [fn() => [
            new SassColor(
                'rgb',
                [255.0, 0.0, 0.0],
                representation: 'red',
            ),
            new SassColor(
                'rgb',
                [255.0, 0.0, 0.0],
                representation: '#f00',
            ),
        ]],
        'calculation name'      => [fn() => [
            new SassCalculation('calc', [new SassNumber(1)]),
            new SassCalculation('CALC', [new SassNumber(1)]),
        ]],
        'calculation grouping'  => [fn() => [
            new SassCalculation('calc', [new SassCalculationGroup(new SassNumber(1), 1)]),
            new SassCalculation('calc', [new SassCalculationGroup(new SassNumber(1), 2)]),
        ]],
        'calculation operator'  => [fn() => [
            new SassCalculation('calc', [
                new SassCalculationOperation(
                    CalculationOperator::Add,
                    new SassNumber(1),
                    new SassNumber(2),
                ),
            ]),
            new SassCalculation('calc', [
                new SassCalculationOperation(
                    CalculationOperator::Multiply,
                    new SassNumber(1),
                    new SassNumber(2),
                ),
            ]),
        ]],
        'function name'         => [fn() => [
            new SassFunctionRef('a'),
            new SassFunctionRef('b'),
        ]],
        'function module'       => [fn() => [
            new SassFunctionRef('a'),
            new SassFunctionRef('a', ''),
        ]],
        'function kind'         => [fn() => [
            new SassFunctionRef('a'),
            new SassFunctionRef('a', css: true),
        ]],
        'captured scope'        => [fn() => [
            new SassFunctionRef('a', capturedScope: new Scope()),
            new SassFunctionRef('a', capturedScope: new Scope()),
        ]],
        'function definition'   => [function () {
            $scope = new Scope();

            return [
                new SassFunctionRef('a', lockedDefinition: new CallableDefinition(
                    [],
                    [],
                    $scope,
                    1,
                )),
                new SassFunctionRef('a', lockedDefinition: new CallableDefinition(
                    [],
                    [],
                    $scope,
                    1,
                )),
            ];
        }],
        'builtin binding' => [fn() => [
            new SassFunctionRef('a', builtinBinding: new BuiltinFunctionBinding('math', 'abs')),
            new SassFunctionRef('a', builtinBinding: new BuiltinFunctionBinding('math', 'abs')),
        ]],
        'mixin name'      => [fn() => [new SassMixin('one.a'), new SassMixin('two.a')]],
        'module name'     => [fn() => [
            new SassModule(builtinName: 'math'),
            new SassModule(builtinName: 'meta'),
        ]],
        'module scope'    => [fn() => [
            new SassModule(new Scope()),
            new SassModule(new Scope()),
        ]],
    ]);

    it('does not infer identity from CSS or inspection text', function () {
        $null       = SassNull::instance();
        $literal    = new SassString('null');
        $serializer = new ValueSerializer();
        $inspector  = new ValueInspector();
        $keys       = new ConfigurationIdentity();

        expect($serializer->serialize($null))->toBe($serializer->serialize($literal))
            ->and($inspector->inspect($null))->toBe($inspector->inspect($literal))
            ->and($keys->key(['value' => $null]))->not->toBe($keys->key(['value' => $literal]));
    });

    it('keeps shared bindings stable without traversing live scope contents', function () {
        $scope      = new Scope();
        $definition = new CallableDefinition(
            [],
            [],
            $scope,
            1,
        );
        $binding    = new BuiltinFunctionBinding('math', 'abs');
        $keys       = new ConfigurationIdentity();

        $values = [
            'function' => new SassFunctionRef(
                'saved',
                capturedScope: $scope,
                lockedDefinition: $definition,
                builtinBinding: $binding,
            ),
            'mixin'    => new SassMixin('saved', $definition),
            'module'   => new SassModule($scope),
        ];

        $before = $keys->key($values);
        $scope->setFunction('saved', $definition);
        $scope->addModule('self', $scope);

        expect($keys->key($values))->toBe($before)
            ->and($keys->key([
                'function' => new SassFunctionRef(
                    'saved',
                    capturedScope: $scope,
                    lockedDefinition: $definition,
                    builtinBinding: $binding,
                ),
                'mixin'    => new SassMixin('saved', $definition),
                'module'   => new SassModule($scope),
            ]))->toBe($before);
    });

    it('does not retain handles and never reuses an expired reference identity', function () {
        $keys      = new ConfigurationIdentity();
        $scope     = new Scope();
        $module    = new SassModule($scope);
        $reference = WeakReference::create($scope);
        $first     = $keys->key(['module' => $module]);

        unset($scope, $module);

        expect($reference->get())->toBeNull()
            ->and($keys->key(['module' => new SassModule(new Scope())]))->not->toBe($first);
    });

    it('preserves keywords without consuming them and distinguishes their order', function () {
        $one    = new SassNumber(1);
        $two    = new SassNumber(2);
        $args   = new SassArgumentList([$one], keywords: ['1' => $one, 'other' => $two]);
        $access = new ArgumentListKeywordAccess();
        $keys   = new ConfigurationIdentity();

        expect($keys->key(['args' => $args]))->not->toBe(
            $keys->key(['args' => new SassArgumentList([
                $one,
            ], keywords: ['other' => $two, '1' => $one])]),
        )
            ->and($access->wereAccessed($args))->toBeFalse()
            ->and($args->keywords[1])->toBe($one);
    });

    it(
        'retains opaque color representation structures without treating them as evaluated values',
        function () {
            $number = new SassNumber(1);

            $structures = [
                new SassCssFunction('var', [new SassString('--x')]),
                new SassCalculation('calc', [
                    new SassCssFunction('var', [new SassString('--x')]),
                ]),
                new SassCalculationOperation(
                    CalculationOperator::Add,
                    $number,
                    $number,
                ),
                new SassCalculationGroup($number, 2),
                new SassCalculationSequence([$number, new SassString('var(--x)')]),
                CalculationOperator::Divide,
                new SassSlashOperator(),
                new SassArgumentList([$number], keywords: ['x' => $number]),
                new SassList([new SassSlashOperator()], 'space'),
                new SassMap([['key' => new SassString('key'), 'value' => $number]]),
            ];

            $hint  = new SassCssFunction('rgb', $structures);
            $color = new SassColor(
                'rgb',
                [1.0, 2.0, 3.0],
                representation: $hint,
            );
            $keys  = new ConfigurationIdentity();

            expect($keys->key(['color' => $color]))->toBe(
                $keys->key(['color' => new SassColor('rgb', [
                    1.0,
                    2.0,
                    3.0,
                ], representation: new SassCssFunction('rgb', $structures))]),
            )
                ->and($keys->key(['color' => $color]))->not->toBe(
                    $keys->key(['color' => new SassColor('rgb', [
                        1.0,
                        2.0,
                        3.0,
                    ], representation: new SassCssFunction('rgba', $structures))]),
                )
                ->and($color->representation)->toBe($hint)
                ->and($hint->arguments)->toBe($structures);
        },
    );

    it(
        'guards unresolved values and recovers without changing an existing key',
        function (Closure $create) {
            $keys   = new ConfigurationIdentity();
            $number = new SassNumber(NAN);
            $before = $keys->key(['number' => $number]);

            expect(fn() => $keys->key(['invalid' => $create()]))->toThrow(LogicException::class)
                ->and($keys->key(['number' => $number]))->toBe($before);
        },
    )->with([
        'operation'                => [fn() => new SassCalculationOperation(
            CalculationOperator::Add,
            new SassNumber(1),
            new SassNumber(2),
        )],
        'group'                    => [fn() => new SassCalculationGroup(new SassNumber(1))],
        'sequence'                 => [fn() => new SassCalculationSequence()],
        'operator'                 => [fn() => CalculationOperator::Add],
        'slash'                    => [fn() => new SassSlashOperator()],
        'unknown'                  => [fn() => new class implements SassValue {}],
        'unknown hint'             => [fn() => new SassColor(
            'rgb',
            [
                1.0,
                2.0,
                3.0,
            ],
            representation: new SassCssFunction(
                'rgb',
                [new class implements SassValue {}],
            ),
        )],
    ]);
});
