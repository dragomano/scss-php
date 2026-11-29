<?php

declare(strict_types=1);

use Bugo\SCSS\Exceptions\UndefinedOperationException;
use Bugo\SCSS\Output\ValueSerializer;
use Bugo\SCSS\Runtime\Environment;
use Bugo\SCSS\Services\ArithmeticEvaluator;
use Bugo\SCSS\Services\ArithmeticListEvaluator;
use Bugo\SCSS\Style;
use Bugo\SCSS\Values\SassArgumentList;
use Bugo\SCSS\Values\SassCalculation;
use Bugo\SCSS\Values\SassCssFunction;
use Bugo\SCSS\Values\SassList;
use Bugo\SCSS\Values\SassNumber;
use Bugo\SCSS\Values\SassString;

function createArithmeticListEvaluator(): ArithmeticListEvaluator
{
    return new ArithmeticListEvaluator(
        new ArithmeticEvaluator(),
        new ValueSerializer(),
        Style::EXPANDED,
    );
}

describe('ArithmeticListEvaluator', function () {
    beforeEach(function () {
        $this->env = new Environment();
    });

    it('detects nested calculations inside functions and lists', function () {
        $evaluator = createArithmeticListEvaluator();

        $nestedNamed = new SassCssFunction('rgb', [
            new SassCalculation('min', [new SassNumber(1), new SassNumber(2)]),
        ]);

        $nestedList = new SassList([
            new SassString('solid'),
            new SassCalculation('calc', [new SassNumber(1, 'px')]),
        ]);

        $nestedArgumentList = new SassArgumentList([
            new SassString('alpha'),
            new SassCalculation('calc', [new SassNumber(50, '%')]),
        ]);

        $plainFunction = new SassCssFunction(
            'rgb',
            [new SassNumber(1), new SassNumber(2), new SassNumber(3)],
        );

        expect($evaluator->detectUnsupportedOperation([
            $nestedNamed,
            new SassString('+'),
            new SassNumber(1),
        ], $this->env), )
            ->not->toBeNull()
            ->and($evaluator->detectUnsupportedOperation([
                $nestedList,
                new SassString('+'),
                new SassNumber(1),
            ], $this->env), )
            ->not->toBeNull()
            ->and($evaluator->detectUnsupportedOperation([
                $nestedArgumentList,
                new SassString('+'),
                new SassNumber(1),
            ], $this->env), )
            ->not->toBeNull()
            ->and($evaluator->detectUnsupportedOperation([
                $plainFunction,
                new SassString('+'),
                new SassNumber(1),
            ], $this->env), )
            ->toBeNull();
    });

    it(
        'evaluates arithmetic and reports unsupported calculation operations in non-strict mode',
        function () {
            $evaluator = createArithmeticListEvaluator();

            $addition = new SassList(
                [new SassNumber(1), new SassString('+'), new SassNumber(2)],
                'space',
            );

            $unsupported = new SassList(
                [
                    new SassCalculation('calc', [new SassNumber(1, 'px')]),
                    new SassString('+'),
                    new SassNumber(2),
                ],
                'space',
            );

            expect($evaluator->evaluate($addition, true, $this->env))->toEqual(
                new SassNumber(3, isLiteral: false),
            )
                ->and(fn() => $evaluator->evaluate($unsupported, false, $this->env))->toThrow(
                    UndefinedOperationException::class,
                );
        },
    );

    it('leaves slash division around a calculation for slash handling', function () {
        $items = [
            new SassCalculation('calc', [new SassNumber(1, 'px')]),
            new SassString('/'),
            new SassNumber(2),
        ];

        expect(
            createArithmeticListEvaluator()->detectUnsupportedOperation($items, $this->env),
        )->toBeNull();
    });
});
