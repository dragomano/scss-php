<?php

declare(strict_types=1);

use Bugo\SCSS\Exceptions\InvalidCssValueException;
use Bugo\SCSS\Values\CalculationNumberOperations;
use Bugo\SCSS\Values\NumberArithmetic;

describe(CalculationNumberOperations::class, function () {
    it(
        'rounds native numeric operands without changing the step',
        function (
            float $value,
            ?string $unit,
            ?array $step,
            string $strategy,
            float $expected,
            ?string $expectedUnit,
        ) {
            $original = $step;
            $result   = CalculationNumberOperations::round(
                $value,
                $unit,
                $step,
                $strategy,
            );

            expect($result)->not->toBeNull()
                ->and($result[0])->toBeCloseTo($expected, 1e-12)
                ->and($result[1])->toBe($expectedUnit)
                ->and($step)->toBe($original);
        },
    )->with([
        'default step'           => [2.5, 'px', null, 'nearest', 3.0, 'px'],
        'nearest step'           => [5.5, 'px', [2.0, 'px'], 'nearest', 6.0, 'px'],
        'up'                     => [5.5, 'px', [2.0, 'px'], 'up', 6.0, 'px'],
        'down'                   => [5.5, 'px', [2.0, 'px'], 'down', 4.0, 'px'],
        'negative step up'       => [5.5, 'px', [-2.0, 'px'], 'up', 6.0, 'px'],
        'negative step down'     => [5.5, 'px', [-2.0, 'px'], 'down', 4.0, 'px'],
        'truncate positive'      => [5.5, 'px', [2.0, 'px'], 'to-zero', 4.0, 'px'],
        'truncate negative'      => [-5.5, 'px', [2.0, 'px'], 'to-zero', -4.0, 'px'],
        'truncate negative step' => [-5.5, 'px', [-2.0, 'px'], 'to-zero', -6.0, 'px'],
        'converted step'         => [100.0, 'px', [1.0, 'in'], 'nearest', 96.0, 'px'],
        'unitless number'        => [5.5, null, [2.0, 'px'], 'nearest', 6.0, 'px'],
    ]);

    it('retains numeric deferral for incompatible calculation units', function () {
        expect(CalculationNumberOperations::round(2, 'px', [1, 's']))->toBeNull()
            ->and(CalculationNumberOperations::hypot([[3, '%'], [4, '%']]))->toBeNull()
            ->and(CalculationNumberOperations::hypot([[3, 'px'], [4, 's']]))->toBeNull()
            ->and(CalculationNumberOperations::extreme([[3, 'px'], [4, 's']], true))->toBeNull()
            ->and(CalculationNumberOperations::moduloRemainder(
                3,
                null,
                2,
                'px',
                true,
            ), )->toBeNull()
            ->and(CalculationNumberOperations::moduloRemainder(
                3,
                'px',
                2,
                null,
                false,
            ), )->toBeNull()
            ->and(CalculationNumberOperations::moduloRemainder(
                3,
                'px',
                2,
                's',
                true,
            ), )->toBeNull();
    });

    it(
        'keeps selected extrema values and their original units',
        function (array $numbers, bool $wantMax, float $value, ?string $unit) {
            $original = $numbers;
            $result   = CalculationNumberOperations::extreme($numbers, $wantMax);

            expect($result)->toBe([$value, $unit])
                ->and($numbers)->toBe($original);
        },
    )->with([
        [[[1, 'in'], [48, 'px']], true, 1.0, 'in'],
        [[[1, 'in'], [48, 'px']], false, 48.0, 'px'],
        [[[1, 'in'], [96, 'px']], false, 1.0, 'in'],
        [[[3, null], [2, 'px']], true, 3.0, null],
        [[[3, 'em'], [4, 'vw']], true, 4.0, 'vw'],
        [[[3, null]], false, 3.0, null],
    ]);

    it('computes hypot through the existing unit converter', function () {
        $numbers = [[3, 'in'], [384, 'px']];
        $result  = CalculationNumberOperations::hypot($numbers);

        expect($result)->toBe([5.0, 'in'])
            ->and($numbers)->toBe([[3, 'in'], [384, 'px']]);
    });

    it(
        'delegates modulo and remainder while preserving the first unit',
        function (int $left, int $right, bool $isModulo, float $expected) {
            expect(CalculationNumberOperations::moduloRemainder(
                $left,
                'px',
                $right,
                'px',
                $isModulo,
            ), )
                ->toBe([$expected, 'px']);
        },
    )->with([
        [-7, 4, true, 1.0],
        [-7, 4, false, -3.0],
        [7, -4, true, -1.0],
        [7, -4, false, 3.0],
    ]);

    it('preserves signed zero and NaN in sign and rounding', function () {
        $negativeZero = NumberArithmetic::signedZero(true);
        $positiveZero = NumberArithmetic::signedZero(false);

        expect(CalculationNumberOperations::sign(-3))->toBe(-1.0)
            ->and(CalculationNumberOperations::sign(3))->toBe(1.0)
            ->and(CalculationNumberOperations::sign(NAN))->toBeNan()
            ->and(fdiv(1.0, CalculationNumberOperations::sign($negativeZero)))->toBe(-INF)
            ->and(fdiv(1.0, CalculationNumberOperations::sign($positiveZero)))->toBe(INF)
            ->and(fdiv(1.0, CalculationNumberOperations::round(
                $negativeZero,
                'px',
                [INF, 'px'],
            )[0]), )->toBe(-INF)
            ->and(CalculationNumberOperations::round(NAN, 'px', [1, 'px'])[0])->toBeNan()
            ->and(CalculationNumberOperations::round(3, 'px', [0, 'px'])[0])->toBeNan()
            ->and(CalculationNumberOperations::round(INF, 'px', [INF, 'px'])[0])->toBeNan()
            ->and(CalculationNumberOperations::round(INF, 'px', [1, 'px']))->toBe([INF, 'px']);
    });

    it(
        'defers incompatible rounding steps before handling infinities',
        function (float $value, string $strategy) {
            $result = CalculationNumberOperations::round(
                $value,
                'px',
                [INF, 's'],
                $strategy,
            );

            expect($result)->toBeNull();
        },
    )->with([[2.0, 'up'], [-2.0, 'down'], [2.0, 'down']]);

    it('rejects non-finite integer results without numeric casts', function (float $value) {
        expect(fn() => CalculationNumberOperations::roundInteger($value, 'px'))->toThrow(
            InvalidCssValueException::class,
        )
            ->and(fn() => CalculationNumberOperations::round($value, 'px'))->toThrow(
                InvalidCssValueException::class,
            );
    })->with([INF, -INF, NAN]);

    it(
        'keeps non-finite step results in the original numeric unit',
        function (float $value, float $step, string $unit) {
            $result = CalculationNumberOperations::round(
                $value,
                $unit,
                [$step, $unit],
            );

            expect($result)->not->toBeNull()->and($result[0])->toBeNan()->and($result[1])->toBe(
                $unit,
            );
        },
    )->with([
        [NAN, INF, 'px'], [INF, NAN, 'px'], [-INF, NAN, '%'],
        [INF, INF, 'px'], [-INF, -INF, '%'], [INF, 0.0, 's'],
    ]);

    it(
        'uses integer zero before applying a finite signed interval',
        function (string $strategy, float $step) {
            $result   = CalculationNumberOperations::round(
                NumberArithmetic::signedZero(true),
                'px',
                [$step, 'px'],
                $strategy,
            );
            $expected = NumberArithmetic::signedZero($step < 0);

            expect($result)->not->toBeNull()->and(pack('d', $result[0]))->toBe(
                pack('d', $expected),
            )
                ->and($result[1])->toBe('px');
        },
    )->with(['nearest', 'up', 'down', 'to-zero'])->with([2.0, -2.0]);

    it(
        'clamps finite integer results before multiplying the interval',
        function (float $value, int $expected) {
            expect(CalculationNumberOperations::roundInteger($value, 'px'))->toBe(
                [$expected, 'px'],
            )
                ->and(CalculationNumberOperations::round($value, 'px', [2, 'px']))->toBe(
                    [$expected * 2.0, 'px'],
                );
        },
    )->with([[1e30, PHP_INT_MAX], [-1e30, PHP_INT_MIN]]);

    it('rejects an overflowing finite quotient with a domain error', function () {
        expect(fn() => CalculationNumberOperations::round(1e308, 'px', [1e-308, 'px']))
            ->toThrow(InvalidCssValueException::class);
    });

    it('retains named calculation constants independently of syntax nodes', function () {
        expect(CalculationNumberOperations::constant(' PI '))->toBe(M_PI)
            ->and(CalculationNumberOperations::constant('e'))->toBe(M_E)
            ->and(CalculationNumberOperations::constant('infinity'))->toBe(INF)
            ->and(CalculationNumberOperations::constant('-infinity'))->toBe(-INF)
            ->and(CalculationNumberOperations::constant('NaN'))->toBeNan()
            ->and(CalculationNumberOperations::constant('var(--x)'))->toBeNull();
    });
});
