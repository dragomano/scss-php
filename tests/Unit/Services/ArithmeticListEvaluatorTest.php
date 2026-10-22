<?php

declare(strict_types=1);

use Bugo\Iris\Serializers\Serializer;
use Bugo\SCSS\Exceptions\UndefinedOperationException;
use Bugo\SCSS\Nodes\ArgumentListNode;
use Bugo\SCSS\Nodes\AstNode;
use Bugo\SCSS\Nodes\FunctionNode;
use Bugo\SCSS\Nodes\ListNode;
use Bugo\SCSS\Nodes\NamedArgumentNode;
use Bugo\SCSS\Nodes\NumberNode;
use Bugo\SCSS\Nodes\StringNode;
use Bugo\SCSS\Output\ValueSerializer;
use Bugo\SCSS\Runtime\Environment;
use Bugo\SCSS\Services\ArithmeticEvaluator;
use Bugo\SCSS\Services\ArithmeticListEvaluator;
use Bugo\SCSS\Services\AstValueEvaluatorInterface;
use Bugo\SCSS\Services\AstValueFormatter;
use Bugo\SCSS\Services\VariableResolver;
use Bugo\SCSS\Style;
use Bugo\SCSS\Values\ValueFactory;

function createArithmeticListEvaluator(): ArithmeticListEvaluator
{
    $evaluation = new class implements AstValueEvaluatorInterface {
        public function evaluate(AstNode $node, Environment $env): AstNode
        {
            return $node;
        }
    };

    $formatter = new AstValueFormatter(
        new ValueFactory(),
        new Serializer(),
        Style::EXPANDED,
        $evaluation,
        new VariableResolver(),
        new ValueSerializer(),
    );

    return new ArithmeticListEvaluator(new ArithmeticEvaluator(), $formatter);
}

describe('ArithmeticListEvaluator', function () {
    beforeEach(function () {
        $this->env = new Environment();
    });

    it('detects nested calculations inside function, list, argument list and named arguments', function () {
        $evaluator = createArithmeticListEvaluator();

        $nestedNamed = new FunctionNode('rgb', [
            new NamedArgumentNode('channel', new FunctionNode('min', [new NumberNode(1), new NumberNode(2)])),
        ]);

        $nestedList = new ListNode([
            new StringNode('solid'),
            new FunctionNode('calc', [new NumberNode(1, 'px')]),
        ]);

        $nestedArgumentList = new ArgumentListNode([
            new StringNode('alpha'),
            new FunctionNode('calc', [new NumberNode(50, '%')]),
        ]);

        $plainFunction = new FunctionNode(
            'rgb',
            [new NumberNode(1), new NumberNode(2), new NumberNode(3)],
        );

        expect($evaluator->detectUnsupportedOperation([$nestedNamed, new StringNode('+'), new NumberNode(1)], $this->env))
            ->not->toBeNull()
            ->and($evaluator->detectUnsupportedOperation([$nestedList, new StringNode('+'), new NumberNode(1)], $this->env))
            ->not->toBeNull()
            ->and($evaluator->detectUnsupportedOperation([$nestedArgumentList, new StringNode('+'), new NumberNode(1)], $this->env))
            ->not->toBeNull()
            ->and($evaluator->detectUnsupportedOperation([$plainFunction, new StringNode('+'), new NumberNode(1)], $this->env))
            ->toBeNull();
    });

    it('evaluates arithmetic and reports unsupported calculation operations in non-strict mode', function () {
        $evaluator = createArithmeticListEvaluator();

        $addition = new ListNode(
            [
                new NumberNode(1),
                new StringNode('+'),
                new NumberNode(2),
            ],
            'space',
        );

        $unsupported = new ListNode(
            [
                new FunctionNode('calc', [new NumberNode(1, 'px')]),
                new StringNode('+'),
                new NumberNode(2),
            ],
            'space',
        );

        expect($evaluator->evaluate($addition, true, $this->env))->toEqual(new NumberNode(3, isLiteral: false))
            ->and(fn() => $evaluator->evaluate($unsupported, false, $this->env))->toThrow(UndefinedOperationException::class);
    });
});
