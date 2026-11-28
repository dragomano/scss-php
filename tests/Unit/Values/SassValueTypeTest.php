<?php

declare(strict_types=1);

use Bugo\SCSS\Output\CssFunctionResultBuilder;
use Bugo\SCSS\Runtime\BuiltinFunctionBinding;
use Bugo\SCSS\Runtime\CallableDefinition;
use Bugo\SCSS\Runtime\Scope;
use Bugo\SCSS\Values\CalculationOperator;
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
use Bugo\SCSS\Values\SassValueType;

describe('Sass value types', function () {
    it(
        'reports the semantic type without depending on text or contents',
        function (Closure $create, string $expected) {
            $value    = $create();
            $snapshot = serialize($value);

            expect(SassValueType::fromValue($value)->value)->toBe($expected)
                ->and(SassValueType::fromValue($value)->value)->toBe($expected)
                ->and(serialize($value))->toBe($snapshot);
        },
    )->with([
        'true'                       => [fn() => SassBoolean::fromBool(true), 'bool'],
        'false'                      => [fn() => SassBoolean::fromBool(false), 'bool'],
        'null'                       => [fn() => SassNull::instance(), 'null'],
        'zero'                       => [fn() => new SassNumber(0), 'number'],
        'signed zero'                => [fn() => new SassNumber(-1.0 * 0.0), 'number'],
        'non-finite compound number' => [fn() => new SassNumber(NAN, 'px/s'), 'number'],
        'literal null'               => [fn() => new SassString('null'), 'string'],
        'quoted color name'          => [fn() => new SassString('red', true), 'string'],
        'function-looking text'      => [fn() => new SassString('calc(1px + 2%)'), 'string'],
        'empty list'                 => [fn() => new SassList(), 'list'],
        'bracketed empty list'       => [fn() => new SassList(
            [],
            'comma',
            true,
        ), 'list'],
        'heterogeneous list'         => [fn() => new SassList([
            new SassNumber(1),
            SassNull::instance(),
        ], 'slash'), 'list'],
        'empty map'                  => [fn() => new SassMap([]), 'map'],
        'nonempty map'               => [fn() => new SassMap([['key' => new SassString(
            'a',
        ), 'value' => new SassNumber(
            1,
        )]]), 'map'],
        'empty argument list'        => [fn() => new SassArgumentList(), 'arglist'],
        'keyword-only argument list' => [fn() => new SassArgumentList(
            keywords: ['value' => SassNull::instance()],
        ), 'arglist'],
        'positional argument list'   => [fn() => new SassArgumentList([
            new SassNumber(1),
        ]), 'arglist'],
        'native color'               => [fn() => new SassColor('rgb', [
            255.0,
            0.0,
            0.0,
        ]), 'color'],
        'color with opaque hint'     => [fn() => new SassColor(
            'oklch',
            [
                null,
                NAN,
                INF,
            ],
            null,
            representation: new SassCssFunction('not-a-color'),
        ), 'color'],
        'ready css function'        => [fn() => new SassCssFunction('calc', [
            new SassNumber(1),
        ]), 'function'],
        'ready url'                 => [fn() => new SassCssFunction('url', [
            new SassString('img'),
        ]), 'string'],
        'user function'              => [fn() => new SassFunctionRef('f'), 'function'],
        'css function reference'     => [fn() => new SassFunctionRef(
            'calc',
            css: true,
        ), 'function'],
        'builtin function'           => [fn() => new SassFunctionRef(
            'alias',
            builtinBinding: new BuiltinFunctionBinding('math', 'round'),
        ), 'function'],
        'mixin'                      => [fn() => new SassMixin('theme.button'), 'mixin'],
        'module'                     => [fn() => new SassModule(builtinName: 'math'), 'module'],
        'ready css result'           => [fn() => (new CssFunctionResultBuilder())->build(
            'calc',
            [new SassString('var(--x)')],
        ), 'string'],
    ]);

    it(
        'classifies every genuine calculation independently of its spelling',
        function (string $name) {
            expect(SassValueType::fromValue(new SassCalculation(strtoupper($name), [
                new SassString('var(--x)'),
            ])), )->toBe(SassValueType::Calculation);
        },
    )->with(SassCalculation::SUPPORTED_FUNCTIONS);

    it(
        'rejects standalone syntax structures that are not prepared semantic values',
        function (Closure $create) {
            $value = $create();

            expect(fn() => SassValueType::fromValue($value))
                ->toThrow(
                    LogicException::class,
                    'Sass value type is not prepared: ' . $value::class,
                );
        },
    )->with([
        'operator'  => [fn() => CalculationOperator::Add],
        'operation' => [fn() => new SassCalculationOperation(
            CalculationOperator::Add,
            new SassNumber(1),
            new SassNumber(2),
        )],
        'group'     => [fn() => new SassCalculationGroup(new SassNumber(1))],
        'sequence'  => [fn() => new SassCalculationSequence([new SassString('var(--x)')])],
        'slash'     => [fn() => new SassSlashOperator()],
        'unknown'   => [fn() => new class implements SassValue {}],
    ]);

    it(
        'does not traverse collection items, calculation arguments or live bindings',
        function () {
            $opaque     = new class implements SassValue {};
            $scope      = new Scope();
            $definition = new CallableDefinition(
                [],
                [],
                $scope,
                1,
            );
            $function   = new SassFunctionRef(
                'saved',
                capturedScope: $scope,
                lockedDefinition: $definition,
            );
            $scope->setVariable('later', new SassNumber(2));

            expect(SassValueType::fromValue(new SassList([$opaque])))->toBe(SassValueType::List)
                ->and(
                    SassValueType::fromValue(
                        new SassMap([['key' => $opaque, 'value' => $opaque]]),
                    ),
                )->toBe(
                    SassValueType::Map,
                )
                ->and(SassValueType::fromValue(new SassArgumentList([
                    $opaque,
                ], keywords: ['raw' => $opaque])), )->toBe(SassValueType::ArgList)
                ->and(SassValueType::fromValue(new SassCalculation('calc', [$opaque])))->toBe(
                    SassValueType::Calculation,
                )
                ->and(SassValueType::fromValue($function))->toBe(SassValueType::Function)
                ->and($function->capturedScope)->toBe($scope)
                ->and($function->lockedDefinition)->toBe($definition)
                ->and(SassValueType::fromValue(new SassModule($scope)))->toBe(
                    SassValueType::Module,
                );
        },
    );
});
