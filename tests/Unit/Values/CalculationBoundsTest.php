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

describe('Prepared absolute values and bounds', function () {
    it(
        'preserves numeric fields while taking absolute values',
        function (int|float $value, int|float $expected, ?string $unit) {
            $input    = new SassCalculation('abs', [new SassNumber($value, $unit)]);
            $snapshot = serialize($input);
            $result   = (new CalculationSimplifier())->simplify($input);

            expect($result)->toBeInstanceOf(SassNumber::class);
            /** @var SassNumber $result */
            expect($result->value)->toBe($expected)->and($result->unit)->toBe(
                $unit === '' ? null : $unit,
            )
                ->and(serialize($input))->toBe($snapshot);
        },
    )->with([
        [-3, 3, null], [-3.5, 3.5, 'px'], [-3, 3, '%'], [-3, 3, 'px*s'],
        [-3, 3, '/s'], [3, 3, 'foo'], [0, 0, ''], [-INF, INF, 'px'],
        [PHP_INT_MIN, (float) PHP_INT_MAX, null],
    ]);

    it('retains NaN and clears the sign bit of an absolute zero', function () {
        $simplifier = new CalculationSimplifier();
        $nan        = $simplifier->simplify(
            new SassCalculation('abs', [new SassNumber(NAN, 'px')]),
        );
        $zero       = $simplifier->simplify(new SassCalculation('abs', [
            new SassNumber(NumberArithmetic::signedZero(true), 'px'),
        ]), );

        expect($nan)->toBeInstanceOf(SassNumber::class)->and($zero)->toBeInstanceOf(
            SassNumber::class,
        );
        /** @var SassNumber $nan */
        /** @var SassNumber $zero */
        expect($nan->value)->toBeNan()->and($nan->unit)->toBe('px')
            ->and(fdiv(1.0, $zero->value))->toBe(INF)->and($zero->unit)->toBe('px');
    });

    it(
        'allows legacy arithmetic in abs while clamp and nested calc remain strict',
        function () {
            $sum        = new SassCalculationOperation(
                CalculationOperator::Add,
                new SassNumber(-5),
                new SassNumber(-2, 'px'),
            );
            $simplifier = new CalculationSimplifier();
            $result     = $simplifier->simplify(
                new SassCalculation('abs', [new SassCalculationGroup($sum)]),
            );

            expect($result)->toEqual(new SassNumber(7.0, 'px'))
                ->and(fn() => $simplifier->simplify(new SassCalculation('abs', [
                    new SassCalculation('calc', [$sum]),
                ])), )->toThrow(IncompatibleUnitsException::class)
                ->and(fn() => $simplifier->simplify(new SassCalculation('clamp', [
                    new SassNumber(0, 'px'),
                    $sum,
                    new SassNumber(10, 'px'),
                ])), )->toThrow(IncompatibleUnitsException::class);
        },
    );

    it(
        'shares conversion and comparison while distinguishing calculation and math bounds',
        function (
            array $minimum,
            array $number,
            array $maximum,
            array $calculation,
            array $math,
        ) {
            $inputs   = [$minimum, $number, $maximum];
            $snapshot = serialize($inputs);

            expect(CalculationNumberOperations::clamp(...$inputs))->toBe($calculation)
                ->and(CalculationNumberOperations::clampMath(...$inputs))->toBe($math)
                ->and(serialize($inputs))->toBe($snapshot);
        },
    )->with([
        [[0, null], [1, null], [2, null], [1, null], [1, null]],
        [[0, 'px'], [-1, 'px'], [2, 'px'], [0, 'px'], [0, 'px']],
        [[0, 'in'], [96, 'px'], [2, 'cm'], [2, 'cm'], [2, 'cm']],
        [[0, null], [1, null], [-1, null], [-1, null], [0, null]],
        [[1, 'in'], [96.00000000005, 'px'], [2, 'in'], [96.00000000005, 'px'], [1, 'in']],
        [[0, 'in'],
            [95.99999999995, 'px'],
            [1, 'in'],
            [95.99999999995, 'px'],
            [95.99999999995, 'px'],
        ],
        [[0, 'px*s'], [1, 'px*s'], [2, 'px*s'], [1, 'px*s'], [1, 'px*s']],
        [[0, ''], [1, null], [2, ''], [1, null], [1, null]],
    ]);

    it(
        'defers native clamping unless every unit can be converted',
        function (array $minimum, array $number, array $maximum) {
            expect(CalculationNumberOperations::clamp($minimum, $number, $maximum))->toBeNull()
                ->and(CalculationNumberOperations::clampMath(
                    $minimum,
                    $number,
                    $maximum,
                ), )->toBeNull();
        },
    )->with([
        [[0, null], [1, 'px'], [2, null]],
        [[0, 'px'], [1, null], [2, 'px']],
        [[0, 'px'], [1, 'px'], [2, null]],
        [[0, 'px'], [1, 'em'], [2, 'px']],
        [[0, 'px'], [1, 'px'], [2, 's']],
    ]);

    it('keeps IEEE results and the original bound representation', function () {
        $negativeZero = NumberArithmetic::signedZero(true);
        $calcZero     = CalculationNumberOperations::clamp(
            [$negativeZero, 'px'],
            [1, 'px'],
            [0.0, 'px'],
        );
        $mathZero     = CalculationNumberOperations::clampMath(
            [$negativeZero, 'px'],
            [1, 'px'],
            [0.0, 'px'],
        );
        $calcNan      = CalculationNumberOperations::clamp(
            [1, 'px'],
            [NAN, 'px'],
            [1, 'px'],
        );

        expect($calcZero)->not->toBeNull()->and($mathZero)->not->toBeNull()->and(
            $calcNan,
        )->not->toBeNull()
            ->and(fdiv(1.0, $calcZero[0]))->toBe(INF)->and(fdiv(1.0, $mathZero[0]))->toBe(-INF)
            ->and($calcNan[0])->toBeNan()
            ->and(CalculationNumberOperations::clampMath(
                [1, 'px'],
                [NAN, 'px'],
                [1, 'px'],
            ), )->toBe([1, 'px'])
            ->and(CalculationNumberOperations::clamp([NAN, 'px'], [1, 'px'], [2, 'px']))->toBe(
                [1, 'px'],
            )
            ->and(CalculationNumberOperations::clamp(
                [-1, 'px'],
                [0, 'px'],
                [-INF, 'px'],
            ), )->toBe([-INF, 'px'])
            ->and(CalculationNumberOperations::clampMath(
                [-1, 'px'],
                [0, 'px'],
                [-INF, 'px'],
            ), )->toBe([-1, 'px']);
    });

    it(
        'folds ready bounds without losing their selected unit or precision',
        function (array $arguments, SassNumber $expected) {
            $input    = new SassCalculation('clamp', $arguments);
            $snapshot = serialize($input);

            expect((new CalculationSimplifier())->simplify($input))->toEqual($expected)
                ->and(serialize($input))->toBe($snapshot);
        },
    )->with([
        [[new SassNumber(0, 'px'), new SassNumber(1, 'in'), new SassNumber(2, 'cm')],
            new SassNumber(2, 'cm'),
        ],
        [[new SassNumber(0, ''), new SassNumber(1), new SassNumber(2)], new SassNumber(1)],
        [[new SassNumber(0, 'px*s'), new SassNumber(1, 'px*s'), new SassNumber(2, 'px*s')],
            new SassNumber(1, 'px*s'),
        ],
        [[new SassNumber(0), new SassNumber(1.1234567890123), new SassNumber(2)],
            new SassNumber(1.1234567890123),
        ],
    ]);

    it(
        'preserves opaque calls and possible CSS units',
        function (string $name, array $arguments) {
            $input      = new SassCalculation($name, $arguments);
            $simplifier = new CalculationSimplifier();

            expect($simplifier->simplify($input))->toBe($input)
                ->and($simplifier->simplify($input))->toBe($input);
        },
    )->with([
        ['abs', [new SassString('pi')]],
        ['abs', [new SassCssFunction('var', [new SassString('--x')])]],
        ['clamp', [new SassString('var(--args)')]],
        ['clamp', [new SassNumber(1), new SassString('var(--args)')]],
        ['clamp', [new SassString('none'), new SassNumber(1, 'px'), new SassString('none')]],
        ['clamp', [new SassNumber(0, 'px'), new SassNumber(1, 'em'), new SassNumber(2, 'px')]],
    ]);

    it('rebuilds a partially simplified clamp and preserves CSS payload identity', function () {
        $css        = new SassCssFunction('var', [
            new SassCalculation('abs', [new SassString('invalid', true)]),
        ]);
        $input      = new SassCalculation('CLAMP', [
            new SassCalculationGroup(new SassNumber(0, 'px')),
            $css,
            new SassNumber(2, 'px'),
        ]);
        $simplifier = new CalculationSimplifier();
        $result     = $simplifier->simplify($input);

        expect($result)->toBeInstanceOf(SassCalculation::class)->not->toBe($input);
        /** @var SassCalculation $result */
        expect($result->name)->toBe('CLAMP')->and($result->arguments[0])->toEqual(
            new SassNumber(0, 'px'),
        )
            ->and($result->arguments[1])->toBe($css)->and($simplifier->simplify($result))->toBe(
                $result,
            );
    });

    it('rejects invalid arity and operands', function (string $name, array $arguments) {
        expect(fn() => (new CalculationSimplifier())->simplify(new SassCalculation(
            $name,
            $arguments,
        )), )
            ->toThrow(InvalidCssValueException::class);
    })->with([
        ['abs', []], ['abs', [new SassNumber(1), new SassNumber(2)]],
        ['abs', [new SassString('2', true)]], ['clamp', []],
        ['clamp', [new SassNumber(1)]], ['clamp', [new SassNumber(1), new SassNumber(2)]],
        ['clamp', [new SassNumber(1), new SassNumber(2), new SassNumber(3), new SassNumber(4)]],
        ['clamp', [new SassString('none', true), new SassNumber(1), new SassNumber(2)]],
        ['clamp', [new SassNumber(0, 'px*s'), new SassString('x'), new SassNumber(2, 'px*s')]],
    ]);

    it(
        'validates all known dimensions even across opaque operands',
        function (array $arguments) {
            expect(fn() => (new CalculationSimplifier())->simplify(new SassCalculation(
                'clamp',
                $arguments,
            )), )
                ->toThrow(IncompatibleUnitsException::class);
        },
    )->with([
        [[new SassNumber(0), new SassNumber(1, 'px'), new SassNumber(2)]],
        [[new SassNumber(0, 'px'), new SassString('x'), new SassNumber(2, 's')]],
        [[new SassString('none'), new SassNumber(1), new SassNumber(2, 'px')]],
    ]);
});
