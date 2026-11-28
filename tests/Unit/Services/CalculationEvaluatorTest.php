<?php

declare(strict_types=1);

use Bugo\SCSS\Exceptions\IncompatibleUnitsException;
use Bugo\SCSS\Exceptions\InvalidCssValueException;
use Bugo\SCSS\Exceptions\TooManyArgumentsException;
use Bugo\SCSS\Output\ValueSerializer;
use Bugo\SCSS\Services\CalculationEvaluator;
use Bugo\SCSS\Values\SassCalculation;
use Bugo\SCSS\Values\SassCssFunction;
use Bugo\SCSS\Values\SassList;
use Bugo\SCSS\Values\SassNull;
use Bugo\SCSS\Values\SassNumber;
use Bugo\SCSS\Values\SassString;
use Bugo\SCSS\Values\SassValue;

function createCalculationEvaluator(): CalculationEvaluator
{
    return new CalculationEvaluator(new ValueSerializer());
}

describe('CalculationEvaluator', function () {
    it(
        'rejects missing or bracketed calculation operands and preserves CSS substitutions',
        function () {
            $evaluator = createCalculationEvaluator();

            expect(fn() => $evaluator->simplifyFunction('calc', []))
                ->toThrow(
                    InvalidCssValueException::class,
                    'calc() requires exactly one argument.',
                )
                ->and(fn() => $evaluator->simplifyFunction('calc', [
                    new SassList(
                        [
                            new SassNumber(6),
                            new SassString('/'),
                            new SassNumber(2),
                        ],
                        'space',
                        true,
                    ),
                ]))->toThrow(
                    InvalidCssValueException::class,
                    "This expression can't be used in a calculation.",
                );

            $value = $evaluator->simplifyFunction(
                'calc',
                [new SassCssFunction('var', [new SassString('--gap')])],
            );

            expect($value)->toBeInstanceOf(SassCalculation::class)
                ->and((new ValueSerializer())->serialize($value))->toBe('calc(var(--gap))');
        },
    );

    it(
        'folds numeric division from calculation arguments without declaration rendering',
        function () {
            $evaluator = createCalculationEvaluator();

            $result = $evaluator->simplifyFunction('calc', [
                new SassList([
                    new SassNumber(12, 'px'),
                    new SassString('/'),
                    new SassNumber(3),
                ], 'space'),
            ]);

            expect($result)->toBeInstanceOf(SassNumber::class);
            /** @var SassNumber $result */
            expect($result->value)->toBe(4.0)
                ->and($result->unit)->toBe('px');
        },
    );

    it(
        'collapses calc lists through arithmetic evaluation when division shortcut does not apply',
        function () {
            $evaluator = createCalculationEvaluator();

            /** @var SassNumber $result */
            $result = $evaluator->simplifyFunction('calc', [
                new SassList([
                    new SassNumber(40, 'px'),
                    new SassString('+'),
                    new SassNumber(2, 'px'),
                ], 'space'),
            ]);

            expect($result)->toBeInstanceOf(SassNumber::class)
                ->and($result->value)->toBe(42.0)
                ->and($result->unit)->toBe('px');
        },
    );

    it(
        'handles round edge cases for argument count step fallback and incompatible units',
        function () {
            $evaluator = createCalculationEvaluator();

            /** @var FunctionNode $deferredStep */
            $deferredStep = $evaluator->simplifyFunction('round', [
                new SassString('up'),
                new SassNumber(12, 'px'),
                new SassString('var(--step)'),
            ]);

            expect($evaluator->simplifyFunction('round', []))->toBeNull()
                ->and($deferredStep)->toBeInstanceOf(SassCssFunction::class)
                ->and($evaluator->simplifyFunction('round', [
                    new SassNumber(12, 'px'),
                    new SassNumber(0, 'px'),
                ]), )
                ->toBeInstanceOf(SassNumber::class)
                ->and((float) $evaluator->simplifyFunction(
                    'round',
                    [new SassNumber(12, 'px'), new SassNumber(0, 'px')],
                )->value, )
                ->toBeNan()
                ->and($evaluator->simplifyFunction('round', [
                    new SassNumber(12, 'px'),
                    new SassNumber(1, 's'),
                ]), )->toBeInstanceOf(SassCssFunction::class)
                ->and($deferredStep->arguments)->toHaveCount(3)
                ->and($deferredStep->arguments[0])->toBeInstanceOf(SassString::class)
                ->and($deferredStep->arguments[1])->toBeInstanceOf(SassNumber::class)
                ->and($deferredStep->arguments[2])->toBeInstanceOf(SassString::class);

            /** @var SassString $strategy */
            $strategy = $deferredStep->arguments[0];

            expect($strategy->value)->toBe('up');
        },
    );

    it('rejects extra CSS round operands before simplification', function () {
        expect(fn() => createCalculationEvaluator()->simplifyFunction('round', [
            new SassNumber(1),
            new SassNumber(2),
            new SassNumber(3),
            new SassNumber(4),
        ]))->toThrow(
            TooManyArgumentsException::class,
            'Only 3 arguments allowed, but 4 were passed.',
        );
    });

    it(
        'leaves unsupported CSS round value types to builtin binding',
        function (Closure $create) {
            $value     = $create();
            $arguments = [new SassNumber(1), $value, new SassNumber(3), new SassNumber(4)];
            $snapshot  = $arguments;

            expect(
                createCalculationEvaluator()->simplifyFunction('round', $arguments),
            )->toBeNull();
            expect($arguments)->toBe($snapshot);
        },
    )->with([
        [fn(): SassValue => SassNull::instance()],
        [fn(): SassValue => new SassString('up', true)],
    ]);

    it('preserves ready opaque CSS round operands without evaluating them', function () {
        $number    = new SassCssFunction('var', [new SassString('--size')]);
        $step      = new SassNumber(2, 'px');
        $arguments = [$number, $step];
        $evaluator = createCalculationEvaluator();

        $result = $evaluator->simplifyFunction('round', $arguments);

        expect($result)->toBeInstanceOf(SassCssFunction::class);
        /** @var SassCssFunction $result */
        expect($result->arguments)->toBe([$number, $step]);
        expect($arguments)->toBe([$number, $step]);
    });

    it('accepts a negative constant and rejects an unsupported unary plus', function () {
        $evaluator = createCalculationEvaluator();

        /** @var SassNumber $negativeInfinity */
        $negativeInfinity = $evaluator->simplifyFunction('calc', [
            new SassList([new SassString('-'), new SassString('infinity')]),
        ]);

        expect($negativeInfinity)->toBeInstanceOf(SassNumber::class)
            ->and(fn() => $evaluator->simplifyFunction('calc', [
                new SassList([new SassString('+'), new SassString('infinity')]),
            ]))->toThrow(
                InvalidCssValueException::class,
                "This expression can't be used in a calculation.",
            )
            ->and($negativeInfinity->value)->toBe(-INF)
            ->and($negativeInfinity->unit)->toBeNull();
    });

    it('rejects a separated unary operator and dimension inside calc', function () {
        $evaluator = createCalculationEvaluator();

        expect(fn() => $evaluator->simplifyFunction('calc', [
            new SassList([new SassString('-'), new SassNumber(1, 'px')]),
        ]))->toThrow(
            InvalidCssValueException::class,
            "This expression can't be used in a calculation.",
        );
    });

    it('rejects non-finite round values without a step', function (float $value) {
        $evaluator = createCalculationEvaluator();

        expect(fn() => $evaluator->simplifyFunction('round', [new SassNumber($value)]))
            ->toThrow(InvalidCssValueException::class);
    })->with([INF, -INF, NAN]);

    it(
        'preserves units when rounding non-finite numeric values',
        function (float $value, float $step) {
            $result = createCalculationEvaluator()->simplifyFunction('round', [
                new SassNumber($value, 'px'),
                new SassNumber($step, 'px'),
            ]);

            expect($result)->toBeInstanceOf(SassNumber::class);
            /** @var SassNumber $result */
            expect($result->value)->toBeNan()->and($result->unit)->toBe('px');
        },
    )->with([[INF, INF], [INF, NAN], [NAN, INF]]);

    it('rejects modulo arguments with mismatched unit presence', function () {
        $evaluator = createCalculationEvaluator();

        expect(fn() => $evaluator->simplifyFunction('mod', [
            new SassNumber(1),
            new SassNumber(2, 'px'),
        ]))->toThrow(IncompatibleUnitsException::class)
            ->and(fn() => $evaluator->simplifyFunction('rem', [
                new SassNumber(1, 'px'),
                new SassNumber(2),
            ]))->toThrow(IncompatibleUnitsException::class);
    });
});
