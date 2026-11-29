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
use Bugo\SCSS\Values\SassCssFunction;
use Bugo\SCSS\Values\SassNumber;
use Bugo\SCSS\Values\SassString;

describe('Prepared calculation rounding', function () {
    it(
        'rounds both forms through the shared numeric owner',
        function (array $arguments, int|float $expected, ?string $unit) {
            $value    = new SassCalculation('round', $arguments);
            $snapshot = serialize($value);
            $result   = (new CalculationSimplifier())->simplify($value);

            expect($result)->toBeInstanceOf(SassNumber::class);
            /** @var SassNumber $result */
            expect($result->value)->toBe($expected)->and($result->unit)->toBe($unit)
                ->and(serialize($value))->toBe($snapshot);
        },
    )->with([
        [[new SassNumber(2.5)], 3, null],
        [[new SassNumber(-2.5, 'px')], -3, 'px'],
        [[new SassNumber(-0.1, '%')], 0, '%'],
        [[new SassNumber(1.5, 'px*s')], 2, 'px*s'],
        [[new SassNumber(1.5, '/s')], 2, '/s'],
        [[new SassNumber(5.5, 'px'), new SassNumber(2, 'px')], 6.0, 'px'],
        [[new SassString('nearest'), new SassNumber(-2.5), new SassNumber(1)], -3.0, null],
        [[new SassString('up'), new SassNumber(5.5), new SassNumber(2)], 6.0, null],
        [[new SassString('down'), new SassNumber(5.5), new SassNumber(2)], 4.0, null],
        [[new SassString('to-zero'), new SassNumber(-5.5), new SassNumber(2)], -4.0, null],
        [[new SassString('up'), new SassNumber(-5.5), new SassNumber(-2)], -4.0, null],
        [[new SassString('down'), new SassNumber(-5.5), new SassNumber(-2)], -6.0, null],
        [[new SassNumber(100, 'px'), new SassNumber(1, 'in')], 96.0, 'px'],
        [[new SassNumber(3, '%'), new SassNumber(2, '%')], 4.0, '%'],
        [[new SassNumber(1.5, ''), new SassNumber(1)], 2.0, null],
        [[new SassNumber(1.5, '')], 2, null],
        [[new SassNumber(1e30)], PHP_INT_MAX, null],
        [[new SassNumber(-1e30, 'px')], PHP_INT_MIN, 'px'],
        [[new SassNumber(PHP_INT_MAX)], PHP_INT_MAX, null],
        [[new SassNumber(PHP_INT_MIN)], PHP_INT_MIN, null],
    ]);

    it(
        'keeps opaque arguments and possible CSS units without interpreting their text',
        function (array $arguments) {
            $value      = new SassCalculation('round', $arguments);
            $simplifier = new CalculationSimplifier();

            expect($simplifier->simplify($value))->toBe($value)
                ->and($simplifier->simplify($value))->toBe($value);
        },
    )->with([
        [[new SassString('pi')]],
        [[new SassString('Nearest')]],
        [[new SassString('NEAREST'), new SassNumber(1)]],
        [[new SassString('nearest'), new SassString('unknown')]],
        [[new SassString('nearest'), new SassString('unknown'), new SassNumber(1, 'px*s')]],
        [[new SassNumber(1, 'px*s'), new SassString('unknown')]],
        [[
            new SassCssFunction('var', [new SassString('--strategy')]),
            new SassNumber(1, 'px'),
            new SassNumber(2, 's'),
        ]],
        [[new SassNumber(1, 'px'), new SassNumber(2, 'em')]],
        [[new SassNumber(1, 'px'), new SassNumber(INF, 'em')]],
        [[new SassString('up'), new SassNumber(1, 'px'), new SassNumber(2, '%')]],
    ]);

    it(
        'uses legacy arithmetic for every round form while nested calc retains strict units',
        function (bool $explicitStrategy) {
            $sum       = new SassCalculationOperation(
                CalculationOperator::Add,
                new SassNumber(1),
                new SassNumber(2, 'px'),
            );
            $arguments = [new SassCalculationGroup($sum), new SassNumber(2, 'px')];

            if ($explicitStrategy) {
                array_unshift($arguments, new SassString('nearest'));
            }

            $simplifier = new CalculationSimplifier();
            $result     = $simplifier->simplify(new SassCalculation('round', $arguments));

            expect($result)->toBeInstanceOf(SassNumber::class);
            /** @var SassNumber $result */
            expect($result->value)->toBe(4.0)->and($result->unit)->toBe('px')
                ->and(fn() => $simplifier->simplify(new SassCalculation('round', [
                    new SassCalculation('calc', [$sum]),
                ])), )->toThrow(IncompatibleUnitsException::class);
        },
    )->with([false, true]);

    it(
        'rebuilds only the changed path and preserves the original spelling and opaque CSS payload',
        function () {
            $css        = new SassCssFunction('var', [
                new SassCalculation('round', [new SassNumber(INF)]),
            ]);
            $value      = new SassCalculation('ROUND', [
                new SassCalculationGroup(new SassNumber(2)),
                $css,
            ]);
            $simplifier = new CalculationSimplifier();
            $result     = $simplifier->simplify($value);

            expect($result)->toBeInstanceOf(SassCalculation::class)->not->toBe($value);
            /** @var SassCalculation $result */
            expect($result->name)->toBe('ROUND')->and($result->arguments[0])->toBeInstanceOf(
                SassNumber::class,
            )
                ->and($result->arguments[1])->toBe($css)->and(
                    $simplifier->simplify($result),
                )->toBe(
                    $result,
                )
                ->and($value->arguments[0])->toBeInstanceOf(SassCalculationGroup::class);
        },
    );

    it(
        'rejects invalid forms and non-finite legacy rounding with domain errors',
        function (array $arguments) {
            expect(fn() => (new CalculationSimplifier())->simplify(new SassCalculation(
                'round',
                $arguments,
            )), )
                ->toThrow(InvalidCssValueException::class);
        },
    )->with([
        [[]],
        [[new SassNumber(1), new SassNumber(2), new SassNumber(3), new SassNumber(4)]],
        [[new SassString('nearest')]],
        [[new SassString('up'), new SassNumber(1)]],
        [[new SassString('to-zero'), new SassCalculation('calc', [new SassNumber(1)])]],
        [[new SassString('wrong'), new SassNumber(1), new SassNumber(2)]],
        [[new SassString('NEAREST'), new SassNumber(1), new SassNumber(2)]],
        [[new SassNumber(1), new SassNumber(2), new SassNumber(3)]],
        [[
            new SassCalculation('calc', [new SassString('x')]),
            new SassNumber(1),
            new SassNumber(2),
        ]],
        [[new SassString('nearest', true)]],
        [[new SassNumber(INF)]],
        [[new SassNumber(-INF)]],
        [[new SassNumber(NAN)]],
        [[new SassNumber(1, 'px*s'), new SassNumber(2, 'px*s')]],
        [[new SassNumber(1, '/s'), new SassNumber(2, '/s')]],
    ]);

    it(
        'checks numeric dimensions before zero or infinite step handling',
        function (array $arguments) {
            expect(fn() => (new CalculationSimplifier())->simplify(new SassCalculation(
                'round',
                $arguments,
            )), )
                ->toThrow(IncompatibleUnitsException::class);
        },
    )->with([
        [[new SassNumber(1, 'px'), new SassNumber(0, 's')]],
        [[new SassNumber(1, 'px'), new SassNumber(INF, 's')]],
        [[new SassNumber(NAN, 'px'), new SassNumber(INF, 's')]],
        [[new SassNumber(1), new SassNumber(2, 'px')]],
        [[new SassNumber(1, 'px'), new SassNumber(2)]],
    ]);

    it('preserves shared IEEE step results and the legacy integer zero', function () {
        $simplifier   = new CalculationSimplifier();
        $negativeZero = NumberArithmetic::signedZero(true);

        $cases = [
            [[new SassNumber($negativeZero)], 0.0],
            [[new SassNumber($negativeZero), new SassNumber(INF)], $negativeZero],
            [[new SassString('up'), new SassNumber(2), new SassNumber(INF)], INF],
            [[new SassString('down'), new SassNumber(-2), new SassNumber(INF)], -INF],
            [[new SassNumber(1), new SassNumber(0)], NAN],
            [[new SassNumber(INF), new SassNumber(INF)], NAN],
            [[new SassNumber(INF), new SassNumber(2)], INF],
            [[new SassNumber(NAN), new SassNumber(1)], NAN],
        ];

        foreach ($cases as [$arguments, $expected]) {
            $result = $simplifier->simplify(new SassCalculation('round', $arguments));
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
