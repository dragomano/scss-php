<?php

declare(strict_types=1);

use Bugo\SCSS\Output\ValueSerializer;
use Bugo\SCSS\Values\SassCalculation;
use Bugo\SCSS\Values\SassNumber;
use Bugo\SCSS\Values\SassString;

describe('SassCalculation', function () {
    describe('isCalculationFunctionName()', function () {
        it('recognises calc', function () {
            expect(SassCalculation::isCalculationFunctionName('calc'))->toBeTrue();
        });

        it('recognises min max clamp', function () {
            expect(SassCalculation::isCalculationFunctionName('min'))->toBeTrue()
                ->and(SassCalculation::isCalculationFunctionName('max'))->toBeTrue()
                ->and(SassCalculation::isCalculationFunctionName('clamp'))->toBeTrue();
        });

        it('recognises trig functions', function () {
            expect(SassCalculation::isCalculationFunctionName('sin'))->toBeTrue()
                ->and(SassCalculation::isCalculationFunctionName('cos'))->toBeTrue()
                ->and(SassCalculation::isCalculationFunctionName('tan'))->toBeTrue();
        });

        it('is case insensitive', function () {
            expect(SassCalculation::isCalculationFunctionName('CALC'))->toBeTrue()
                ->and(SassCalculation::isCalculationFunctionName('Min'))->toBeTrue();
        });

        it('returns false for unknown function names', function () {
            expect(SassCalculation::isCalculationFunctionName('unknown'))->toBeFalse()
                ->and(SassCalculation::isCalculationFunctionName('darken'))->toBeFalse();
        });

        it('returns false for empty string', function () {
            expect(SassCalculation::isCalculationFunctionName(''))->toBeFalse();
        });
    });

    describe('serialize()', function () {
        it('renders function name with empty parens for no arguments', function () {
            $calc = new SassCalculation('calc');

            expect((new ValueSerializer())->serialize($calc))->toBe('calc()');
        });

        it('renders string arguments joined by comma', function () {
            $calc = new SassCalculation('calc', [
                new SassString('100%'),
                new SassString('+'),
                new SassString('20px'),
            ]);

            expect((new ValueSerializer())->serialize($calc))->toBe('calc(100%, +, 20px)');
        });

        it('serializes SassValue arguments', function () {
            $num  = new SassNumber(10, 'px');
            $calc = new SassCalculation('min', [$num, new SassString('20px')]);

            expect((new ValueSerializer())->serialize($calc))->toBe('min(10px, 20px)');
        });
    });

    it('serializes its data through the output serializer', function () {
        $calc = new SassCalculation('calc', [new SassNumber(1, 'px')]);

        expect((new ValueSerializer())->serialize($calc))->toBe('calc(1px)');
    });

    it('rejects ordinary css calls and colors as calculations', function (string $name) {
        expect(fn() => new SassCalculation($name))->toThrow(
            InvalidArgumentException::class,
            'Unknown calculation function: ' . $name,
        );
    })->with(['custom', 'hwb', 'color', '']);
});
