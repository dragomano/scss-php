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
use Bugo\SCSS\Values\SassNull;
use Bugo\SCSS\Values\SassNumber;
use Bugo\SCSS\Values\SassString;

describe('Prepared exponential functions', function () {
    it(
        'folds unitless numbers without changing their source',
        function (string $name, array $arguments, float $expected) {
            $input    = new SassCalculation($name, $arguments);
            $snapshot = serialize($input);
            $result   = (new CalculationSimplifier())->simplify($input);

            expect($result)->toBeInstanceOf(SassNumber::class);
            /** @var SassNumber $result */
            expect($result->value)->toBeCloseTo($expected, 1e-12)->and(
                $result->unit,
            )->toBeNull()
                ->and(serialize($input))->toBe($snapshot);
        },
    )->with([
        ['pow', [new SassNumber(2), new SassNumber(3)], 8.0],
        ['pow', [new SassNumber(-2), new SassNumber(3)], -8.0],
        ['pow', [new SassNumber(2, ''), new SassNumber(-2, '')], 0.25],
        ['sqrt', [new SassNumber(9)], 3.0],
        ['sqrt', [new SassNumber(4, '')], 2.0],
        ['log', [new SassNumber(8), new SassNumber(2)], 3.0],
        ['log', [new SassNumber(M_E)], 1.0],
        ['log', [new SassNumber(1, '')], 0.0],
    ]);

    it('shares power rules for negative zero and special exponents', function () {
        $negativeZero = NumberArithmetic::signedZero(true);

        expect(CalculationNumberOperations::power($negativeZero, -3))->toBe(-INF)
            ->and(CalculationNumberOperations::power($negativeZero, -2))->toBe(INF)
            ->and(CalculationNumberOperations::power($negativeZero, -0.5))->toBe(INF)
            ->and(CalculationNumberOperations::power($negativeZero, -INF))->toBe(INF)
            ->and(CalculationNumberOperations::power(0, -3))->toBe(INF)
            ->and(CalculationNumberOperations::power(1, NAN))->toBe(1.0)
            ->and(CalculationNumberOperations::power(NAN, 0))->toBe(1.0)
            ->and(CalculationNumberOperations::power(-2, 0.5))->toBeNan()
            ->and(fdiv(1.0, CalculationNumberOperations::power($negativeZero, 3)))->toBe(-INF);
    });

    it('shares logarithmic domains and preserves zero signs', function () {
        expect(CalculationNumberOperations::logarithm(0))->toBe(-INF)
            ->and(CalculationNumberOperations::logarithm(-1))->toBeNan()
            ->and(CalculationNumberOperations::logarithm(8, -2))->toBeNan()
            ->and(CalculationNumberOperations::logarithm(0, 0))->toBeNan()
            ->and(CalculationNumberOperations::logarithm(2, 1))->toBe(INF)
            ->and(CalculationNumberOperations::logarithm(0.5, 1))->toBe(-INF)
            ->and(CalculationNumberOperations::logarithm(INF))->toBe(INF)
            ->and(fdiv(1.0, CalculationNumberOperations::logarithm(8, 0)))->toBe(-INF)
            ->and(fdiv(1.0, CalculationNumberOperations::logarithm(0.5, INF)))->toBe(-INF);
    });

    it('retains numeric NaN and IEEE zero through simplification', function () {
        $simplifier   = new CalculationSimplifier();
        $negativeZero = NumberArithmetic::signedZero(true);
        $zero         = $simplifier->simplify(
            new SassCalculation('sqrt', [new SassNumber($negativeZero)]),
        );

        expect($zero)->toBeInstanceOf(SassNumber::class);
        /** @var SassNumber $zero */
        expect(fdiv(1.0, $zero->value))->toBe(-INF);

        foreach ([
            new SassCalculation('sqrt', [new SassNumber(-1)]),
            new SassCalculation('pow', [new SassNumber(NAN), new SassNumber(1)]),
            new SassCalculation('log', [new SassNumber(1), new SassNumber(-1)]),
        ] as $input) {
            $result = $simplifier->simplify($input);
            expect($result)->toBeInstanceOf(SassNumber::class);
            /** @var SassNumber $result */
            expect($result->value)->toBeNan()->and($result->unit)->toBeNull();
        }
    });

    it(
        'leaves incomplete calls and semantic strings opaque',
        function (string $name, array $arguments) {
            $input      = new SassCalculation($name, $arguments);
            $snapshot   = serialize($input);
            $simplifier = new CalculationSimplifier();

            expect($simplifier->simplify($input))->toBe($input)
                ->and($simplifier->simplify($input))->toBe($input)
                ->and(serialize($input))->toBe($snapshot);
        },
    )->with([
        ['pow', [new SassString('var(--args)')]],
        ['pow', [new SassNumber(1, 'px'), new SassString('var(--x)')]],
        ['pow', [new SassString('var(--x)'), new SassNumber(1, 'px*s')]],
        ['sqrt', [new SassString('pi')]],
        ['sqrt', [new SassCssFunction('var', [new SassString('--x')])]],
        ['log', [new SassString('pi')]],
        ['log', [new SassNumber(1, '%'), new SassString('var(--x)')]],
        ['log', [new SassString('var(--x)'), new SassNumber(1, '/s')]],
    ]);

    it('rebuilds a simplified path without traversing CSS payload', function () {
        $css        = new SassCssFunction('var', [
            new SassCalculation('log', [new SassNumber(1, 'px')]),
        ]);
        $input      = new SassCalculation('POW', [
            new SassCalculationGroup(new SassNumber(2)),
            $css,
        ]);
        $simplifier = new CalculationSimplifier();
        $result     = $simplifier->simplify($input);

        expect($result)->toBeInstanceOf(SassCalculation::class)->not->toBe($input);
        /** @var SassCalculation $result */
        expect($result->name)->toBe('POW')->and($result->arguments[0])->toEqual(
            new SassNumber(2),
        )
            ->and($result->arguments[1])->toBe($css)->and($simplifier->simplify($result))->toBe(
                $result,
            );
    });

    it('rejects numeric arity and units', function (string $name, array $arguments) {
        expect(fn() => (new CalculationSimplifier())->simplify(new SassCalculation(
            $name,
            $arguments,
        )), )
            ->toThrow(InvalidCssValueException::class);
    })->with([
        ['pow', []], ['pow', [new SassNumber(1)]], [
            'pow',
            [new SassNumber(1), new SassNumber(2), new SassNumber(3)]],
        ['sqrt', []], ['sqrt', [new SassNumber(1), new SassNumber(2)]],
        ['log', []], ['log', [new SassNumber(1), new SassNumber(2), new SassNumber(3)]],
        ['pow', [new SassNumber(1, 'px'), new SassNumber(2)]],
        ['pow', [new SassNumber(1), new SassNumber(2, '%')]],
        ['sqrt', [new SassNumber(1, 'px*s')]],
        ['log', [new SassNumber(1, 'px')]],
        ['log', [new SassNumber(1), new SassNumber(2, 'px')]],
        ['sqrt', [new SassString('pi', true)]],
    ]);

    it('rejects a semantic null base and legacy unitless arithmetic', function () {
        $simplifier = new CalculationSimplifier();
        $sum        = new SassCalculationOperation(
            CalculationOperator::Add,
            new SassNumber(1),
            new SassNumber(2, 'px'),
        );

        expect(fn() => $simplifier->simplify(new SassCalculation('log', [
            new SassNumber(1),
            SassNull::instance(),
        ])), )->toThrow(InvalidCssValueException::class)
            ->and(fn() => $simplifier->simplify(new SassCalculation('sqrt', [$sum])))->toThrow(
                IncompatibleUnitsException::class,
            );
    });
});
