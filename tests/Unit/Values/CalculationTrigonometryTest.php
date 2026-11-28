<?php

declare(strict_types=1);

use Bugo\SCSS\Exceptions\IncompatibleUnitsException;
use Bugo\SCSS\Exceptions\InvalidCssValueException;
use Bugo\SCSS\Values\CalculationNumberOperations;
use Bugo\SCSS\Values\CalculationOperator;
use Bugo\SCSS\Values\CalculationSimplifier;
use Bugo\SCSS\Values\NumberArithmetic;
use Bugo\SCSS\Values\SassCalculation;
use Bugo\SCSS\Values\SassCalculationGroup;
use Bugo\SCSS\Values\SassCalculationOperation;
use Bugo\SCSS\Values\SassCssFunction;
use Bugo\SCSS\Values\SassNumber;
use Bugo\SCSS\Values\SassString;

describe('Prepared trigonometry', function () {
    it(
        'folds angles and unitless inverse functions without changing inputs',
        function (
            string $name,
            int|float $value,
            ?string $unit,
            float $expected,
            ?string $expectedUnit,
        ) {
            $input    = new SassCalculation($name, [new SassNumber($value, $unit)]);
            $snapshot = serialize($input);
            $result   = (new CalculationSimplifier())->simplify($input);

            expect($result)->toBeInstanceOf(SassNumber::class);
            /** @var SassNumber $result */
            expect($result->value)->toBeCloseTo($expected, 1e-12)->and($result->unit)->toBe(
                $expectedUnit,
            )
                ->and(serialize($input))->toBe($snapshot);
        },
    )->with([
        ['sin', 90, 'deg', 1.0, null], ['cos', 0, null, 1.0, null], [
            'tan',
            45,
            'deg',
            1.0,
            null,
        ],
        ['sin', M_PI / 2, 'rad', 1.0, null], ['sin', 100, 'grad', 1.0, null],
        ['sin', 0.25, 'turn', 1.0, null], ['sin', 0, '', 0.0, null],
        ['asin', 0.5, null, 30.0, 'deg'], ['acos', 0.5, null, 60.0, 'deg'],
        ['atan', 1, null, 45.0, 'deg'], ['atan', INF, null, 90.0, 'deg'],
    ]);

    it('converts large grad angles before applying the common native operation', function () {
        $sin = CalculationNumberOperations::trigonometric(
            'sin',
            1e12,
            'grad',
        );
        $tan = CalculationNumberOperations::trigonometric(
            'tan',
            -1e12,
            'grad',
        );

        expect($sin)->not->toBeNull()->and($tan)->not->toBeNull()
            ->and($sin[0])->toBeCloseTo(0.0000007877, 5e-11)
            ->and($tan[0])->toBeCloseTo(-0.0000007877, 5e-11)
            ->and(CalculationNumberOperations::trigonometric('sin', 1, 'px'))->toBeNull();
    });

    it('preserves signed zero and produces numeric NaN for out-of-domain values', function () {
        $simplifier = new CalculationSimplifier();

        foreach (['sin', 'tan', 'asin', 'atan'] as $name) {
            $zero = $simplifier->simplify(new SassCalculation($name, [
                new SassNumber(NumberArithmetic::signedZero(true)),
            ]), );
            expect($zero)->toBeInstanceOf(SassNumber::class);
            /** @var SassNumber $zero */
            expect(fdiv(1.0, $zero->value))->toBe(-INF);
        }

        foreach (['sin', 'cos', 'tan', 'asin', 'acos'] as $name) {
            $nan = $simplifier->simplify(new SassCalculation($name, [new SassNumber(INF)]));
            expect($nan)->toBeInstanceOf(SassNumber::class);
            /** @var SassNumber $nan */
            expect($nan->value)->toBeNan();
        }
    });

    it(
        'selects the atan2 quadrant and preserves zero signs',
        function (array $arguments, float $expected) {
            $result = (new CalculationSimplifier())->simplify(
                new SassCalculation('atan2', $arguments),
            );

            expect($result)->toBeInstanceOf(SassNumber::class);
            /** @var SassNumber $result */
            expect($result->value)->toBeCloseTo($expected, 1e-12)->and($result->unit)->toBe(
                'deg',
            );
        },
    )->with([
        [[new SassNumber(1), new SassNumber(1)], 45.0],
        [[new SassNumber(1, 'in'), new SassNumber(96, 'px')], 45.0],
        [[new SassNumber(1, 'foo'), new SassNumber(1, 'foo')], 45.0],
        [[new SassNumber(0), new SassNumber(-1)], 180.0],
        [[new SassNumber(NumberArithmetic::signedZero(true)), new SassNumber(-1)], -180.0],
        [[new SassNumber(INF), new SassNumber(-INF)], 135.0],
        [[new SassNumber(0, ''), new SassNumber(1)], 0.0],
    ]);

    it(
        'shares atan2 numeric units while calculation percentages remain unresolved',
        function () {
            $input        = new SassCalculation('atan2', [
                new SassNumber(1, '%'),
                new SassNumber(1, '%'),
            ]);
            $simplifier   = new CalculationSimplifier();
            $negativeZero = CalculationNumberOperations::atan2(
                [NumberArithmetic::signedZero(true), null],
                [1, null],
            );
            $nan          = CalculationNumberOperations::atan2([NAN, 'px'], [1, 'px']);

            expect($simplifier->simplify($input))->toBe($input)
                ->and(CalculationNumberOperations::atan2([1, '%'], [1, '%']))->toBe(
                    [45.0, 'deg'],
                )
                ->and(CalculationNumberOperations::atan2([1, 'px*s'], [1, 'px*s']))->toBe(
                    [45.0, 'deg'],
                )
                ->and(CalculationNumberOperations::atan2([1, null], [1, 'px']))->toBeNull()
                ->and(CalculationNumberOperations::atan2([1, 'px'], [1, 'em']))->toBeNull()
                ->and($negativeZero)->not->toBeNull()->and($nan)->not->toBeNull()
                ->and(fdiv(1.0, $negativeZero[0]))->toBe(-INF)->and($nan[0])->toBeNan();
        },
    );

    it(
        'preserves opaque arguments and valid possible units',
        function (string $name, array $arguments) {
            $input      = new SassCalculation($name, $arguments);
            $simplifier = new CalculationSimplifier();

            expect($simplifier->simplify($input))->toBe($input)
                ->and($simplifier->simplify($input))->toBe($input);
        },
    )->with([
        ['sin', [new SassString('pi')]],
        ['asin', [new SassCssFunction('var', [new SassString('--x')])]],
        ['atan2', [new SassString('var(--args)')]],
        ['atan2', [new SassNumber(1), new SassString('var(--x)')]],
        ['atan2', [new SassNumber(1, 'px'), new SassNumber(2, 'em')]],
    ]);

    it('rebuilds a simplified path and leaves CSS payload untouched', function () {
        $payload = new SassCssFunction('var', [
            new SassCalculation('asin', [new SassString('x', true)]),
        ]);
        $input   = new SassCalculation('ATAN2', [
            new SassCalculationGroup(new SassNumber(1)),
            $payload,
        ]);
        $result  = (new CalculationSimplifier())->simplify($input);

        expect($result)->toBeInstanceOf(SassCalculation::class)->not->toBe($input);
        /** @var SassCalculation $result */
        expect($result->name)->toBe('ATAN2')->and($result->arguments[0])->toEqual(
            new SassNumber(1),
        )
            ->and($result->arguments[1])->toBe($payload);
    });

    it('rejects invalid arity and numeric units', function (string $name, array $arguments) {
        expect(fn() => (new CalculationSimplifier())->simplify(new SassCalculation(
            $name,
            $arguments,
        )), )
            ->toThrow(InvalidCssValueException::class);
    })->with([
        ['sin', []], ['sin', [new SassNumber(1), new SassNumber(2)]],
        ['sin', [new SassNumber(1, 'px')]], ['asin', [new SassNumber(1, 'deg')]],
        ['cos', [new SassString('pi', true)]], ['atan2', []],
        ['atan2', [new SassNumber(1)]], [
            'atan2',
            [new SassNumber(1), new SassNumber(2), new SassNumber(3)]],
        ['atan2', [new SassNumber(1, 'px*s'), new SassString('var(--x)')]],
    ]);

    it('keeps calculation arithmetic and atan2 dimensions strict', function () {
        $sum        = new SassCalculationOperation(
            CalculationOperator::Add,
            new SassNumber(1),
            new SassNumber(2, 'px'),
        );
        $simplifier = new CalculationSimplifier();

        expect(fn() => $simplifier->simplify(new SassCalculation('sin', [$sum])))->toThrow(
            IncompatibleUnitsException::class,
        )
            ->and(fn() => $simplifier->simplify(new SassCalculation('atan2', [
                new SassNumber(1),
                new SassNumber(2, 'px'),
            ])), )->toThrow(IncompatibleUnitsException::class);
    });
});
