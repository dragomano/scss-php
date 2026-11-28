<?php

declare(strict_types=1);

use Bugo\SCSS\Nodes\FunctionNode;
use Bugo\SCSS\Nodes\ListNode;
use Bugo\SCSS\Nodes\NumberNode;
use Bugo\SCSS\Nodes\StringNode;
use Bugo\SCSS\Output\ValueSerializer;
use Bugo\SCSS\Style;
use Bugo\SCSS\Values\CalculationExpressionBuilder;
use Bugo\SCSS\Values\CalculationOperator;
use Bugo\SCSS\Values\SassCalculation;
use Bugo\SCSS\Values\SassCalculationGroup;
use Bugo\SCSS\Values\SassCalculationOperation;
use Bugo\SCSS\Values\SassCalculationSequence;
use Bugo\SCSS\Values\SassCssFunction;
use Bugo\SCSS\Values\SassNull;
use Bugo\SCSS\Values\SassNumber;
use Bugo\SCSS\Values\SassString;
use Bugo\SCSS\Values\ValueFactory;

describe('Calculation data', function () {
    it(
        'builds multiplication and division before addition without evaluating operands',
        function () {
            $first = new NumberNode(1.1234567890123, 'px');

            $source = new FunctionNode('calc', [new ListNode([
                $first, new StringNode('+'), new NumberNode(2), new StringNode(
                    '*',
                ), new NumberNode(
                    3,
                ),
                new StringNode('/'), new NumberNode(4), new StringNode('-'), new NumberNode(
                    5,
                    '%',
                ),
            ])]);

            $value = (new ValueFactory())->fromAst($source);

            expect($value)->toBeInstanceOf(SassCalculation::class);

            /** @var SassCalculation $value */
            $subtract = $value->arguments[0];
            expect($subtract)->toBeInstanceOf(SassCalculationOperation::class);

            /** @var SassCalculationOperation $subtract */
            $add = $subtract->left;
            expect($subtract->operator)->toBe(CalculationOperator::Subtract)
                ->and($add)->toBeInstanceOf(SassCalculationOperation::class);

            /** @var SassCalculationOperation $add */
            $divide = $add->right;
            expect($add->operator)->toBe(CalculationOperator::Add)
                ->and($divide)->toBeInstanceOf(SassCalculationOperation::class);

            /** @var SassCalculationOperation $divide */
            $multiply = $divide->left;
            expect($divide->operator)->toBe(CalculationOperator::Divide)
                ->and($multiply)->toBeInstanceOf(SassCalculationOperation::class);

            /** @var SassCalculationOperation $multiply */
            expect($multiply->operator)->toBe(CalculationOperator::Multiply);

            $first->value = 99;
            $source->arguments = [];
            expect($add->left)->toBeInstanceOf(SassNumber::class);

            /** @var SassNumber $number */
            $number = $add->left;
            expect($number->value)->toBe(1.1234567890123)
                ->and($number->unit)->toBe('px')
                ->and((new ValueSerializer())->serialize($value))->toBe(
                    'calc(1.123456789px + 2 * 3 / 4 - 5%)',
                );
        },
    );

    it('keeps explicit nested groups and function parentheses', function () {
        $value = (new ValueFactory())->fromAst(new FunctionNode('calc', [new ListNode([
            new NumberNode(1, parenthesized: 2), new StringNode('+'),
            new ListNode([
                new NumberNode(2),
                new StringNode('*'),
                new NumberNode(3),
            ], parenthesized: 1),
            new StringNode('-'), new FunctionNode(
                'var',
                [
                    new StringNode('--x'),
                ],
                parenthesized: 1,
            ),
        ], parenthesized: 2)]));

        expect($value)->toBeInstanceOf(SassCalculation::class);

        /** @var SassCalculation $value */
        $group = $value->arguments[0];
        expect($group)->toBeInstanceOf(SassCalculationGroup::class);

        /** @var SassCalculationGroup $group */
        expect($group->parenthesized)->toBe(2)
            ->and($group->value)->toBeInstanceOf(SassCalculationOperation::class)
            ->and((new ValueSerializer())->serialize($value))->toBe(
                'calc(((((1)) + (2 * 3) - (var(--x)))))',
            );
    });

    it('keeps nested calculations and resolved css calls as distinct operands', function () {
        $nested = new FunctionNode('calc', [
            new ListNode([
                new NumberNode(1, 'rem'),
                new StringNode('+'),
                new NumberNode(2, '%'),
            ]),
        ]);
        $value = new SassCalculation('max', [
            (new ValueFactory())->fromAst($nested),
            new SassCssFunction('min', [new SassNumber(3), new SassNumber(4)]),
        ]);

        expect($value)->toBeInstanceOf(SassCalculation::class);

        /** @var SassCalculation $value */
        $inner = $value->arguments[0];
        expect($inner)->toBeInstanceOf(SassCalculation::class)
            ->and($value->arguments[1])->toBeInstanceOf(SassCssFunction::class);

        /** @var SassCalculation $inner */
        expect($inner->arguments[0])->toBeInstanceOf(SassCalculationOperation::class)
            ->and((new ValueSerializer())->serialize($value))->toBe(
                'max(calc(1rem + 2%), min(3, 4))',
            );
    });

    it(
        'preserves opaque adjacent operands separators brackets and invalid chains',
        function (array $items, string $separator, bool $bracketed, string $expected) {
            $value = (new CalculationExpressionBuilder())->build(
                $items,
                $separator,
                $bracketed,
            );

            expect($value)->toBeInstanceOf(SassCalculationSequence::class);

            /** @var SassCalculationSequence $value */
            expect($value->items)->toBe($items)
                ->and($value->separator)->toBe($separator)
                ->and($value->bracketed)->toBe($bracketed)
                ->and(
                    (new ValueSerializer())->serialize(new SassCalculation('calc', [$value])),
                )->toBe(
                    $expected,
                );
        },
    )->with([
        [[], 'space', false, 'calc(())'],
        [[new SassCssFunction('var'), new SassCssFunction('env')],
            'space',
            false,
            'calc(var() env())',
        ],
        [[CalculationOperator::Add], 'space', false, 'calc(+)'],
        [[new SassNumber(1), new SassString('+', true), new SassNumber(2)],
            'space',
            false,
            'calc(1 "+" 2)',
        ],
        [[new SassNumber(1), CalculationOperator::Add, CalculationOperator::Multiply],
            'space',
            false,
            'calc(1 + *)',
        ],
        [[new SassNumber(1), new SassNumber(2)], 'comma', false, 'calc(1, 2)'],
        [[new SassNumber(1), new SassNumber(2)], 'slash', false, 'calc(1 / 2)'],
        [[new SassNumber(1), CalculationOperator::Add, new SassNumber(2)],
            'space',
            true,
            'calc([1 + 2])',
        ],
    ]);

    it('keeps a single typed operand without an artificial operation', function () {
        $number = new SassNumber(1, 'px*em/s');

        expect((new CalculationExpressionBuilder())->build([$number]))->toBe($number);
    });

    it(
        'uses left associativity for operations of the same precedence',
        function (CalculationOperator $operator) {
            $value = (new CalculationExpressionBuilder())->build([
                new SassNumber(1), $operator, new SassNumber(2), $operator, new SassNumber(3),
            ]);

            expect($value)->toBeInstanceOf(SassCalculationOperation::class);

            /** @var SassCalculationOperation $value */
            expect($value->operator)->toBe($operator)
                ->and($value->left)->toBeInstanceOf(SassCalculationOperation::class)
                ->and($value->right)->toBeInstanceOf(SassNumber::class);
        },
    )->with(CalculationOperator::cases());

    it(
        'adds required parentheses for structural child operations',
        function (
            CalculationOperator $outer,
            CalculationOperator $inner,
            bool $isRight,
            string $expected,
        ) {
            $child = new SassCalculationOperation(
                $inner,
                new SassString('a'),
                new SassString('b'),
            );
            $value = new SassCalculationOperation(
                $outer,
                $isRight ? new SassString('x') : $child,
                $isRight ? $child : new SassString('x'),
            );

            expect(
                (new ValueSerializer())->serialize(new SassCalculation('calc', [$value])),
            )->toBe(
                $expected,
            );
        },
    )->with([
        [CalculationOperator::Multiply, CalculationOperator::Add, false, 'calc((a + b) * x)'],
        [CalculationOperator::Multiply, CalculationOperator::Add, true, 'calc(x * (a + b))'],
        [CalculationOperator::Subtract, CalculationOperator::Add, true, 'calc(x - (a + b))'],
        [CalculationOperator::Divide, CalculationOperator::Multiply, true, 'calc(x / (a * b))'],
        [CalculationOperator::Add, CalculationOperator::Multiply, true, 'calc(x + a * b)'],
        [CalculationOperator::Add, CalculationOperator::Subtract, true, 'calc(x + a - b)'],
        [CalculationOperator::Subtract, CalculationOperator::Add, false, 'calc(a + b - x)'],
        [CalculationOperator::Multiply, CalculationOperator::Divide, true, 'calc(x * a / b)'],
    ]);

    it(
        'preserves non-finite operands signed zero and compound units before serialization',
        function () {
            $number = new SassNumber(INF, 'px');
            $zero   = new SassNumber(fdiv(0.0, -1.0));
            $unit   = new SassNumber(1.1234567890123, 'px*em/s');
            $value  = new SassCalculation('calc', [
                new SassCalculationSequence([$number, CalculationOperator::Add, $zero, $unit]),
            ]);

            expect((new ValueSerializer())->serialize($value))->toBe(
                'calc(infinity * 1px - 0 calc(1.123456789px * 1em / 1s))',
            )
                ->and($number->value)->toBe(INF)
                ->and(fdiv(1.0, $zero->value))->toBe(-INF)
                ->and($unit->value)->toBe(1.1234567890123)
                ->and($unit->unit)->toBe('px*em/s');
        },
    );

    it('keeps established root number and null output policies', function () {
        $serializer = new ValueSerializer();

        expect($serializer->serialize(new SassCalculation('min', [
            new SassNumber(INF),
            SassNull::instance(),
        ])), )->toBe('min(calc(infinity), )')
            ->and($serializer->serialize(new SassCalculation('calc', [
                new SassCalculationGroup(new SassNumber(NAN)),
            ])), )->toBe('calc((NaN))')
            ->and($serializer->serialize(new SassCalculation('calc', [
                new SassNumber(0.5, 'px'),
            ]), Style::COMPRESSED), )->toBe('calc(.5px)');
    });

    it(
        'groups non-finite unit factors when used as a denominator',
        function (float $number, ?string $unit, string $expected) {
            $operand = new SassNumber($number, $unit);
            $value   = new SassCalculationOperation(
                CalculationOperator::Divide,
                new SassCssFunction('var', [new SassString('--x')]),
                $operand,
            );

            expect(
                (new ValueSerializer())->serialize(new SassCalculation('calc', [$value])),
            )->toBe(
                $expected,
            )
                ->and($operand->unit)->toBe($unit);
        },
    )->with([
        [INF, 'px', 'calc(var(--x) / (infinity * 1px))'],
        [NAN, '%', 'calc(var(--x) / (NaN * 1%))'],
        [INF, '/px', 'calc(var(--x) / (infinity / 1px))'],
        [INF, null, 'calc(var(--x) / infinity)'],
        [INF, '', 'calc(var(--x) / infinity)'],
        [2.0, 'px', 'calc(var(--x) / 2px)'],
    ]);

    it('retains malformed and bracketed syntax list data in the converter', function () {
        $value = (new ValueFactory())->fromAst(new FunctionNode('calc', [new ListNode([
            new NumberNode(1), new StringNode('+', quoted: true), new NumberNode(2),
        ], 'comma', true)]));

        expect($value)->toBeInstanceOf(SassCalculation::class);

        /** @var SassCalculation $value */
        $sequence = $value->arguments[0];
        expect($sequence)->toBeInstanceOf(SassCalculationSequence::class);

        /** @var SassCalculationSequence $sequence */
        expect($sequence->items[1])->toBeInstanceOf(SassString::class)
            ->and($sequence->separator)->toBe('comma')
            ->and($sequence->bracketed)->toBeTrue();
    });
});
