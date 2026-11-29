<?php

declare(strict_types=1);

use Bugo\SCSS\Exceptions\InvalidLoopBoundaryException;
use Bugo\SCSS\Exceptions\MaxIterationsExceededException;
use Bugo\SCSS\Exceptions\SassErrorException;
use Bugo\SCSS\Handlers\Block\DeferredChunkManager;
use Bugo\SCSS\Handlers\FlowControlNodeHandler;
use Bugo\SCSS\NodeDispatcherInterface;
use Bugo\SCSS\Nodes\DeclarationNode;
use Bugo\SCSS\Nodes\EachNode;
use Bugo\SCSS\Nodes\ElseIfNode;
use Bugo\SCSS\Nodes\ForNode;
use Bugo\SCSS\Nodes\IfNode;
use Bugo\SCSS\Nodes\ListNode;
use Bugo\SCSS\Nodes\NullNode;
use Bugo\SCSS\Nodes\NumberNode;
use Bugo\SCSS\Nodes\StringNode;
use Bugo\SCSS\Nodes\VariableDeclarationNode;
use Bugo\SCSS\Nodes\VariableReferenceNode;
use Bugo\SCSS\Nodes\WhileNode;
use Bugo\SCSS\Runtime\RuleExecutionState;
use Bugo\SCSS\Runtime\TraversalContext;
use Bugo\SCSS\Services\AstValueEvaluatorInterface;
use Bugo\SCSS\Services\Condition;
use Bugo\SCSS\Services\EachLoopBinderInterface;
use Bugo\SCSS\Services\LoopIterator;
use Bugo\SCSS\Services\Render;
use Bugo\SCSS\Services\VariableDeclarationApplierInterface;
use Bugo\SCSS\Values\SassNumber;
use Tests\Support\RuntimeFactory;

it('handles if branches', function () {
    $runtime = RuntimeFactory::createRuntime();
    $node    = new IfNode(
        '1 > 2',
        [new DeclarationNode('color', new StringNode('red'))],
        [new ElseIfNode('2 > 1', [new DeclarationNode('color', new StringNode('blue'))])],
    );

    $ctx = RuntimeFactory::context(indent: 1);
    $ctx->env->getCurrentScope()->ruleExecutionState()->setParentSelector('.rule');

    expect($runtime->dispatcher()->compileWithContext($node, $ctx))->toBe('  color: blue;');
});

it('handles each for and while loops', function () {
    $runtime = RuntimeFactory::createRuntime();

    $ctx = RuntimeFactory::context(indent: 1);
    $ctx->env->getCurrentScope()->setVariable('i', new SassNumber(0));
    $ctx->env->getCurrentScope()->ruleExecutionState()->setParentSelector('.rule');

    $each = $runtime->dispatcher()->compileWithContext(
        new EachNode(
            ['item'],
            new ListNode([
                new StringNode('a'),
                new StringNode('b'),
            ], 'space'),
            [new DeclarationNode('value', new VariableReferenceNode('item'))],
        ),
        $ctx,
    );

    $for = $runtime->dispatcher()->compileWithContext(
        new ForNode(
            'i',
            new NumberNode(1),
            new NumberNode(2),
            true,
            [
                new DeclarationNode('step', new VariableReferenceNode('i')),
            ],
        ),
        $ctx,
    );

    $while = $runtime->dispatcher()->compileWithContext(
        new WhileNode('$i < 2', [
            new VariableDeclarationNode('i', new ListNode(
                [new VariableReferenceNode('i'), new StringNode('+'), new NumberNode(1)],
                'space',
            )),
            new DeclarationNode('count', new VariableReferenceNode('i')),
        ]),
        $ctx,
    );

    expect($each)->toBe("  value: a;\n  value: b;")
        ->and($for)->toBe("  step: 1;\n  step: 2;")
        ->and($while)->toBe("  count: 1;\n  count: 2;");
});

it('throws when flow control loops exceed the iteration limit', function () {
    $runtime = RuntimeFactory::createRuntime();
    $ctx     = RuntimeFactory::context();

    expect(fn() => $runtime->dispatcher()->compileWithContext(
        new ForNode(
            'i',
            new NumberNode(1),
            new NumberNode(10001),
            true,
            [],
        ),
        $ctx,
    ))->toThrow(MaxIterationsExceededException::class)
        ->and(fn() => $runtime->dispatcher()->compileWithContext(
            new WhileNode('true', []),
            $ctx,
        ))->toThrow(MaxIterationsExceededException::class);
});

it('throws for non-numeric loop boundaries', function () {
    $runtime = RuntimeFactory::createRuntime();
    $ctx     = RuntimeFactory::context();

    expect(fn() => $runtime->dispatcher()->compileWithContext(
        new ForNode(
            'i',
            new StringNode('abc'),
            new NumberNode(2),
            true,
            [],
        ),
        $ctx,
    ))->toThrow(InvalidLoopBoundaryException::class);
});

it('accepts numeric strings and grouped numeric loop boundaries', function () {
    $runtime = RuntimeFactory::createRuntime();

    $ctx = RuntimeFactory::context(indent: 1);
    $ctx->env->getCurrentScope()->ruleExecutionState()->setParentSelector('.rule');

    $result = $runtime->dispatcher()->compileWithContext(
        new ForNode(
            'i',
            new StringNode('1'),
            new ListNode([
                new NullNode(),
                new NumberNode(2),
            ], 'comma'),
            true,
            [new DeclarationNode('step', new VariableReferenceNode('i'))],
        ),
        $ctx,
    );

    expect($result)->toBe("  step: 1;\n  step: 2;");
});

it('preserves units in for-loop variable', function () {
    $runtime = RuntimeFactory::createRuntime();

    $ctx = RuntimeFactory::context(indent: 1);
    $ctx->env->getCurrentScope()->ruleExecutionState()->setParentSelector('.rule');

    $result = $runtime->dispatcher()->compileWithContext(
        new ForNode(
            'i',
            new NumberNode(1, 'px'),
            new NumberNode(3, 'px'),
            true,
            [
                new DeclarationNode('val', new VariableReferenceNode('i')),
            ],
        ),
        $ctx,
    );

    expect($result)->toBe("  val: 1px;\n  val: 2px;\n  val: 3px;");
});

it('produces empty output for exclusive range where from equals to', function () {
    $runtime = RuntimeFactory::createRuntime();

    $ctx = RuntimeFactory::context(indent: 1);
    $ctx->env->getCurrentScope()->ruleExecutionState()->setParentSelector('.rule');

    $result = $runtime->dispatcher()->compileWithContext(
        new ForNode(
            'i',
            new NumberNode(1),
            new NumberNode(1),
            false,
            [
                new DeclarationNode('b', new VariableReferenceNode('i')),
            ],
        ),
        $ctx,
    );

    expect($result)->toBe('');
});

it(
    'restores the inherited declaration guard and scope when a flow-control body throws',
    function (bool $previousGuard) {
        $ctx = RuntimeFactory::context();

        $scope = $ctx->env->getCurrentScope();
        $scope->ruleExecutionState()->setDeclarationGuard($previousGuard);

        $bodyState = null;

        $evaluation = mock(AstValueEvaluatorInterface::class);

        $variableDeclarationApplier = mock(VariableDeclarationApplierInterface::class);
        $variableDeclarationApplier->shouldReceive('apply')->once()->andReturn(false);

        $condition = mock(Condition::class);
        $condition->shouldReceive('evaluate')->once()->andReturn(true);

        $dispatcher = mock(NodeDispatcherInterface::class);
        $dispatcher->shouldReceive('compileWithContext')->once()->andReturnUsing(
            function (DeclarationNode $node, TraversalContext $bodyCtx) use (
                &$bodyState
            ): never {
                $bodyState = $bodyCtx->env->getCurrentScope()->ruleExecutionState();
                expect($bodyState->declarationsAreGuarded())->toBeTrue();

                throw new SassErrorException('body failed');
            },
        );

        $render = mock(Render::class);
        $render->shouldReceive('collectSourceMappings')->once()->andReturn(false);

        $handler = new FlowControlNodeHandler(
            $dispatcher,
            $evaluation,
            $variableDeclarationApplier,
            $condition,
            mock(EachLoopBinderInterface::class),
            $render,
            new LoopIterator(),
            mock(DeferredChunkManager::class),
        );

        expect(fn() => $handler->handleIf(new IfNode('true', [
            new DeclarationNode('color', new StringNode('red')),
        ]), $ctx), )
            ->toThrow(SassErrorException::class, 'body failed');
        expect($bodyState)->toBeInstanceOf(RuleExecutionState::class);
        /** @var RuleExecutionState $bodyState */
        expect($bodyState->declarationsAreGuarded())->toBe($previousGuard)
            ->and($scope->ruleExecutionState()->declarationsAreGuarded())->toBe($previousGuard)
            ->and($ctx->env->getCurrentScope())->toBe($scope);
    },
)->with([false, true]);
