<?php

declare(strict_types=1);

use Bugo\Iris\Serializers\Serializer;
use Bugo\SCSS\Nodes\AstNode;
use Bugo\SCSS\Nodes\FunctionNode;
use Bugo\SCSS\Nodes\ListNode;
use Bugo\SCSS\Nodes\NamedArgumentNode;
use Bugo\SCSS\Nodes\NumberNode;
use Bugo\SCSS\Nodes\StringNode;
use Bugo\SCSS\Nodes\VariableReferenceNode;
use Bugo\SCSS\Output\ValueSerializer;
use Bugo\SCSS\Runtime\Environment;
use Bugo\SCSS\Runtime\MixinReference;
use Bugo\SCSS\Services\AstValueEvaluatorInterface;
use Bugo\SCSS\Services\AstValueFormatter;
use Bugo\SCSS\Services\VariableResolver;
use Bugo\SCSS\Style;
use Bugo\SCSS\Values\ValueFactory;

function createAstValueFormatter(?AstValueEvaluatorInterface $evaluation = null, Style $style = Style::EXPANDED): AstValueFormatter
{
    return new AstValueFormatter(
        new ValueFactory(),
        new Serializer(),
        $style,
        $evaluation ?? new class implements AstValueEvaluatorInterface {
            public function evaluate(AstNode $node, Environment $env): AstNode
            {
                return $node;
            }
        },
        new VariableResolver(),
        new ValueSerializer(),
    );
}

describe('AstValueFormatter', function () {
    beforeEach(function () {
        $this->env = new Environment();
    });

    it('formats prepared values without requesting evaluation', function () {
        $evaluation = mock(AstValueEvaluatorInterface::class);
        $evaluation->shouldNotReceive('evaluate');

        $formatter = createAstValueFormatter($evaluation);
        $list      = new ListNode([new NumberNode(1, 'px'), new NumberNode(2, 'px')], 'comma', true);

        expect($formatter->format($list, $this->env))->toBe('[1px, 2px]');
    });

    it('evaluates a resolved variable value before formatting it', function () {
        $source   = new FunctionNode('double', [new NumberNode(2, 'px')]);
        $resolved = new NumberNode(4, 'px');

        $this->env->getCurrentScope()->setVariableLocal('width', $source);

        $evaluation = mock(AstValueEvaluatorInterface::class);
        $evaluation->shouldReceive('evaluate')->once()->with($source, $this->env)->andReturn($resolved);

        $formatter = createAstValueFormatter($evaluation);

        expect($formatter->format(new VariableReferenceNode('width'), $this->env))->toBe('4px');
    });

    it('formats variable references parent selectors mixin refs and named arguments', function () {
        $formatter = createAstValueFormatter();
        $env       = new Environment();
        $scope     = $env->getCurrentScope();

        $scope->setVariable('value', new StringNode('resolved'));
        $scope->ruleExecutionState()->setParentSelector(new StringNode('.parent'));

        expect($formatter->format(new VariableReferenceNode('value'), $env))->toBe('resolved')
            ->and($formatter->format(new StringNode('&'), $env))->toBe('.parent')
            ->and($formatter->format(new MixinReference('theme-mixin'), $env))->toBe('theme-mixin')
            ->and($formatter->format(
                new NamedArgumentNode('tone', new StringNode('red')),
                $env,
            ))->toBe('$tone: red');
    });

    it('falls back to plain string formatting when no parent selector is set', function () {
        $formatter = createAstValueFormatter();
        $env       = new Environment();

        expect($formatter->format(new StringNode('&'), $env))->toBe('&');
    });

    it('formats unsupported ast nodes as an empty string', function () {
        $formatter = createAstValueFormatter();
        $env       = new Environment();
        $node      = new class extends AstNode {};

        expect($formatter->format($node, $env))->toBe('');
    });

    it('formats non-finite calc operands without a nested calc wrapper', function () {
        $formatter = createAstValueFormatter();

        $argument = new ListNode([
            new FunctionNode('var', [new StringNode('--c')]),
            new StringNode('+'),
            new NumberNode(INF, '%'),
        ], 'space');

        expect($formatter->format(
            new FunctionNode('calc', [$argument]),
            $this->env,
        ))->toBe('calc(var(--c) + infinity * 1%)');
    });

    it('wraps nested calc lists with grouping markers in parentheses', function () {
        $formatter = createAstValueFormatter();

        $nested = new FunctionNode('calc', [
            new ListNode([new NumberNode(1), new StringNode('+'), new NumberNode(2)], 'space'),
        ]);

        $argument = new ListNode([$nested], 'space');

        expect($formatter->format(
            new FunctionNode('calc', [$argument]),
            $this->env,
        ))->toBe('calc((1 + 2))');
    });

    it('keeps parentheses around operator-free calc sub lists', function () {
        $formatter = createAstValueFormatter();

        $argument = new ListNode([
            new ListNode([new NumberNode(1), new NumberNode(2)], 'space', false, 1),
            new StringNode('+'),
            new NumberNode(3),
        ], 'space');

        expect($formatter->format(
            new FunctionNode('calc', [$argument]),
            $this->env,
        ))->toBe('calc((1 2) + 3)');
    });

    it('strips redundant parentheses from calc sub lists without adjacent operators', function () {
        $formatter = createAstValueFormatter();

        $argument = new ListNode([
            new ListNode([
                new NumberNode(1),
                new StringNode('+'),
                new NumberNode(2),
            ], 'space', false, 1),
            new NumberNode(3),
        ], 'space');

        expect($formatter->format(
            new FunctionNode('calc', [$argument]),
            $this->env,
        ))->toBe('calc(1 + 2 3)');
    });

    it('keeps parentheses around single-item calc sub lists in operator context', function () {
        $formatter = createAstValueFormatter();

        $argument = new ListNode([
            new ListNode([new NumberNode(1)], 'space', false, 1),
            new StringNode('+'),
            new NumberNode(3),
        ], 'space');

        expect($formatter->format(
            new FunctionNode('calc', [$argument]),
            $this->env,
        ))->toBe('calc((1) + 3)');
    });
});
