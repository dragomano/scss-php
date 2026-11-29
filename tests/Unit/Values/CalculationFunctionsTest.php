<?php

declare(strict_types=1);

use Bugo\SCSS\Exceptions\IncompatibleUnitsException;
use Bugo\SCSS\Exceptions\InvalidCssValueException;
use Bugo\SCSS\Values\CalculationOperator;
use Bugo\SCSS\Values\CalculationSimplifier;
use Bugo\SCSS\Values\NumberArithmetic;
use Bugo\SCSS\Values\SassCalculation;
use Bugo\SCSS\Values\SassCalculationGroup;
use Bugo\SCSS\Values\SassCalculationOperation;
use Bugo\SCSS\Values\SassCalculationSequence;
use Bugo\SCSS\Values\SassCssFunction;
use Bugo\SCSS\Values\SassNumber;
use Bugo\SCSS\Values\SassString;

describe('Prepared calculation functions', function () {
    it(
        'uses numeric kernels with function-specific units and winner selection',
        function (string $name, array $arguments, float $expected, ?string $unit) {
            $value    = new SassCalculation($name, $arguments);
            $snapshot = serialize($value);
            $result   = (new CalculationSimplifier())->simplify($value);

            expect($result)->toBeInstanceOf(SassNumber::class);
            /** @var SassNumber $result */
            expect($result->value)->toBeCloseTo($expected, 1e-12)
                ->and($result->unit)->toBe($unit)
                ->and(serialize($value))->toBe($snapshot);
        },
    )->with([
        ['min', [new SassNumber(96, 'px'), new SassNumber(2, 'in')], 96.0, 'px'],
        ['max', [new SassNumber(96, 'px'), new SassNumber(2, 'in')], 2.0, 'in'],
        ['MAX', [new SassNumber(3)], 3.0, null],
        ['min', [new SassNumber(1), new SassNumber(2, 'px')], 1.0, null],
        ['max', [new SassNumber(1, 'px'), new SassNumber(2), new SassNumber(3, 's')], 3.0, 's'],
        ['min', [new SassNumber(2, 'foo'), new SassNumber(1, 'foo')], 1.0, 'foo'],
        ['min', [new SassNumber(2, '%'), new SassNumber(1, '%')], 1.0, '%'],
        ['min', [new SassNumber(1, 'px*s'), new SassNumber(2, 'px*s')], 1.0, 'px*s'],
        ['hypot', [new SassNumber(3, 'in'), new SassNumber(384, 'px')], 5.0, 'in'],
        ['hypot', [new SassNumber(-3)], 3.0, null],
        ['hypot', [new SassNumber(3, 'foo'), new SassNumber(4, 'foo')], 5.0, 'foo'],
        ['sign', [new SassNumber(-3, 'px')], -1.0, 'px'],
        ['sign', [new SassNumber(3, 'px*s')], 1.0, 'px*s'],
        ['sign', [new SassNumber(0, '%')], 0.0, '%'],
        ['exp', [new SassNumber(1)], M_E, null],
        ['exp', [new SassNumber(0, '')], 1.0, null],
        ['mod', [new SassNumber(-7, 'px'), new SassNumber(4, 'px')], 1.0, 'px'],
        ['rem', [new SassNumber(-7, 'px'), new SassNumber(4, 'px')], -3.0, 'px'],
        ['mod', [new SassNumber(7, 'in'), new SassNumber(384, 'px')], 3.0, 'in'],
        ['rem', [new SassNumber(7, '%'), new SassNumber(4, '%')], 3.0, '%'],
    ]);

    it(
        'retains possible CSS calculations without comparing relative or unknown units numerically',
        function (string $name, array $arguments) {
            $value      = new SassCalculation($name, $arguments);
            $simplifier = new CalculationSimplifier();

            expect($simplifier->simplify($value))->toBe($value)
                ->and($simplifier->simplify($value))->toBe($value);
        },
    )->with([
        ['min', [new SassNumber(1, 'em'), new SassNumber(2, 'vw')]],
        ['max', [new SassNumber(1, 'foo'), new SassNumber(2, 'bar')]],
        ['max', [new SassNumber(1, 'PX'), new SassNumber(2, 'px')]],
        ['min', [new SassNumber(1, 'px'), new SassNumber(2, '%')]],
        ['hypot', [new SassNumber(1, '%'), new SassNumber(2, '%')]],
        ['hypot', [new SassNumber(1, 'px'), new SassNumber(2, 'em')]],
        ['sign', [new SassNumber(1, '%')]],
        ['mod', [new SassNumber(1, 'px'), new SassNumber(2, '%')]],
        ['rem', [new SassNumber(1, 'foo'), new SassNumber(2, 'bar')]],
        ['mod', [new SassString('var(--arguments)')]],
        ['rem', [new SassCssFunction('var', [new SassString('--arguments')])]],
        ['exp', [new SassString('pi')]],
    ]);

    it('allows legacy arithmetic only directly within min and max', function (string $name) {
        $sum        = new SassCalculationOperation(
            CalculationOperator::Add,
            new SassNumber(5),
            new SassNumber(10, 'px'),
        );
        $value      = new SassCalculation($name, [
            new SassCalculationGroup($sum),
            new SassNumber(20, 'px'),
        ]);
        $simplifier = new CalculationSimplifier();
        $result     = $simplifier->simplify($value);

        expect($result)->toBeInstanceOf(SassNumber::class);
        /** @var SassNumber $result */
        expect($result->value)->toBe($name === 'min' ? 15.0 : 20.0)->and($result->unit)->toBe(
            'px',
        )
            ->and(fn() => $simplifier->simplify(new SassCalculation($name, [
                new SassCalculation('calc', [$sum]),
            ])), )->toThrow(IncompatibleUnitsException::class)
            ->and(fn() => $simplifier->simplify(new SassCalculation($name, [
                new SassCalculation('sign', [$sum]),
            ])), )->toThrow(IncompatibleUnitsException::class)
            ->and(fn() => $simplifier->simplify($sum))->toThrow(
                IncompatibleUnitsException::class,
            );
    })->with(['min', 'max']);

    it(
        'propagates legacy context through typed sequences without interpreting opaque text',
        function () {
            $opaque = new SassString('1 + 2px');

            $sequence = new SassCalculationSequence(
                [
                    $opaque,
                    new SassCalculationOperation(
                        CalculationOperator::Add,
                        new SassNumber(1),
                        new SassNumber(2, 'px'),
                    ),
                ],
                'slash',
                true,
            );

            $value      = new SassCalculation('MIN', [$sequence]);
            $simplifier = new CalculationSimplifier();
            $result     = $simplifier->simplify($value);

            expect($result)->toBeInstanceOf(SassCalculation::class)->not->toBe($value);
            /** @var SassCalculation $result */
            expect($result->name)->toBe('MIN')->and($result->arguments[0])->toBeInstanceOf(
                SassCalculationSequence::class,
            );
            /** @var SassCalculationSequence $argument */
            $argument = $result->arguments[0];
            expect($argument->items[0])->toBe($opaque)->and($argument->items[1])->toEqual(
                new SassNumber(3.0, 'px'),
            )
                ->and($argument->separator)->toBe('slash')->and(
                    $argument->bracketed,
                )->toBeTrue()
                ->and($simplifier->simplify($result))->toBe($result);
        },
    );

    it('keeps nested unresolved functions and CSS call arguments opaque', function () {
        $unknown    = new SassCssFunction('var', [
            new SassCalculation('exp', [new SassNumber(1, 'px')]),
        ]);
        $value      = new SassCalculation('exp', [$unknown]);
        $nested     = new SassCalculation('mod', [new SassCalculation('calc', [$unknown])]);
        $simplifier = new CalculationSimplifier();

        expect($simplifier->simplify($value))->toBe($value)
            ->and($simplifier->simplify($nested))->toBe($nested);
    });

    it(
        'checks all known dimensions even when other operands are unresolved',
        function (string $name, array $arguments) {
            expect(fn() => (new CalculationSimplifier())->simplify(new SassCalculation(
                $name,
                $arguments,
            )), )
                ->toThrow(IncompatibleUnitsException::class);
        },
    )->with([
        ['min', [new SassNumber(1, 'px'), new SassNumber(2, 's')]],
        ['min', [new SassNumber(1, 'px'), new SassNumber(2), new SassNumber(3, 's')]],
        ['max', [new SassNumber(1, '%'), new SassNumber(2, 'px'), new SassNumber(3, 's')]],
        ['min', [new SassNumber(1), new SassString('x'), new SassNumber(2, 'px')]],
        ['hypot', [new SassNumber(1, 'px'), new SassString('x'), new SassNumber(2, 's')]],
        ['hypot', [new SassNumber(1), new SassNumber(2, 'px')]],
        ['mod', [new SassNumber(1), new SassNumber(2, 'px')]],
        ['rem', [new SassNumber(1, 'px'), new SassNumber(2, 's')]],
    ]);

    it(
        'rejects invalid arity, quoted operands, and function-specific units',
        function (string $name, array $arguments) {
            expect(fn() => (new CalculationSimplifier())->simplify(new SassCalculation(
                $name,
                $arguments,
            )), )
                ->toThrow(InvalidCssValueException::class);
        },
    )->with([
        ['min', []], ['hypot', []], ['mod', []], ['exp', []],
        ['sign', [new SassNumber(1), new SassNumber(2)]],
        ['exp', [new SassString('x'), new SassString('y')]],
        ['mod', [new SassNumber(1)]],
        ['rem', [new SassCalculation('calc', [new SassNumber(1)])]],
        ['mod', [new SassString('x'), new SassString('y'), new SassString('z')]],
        ['min', [new SassString('x', true)]],
        ['exp', [new SassNumber(1, 'px')]],
        ['hypot', [new SassNumber(1, 'px*s')]],
        ['mod', [new SassNumber(1, 'px*s'), new SassNumber(2, 'px*s')]],
        ['rem', [new SassNumber(1, '/s'), new SassNumber(2, '/s')]],
    ]);

    it('preserves IEEE values, winner ordering, and signed zero', function () {
        $simplifier   = new CalculationSimplifier();
        $negativeZero = NumberArithmetic::signedZero(true);

        $cases = [
            ['sign', [new SassNumber($negativeZero)], $negativeZero],
            ['sign', [new SassNumber($negativeZero, '%')], $negativeZero],
            ['sign', [new SassNumber(NAN, '%')], NAN],
            ['min', [new SassNumber($negativeZero), new SassNumber(0)], $negativeZero],
            ['max', [new SassNumber(0.0), new SassNumber($negativeZero)], 0.0],
            ['min', [new SassNumber(NAN), new SassNumber(1)], NAN],
            ['max', [new SassNumber(1), new SassNumber(NAN)], 1.0],
            ['hypot', [new SassNumber(INF), new SassNumber(NAN)], NAN],
            ['exp', [new SassNumber(-INF)], 0.0],
            ['exp', [new SassNumber(INF)], INF],
            ['mod', [new SassNumber($negativeZero), new SassNumber(-INF)], $negativeZero],
            ['rem', [new SassNumber(INF), new SassNumber(-INF)], INF],
            ['mod', [new SassNumber(1), new SassNumber(0)], NAN],
        ];

        foreach ($cases as [$name, $arguments, $expected]) {
            $result = $simplifier->simplify(new SassCalculation($name, $arguments));
            expect($result)->toBeInstanceOf(SassNumber::class);
            /** @var SassNumber $result */

            if (is_nan($expected)) {
                expect($result->value)->toBeNan();
            } else {
                expect(pack('d', $result->value))->toBe(pack('d', $expected));
            }
        }
    });
});
