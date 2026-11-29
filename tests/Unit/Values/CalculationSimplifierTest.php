<?php

declare(strict_types=1);

use Bugo\SCSS\Exceptions\IncompatibleUnitsException;
use Bugo\SCSS\Exceptions\InvalidCssValueException;
use Bugo\SCSS\Values\CalculationOperator;
use Bugo\SCSS\Values\CalculationSimplifier;
use Bugo\SCSS\Values\NumberArithmetic;
use Bugo\SCSS\Values\SassBoolean;
use Bugo\SCSS\Values\SassCalculation;
use Bugo\SCSS\Values\SassCalculationGroup;
use Bugo\SCSS\Values\SassCalculationOperation;
use Bugo\SCSS\Values\SassCalculationSequence;
use Bugo\SCSS\Values\SassCssFunction;
use Bugo\SCSS\Values\SassNull;
use Bugo\SCSS\Values\SassNumber;
use Bugo\SCSS\Values\SassString;

describe(CalculationSimplifier::class, function () {
    it(
        'folds compatible numeric operations without changing the inputs',
        function (
            CalculationOperator $operator,
            SassNumber $left,
            SassNumber $right,
            float $expected,
            ?string $unit,
        ) {
            $operation = new SassCalculationOperation(
                $operator,
                $left,
                $right,
            );
            $snapshot  = serialize($operation);
            $result    = (new CalculationSimplifier())->simplify($operation);

            expect($result)->toBeInstanceOf(SassNumber::class);
            /** @var SassNumber $result */
            expect($result->value)->toBeCloseTo($expected, 1e-12)
                ->and($result->unit)->toBe($unit)
                ->and(serialize($operation))->toBe($snapshot);
        },
    )->with([
        [
            CalculationOperator::Add,
            new SassNumber(1, 'in'),
            new SassNumber(96, 'px'),
            2.0,
            'in',
        ],
        [
            CalculationOperator::Subtract,
            new SassNumber(96, 'px'),
            new SassNumber(0.5, 'in'),
            48.0,
            'px',
        ],
        [
            CalculationOperator::Multiply,
            new SassNumber(2, 'px'),
            new SassNumber(3, 's'),
            6.0,
            'px*s',
        ],
        [
            CalculationOperator::Divide,
            new SassNumber(1, 'in'),
            new SassNumber(96, 'px'),
            1.0,
            null,
        ],
        [CalculationOperator::Add, new SassNumber(1, ''), new SassNumber(2), 3.0, null],
    ]);

    it(
        'retains unresolved numbers while rejecting incompatible calculation dimensions',
        function (?string $left, ?string $right, bool $compatible) {
            $operation  = new SassCalculationOperation(
                CalculationOperator::Add,
                new SassNumber(
                    1,
                    $left,
                ),
                new SassNumber(2, $right),
            );
            $simplifier = new CalculationSimplifier();

            if ($compatible) {
                expect($simplifier->simplify($operation))->toBe($operation);
            } else {
                expect(fn() => $simplifier->simplify($operation))->toThrow(
                    IncompatibleUnitsException::class,
                );
            }
        },
    )->with([
        ['px', 'em', true], ['em', 'vw', true], ['px', '%', true], ['s', '%', true],
        ['foo', 'bar', true], ['px', 'foo', true], ['px', 'PX', true], ['Hz', 'hz', true],
        ['px', 's', false], ['px', null, false], [null, 'px', false], ['em', 's', false],
    ]);

    it('simplifies numeric groups and cancels intermediate complex units', function () {
        $product = new SassCalculationGroup(new SassCalculationOperation(
            CalculationOperator::Multiply,
            new SassNumber(2, 'px'),
            new SassNumber(3, 's'),
        ), 4);

        $value  = new SassCalculation('calc', [
            new SassCalculationOperation(
                CalculationOperator::Divide,
                $product,
                new SassNumber(
                    3,
                    's',
                ),
            ),
        ]);
        $result = (new CalculationSimplifier())->simplify($value);

        expect($result)->toBeInstanceOf(SassNumber::class);
        /** @var SassNumber $result */
        expect($result->value)->toBe(2.0)->and($result->unit)->toBe('px')
            ->and($product->parenthesized)->toBe(4);
    });

    it('preserves symbolic groups and rebuilds only the changed path', function () {
        $opaque     = new SassCssFunction('var', [new SassString('--x')]);
        $fixed      = new SassCalculationGroup($opaque, 3);
        $numeric    = new SassCalculationOperation(
            CalculationOperator::Add,
            new SassNumber(
                2,
                'px',
            ),
            new SassNumber(3, 'px'),
        );
        $operation  = new SassCalculationOperation(
            CalculationOperator::Add,
            $opaque,
            $numeric,
        );
        $group      = new SassCalculationGroup($operation, 2);
        $simplifier = new CalculationSimplifier();
        $result     = $simplifier->simplify($group);

        expect($simplifier->simplify($fixed))->toBe($fixed)
            ->and($result)->toBeInstanceOf(SassCalculationGroup::class)->not->toBe($group);
        /** @var SassCalculationGroup $result */
        expect($result->parenthesized)->toBe(2)->and($result->value)->toBeInstanceOf(
            SassCalculationOperation::class,
        );
        /** @var SassCalculationOperation $operationResult */
        $operationResult = $result->value;
        expect($operationResult->left)->toBe($opaque)->and(
            $operationResult->right,
        )->toBeInstanceOf(
            SassNumber::class,
        )
            ->and($simplifier->simplify($result))->toBe($result);
    });

    it(
        'preserves opaque sequences and their metadata while folding explicit typed children',
        function (string $separator, bool $bracketed) {
            $opaque     = new SassString('1 + var(--x)', true);
            $number     = new SassCalculationOperation(
                CalculationOperator::Multiply,
                new SassNumber(2),
                new SassNumber(3),
            );
            $sequence   = new SassCalculationSequence(
                [
                    $opaque,
                    $number,
                    CalculationOperator::Add,
                    SassNull::instance(),
                ],
                $separator,
                $bracketed,
            );
            $simplifier = new CalculationSimplifier();
            $result     = $simplifier->simplify($sequence);

            expect($result)->toBeInstanceOf(SassCalculationSequence::class);
            /** @var SassCalculationSequence $result */
            expect($result->separator)->toBe($separator)->and($result->bracketed)->toBe(
                $bracketed,
            )
                ->and($result->items[0])->toBe($opaque)->and($result->items[1])->toBeInstanceOf(
                    SassNumber::class,
                )
                ->and($result->items[2])->toBe(CalculationOperator::Add)->and(
                    $result->items[3],
                )->toBe(
                    SassNull::instance(),
                )
                ->and($simplifier->simplify($result))->toBe($result)
                ->and($simplifier->simplify(new SassCalculationSequence()))->toEqual(
                    new SassCalculationSequence(),
                );
        },
    )->with([['space', false], ['comma', false], ['slash', true]]);

    it('collapses calc wrappers around numbers and nested calculations', function () {
        $number     = new SassNumber(1.1234567890123, 'px');
        $call       = new SassCalculation('min', [
            new SassNumber(1, 'px'),
            new SassNumber(2, '%'),
        ]);
        $simplifier = new CalculationSimplifier();

        expect($simplifier->simplify(new SassCalculation('calc', [
            new SassCalculation('calc', [$number]),
        ])), )->toBe($number)
            ->and($simplifier->simplify(new SassCalculation('calc', [$call])))->toBe($call);
    });

    it('applies strict calculation arithmetic inside calc-size', function () {
        $argument = new SassCalculationOperation(
            CalculationOperator::Add,
            new SassNumber(1),
            new SassNumber(2, 'px'),
        );
        $value    = new SassCalculation('calc-size', [new SassString('any'), $argument]);

        expect(fn() => (new CalculationSimplifier())->simplify($value))->toThrow(
            IncompatibleUnitsException::class,
        )
            ->and($value->arguments[1])->toBe($argument);
    });

    it(
        'retains the outer calc call for unresolved operands without decoding their text',
        function () {
            $string     = new SassString('pi');
            $opaque     = new SassCssFunction('var', [
                new SassCalculation('calc', [new SassNumber(9)]),
            ]);
            $simplifier = new CalculationSimplifier();

            foreach ([$string, $opaque] as $operand) {
                $value = new SassCalculation('calc', [$operand]);
                expect($simplifier->simplify($value))->toBe($value);
            }

            $value = new SassCalculation('calc', [
                new SassCalculationGroup(new SassNumber(2, 'px')),
            ]);
            expect($simplifier->simplify($value))->toBeInstanceOf(SassNumber::class);
        },
    );

    it('rebuilds calc after a partial fold and preserves the prepared expression', function () {
        $expression = new SassCalculationOperation(
            CalculationOperator::Add,
            new SassString('x'),
            new SassCalculationGroup(new SassNumber(2)),
        );
        $value      = new SassCalculation('CALC', [$expression]);
        $result     = (new CalculationSimplifier())->simplify($value);

        expect($result)->toBeInstanceOf(SassCalculation::class)->not->toBe($value);
        /** @var SassCalculation $result */
        expect($result->name)->toBe('CALC')->and($result->arguments[0])->toBeInstanceOf(
            SassCalculationOperation::class,
        )
            ->and($value->arguments[0])->toBe($expression);
    });

    it(
        'rejects malformed calc calls and invalid scalar operands',
        function (SassCalculation $value) {
            expect(fn() => (new CalculationSimplifier())->simplify($value))->toThrow(
                InvalidCssValueException::class,
            );
        },
    )->with([
        [new SassCalculation('calc')],
        [new SassCalculation('calc', [new SassNumber(1), new SassNumber(2)])],
        [new SassCalculation('calc', [new SassString('var(--x)', true)])],
        [new SassCalculation('calc', [SassBoolean::fromBool(true)])],
    ]);

    it('retains complex numeric units without performing output validation', function () {
        $number = new SassNumber(2, 'px*s');

        expect(
            (new CalculationSimplifier())->simplify(new SassCalculation('calc', [$number])),
        )->toBe(
            $number,
        )
            ->and($number->unit)->toBe('px*s');
    });

    it('uses the shared IEEE division and preserves signed zero', function () {
        $simplifier = new CalculationSimplifier();
        $zero       = new SassNumber(NumberArithmetic::signedZero(true));
        $infinity   = $simplifier->simplify(new SassCalculationOperation(
            CalculationOperator::Divide,
            new SassNumber(1),
            $zero,
        ), );
        $nan        = $simplifier->simplify(new SassCalculationOperation(
            CalculationOperator::Divide,
            new SassNumber(0),
            new SassNumber(0),
        ), );

        expect($infinity)->toBeInstanceOf(SassNumber::class)->and($nan)->toBeInstanceOf(
            SassNumber::class,
        );
        /** @var SassNumber $infinity */
        /** @var SassNumber $nan */
        expect($infinity->value)->toBe(-INF)->and($nan->value)->toBeNan()
            ->and(fdiv(1.0, $zero->value))->toBe(-INF);
    });
});
