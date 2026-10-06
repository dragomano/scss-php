<?php

declare(strict_types=1);

use Bugo\SCSS\Nodes\AstNode;
use Bugo\SCSS\Nodes\ColorNode;
use Bugo\SCSS\Nodes\ListNode;
use Bugo\SCSS\Nodes\NumberNode;
use Bugo\SCSS\Nodes\StringNode;
use Bugo\SCSS\Runtime\Environment;
use Bugo\SCSS\Services\ArithmeticEvaluator;
use Bugo\SCSS\Services\ArithmeticListEvaluator;
use Bugo\SCSS\Services\ArithmeticListEvaluatorInterface;
use Bugo\SCSS\Services\AstValueFormatterInterface;
use Bugo\SCSS\Services\DiagnosticMessageEvaluator;
use Bugo\SCSS\Services\Evaluation\EvaluationOptions;
use Bugo\SCSS\Services\Evaluation\ValueEvaluatorInterface;
use Bugo\SCSS\Values\NamedColorCompressor;
use Tests\Support\RuntimeFactory;

describe('DiagnosticMessageEvaluator', function () {
    beforeEach(function () {
        $this->values     = mock(ValueEvaluatorInterface::class);
        $this->arithmetic = mock(ArithmeticListEvaluatorInterface::class);
        $this->evaluator  = new DiagnosticMessageEvaluator($this->values, $this->arithmetic, new NamedColorCompressor());
        $this->env        = new Environment();
    });

    it('requests slash preservation without applying arithmetic a second time', function () {
        $value = new ListNode([new StringNode('ratio'), new NumberNode(10), new StringNode('/'), new NumberNode(2)]);

        $this->values->shouldReceive('evaluate')->once()
            ->with($value, $this->env, EvaluationOptions::default()->withSkipSlashArithmetic())->andReturn($value);

        $this->arithmetic->shouldNotReceive('evaluate');

        expect($this->evaluator->evaluate($value, $this->env))->toBe($value);
    });

    it('evaluates scalar messages using the default options', function () {
        $message = new StringNode('hello');

        $this->values->shouldReceive('evaluate')->once()
            ->with($message, $this->env, EvaluationOptions::default())->andReturn($message);
        $this->arithmetic->shouldNotReceive('evaluate');

        expect($this->evaluator->evaluate($message, $this->env))->toBe($message);
    });

    it('uses non-strict arithmetic or preserves the evaluated list', function (?AstNode $arithmeticResult) {
        $message   = new StringNode('value');
        $evaluated = new ListNode([new NumberNode(1), new StringNode('+'), new NumberNode(2)]);

        $this->values->shouldReceive('evaluate')->once()
            ->with($message, $this->env, EvaluationOptions::default())->andReturn($evaluated);
        $this->arithmetic->shouldReceive('evaluate')->once()
            ->with($evaluated, false, $this->env)->andReturn($arithmeticResult);

        expect($this->evaluator->evaluate($message, $this->env))->toBe($arithmeticResult ?? $evaluated);
    })->with([
        'arithmetic result' => [new NumberNode(3)],
        'list fallback'     => [null],
    ]);

    it('compresses the evaluated value only when requested', function (bool $compressColors) {
        $message   = new StringNode('variable');
        $evaluated = new StringNode('red');

        $this->values->shouldReceive('evaluate')->once()
            ->with($message, $this->env, EvaluationOptions::default())->andReturn($evaluated);

        expect($this->evaluator->evaluate($message, $this->env, $compressColors))
            ->toEqual($compressColors ? new ColorNode('#f00') : $evaluated);
    })->with([true, false]);

    it('preserves slash-separated diagnostic messages', function () {
        $runtime = RuntimeFactory::createRuntime();
        $env     = new Environment();
        $list    = new ListNode([new NumberNode(10), new StringNode('/'), new NumberNode(2)], 'space');

        $evaluator = new DiagnosticMessageEvaluator(
            $runtime->evaluation(),
            new ArithmeticListEvaluator(new ArithmeticEvaluator(), mock(AstValueFormatterInterface::class)),
            new NamedColorCompressor(),
        );

        $result = $evaluator->evaluate($list, $env);

        expect($result)->toBeInstanceOf(ListNode::class)
            ->and($runtime->render()->format($result, $env))->toContain('/');
    });

    it('uses non-strict arithmetic results when evaluating computed diagnostic lists', function () {
        $env  = new Environment();
        $list = new ListNode([new NumberNode(1), new StringNode('+'), new NumberNode(2)], 'space', isComputed: true);

        $evaluator = new DiagnosticMessageEvaluator(
            RuntimeFactory::createRuntime()->evaluation(),
            new ArithmeticListEvaluator(new ArithmeticEvaluator(), mock(AstValueFormatterInterface::class)),
            new NamedColorCompressor(),
        );

        expect($evaluator->evaluate($list, $env))->toEqual(new NumberNode(3, isLiteral: false));
    });
});
