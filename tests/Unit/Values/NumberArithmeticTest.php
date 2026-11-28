<?php

declare(strict_types=1);

use Bugo\SCSS\Exceptions\DivisionByZeroException;
use Bugo\SCSS\Exceptions\IncompatibleUnitsException;
use Bugo\SCSS\Values\NumberArithmetic;
use Bugo\SCSS\Values\SassNumber;

describe(NumberArithmetic::class, function () {
    it(
        'calculates ready numbers without rounding or changing the operands',
        function (
            SassNumber $left,
            string $operator,
            SassNumber $right,
            float $value,
            ?string $unit,
        ) {
            $result = NumberArithmetic::applyOperator(
                $left,
                $operator,
                $right,
            );

            expect($result)->toBeInstanceOf(SassNumber::class)
                ->and($result->value)->toBeCloseTo($value, 12)
                ->and($result->unit)->toBe($unit)
                ->and($result->isLiteral)->toBeTrue()
                ->and($result)->not->toBe($left)
                ->and($result)->not->toBe($right);
        },
    )->with([
        'addition'                        => [
            new SassNumber(10),
            '+',
            new SassNumber(5),
            15.0,
            null,
        ],
        'subtraction'                     => [
            new SassNumber(10),
            '-',
            new SassNumber(3),
            7.0,
            null,
        ],
        'multiplication'                  => [
            new SassNumber(4),
            '*',
            new SassNumber(3),
            12.0,
            null,
        ],
        'division'                        => [
            new SassNumber(10),
            '/',
            new SassNumber(2),
            5.0,
            null,
        ],
        'modulo'                          => [
            new SassNumber(10),
            '%',
            new SassNumber(3),
            1.0,
            null,
        ],
        'negative dividend'               => [
            new SassNumber(-10),
            '%',
            new SassNumber(3),
            2.0,
            null,
        ],
        'negative divisor'                => [
            new SassNumber(10),
            '%',
            new SassNumber(-3),
            -2.0,
            null,
        ],
        'both negative'                   => [
            new SassNumber(-10),
            '%',
            new SassNumber(-3),
            -1.0,
            null,
        ],
        'precision'                       => [
            new SassNumber(1.0000000000001),
            '+',
            new SassNumber(0.0000000000002),
            1.0000000000003,
            null,
        ],
        'left unit'                       => [
            new SassNumber(10, 'px'),
            '+',
            new SassNumber(5),
            15.0,
            'px',
        ],
        'right unit'                      => [
            new SassNumber(10),
            '-',
            new SassNumber(5, 'px'),
            5.0,
            'px',
        ],
        'empty left unit'                 => [
            new SassNumber(10, ''),
            '+',
            new SassNumber(5),
            15.0,
            '',
        ],
        'converted addition'              => [
            new SassNumber(1, 'in'),
            '+',
            new SassNumber(96, 'px'),
            2.0,
            'in',
        ],
        'converted subtraction'           => [
            new SassNumber(96, 'px'),
            '-',
            new SassNumber(0.5, 'in'),
            48.0,
            'px',
        ],
        'converted modulo'                => [
            new SassNumber(100, 'px'),
            '%',
            new SassNumber(1, 'in'),
            4.0,
            'px',
        ],
        'modulo right unit'               => [
            new SassNumber(100),
            '%',
            new SassNumber(96, 'px'),
            4.0,
            'px',
        ],
        'compound product'                => [
            new SassNumber(3, 'px'),
            '*',
            new SassNumber(4, 's'),
            12.0,
            'px*s',
        ],
        'inverse unit product'            => [
            new SassNumber(3, 'in/s'),
            '*',
            new SassNumber(4, 's'),
            12.0,
            'in',
        ],
        'converted product cancellation'  => [
            new SassNumber(3, 'in/s'),
            '*',
            new SassNumber(1000, 'ms'),
            3.0,
            'in',
        ],
        'compound division'               => [
            new SassNumber(10, 'px'),
            '/',
            new SassNumber(2, 's'),
            5.0,
            'px/s',
        ],
        'inverse division'                => [
            new SassNumber(10),
            '/',
            new SassNumber(2, 's'),
            5.0,
            '/s',
        ],
        'converted division cancellation' => [
            new SassNumber(1, 'in'),
            '/',
            new SassNumber(96, 'px'),
            1.0,
            null,
        ],
        'compound addition'               => [
            new SassNumber(1, 'in/s'),
            '+',
            new SassNumber(96, 'px/s'),
            2.0,
            'in/s',
        ],
        'compound modulo'                 => [
            new SassNumber(100, 'px/s'),
            '%',
            new SassNumber(1, 'in/s'),
            4.0,
            'px/s',
        ],
    ]);

    it('preserves exact arithmetic precision and scalar payloads', function () {
        $left   = new SassNumber(1.0000000000001, 'px');
        $right  = new SassNumber(0.0000000000002, 'px');
        $result = NumberArithmetic::applyOperator(
            $left,
            '+',
            $right,
        );

        expect($result->value)->toBe($left->value + $right->value)
            ->and($result->value)->not->toBe(1.0)
            ->and($left->value)->toBe(1.0000000000001)
            ->and($right->value)->toBe(0.0000000000002);
    });

    it(
        'keeps division-by-zero policy separate from compatible-unit checks',
        function (string $operator) {
            $left  = new SassNumber(5, 'px');
            $right = new SassNumber(0, 's');

            expect(fn() => NumberArithmetic::applyOperator($left, $operator, $right))
                ->toThrow(DivisionByZeroException::class, 'Division by zero in expression.');
        },
    )->with(['/', '%']);

    it('keeps incompatible-unit messages for prepared operations', function (string $operator) {
        expect(fn() => NumberArithmetic::applyOperator(
            new SassNumber(
                0.5,
                'px',
            ),
            $operator,
            new SassNumber(1, 's'),
        ), )
            ->toThrow(
                IncompatibleUnitsException::class,
                '0.5px and 1s have incompatible units.',
            );
    })->with(['+', '-', '%']);

    it('rejects an unsupported numeric operator', function () {
        expect(fn() => NumberArithmetic::applyOperator(
            new SassNumber(10),
            '^',
            new SassNumber(2),
        ), )
            ->toThrow(LogicException::class, 'Unsupported numeric operator: ^');
    });

    it('keeps integer payload precision in incompatible-unit errors', function () {
        expect(fn() => NumberArithmetic::applyOperator(
            new SassNumber(
                PHP_INT_MAX,
                'px',
            ),
            '+',
            new SassNumber(1, 's'),
        ), )
            ->toThrow(
                IncompatibleUnitsException::class,
                PHP_INT_MAX . 'px and 1s have incompatible units.',
            );
    });

    it(
        'preserves signed zero through unary negation multiplication and finite division',
        function () {
            $negative = NumberArithmetic::signedZero(true);
            $positive = NumberArithmetic::signedZero(false);
            $negated  = NumberArithmetic::negate(new SassNumber($positive, 'px'));
            $product  = NumberArithmetic::applyOperator(
                new SassNumber($negative, 'px'),
                '*',
                new SassNumber(2),
            );
            $quotient = NumberArithmetic::applyOperator(
                new SassNumber($negative, 'in'),
                '/',
                new SassNumber(96, 'px'),
            );

            expect(fdiv(1.0, $negative))->toBe(-INF)
                ->and(fdiv(1.0, $positive))->toBe(INF)
                ->and(fdiv(1.0, $negated->value))->toBe(-INF)
                ->and($negated->unit)->toBe('px')
                ->and(fdiv(1.0, $product->value))->toBe(-INF)
                ->and($product->unit)->toBe('px')
                ->and(fdiv(1.0, $quotient->value))->toBe(-INF)
                ->and($quotient->unit)->toBeNull()
                ->and(NumberArithmetic::negate(new SassNumber(2))->value)->toBe(-2);
        },
    );

    it('retains non-finite data and unit cancellation inside calculations', function () {
        $negativeZero = NumberArithmetic::signedZero(true);
        $division     = NumberArithmetic::applyOperator(
            new SassNumber(1, 'in'),
            '/',
            new SassNumber($negativeZero, 'px'),
            true,
        );
        $zeroDivision = NumberArithmetic::applyOperator(
            new SassNumber(0, 'in'),
            '/',
            new SassNumber(0, 'px'),
            true,
        );
        $modulo       = NumberArithmetic::applyOperator(
            new SassNumber(1, 'px'),
            '%',
            new SassNumber(0, 's'),
            true,
        );

        expect($division->value)->toBe(-INF)->and($division->unit)->toBeNull()
            ->and($zeroDivision->value)->toBeNan()->and($zeroDivision->unit)->toBeNull()
            ->and($modulo->value)->toBeNan()->and($modulo->unit)->toBe('px')
            ->and(NumberArithmetic::applyOperator(
                new SassNumber(INF),
                '+',
                new SassNumber(-INF),
            )->value, )->toBeNan()
            ->and(NumberArithmetic::applyOperator(
                new SassNumber(NAN),
                '*',
                new SassNumber(2),
            )->value, )->toBeNan();
    });

    it(
        'applies the same infinity policy to modulo operators and calculation functions',
        function () {
            expect(NumberArithmetic::applyOperator(
                new SassNumber(5, 'px'),
                '%',
                new SassNumber(INF, 'px'),
            )->value, )->toBe(5.0)
                ->and(NumberArithmetic::applyOperator(
                    new SassNumber(-5, 'px'),
                    '%',
                    new SassNumber(-INF, 'px'),
                )->value, )->toBe(-5.0)
                ->and(NumberArithmetic::applyOperator(
                    new SassNumber(-5, 'px'),
                    '%',
                    new SassNumber(INF, 'px'),
                )->value, )->toBeNan()
                ->and(NumberArithmetic::applyOperator(
                    new SassNumber(INF),
                    '%',
                    new SassNumber(INF),
                )->value, )->toBeNan()
                ->and(NumberArithmetic::applyOperator(
                    new SassNumber(-INF),
                    '%',
                    new SassNumber(-INF),
                )->value, )->toBeNan()
                ->and(NumberArithmetic::calculationModulo(5.0, INF))->toBe(5.0)
                ->and(NumberArithmetic::calculationRemainder(5.0, INF))->toBe(5.0)
                ->and(NumberArithmetic::calculationRemainder(INF, -INF))->toBe(INF)
                ->and(NumberArithmetic::calculationRemainder(INF, INF))->toBeNan();
        },
    );

    it('shares modulo and remainder scalar math with calculation functions', function () {
        expect(NumberArithmetic::calculationModulo(-10.0, 3.0))->toBe(2.0)
            ->and(NumberArithmetic::calculationRemainder(-10.0, 3.0))->toBe(-1.0)
            ->and(NumberArithmetic::calculationModulo(10.0, 0.0))->toBeNan()
            ->and(NumberArithmetic::calculationRemainder(10.0, 0.0))->toBeNan();
    });

    it(
        'derives the zero remainder sign from both operands',
        function (float $left, float $right, float $inverse) {
            expect(fdiv(1.0, NumberArithmetic::calculationRemainder($left, $right)))->toBe(
                $inverse,
            );
        },
    )->with([
        'positive zero negative divisor' => [0.0, -3.0, -INF],
        'negative zero positive divisor' => [fn() => fdiv(0.0, -1.0), 3.0, -INF],
        'negative zero negative divisor' => [fn() => fdiv(0.0, -1.0), -3.0, INF],
        'positive exact negative divisor' => [6.0, -3.0, -INF],
        'negative exact positive divisor' => [-6.0, 3.0, -INF],
        'negative exact negative divisor' => [-6.0, -3.0, INF],
    ]);

    it('uses the signed zero bit when the modulo divisor is infinite', function () {
        $negative = NumberArithmetic::signedZero(true);

        expect(NumberArithmetic::calculationModulo($negative, INF))->toBeNan()
            ->and(NumberArithmetic::calculationModulo(0.0, -INF))->toBeNan()
            ->and(fdiv(1.0, NumberArithmetic::calculationModulo($negative, -INF)))->toBe(-INF)
            ->and(fdiv(1.0, NumberArithmetic::calculationModulo(0.0, INF)))->toBe(INF);
    });
});
