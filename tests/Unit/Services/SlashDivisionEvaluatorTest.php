<?php

declare(strict_types=1);

use Bugo\SCSS\Nodes\AstNode;
use Bugo\SCSS\Nodes\ListNode;
use Bugo\SCSS\Nodes\NumberNode;
use Bugo\SCSS\Nodes\StringNode;
use Bugo\SCSS\Runtime\Environment;
use Bugo\SCSS\Services\ArithmeticEvaluator;
use Bugo\SCSS\Services\Evaluation\EvaluationOptions;
use Bugo\SCSS\Services\Evaluation\ValueEvaluatorInterface;
use Bugo\SCSS\Services\SlashDivisionEvaluator;

function createSlashDivisionEvaluator(?ValueEvaluatorInterface $evaluation = null, ?EvaluationOptions $options = null): SlashDivisionEvaluator
{
    $evaluation ??= new class implements ValueEvaluatorInterface {
        public function evaluate(AstNode $node, Environment $env, EvaluationOptions $options): AstNode
        {
            return $node;
        }
    };

    return new SlashDivisionEvaluator($evaluation, new ArithmeticEvaluator(), $options);
}

describe('SlashDivisionEvaluator', function () {
    it('keeps the evaluated list when incompatible units are used in a slash mod expression', function () {
        $evaluator = createSlashDivisionEvaluator();

        $env   = new Environment();
        $value = new ListNode(
            [new NumberNode(10, 's'), new StringNode('%', true), new NumberNode(2, 'px')],
            'space',
        );

        $result = $evaluator->evaluate($value, $env);

        expect($result)->toBeInstanceOf(ListNode::class);
    });

    it('evaluates operands before applying slash division', function () {
        $source = new StringNode('expression');
        $list   = new ListNode([new NumberNode(10, 'px'), new StringNode('/'), new NumberNode(2)], 'space');
        $env    = new Environment();

        $evaluation = mock(ValueEvaluatorInterface::class);
        $evaluation->shouldReceive('evaluate')->once()->with($source, $env, EvaluationOptions::default())->andReturn($list);

        $evaluator = createSlashDivisionEvaluator($evaluation);

        expect($evaluator->evaluate($source, $env))->toEqual(new NumberNode(5, 'px', false));
    });

    it('passes the configured concatenation mode to recursive evaluation', function () {
        $source  = new StringNode('expression');
        $env     = new Environment();
        $options = EvaluationOptions::default()->withSkipConcatenation();

        $evaluation = mock(ValueEvaluatorInterface::class);
        $evaluation->shouldReceive('evaluate')->once()->with($source, $env, $options)->andReturn($source);

        $evaluator = createSlashDivisionEvaluator($evaluation, $options);

        expect($evaluator->evaluate($source, $env))->toBe($source);
    });

    it('preserves non-finite division and remainder results', function () {
        $evaluator = createSlashDivisionEvaluator();
        $env       = new Environment();
        $division  = new ListNode([new NumberNode(1), new StringNode('/'), new NumberNode(0)], 'space');
        $remainder = new ListNode([new NumberNode(1), new StringNode('%'), new NumberNode(0)], 'space');

        expect($evaluator->evaluate($division, $env))->toEqual(new NumberNode(INF, isLiteral: false))
            ->and($evaluator->evaluate($remainder, $env)->value)->toBeNan();
    });
});
