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
use Bugo\SCSS\Values\SassList;
use Bugo\SCSS\Values\SassNull;
use Bugo\SCSS\Values\SassNumber;
use Bugo\SCSS\Values\SassString;

describe('Prepared calc-size boundary', function () {
    it(
        'retains the call without comparing basis and calculation dimensions',
        function (array $arguments) {
            $input      = new SassCalculation('calc-size', $arguments);
            $snapshot   = serialize($input);
            $simplifier = new CalculationSimplifier();

            expect($simplifier->simplify($input))->toBe($input)
                ->and($simplifier->simplify($input))->toBe($input)
                ->and(serialize($input))->toBe($snapshot);
        },
    )->with([
        [[new SassString('auto'), new SassString('size')]],
        [[new SassNumber(1, 'px'), new SassNumber(2, 's')]],
        [[new SassNumber(1), new SassNumber(2)]],
        [[new SassString('any'), new SassNumber(1, 'px*s')]],
        [[new SassString('any'), new SassNumber(1, '/s')]],
        [[new SassString('pi')]],
        [[new SassCssFunction('var', [new SassString('--args')])]],
    ]);

    it(
        'folds numeric children and preserves the sizing call and original siblings',
        function () {
            $basis      = new SassString('auto');
            $sum        = new SassCalculationOperation(
                CalculationOperator::Add,
                new SassNumber(
                    1,
                    'px',
                ),
                new SassNumber(2, 'px'),
            );
            $input      = new SassCalculation('CALC-SIZE', [$basis, $sum]);
            $snapshot   = serialize($input);
            $simplifier = new CalculationSimplifier();
            $result     = $simplifier->simplify($input);

            expect($result)->toBeInstanceOf(SassCalculation::class)->not->toBe($input);
            /** @var SassCalculation $result */
            expect($result->name)->toBe('CALC-SIZE')->and($result->arguments[0])->toBe($basis)
                ->and($result->arguments[1])->toEqual(new SassNumber(3.0, 'px'))
                ->and(serialize($input))->toBe($snapshot)->and(
                    $simplifier->simplify($result),
                )->toBe(
                    $result,
                );
        },
    );

    it(
        'simplifies nested calculations while preserving intrinsic sizing semantics',
        function () {
            $inner  = new SassCalculation('calc-size', [
                new SassString('any'),
                new SassCalculation('sqrt', [new SassNumber(9)]),
            ]);
            $input  = new SassCalculation('calc-size', [$inner, new SassString('size')]);
            $result = (new CalculationSimplifier())->simplify($input);

            expect($result)->toBeInstanceOf(SassCalculation::class);
            /** @var SassCalculation $result */
            expect($result->arguments[0])->toBeInstanceOf(SassCalculation::class);
            /** @var SassCalculation $basis */
            $basis = $result->arguments[0];
            expect($basis)->not->toBe($inner)->and($basis->name)->toBe('calc-size')
                ->and($basis->arguments[1])->toEqual(new SassNumber(3.0))
                ->and($result->arguments[1])->toBe($input->arguments[1]);
        },
    );

    it('keeps compound fields and IEEE numeric data before output formatting', function () {
        $number     = new SassNumber(NumberArithmetic::signedZero(true), 'px');
        $input      = new SassCalculation('calc-size', [new SassString('any'), $number]);
        $product    = new SassCalculationOperation(
            CalculationOperator::Multiply,
            new SassNumber(2, 'px'),
            new SassNumber(3, 's'),
        );
        $simplifier = new CalculationSimplifier();
        $result     = $simplifier->simplify(
            new SassCalculation('calc-size', [new SassString('any'), $product]),
        );

        expect($simplifier->simplify($input))->toBe($input)
            ->and(fdiv(1.0, $number->value))->toBe(-INF)
            ->and($result)->toBeInstanceOf(SassCalculation::class);
        /** @var SassCalculation $result */
        expect($result->arguments[1])->toEqual(new SassNumber(6.0, 'px*s'));

        foreach ([NAN, INF, -INF] as $value) {
            $call = new SassCalculation('calc-size', [
                new SassString('any'),
                new SassNumber($value, '%'),
            ]);
            expect($simplifier->simplify($call))->toBe($call);
        }
    });

    it('canonicalizes empty units and keeps a numeric basis inside the call', function () {
        $input  = new SassCalculation('calc-size', [
            new SassNumber(1, ''),
            new SassCalculationGroup(new SassNumber(2, 'px')),
        ]);
        $result = (new CalculationSimplifier())->simplify($input);

        expect($result)->toBeInstanceOf(SassCalculation::class);
        /** @var SassCalculation $result */
        expect($result->arguments)->toEqual([new SassNumber(1), new SassNumber(2, 'px')])
            ->and($input->arguments[0])->toEqual(new SassNumber(1, ''));
    });

    it('leaves symbolic operations and CSS-call payloads opaque', function () {
        $operation  = new SassCalculationOperation(
            CalculationOperator::Add,
            new SassString('size'),
            new SassNumber(1, 'px'),
        );
        $payload    = new SassCssFunction('var', [new SassCalculation('calc-size')]);
        $input      = new SassCalculation('calc-size', [
            new SassCalculationGroup($operation),
            $payload,
        ]);
        $single     = new SassCalculation('calc-size', [$operation]);
        $simplifier = new CalculationSimplifier();

        $result = $simplifier->simplify($input);
        expect($result)->toBeInstanceOf(SassCalculation::class);
        /** @var SassCalculation $result */
        expect($result->arguments[0])->toBe($operation)
            ->and($result->arguments[1])->toBe($payload)
            ->and($input->arguments[0])->toBeInstanceOf(SassCalculationGroup::class)
            ->and($simplifier->simplify($single))->toBe($single);
    });

    it('preserves typed sequence metadata while simplifying explicit children', function () {
        $sequence = new SassCalculationSequence([
            new SassString('size'),
            new SassCalculation('sqrt', [new SassNumber(9)]),
        ]);

        $input  = new SassCalculation('calc-size', [new SassString('any'), $sequence]);
        $result = (new CalculationSimplifier())->simplify($input);

        expect($result)->toBeInstanceOf(SassCalculation::class);
        /** @var SassCalculation $result */
        expect($result->arguments[1])->toBeInstanceOf(SassCalculationSequence::class);
        /** @var SassCalculationSequence $argument */
        $argument = $result->arguments[1];
        expect($argument->items)->toEqual([new SassString('size'), new SassNumber(3.0)])
            ->and($argument->separator)->toBe($sequence->separator)
            ->and($argument->bracketed)->toBe($sequence->bracketed)
            ->and($sequence->items[1])->toBeInstanceOf(SassCalculation::class);
    });

    it('rejects invalid arity after child simplification', function (array $arguments) {
        expect(fn() => (new CalculationSimplifier())->simplify(new SassCalculation(
            'calc-size',
            $arguments,
        )), )
            ->toThrow(InvalidCssValueException::class);
    })->with([
        [[]], [[new SassNumber(1)]], [[new SassNumber(1, '')]],
        [[new SassCalculationGroup(new SassNumber(1))]],
        [[new SassCalculation('min', [new SassNumber(1), new SassNumber(2)])]],
        [[new SassString('any'), new SassString('size'), new SassString('var(--x)')]],
    ]);

    it('rejects semantic values that are not calculation operands', function () {
        $simplifier = new CalculationSimplifier();

        foreach ([
            SassNull::instance(),
            SassBoolean::fromBool(true),
            new SassList([new SassNumber(1)]),
            new SassString('size', true),
        ] as $argument) {
            expect(fn() => $simplifier->simplify(new SassCalculation('calc-size', [
                new SassString('any'),
                $argument,
            ])), )
                ->toThrow(InvalidCssValueException::class);
        }
    });

    it('resets legacy unitless arithmetic in a nested calc-size', function () {
        $sum   = new SassCalculationOperation(
            CalculationOperator::Add,
            new SassNumber(1),
            new SassNumber(2, 'px'),
        );
        $input = new SassCalculation('min', [
            new SassCalculation('calc-size', [new SassString('any'), $sum]),
            new SassNumber(10, 'px'),
        ]);

        expect(fn() => (new CalculationSimplifier())->simplify($input))->toThrow(
            IncompatibleUnitsException::class,
        );
    });

    it('allows an outer calc to retain the prepared sizing calculation', function () {
        $sizing = new SassCalculation('calc-size', [
            new SassString('any'),
            new SassString('size'),
        ]);

        expect(
            (new CalculationSimplifier())->simplify(new SassCalculation('calc', [$sizing])),
        )->toBe(
            $sizing,
        );
    });
});
