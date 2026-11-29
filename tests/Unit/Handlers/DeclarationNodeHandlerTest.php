<?php

declare(strict_types=1);

use Bugo\SCSS\Exceptions\SassErrorException;
use Bugo\SCSS\Handlers\DeclarationNodeHandler;
use Bugo\SCSS\Nodes\DeclarationNode;
use Bugo\SCSS\Nodes\FunctionNode;
use Bugo\SCSS\Nodes\ListNode;
use Bugo\SCSS\Nodes\MapNode;
use Bugo\SCSS\Nodes\MapPair;
use Bugo\SCSS\Nodes\NamedArgumentNode;
use Bugo\SCSS\Nodes\NullNode;
use Bugo\SCSS\Nodes\NumberNode;
use Bugo\SCSS\Nodes\StringNode;
use Bugo\SCSS\Runtime\AtRuleContextEntry;
use Bugo\SCSS\Runtime\Environment;
use Bugo\SCSS\Runtime\TraversalContext;
use Bugo\SCSS\Services\ArithmeticListEvaluatorInterface;
use Bugo\SCSS\Services\DeclarationValueEvaluator;
use Bugo\SCSS\Services\Evaluation\ValueEvaluatorInterface;
use Bugo\SCSS\Services\Interpolation;
use Bugo\SCSS\Services\Render;
use Bugo\SCSS\Services\VariableResolver;
use Bugo\SCSS\States\OutputState;
use Bugo\SCSS\Values\NamedColorCompressor;
use Bugo\SCSS\Values\SassBoolean;
use Bugo\SCSS\Values\SassList;
use Bugo\SCSS\Values\SassNumber;
use Bugo\SCSS\Values\SassString;
use Tests\Support\RuntimeFactory;

it('renders declarations with important flag', function () {
    $runtime = RuntimeFactory::createRuntime();
    $ctx     = RuntimeFactory::context(indent: 1);
    $node    = new DeclarationNode(
        'color',
        new StringNode('red'),
        important: true,
    );

    expect($runtime->dispatcher()->compileWithContext($node, $ctx))
        ->toBe('  color: red !important;');
});

it('omits declarations whose value resolves to null', function () {
    $runtime = RuntimeFactory::createRuntime();
    $ctx     = RuntimeFactory::context();

    expect($runtime->dispatcher()->compileWithContext(new DeclarationNode(
        'color',
        new NullNode(),
    ), $ctx), )
        ->toBe('');
});

it('replaces declaration value with non-strict arithmetic result when available', function () {
    $env = RuntimeFactory::context()->env;
    $ctx = RuntimeFactory::context($env);
    $list = new ListNode([
        new NumberNode(10),
        new StringNode('/'),
        new NumberNode(2),
    ], 'space');
    $resolved = new SassNumber(5);
    $ready = new SassList([new SassNumber(10), new SassString('/'), new SassNumber(2)]);

    $declarationValues = mock(DeclarationValueEvaluator::class);
    $declarationValues->shouldReceive('evaluateDeclarationValue')->once()->with(
        $list,
        'width',
        $env,
    )->andReturn($ready);
    $declarationValues->shouldReceive('shouldUseCompactSlashSpacing')->once()->with(
        'width',
    )->andReturn(
        false,
    );
    $arithmetic = mock(ArithmeticListEvaluatorInterface::class);
    $arithmetic->shouldReceive('evaluate')->once()->with(
        $ready,
        false,
        $env,
    )->andReturn($resolved);
    $declarationValues->shouldReceive('shouldCompressNamedColorForProperty')->once()->with(
        'width',
    )->andReturn(
        false,
    );
    $declarationValues->shouldReceive('normalizeDeclarationSlashSpacing')->once()->with(
        'width',
        '5',
    )->andReturn('5');

    $render = mock(Render::class);
    $render->shouldReceive('formatValue')->once()->with($resolved)->andReturn('5');
    $render->shouldReceive('indentPrefix')->once()->with(0)->andReturn('');
    $render->shouldReceive('outputState')->once()->andReturn(new OutputState());
    $render->shouldReceive('collectSourceMappings')->once()->andReturn(false);

    $interpolation = mock(Interpolation::class);

    $handler = new DeclarationNodeHandler(
        $declarationValues,
        $render,
        $interpolation,
        $arithmetic,
        new NamedColorCompressor(),
        new VariableResolver(mock(ValueEvaluatorInterface::class)),
    );

    expect($handler->handle(new DeclarationNode('width', $list), $ctx))
        ->toBe('width: 5;');

    Mockery::close();
});

it(
    'preserves interpolation markers in formatted declaration values',
    function (string $formatted) {
        $env = RuntimeFactory::context()->env;
        $ctx = RuntimeFactory::context($env);
        $value = new StringNode('placeholder');
        $evaluated = new SassString('placeholder');

        $declarationValues = mock(DeclarationValueEvaluator::class);
        $declarationValues->shouldReceive('evaluateDeclarationValue')->once()->with(
            $value,
            'color',
            $env,
        )->andReturn($evaluated);
        $declarationValues->shouldReceive('shouldCompressNamedColorForProperty')->once()->with(
            'color',
        )->andReturn(
            false,
        );
        $declarationValues->shouldReceive('normalizeDeclarationSlashSpacing')->once()->with(
            'color',
            $formatted,
        )->andReturn($formatted);

        $render = mock(Render::class);
        $render->shouldReceive('formatValue')->once()->with($evaluated)->andReturn($formatted);
        $render->shouldReceive('indentPrefix')->once()->with(0)->andReturn('');
        $render->shouldReceive('outputState')->once()->andReturn(new OutputState());
        $render->shouldReceive('collectSourceMappings')->once()->andReturn(false);

        $interpolation = mock(Interpolation::class);
        $interpolation->shouldNotReceive('interpolateText');

        $handler = new DeclarationNodeHandler(
            $declarationValues,
            $render,
            $interpolation,
            mock(ArithmeticListEvaluatorInterface::class),
            new NamedColorCompressor(),
            new VariableResolver(mock(ValueEvaluatorInterface::class)),
        );

        expect($handler->handle(new DeclarationNode('color', $value), $ctx))
            ->toBe('color: ' . $formatted . ';');

        Mockery::close();
    },
)->with(['#{literal}', '"#{$missing}"', 'custom("#{1 + 2}")']);

it('does not use Sass variables as a flow-control declaration guard', function () {
    $runtime = RuntimeFactory::createRuntime();
    $ctx     = RuntimeFactory::context();
    $ctx->env->getCurrentScope()->setVariable(
        '__flow_control_declaration_guard',
        SassBoolean::fromBool(true),
    );

    expect($runtime->dispatcher()->compileWithContext(
        new DeclarationNode('color', new StringNode('red')),
        $ctx,
    ), )
        ->toBe('color: red;');
});

it('does not use a Sass variable as the at-rule stack for bare declarations', function () {
    $runtime = RuntimeFactory::createRuntime();
    $ctx     = RuntimeFactory::context();
    $scope   = $ctx->env->getCurrentScope();

    $scope->ruleExecutionState()->setDeclarationGuard(true);
    $scope->setVariable('__at_rule_stack', new SassString('invalid'));

    expect(fn() => $runtime->dispatcher()->compileWithContext(new DeclarationNode(
        'color',
        new StringNode('red'),
    ), $ctx), )
        ->toThrow(SassErrorException::class, 'Expected identifier.');
});

it('rejects bare declarations when the at-rule stack is empty', function () {
    $runtime = RuntimeFactory::createRuntime();
    $ctx     = RuntimeFactory::context();
    $scope   = $ctx->env->getCurrentScope();

    $scope->ruleExecutionState()->setDeclarationGuard(true);
    $scope->ruleExecutionState()->setAtRuleStack([]);

    expect(fn() => $runtime->dispatcher()->compileWithContext(new DeclarationNode(
        'color',
        new StringNode('red'),
    ), $ctx), )
        ->toThrow(SassErrorException::class, 'Expected identifier.');
});

it(
    'rejects bare declarations when the last at-rule stack entry is not a directive entry',
    function () {
        $runtime = RuntimeFactory::createRuntime();
        $ctx     = RuntimeFactory::context();
        $scope   = $ctx->env->getCurrentScope();

        $scope->ruleExecutionState()->setDeclarationGuard(true);
        $scope->ruleExecutionState()->setAtRuleStack([
            AtRuleContextEntry::supports('(display: grid)'),
        ]);

        expect(fn() => $runtime->dispatcher()->compileWithContext(new DeclarationNode(
            'color',
            new StringNode('red'),
        ), $ctx), )
            ->toThrow(SassErrorException::class, 'Expected identifier.');
    },
);

it(
    'allows bare declarations for descriptor-compatible directive contexts and rejects other directives',
    function () {
        $runtime = RuntimeFactory::createRuntime();
        $ctx     = RuntimeFactory::context();
        $scope   = $ctx->env->getCurrentScope();

        $scope->ruleExecutionState()->setDeclarationGuard(true);
        $scope->ruleExecutionState()->setAtRuleStack([
            AtRuleContextEntry::directive('font-face'),
        ]);

        expect($runtime->dispatcher()->compileWithContext(
            new DeclarationNode('color', new StringNode('red')),
            $ctx,
        ), )
            ->toBe('color: red;');

        $scope->ruleExecutionState()->setAtRuleStack([
            AtRuleContextEntry::directive('media'),
        ]);

        expect(fn() => $runtime->dispatcher()->compileWithContext(new DeclarationNode(
            'color',
            new StringNode('red'),
        ), $ctx), )
            ->toThrow(SassErrorException::class, 'Expected identifier.');
    },
);

it('skips blank lines while reindenting custom property values', function () {
    $runtime = RuntimeFactory::createRuntime();
    $ctx     = RuntimeFactory::context();

    expect($runtime->dispatcher()->compileWithContext(
        new DeclarationNode('--x', new StringNode("1px\n\n2px")),
        $ctx,
    ), )
        ->toBe("--x:1px\n\n2px;");
});

it(
    'preserves sass null arguments in raw css function values when plain css is active',
    function () {
        $runtime = RuntimeFactory::createRuntime();
        $ctx     = new TraversalContext(
            new Environment(),
            0,
            true,
        );

        expect($runtime->dispatcher()->compileWithContext(
            new DeclarationNode('color', new FunctionNode('fn', [new NullNode()])),
            $ctx,
        ))->toBe('color: fn(null);');
    },
);

it('preserves sass null entries in raw css map values when plain css is active', function () {
    $runtime = RuntimeFactory::createRuntime();
    $ctx     = new TraversalContext(
        new Environment(),
        0,
        true,
    );

    expect($runtime->dispatcher()->compileWithContext(
        new DeclarationNode('color', new MapNode([
            new MapPair(new StringNode('a'), new NullNode()),
        ])),
        $ctx,
    ))->toBe('color: (a: null);');
});

it(
    'renders named arguments inside raw css function values when plain css is active',
    function () {
        $runtime = RuntimeFactory::createRuntime();
        $ctx     = new TraversalContext(
            new Environment(),
            0,
            true,
        );

        expect($runtime->dispatcher()->compileWithContext(
            new DeclarationNode('color', new FunctionNode('fn', [
                new NamedArgumentNode('a', new NumberNode(1)),
                new NullNode(),
            ])),
            $ctx,
        ))->toBe('color: fn($a: 1, null);');
    },
);
