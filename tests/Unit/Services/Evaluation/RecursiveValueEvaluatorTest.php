<?php

declare(strict_types=1);

use Bugo\SCSS\Nodes\NumberNode;
use Bugo\SCSS\Runtime\Environment;
use Bugo\SCSS\Services\Evaluation\EvaluationOptions;
use Bugo\SCSS\Services\Evaluation\RecursiveValueEvaluator;
use Bugo\SCSS\Services\Evaluation\ValueEvaluatorInterface;

describe('RecursiveValueEvaluator', function () {
    it('rejects evaluation before assembly binds the port', function () {
        $port = new RecursiveValueEvaluator();

        expect(fn() => $port->evaluate(new NumberNode(1), new Environment()))
            ->toThrow(LogicException::class, 'Recursive value evaluator must be bound before evaluation.');
    });

    it('passes the node environment and evaluation options to its bound evaluator', function () {
        $port    = new RecursiveValueEvaluator();
        $node    = new NumberNode(1);
        $result  = new NumberNode(2);
        $env     = new Environment();
        $options = EvaluationOptions::default()->withSkipSlashArithmetic();

        $evaluator = mock(ValueEvaluatorInterface::class);
        $evaluator->shouldReceive('evaluate')->once()->with($node, $env, EvaluationOptions::default())->andReturn($result);
        $evaluator->shouldReceive('evaluate')->once()->with($node, $env, $options)->andReturn($result);

        $port->bind($evaluator);

        expect($port->evaluate($node, $env))->toBe($result)
            ->and($port->evaluate($node, $env, $options))->toBe($result);
    });

    it('rejects rebinding without changing the original evaluator', function () {
        $port = new RecursiveValueEvaluator();
        $node = new NumberNode(1);
        $env  = new Environment();

        $evaluator = mock(ValueEvaluatorInterface::class);
        $evaluator->shouldReceive('evaluate')->once()->with($node, $env, EvaluationOptions::default())->andReturn($node);

        $replacement = mock(ValueEvaluatorInterface::class);
        $replacement->shouldNotReceive('evaluate');

        $port->bind($evaluator);

        expect(fn() => $port->bind($replacement))
            ->toThrow(LogicException::class, 'Recursive value evaluator is already bound.')
            ->and($port->evaluate($node, $env))->toBe($node);
    });
});
