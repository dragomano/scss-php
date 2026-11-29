<?php

declare(strict_types=1);

use Bugo\SCSS\Nodes\AstNode;
use Bugo\SCSS\Nodes\ListNode;
use Bugo\SCSS\Nodes\NumberNode;
use Bugo\SCSS\Nodes\StringNode;
use Bugo\SCSS\Runtime\Environment;
use Bugo\SCSS\Services\Evaluation\EvaluationOptions;
use Bugo\SCSS\Services\Evaluation\ValueEvaluatorInterface;
use Bugo\SCSS\Services\SlashDivisionEvaluator;
use Bugo\SCSS\Values\NumberArithmetic;
use Bugo\SCSS\Values\SassList;
use Bugo\SCSS\Values\SassNumber;
use Bugo\SCSS\Values\SassSlashOperator;
use Bugo\SCSS\Values\SassString;
use Bugo\SCSS\Values\SassValue;

function createSlashDivisionEvaluator(
    ?ValueEvaluatorInterface $evaluation = null,
    ?EvaluationOptions $options = null,
): SlashDivisionEvaluator {
    $evaluation ??= new class implements ValueEvaluatorInterface {
        public function evaluate(
            AstNode $node,
            Environment $env,
            EvaluationOptions $options,
        ): SassValue {
            return (new \Bugo\SCSS\Values\ValueFactory())->fromAst($node);
        }
    };

    return new SlashDivisionEvaluator($evaluation, $options);
}

describe('SlashDivisionEvaluator', function () {
    it('applies slash arithmetic to ready operands without recursive evaluation', function () {
        $evaluation = mock(ValueEvaluatorInterface::class);
        $evaluation->shouldNotReceive('evaluate');
        $evaluator = createSlashDivisionEvaluator($evaluation);
        $division = new SassList([
            new SassNumber(1),
            new SassString('/'),
            new SassNumber(2),
        ], 'space');
        $remainder = new SassList([
            new SassNumber(10),
            new SassString('%'),
            new SassNumber(3),
        ], 'space');

        expect($evaluator->applySlashArithmetic($division))->toEqual(
            new SassNumber(0.5, isLiteral: false),
        );
        expect($evaluator->applySlashArithmetic($remainder))->toEqual(
            new SassNumber(1.0, isLiteral: false),
        );
    });

    it(
        'keeps the evaluated list when incompatible units are used in a slash mod expression',
        function () {
            $evaluator = createSlashDivisionEvaluator();

            $env   = new Environment();
            $value = new ListNode(
                [new NumberNode(10, 's'), new StringNode('%', true), new NumberNode(2, 'px')],
                'space',
            );

            $result = $evaluator->evaluate($value, $env);

            expect($result)->toBeInstanceOf(SassList::class);
        },
    );

    it('evaluates operands before applying slash division', function () {
        $source = new StringNode('expression');
        $list   = new SassList([
            new SassNumber(10, 'px'),
            new SassString('/'),
            new SassNumber(2),
        ], 'space');
        $env    = new Environment();

        $evaluation = mock(ValueEvaluatorInterface::class);
        $evaluation->shouldReceive('evaluate')->once()->with(
            $source,
            $env,
            EvaluationOptions::default(),
        )->andReturn($list);

        $evaluator = createSlashDivisionEvaluator($evaluation);

        expect($evaluator->evaluate($source, $env))->toEqual(new SassNumber(5, 'px', false));
    });

    it('passes the configured concatenation mode to recursive evaluation', function () {
        $source  = new StringNode('expression');
        $env     = new Environment();
        $options = EvaluationOptions::default()->withSkipConcatenation();
        $ready = new SassString('expression');

        $evaluation = mock(ValueEvaluatorInterface::class);
        $evaluation->shouldReceive('evaluate')->once()->with(
            $source,
            $env,
            $options,
        )->andReturn($ready);

        $evaluator = createSlashDivisionEvaluator($evaluation, $options);

        expect($evaluator->evaluate($source, $env))->toBe($ready);
    });

    it('preserves the sign of a zero divisor and cancels compatible units', function () {
        $division = new SassList([
            new SassNumber(1, 'in'),
            new SassSlashOperator(),
            new SassNumber(NumberArithmetic::signedZero(true), 'px'),
        ], '/');

        expect(createSlashDivisionEvaluator()->applySlashArithmetic($division))
            ->toEqual(new SassNumber(-INF, isLiteral: false));
    });

    it('distinguishes an exact slash from a string containing whitespace', function () {
        $left = new SassNumber(10, 'px');
        $right = new SassNumber(2);
        $division = new SassList([$left, new SassString('/', true), $right], 'space');
        $preserved = new SassList([$left, new SassString(' / '), $right], 'space');
        $evaluator = createSlashDivisionEvaluator();

        expect($evaluator->applySlashArithmetic($division))->toEqual(new SassNumber(
            5.0,
            'px',
            false,
        ), )
            ->and($evaluator->applySlashArithmetic($preserved))->toBe($preserved);
    });

    it('preserves non-finite division and remainder results', function () {
        $evaluator = createSlashDivisionEvaluator();
        $env       = new Environment();
        $division  = new ListNode([
            new NumberNode(1),
            new StringNode('/'),
            new NumberNode(0),
        ], 'space');
        $remainder = new ListNode([
            new NumberNode(1),
            new StringNode('%'),
            new NumberNode(0),
        ], 'space');

        expect($evaluator->evaluate($division, $env))->toEqual(
            new SassNumber(INF, isLiteral: false),
        )
            ->and($evaluator->evaluate($remainder, $env)->value)->toBeNan();
    });
});
