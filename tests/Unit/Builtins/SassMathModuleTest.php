<?php

declare(strict_types=1);

use Bugo\SCSS\Builtins\SassMathModule;
use Bugo\SCSS\Exceptions\BuiltinArgumentException;
use Bugo\SCSS\Exceptions\DeferToCssFunctionException;
use Bugo\SCSS\Exceptions\IncompatibleUnitsException;
use Bugo\SCSS\Exceptions\InvalidArgumentTypeException;
use Bugo\SCSS\Exceptions\MissingArgumentException;
use Bugo\SCSS\Exceptions\MissingFunctionArgumentsException;
use Bugo\SCSS\Runtime\BuiltinCallContext;
use Bugo\SCSS\Values\SassBoolean;
use Bugo\SCSS\Values\SassCssFunction;
use Bugo\SCSS\Values\SassNull;
use Bugo\SCSS\Values\SassNumber;
use Bugo\SCSS\Values\SassString;
use Random\Engine\Mt19937;
use Random\Randomizer;

describe('SassMathModule', function () {
    beforeEach(function () {
        $this->module = new SassMathModule();
    });

    it('exposes metadata', function () {
        expect($this->module->getName())->toBe('math')
            ->and($this->module->getFunctions())->toBe([
                'abs',
                'acos',
                'asin',
                'atan',
                'atan2',
                'ceil',
                'clamp',
                'compatible',
                'cos',
                'div',
                'floor',
                'hypot',
                'is-unitless',
                'log',
                'max',
                'min',
                'percentage',
                'pow',
                'random',
                'round',
                'sin',
                'sqrt',
                'tan',
                'unit',
            ])
            ->and($this->module->getFunctions())->toHaveCount(24)
            ->and($this->module->getVariables())->toHaveKeys([
                'e',
                'pi',
                'epsilon',
                'max-safe-integer',
                'min-safe-integer',
                'max-number',
                'min-number',
            ])
            ->and($this->module->getGlobalAliases())->toBe([
                'abs'        => 'abs',
                'acos'       => 'acos',
                'asin'       => 'asin',
                'atan'       => 'atan',
                'atan2'      => 'atan2',
                'ceil'       => 'ceil',
                'clamp'      => 'clamp',
                'cos'        => 'cos',
                'floor'      => 'floor',
                'log'        => 'log',
                'max'        => 'max',
                'min'        => 'min',
                'percentage' => 'percentage',
                'pow'        => 'pow',
                'random'     => 'random',
                'round'      => 'round',
                'sin'        => 'sin',
                'sqrt'       => 'sqrt',
                'tan'        => 'tan',
                'unit'       => 'unit',
                'comparable' => 'compatible',
                'unitless'   => 'is-unitless',
            ]);
    });

    it('exposes numeric constants as variables', function () {
        $variables = $this->module->getVariables();

        expect($variables['epsilon'])->toBeInstanceOf(SassNumber::class)
            ->and($variables['epsilon']->value)->toBeGreaterThan(0)
            ->and($variables['epsilon']->value)->toBeLessThan(1)
            ->and($variables['max-safe-integer']->value)->toBe(9007199254740991)
            ->and($variables['min-safe-integer']->value)->toBe(-9007199254740991);
    });

    it('evaluates abs', function () {
        $result = $this->module->call(
            'abs',
            [new SassNumber(-10, 'px')],
            [],
        );

        expect($result->value)->toBe(10)->and($result->unit)->toBe('px');
    });

    it('evaluates acos', function () {
        $result = $this->module->call(
            'acos',
            [new SassNumber(0)],
            [],
        );
        expect($result->unit)->toBe('deg')->and($result->value)->toBeCloseTo(90.0, 0.001);
    });

    it('evaluates asin', function () {
        $result = $this->module->call(
            'asin',
            [new SassNumber(1)],
            [],
        );

        expect($result->value)->toBeCloseTo(90.0, 0.001);
    });

    it('evaluates atan', function () {
        $result = $this->module->call(
            'atan',
            [new SassNumber(1)],
            [],
        );

        expect($result->value)->toBeCloseTo(45.0, 0.001);
    });

    it('evaluates atan2', function () {
        $result = $this->module->call(
            'atan2',
            [new SassNumber(1), new SassNumber(1)],
            [],
        );

        expect($result->value)->toBeCloseTo(45.0, 0.001);
    });

    it('throws for atan2 with incompatible units', function () {
        expect(fn() => $this->module->call(
            'atan2',
            [
                new SassNumber(1, 'px'),
                new SassNumber(1, 's'),
            ],
            [],
        ), )
            ->toThrow(IncompatibleUnitsException::class);
    });

    it('distinguishes calculation and module atan2 unit policies', function () {
        $context = new BuiltinCallContext(builtinDisplayName: 'math.atan2');
        $result  = $this->module->call(
            'atan2',
            [new SassNumber(1, '%'), new SassNumber(1, '%')],
            [],
            $context,
        );

        expect($result)->toBeInstanceOf(SassNumber::class);
        /** @var SassNumber $result */
        expect($result->value)->toBe(45.0)->and($result->unit)->toBe('deg')
            ->and(fn() => $this->module->call(
                'atan2',
                [
                    new SassNumber(1, 'px'),
                    new SassNumber(1, 'em'),
                ],
                [],
                $context,
            ), )
            ->toThrow(IncompatibleUnitsException::class);
    });

    it('evaluates ceil', function () {
        $result = $this->module->call(
            'ceil',
            [new SassNumber(1.2, 'px')],
            [],
        );

        expect($result->value)->toBe(2)->and($result->unit)->toBe('px');
    });

    it('evaluates clamp', function () {
        $result = $this->module->call(
            'clamp',
            [new SassNumber(1), new SassNumber(10), new SassNumber(5)],
            [],
        );

        expect($result->value)->toBe(5);
    });

    it('selects clamp semantics from the existing call context', function () {
        $arguments   = [
            new SassNumber(1, 'px'),
            new SassNumber(NAN, 'px'),
            new SassNumber(1, 'px'),
        ];
        $calculation = $this->module->call(
            'clamp',
            $arguments,
            [],
            new BuiltinCallContext(builtinDisplayName: 'clamp'),
        );
        $math        = $this->module->call(
            'clamp',
            $arguments,
            [],
            new BuiltinCallContext(builtinDisplayName: 'math.clamp'),
        );

        expect($calculation)->toBeInstanceOf(SassNumber::class)->and($math)->toBeInstanceOf(
            SassNumber::class,
        );
        /** @var SassNumber $calculation */
        /** @var SassNumber $math */
        expect($calculation->value)->toBeNan()->and($calculation->unit)->toBe('px')
            ->and($math->value)->toBe(1)->and($math->unit)->toBe('px');
    });

    it(
        'rejects missing and incompatible units in math clamp',
        function (?string $valueUnit, string $maximumUnit) {
            expect(fn() => $this->module->call('clamp', [
                new SassNumber(0, 'px'), new SassNumber(1, $valueUnit), new SassNumber(
                    2,
                    $maximumUnit,
                ),
            ], [], new BuiltinCallContext(builtinDisplayName: 'math.clamp')))->toThrow(
                MissingFunctionArgumentsException::class,
            );
        },
    )->with([[null, 'px'], ['px', 's'], ['em', 'px']]);

    it('returns min and middle values for clamp and rethrows non-css errors', function () {
        $min    = $this->module->call(
            'clamp',
            [new SassNumber(10), new SassNumber(5), new SassNumber(20)],
            [],
        );
        $middle = $this->module->call(
            'clamp',
            [new SassNumber(1), new SassNumber(3), new SassNumber(5)],
            [],
        );

        expect($min->value)->toBe(10)
            ->and($middle->value)->toBe(3)
            ->and(fn() => $this->module->call('clamp', [new SassNumber(1)], []))
            ->toThrow(MissingArgumentException::class);
    });

    it('evaluates compatible', function () {
        $result = $this->module->call(
            'compatible',
            [new SassNumber(1, 'px'), new SassNumber(2, 'px')],
            [],
        );

        expect($result)->toBeInstanceOf(SassBoolean::class)
            ->and($result->value)->toBeTrue();
    });

    it('evaluates cos', function () {
        $result = $this->module->call(
            'cos',
            [new SassNumber(0, 'deg')],
            [],
        );

        expect($result->value)->toBeCloseTo(1.0, 0.001);
    });

    it('evaluates div', function () {
        $result = $this->module->call(
            'div',
            [new SassNumber(10, 'px'), new SassNumber(2)],
            [],
        );

        expect($result->value)->toBe(5.0)->and($result->unit)->toBe('px');
    });

    it(
        'cancels compatible units in the computed division result',
        function (SassNumber $left, SassNumber $right, float $expected) {
            $result = $this->module->call(
                'div',
                [$left, $right],
                [],
            );

            expect($result)->toBeInstanceOf(SassNumber::class);
            /** @var SassNumber $result */
            expect($result->value)->toBeCloseTo($expected)
                ->and($result->unit)->toBeNull();
        },
    )->with([
        [new SassNumber(6, 'in'), new SassNumber(3, 'px'), 192.0],
        [new SassNumber(6000, 'ms'), new SassNumber(3, 's'), 2.0],
        [new SassNumber(180, 'deg'), new SassNumber(1, 'turn'), 0.5],
    ]);

    it('handles division by zero edge cases', function () {
        $nan              = $this->module->call(
            'div',
            [new SassNumber(0), new SassNumber(0)],
            [],
        );
        $positiveInfinity = $this->module->call(
            'div',
            [new SassNumber(10), new SassNumber(0)],
            [],
        );
        $negativeInfinity = $this->module->call(
            'div',
            [new SassNumber(-10), new SassNumber(0)],
            [],
        );

        expect(is_nan($nan->value))->toBeTrue()
            ->and($positiveInfinity->value)->toBe(INF)
            ->and($negativeInfinity->value)->toBe(-INF);
    });

    it('evaluates floor', function () {
        $result = $this->module->call(
            'floor',
            [new SassNumber(1.8, 'px')],
            [],
        );

        expect($result->value)->toBe(1)->and($result->unit)->toBe('px');
    });

    it('evaluates hypot', function () {
        $result = $this->module->call(
            'hypot',
            [new SassNumber(3), new SassNumber(4)],
            [],
        );

        expect($result->value)->toBeCloseTo(5.0, 0.001);
    });

    it('throws for empty or incompatible hypot inputs', function () {
        expect(fn() => $this->module->call('hypot', [], []))
            ->toThrow(BuiltinArgumentException::class)
            ->and(fn() => $this->module->call(
                'hypot',
                [
                    new SassNumber(3, 'px'),
                    new SassNumber(4, 's'),
                ],
                [],
            ), )
            ->toThrow(IncompatibleUnitsException::class);
    });

    it('evaluates is-unitless', function () {
        $result = $this->module->call(
            'is-unitless',
            [new SassNumber(3)],
            [],
        );

        expect($result)->toBeInstanceOf(SassBoolean::class)
            ->and($result->value)->toBeTrue();
    });

    it('evaluates log', function () {
        $result = $this->module->call(
            'log',
            [new SassNumber(8), new SassNumber(2)],
            [],
        );

        expect($result->value)->toBeCloseTo(3.0, 0.001);
    });

    it('handles log edge cases', function () {
        $baseZero = $this->module->call(
            'log',
            [new SassNumber(8), new SassNumber(0)],
            [],
        );
        $baseOne  = $this->module->call(
            'log',
            [new SassNumber(8), new SassNumber(1)],
            [],
        );
        $natural  = $this->module->call(
            'log',
            [new SassNumber(8)],
            [],
        );

        expect($baseZero->value)->toBe(-0.0)
            ->and(fdiv(1.0, $baseZero->value))->toBe(-INF)
            ->and($baseOne->value)->toBe(INF)
            ->and($natural->value)->toBeCloseTo(log(8), 0.000001);
    });

    it('keeps an optional null logarithm base in named module calls', function () {
        $result = $this->module->call(
            'log',
            [],
            [
                'number' => new SassNumber(M_E),
                'base'   => SassNull::instance(),
            ],
            new BuiltinCallContext(builtinDisplayName: 'math.log'),
        );

        expect($result)->toBeInstanceOf(SassNumber::class);
        /** @var SassNumber $result */
        expect($result->value)->toBeCloseTo(1.0, 1e-12)->and($result->unit)->toBeNull();
    });

    it('evaluates max', function () {
        $result = $this->module->call(
            'max',
            [new SassNumber(1), new SassNumber(5), new SassNumber(2)],
            [],
        );

        expect($result->value)->toBe(5);
    });

    it('evaluates min', function () {
        $result = $this->module->call(
            'min',
            [new SassNumber(1), new SassNumber(5), new SassNumber(2)],
            [],
        );

        expect($result->value)->toBe(1);
    });

    it(
        'rethrows missing-argument errors for max and missing-or-unitful unitless arguments',
        function () {
            expect(fn() => $this->module->call('max', [], []))
                ->toThrow(
                    BuiltinArgumentException::class,
                    'At least one argument must be passed.',
                )
                ->and(fn() => $this->module->call('sqrt', [], []))
                ->toThrow(MissingArgumentException::class, 'Missing argument $number.')
                ->and(fn() => $this->module->call('sqrt', [new SassNumber(9, 'px')], []))
                ->toThrow(
                    MissingFunctionArgumentsException::class,
                    'expects a unitless number',
                );
        },
    );

    it('evaluates percentage', function () {
        $result = $this->module->call(
            'percentage',
            [new SassNumber(0.25)],
            [],
        );

        expect($result->value)->toBe(25.0)->and($result->unit)->toBe('%');
    });

    it('evaluates pow', function () {
        $result = $this->module->call(
            'pow',
            [new SassNumber(2), new SassNumber(3)],
            [],
        );

        expect($result->value)->toBe(8.0);
    });

    it('evaluates random without a numeric limit', function (bool $passNull) {
        $arguments = $passNull ? [SassNull::instance()] : [];
        $result    = $this->module->call('random', $arguments, []);

        expect($result->value)->toBeFloat()->toBeGreaterThanOrEqual(0)->toBeLessThan(1)
            ->and($result->unit)->toBeNull();
    })->with([
        'omitted' => false,
        'null'    => true,
    ]);

    it('evaluates random with an inclusive integer limit', function (int|float $limit) {
        $result = $this->module->call('random', [new SassNumber($limit)], []);

        expect($result->value)->toBeInt()->toBeGreaterThanOrEqual(1)->toBeLessThanOrEqual(
            $limit,
        );
    })->with([1, 3, 3.0, PHP_INT_MAX]);

    it('reproduces random results with a seeded engine', function () {
        $expected = new Randomizer(new Mt19937(42));
        $module   = new SassMathModule(new Randomizer(new Mt19937(42)));

        expect($module->call('random', [], []))->toEqual(new SassNumber($expected->nextFloat()))
            ->and($module->call('random', [new SassNumber(3)], []))
            ->toEqual(new SassNumber($expected->getInt(1, 3)));
    });

    it('throws for invalid random limits', function (int|float $limit) {
        expect(fn() => $this->module->call('random', [new SassNumber($limit)], []))
            ->toThrow(BuiltinArgumentException::class, 'limit must be a positive integer');
    })->with([
        'zero'              => 0,
        'negative'          => -1,
        'fractional'        => 1.5,
        'infinite'          => INF,
        'NaN'               => NAN,
        'above PHP int max' => PHP_INT_MAX + 1.0,
    ]);

    it('ignores units on the random limit', function () {
        $result = $this->module->call('random', [new SassNumber(1, 'px')], []);

        expect($result)->toEqual(new SassNumber(1));
    });

    it('evaluates round', function () {
        $result = $this->module->call(
            'round',
            [new SassNumber(1.8, 'px')],
            [],
        );

        expect($result->value)->toBe(2)->and($result->unit)->toBe('px');
    });

    it('rethrows non-css errors for abs and round', function () {
        expect(fn() => $this->module->call('abs', [], []))
            ->toThrow(MissingArgumentException::class)
            ->and(fn() => $this->module->call('round', [], []))
            ->toThrow(MissingArgumentException::class);
    });

    it('evaluates sin', function () {
        $result = $this->module->call(
            'sin',
            [new SassNumber(90, 'deg')],
            [],
        );

        expect($result->value)->toBeCloseTo(1.0, 0.001);
    });

    it('evaluates sqrt', function () {
        $result = $this->module->call(
            'sqrt',
            [new SassNumber(9)],
            [],
        );

        expect($result->value)->toBe(3.0);
    });

    it('evaluates tan', function () {
        $result = $this->module->call(
            'tan',
            [new SassNumber(45, 'deg')],
            [],
        );

        expect($result->value)->toBeCloseTo(1.0, 0.01);
    });

    it('evaluates unit', function () {
        $result = $this->module->call(
            'unit',
            [new SassNumber(10, 'px')],
            [],
        );

        expect($result->value)->toBe('px');
    });

    it('uses raw arguments when formatting deprecated global math suggestions', function () {
        $warnings = [];
        $context  = new BuiltinCallContext(
            logWarning: static function (string $message) use (&$warnings): void {
                $warnings[] = $message;
            },
            rawArguments: [new SassString('quoted', true), SassBoolean::fromBool(true)],
        );

        $this->module->call(
            'max',
            [new SassNumber(1), new SassNumber(2)],
            [],
            $context,
        );

        expect($warnings)->toHaveCount(1)
            ->and($warnings[0])->toContain('max() is deprecated')
            ->and($warnings[0])->toContain('math.max("quoted", true)');
    });

    it('converts unitless turn and grad angles to radians for trig functions', function () {
        $unitless = $this->module->call(
            'cos',
            [new SassNumber(M_PI)],
            [],
        );
        $turn     = $this->module->call(
            'sin',
            [new SassNumber(0.25, 'turn')],
            [],
        );
        $grad     = $this->module->call(
            'sin',
            [new SassNumber(100, 'grad')],
            [],
        );

        expect($unitless->value)->toBeCloseTo(-1.0, 0.001)
            ->and($turn->value)->toBeCloseTo(1.0, 0.001)
            ->and($grad->value)->toBeCloseTo(1.0, 0.001);
    });

    it('throws for unsupported trig units', function () {
        expect(fn() => $this->module->call('tan', [new SassNumber(1, 'px')], []))
            ->toThrow(BuiltinArgumentException::class, 'unitless, deg, rad, grad, or turn');
    });

    it(
        'rethrows non-css errors for inverse trigonometric, periodic and logarithmic functions',
        function () {
            expect(fn() => $this->module->call('acos', [], []))
                ->toThrow(MissingArgumentException::class, 'Missing argument $number.')
                ->and(fn() => $this->module->call('asin', [], []))
                ->toThrow(MissingArgumentException::class, 'Missing argument $number.')
                ->and(fn() => $this->module->call('atan', [], []))
                ->toThrow(MissingArgumentException::class, 'Missing argument $number.')
                ->and(fn() => $this->module->call('atan2', [], []))
                ->toThrow(MissingArgumentException::class, 'Missing argument $y.')
                ->and(fn() => $this->module->call('cos', [], []))
                ->toThrow(MissingArgumentException::class, 'Missing argument $number.')
                ->and(fn() => $this->module->call('sin', [], []))
                ->toThrow(MissingArgumentException::class, 'Missing argument $number.')
                ->and(fn() => $this->module->call('tan', [], []))
                ->toThrow(MissingArgumentException::class, 'Missing argument $number.')
                ->and(fn() => $this->module->call('log', [], []))
                ->toThrow(MissingArgumentException::class, 'Missing argument $number.');
        },
    );

    it(
        'defers unresolved operands from builtin numeric functions',
        function (string $function, array $remaining) {
            $operand = new SassCssFunction('var', [new SassString('--value')]);

            expect(fn() => $this->module->call($function, [$operand, ...$remaining], []))
                ->toThrow(DeferToCssFunctionException::class, 'expects number');
        },
    )->with([
        'sin' => ['sin', []],
        'asin' => ['asin', []],
        'atan2' => ['atan2', [new SassNumber(2)]],
        'log' => ['log', []],
        'pow' => ['pow', [new SassNumber(2)]],
        'sqrt' => ['sqrt', []],
    ]);

    it(
        'defers global atan2 for calculations with unresolved relative unit conversions',
        function (string $unit, string $otherUnit) {
            $values = [new SassNumber(1, $unit), new SassNumber(2, $otherUnit)];

            expect(fn() => $this->module->call('atan2', $values, []))
                ->toThrow(DeferToCssFunctionException::class, 'emitted as a CSS function');
        },
    )->with([['%', 'px'], ['em', 'px']]);

    it('preserves the signs of infinite unquoted constants', function () {
        $max = $this->module->call(
            'max',
            [new SassString('infinity'), new SassNumber(0)],
            [],
        );
        $min = $this->module->call(
            'min',
            [new SassString('-infinity'), new SassNumber(0)],
            [],
        );

        expect($max->value)->toBe(INF)
            ->and($min->value)->toBe(-INF);
    });

    it('throws for atan2 mixing unitless and unitful arguments', function () {
        expect(fn() => $this->module->call(
            'atan2',
            [
                new SassNumber(1, 'px'),
                new SassNumber(2),
            ],
            [],
        ), )
            ->toThrow(
                IncompatibleUnitsException::class,
                'atan2() (math module) arguments must have compatible units',
            )
            ->and(fn() => $this->module->call(
                'atan2',
                [
                    new SassNumber(1),
                    new SassNumber(2, 'px'),
                ],
                [],
            ), )
            ->toThrow(
                IncompatibleUnitsException::class,
                'atan2() (math module) arguments must have compatible units',
            );
    });

    it(
        'rethrows invalid argument type errors from math.div for non-string values',
        function () {
            expect(fn() => $this->module->call(
                'div',
                [
                    SassBoolean::fromBool(true),
                    SassBoolean::fromBool(true),
                ],
                [],
            ), )
                ->toThrow(
                    InvalidArgumentTypeException::class,
                    'div() (math module) expects number, got',
                );
        },
    );

    it(
        'rebaselines comparison unit when a unitless number is followed by unitful numbers',
        function () {
            $max = $this->module->call(
                'max',
                [new SassNumber(1), new SassNumber(2, 'px')],
                [],
            );
            $min = $this->module->call(
                'min',
                [new SassNumber(3), new SassNumber(1, 'px'), new SassNumber(2, 'px')],
                [],
            );

            expect($max->value)->toBe(2)
                ->and($max->unit)->toBe('px')
                ->and($min->value)->toBe(1)
                ->and($min->unit)->toBe('px');
        },
    );

    it('accepts named mathematical constants as unquoted string arguments', function () {
        $pi    = $this->module->call(
            'abs',
            [new SassString('PI')],
            [],
        );
        $e     = $this->module->call(
            'abs',
            [new SassString(' e ')],
            [],
        );
        $nan   = $this->module->call(
            'abs',
            [new SassString('nan')],
            [],
        );
        $sqrt  = $this->module->call(
            'sqrt',
            [new SassString('pi')],
            [],
        );

        expect($pi->value)->toBeCloseTo(M_PI, 0.0001)
            ->and($e->value)->toBeCloseTo(M_E, 0.0001)
            ->and(is_nan($nan->value))->toBeTrue()
            ->and($sqrt->value)->toBeCloseTo(sqrt(M_PI), 0.0001);
    });

    it(
        'falls back to evaluated positional arguments in deprecated suggestions without raw arguments',
        function () {
            $warnings = [];
            $context  = new BuiltinCallContext(
                logWarning: static function (string $message) use (
                    &$warnings
                ): void {
                    $warnings[] = $message;
                },
            );

            $this->module->call(
                'max',
                [new SassNumber(1), new SassNumber(2)],
                [],
                $context,
            );

            expect($warnings)->toHaveCount(1)
                ->and($warnings[0])->toContain('max() is deprecated')
                ->and($warnings[0])->toContain('math.max(1, 2)');
        },
    );
});
