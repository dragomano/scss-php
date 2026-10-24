<?php

declare(strict_types=1);

use Bugo\SCSS\Exceptions\InvalidCssValueException;
use Bugo\SCSS\Nodes\AstNode;
use Bugo\SCSS\Nodes\FunctionNode;
use Bugo\SCSS\Nodes\ListNode;
use Bugo\SCSS\Nodes\NumberNode;
use Bugo\SCSS\Nodes\StringNode;
use Bugo\SCSS\Runtime\Environment;
use Bugo\SCSS\Services\ArithmeticListEvaluatorInterface;
use Bugo\SCSS\Services\CalculationEvaluator;

function createCalculationEvaluator(?Closure $evaluateArithmetic = null): CalculationEvaluator
{
    return new CalculationEvaluator(
        new class ($evaluateArithmetic) implements ArithmeticListEvaluatorInterface {
            public function __construct(private readonly ?Closure $evaluateArithmetic) {}

            public function evaluate(ListNode $list, bool $strict, Environment $env, bool $insideCalc = false): ?AstNode
            {
                if ($this->evaluateArithmetic === null) {
                    return null;
                }

                return ($this->evaluateArithmetic)($list, $strict, $env, $insideCalc);
            }
        },
    );
}

describe('CalculationEvaluator', function () {
    beforeEach(function () {
        $this->env = new Environment();
    });

    it('returns null for unsupported calc argument shapes', function () {
        $evaluator = createCalculationEvaluator();

        expect($evaluator->simplifyFunction('calc', [], $this->env))->toBeNull()
            ->and($evaluator->simplifyFunction('calc', [new FunctionNode('var', [new StringNode('--gap')])], $this->env))->toBeNull()
            ->and($evaluator->simplifyFunction('calc', [
                new ListNode([new NumberNode(6), new StringNode('/'), new NumberNode(2)], 'space', true),
            ], $this->env))->toBeNull();
    });

    it('collapses calc lists through arithmetic evaluation when division shortcut does not apply', function () {
        $evaluator = createCalculationEvaluator(
            static fn(ListNode $node, bool $inCalc, Environment $env): ?AstNode => new NumberNode(42, 'px'),
        );

        /** @var NumberNode $result */
        $result = $evaluator->simplifyFunction('calc', [
            new ListNode([new NumberNode(40, 'px'), new StringNode('+'), new NumberNode(2, 'px')], 'space'),
        ], $this->env);

        expect($result)->toBeInstanceOf(NumberNode::class)
            ->and($result->value)->toBe(42)
            ->and($result->unit)->toBe('px');
    });

    it('handles round edge cases for argument count step fallback and incompatible units', function () {
        $evaluator = createCalculationEvaluator();

        /** @var FunctionNode $deferredStep */
        $deferredStep = $evaluator->simplifyFunction('round', [
            new StringNode('up'),
            new NumberNode(12, 'px'),
            new StringNode('var(--step)'),
        ], $this->env);

        expect($evaluator->simplifyFunction('round', [], $this->env))->toBeNull()
            ->and($evaluator->simplifyFunction('round', [
                new NumberNode(1),
                new NumberNode(2),
                new NumberNode(3),
                new NumberNode(4),
            ], $this->env))->toBeNull()
            ->and($deferredStep)->toBeInstanceOf(FunctionNode::class)
            ->and($evaluator->simplifyFunction('round', [new NumberNode(12, 'px'), new NumberNode(0, 'px')], $this->env))
            ->toBeInstanceOf(NumberNode::class)
            ->and((float) $evaluator->simplifyFunction('round', [new NumberNode(12, 'px'), new NumberNode(0, 'px')], $this->env)->value)
            ->toBeNan()
            ->and($evaluator->simplifyFunction('round', [new NumberNode(12, 'px'), new NumberNode(1, 's')], $this->env))->toBeInstanceOf(FunctionNode::class)
            ->and($deferredStep->arguments)->toHaveCount(3)
            ->and($deferredStep->arguments[0])->toBeInstanceOf(StringNode::class)
            ->and($deferredStep->arguments[1])->toBeInstanceOf(NumberNode::class)
            ->and($deferredStep->arguments[2])->toBeInstanceOf(StringNode::class);

        /** @var StringNode $strategy */
        $strategy = $deferredStep->arguments[0];

        expect($strategy->value)->toBe('up');
    });

    it('resolves negative constants and leaves unsupported constant syntax untouched', function () {
        $evaluator = createCalculationEvaluator();

        /** @var NumberNode $negativeInfinity */
        $negativeInfinity = $evaluator->simplifyFunction('calc', [
            new ListNode([new StringNode('-'), new StringNode('infinity')]),
        ], $this->env);

        expect($negativeInfinity)->toBeInstanceOf(NumberNode::class)
            ->and($evaluator->simplifyFunction('calc', [
                new ListNode([new StringNode('+'), new StringNode('infinity')]),
            ], $this->env))->toBeNull()
            ->and($negativeInfinity->value)->toBe(-INF)
            ->and($negativeInfinity->unit)->toBeNull();
    });

    it('returns null for calc constant lists that include non-string items', function () {
        $evaluator = createCalculationEvaluator();

        expect($evaluator->simplifyFunction('calc', [
            new ListNode([new StringNode('-'), new NumberNode(1, 'px')]),
        ], $this->env))->toBeNull();
    });

    it('rejects non-finite round values without a step', function (float $value) {
        $evaluator = createCalculationEvaluator();

        expect(fn() => $evaluator->simplifyFunction('round', [new NumberNode($value)], $this->env))
            ->toThrow(InvalidCssValueException::class);
    })->with([INF, -INF, NAN]);

    it('preserves units when rounding non-finite numeric AST operands', function (float $value, float $step) {
        $result = createCalculationEvaluator()->simplifyFunction('round', [
            new NumberNode($value, 'px'),
            new NumberNode($step, 'px'),
        ], $this->env);

        expect($result)->toBeInstanceOf(NumberNode::class);
        /** @var NumberNode $result */
        expect($result->value)->toBeNan()->and($result->unit)->toBe('px');
    })->with([[INF, INF], [INF, NAN], [NAN, INF]]);

    it('rejects modulo arguments with mismatched unit presence', function () {
        $evaluator = createCalculationEvaluator();

        expect($evaluator->simplifyFunction('mod', [
            new NumberNode(1),
            new NumberNode(2, 'px'),
        ], $this->env))->toBeNull()
            ->and($evaluator->simplifyFunction('rem', [
                new NumberNode(1, 'px'),
                new NumberNode(2),
            ], $this->env))->toBeNull();
    });
});
