<?php

declare(strict_types=1);

use Bugo\SCSS\Builtins\Color\Conversion\HexColorConverter;
use Bugo\SCSS\Builtins\ModuleInterface;
use Bugo\SCSS\CompilerContext;
use Bugo\SCSS\Exceptions\MaxIterationsExceededException;
use Bugo\SCSS\Exceptions\ModuleResolutionException;
use Bugo\SCSS\Nodes\AstNode;
use Bugo\SCSS\Nodes\FunctionNode;
use Bugo\SCSS\Nodes\ListNode;
use Bugo\SCSS\Nodes\MapNode;
use Bugo\SCSS\Nodes\MapPair;
use Bugo\SCSS\Nodes\NumberNode;
use Bugo\SCSS\Nodes\StringNode;
use Bugo\SCSS\Runtime\ColorFunctionValue;
use Bugo\SCSS\Runtime\Environment;
use Bugo\SCSS\Runtime\FunctionInvocation;
use Bugo\SCSS\Runtime\FunctionReference;
use Bugo\SCSS\Runtime\ModuleReference;
use Bugo\SCSS\Runtime\ResolvedCallArguments;
use Bugo\SCSS\Runtime\ResolvedCssFunction;
use Bugo\SCSS\Runtime\Scope;
use Bugo\SCSS\Services\AstValueEvaluatorInterface;
use Bugo\SCSS\Services\AstValueFormatterInterface;
use Bugo\SCSS\Services\CalculationArgumentNormalizerInterface;
use Bugo\SCSS\Services\CalculationEvaluator;
use Bugo\SCSS\Services\CallArgumentResolver;
use Bugo\SCSS\Services\ConditionalEvaluator;
use Bugo\SCSS\Services\DiagnosticDirectiveHandlerInterface;
use Bugo\SCSS\Services\FunctionCallEvaluator;
use Bugo\SCSS\Services\ModuleReferenceLoaderInterface;
use Bugo\SCSS\Services\UserFunctionExecutor;
use Bugo\SCSS\Style;
use Psr\Log\NullLogger;

describe('FunctionCallEvaluator', function () {
    beforeEach(function () {
        $context = new CompilerContext();

        $this->context = $context;

        $context->functionRegistry->registerUse('sass:meta', 'tools');

        $this->env = new Environment();
        $this->env->getCurrentScope()->addModule('tools', new Scope());

        $this->arguments     = mock(CallArgumentResolver::class);
        $this->modules       = mock(ModuleReferenceLoaderInterface::class);
        $this->userFunctions = mock(UserFunctionExecutor::class);

        $values = mock(AstValueEvaluatorInterface::class);

        $this->values      = $values;
        $this->calculation = mock(CalculationEvaluator::class);
        $this->normalizer  = mock(CalculationArgumentNormalizerInterface::class);

        $this->functions = new FunctionCallEvaluator(
            $context->functionRegistry,
            $context->moduleState(...),
            Style::EXPANDED,
            $this->userFunctions,
            $this->arguments,
            $this->calculation,
            $this->normalizer,
            mock(ConditionalEvaluator::class),
            new HexColorConverter(),
            mock(DiagnosticDirectiveHandlerInterface::class),
            $values,
            mock(AstValueFormatterInterface::class),
            $values,
            new NullLogger(),
            $this->modules,
        );
    });

    it('evaluates an ordinary space-separated hsl result returned by a module', function () {
        $syntax = new FunctionNode('hsl', [new ListNode([new NumberNode(210), new NumberNode(50, '%'), new NumberNode(40, '%')], 'space')]);
        $result = new ColorFunctionValue($syntax, 'hsl', [210.0, 50.0, 40.0], 1.0);
        $module = mock(ModuleInterface::class);
        $module->shouldReceive('getName')->andReturn('custom');
        $module->shouldReceive('getFunctions')->andReturn(['result']);
        $module->shouldReceive('getGlobalAliases')->andReturn([]);
        $module->shouldReceive('call')->once()->andReturn($syntax);

        $this->context->functionRegistry->registerModule($module);
        $this->context->functionRegistry->registerUse('sass:custom', 'custom');
        $this->arguments->shouldReceive('expandCallArguments')->once()->with([], $this->env, false)->andReturn([]);
        $this->normalizer->shouldReceive('normalize')->once()->with('custom.result', [])->andReturn([]);
        $this->calculation->shouldReceive('simplifyFunction')->once()->with('custom.result', [], $this->env)->andReturnNull();
        $this->values->shouldReceive('evaluate')->once()->with($syntax, $this->env)->andReturn($result);

        expect($this->functions->evaluate(new FunctionNode('custom.result'), $this->env))->toBe($result);
    });

    it('preserves ordinary missing-channel RGB module results and evaluates unresolved syntax', function (AstNode $first, bool $isFinal) {
        $syntax = new FunctionNode('rgb', [$first, new NumberNode(0), new NumberNode(0)]);
        $result = $isFinal ? $syntax : new ResolvedCssFunction('rgb', $syntax->arguments);
        $module = mock(ModuleInterface::class);
        $module->shouldReceive('getName')->andReturn('custom');
        $module->shouldReceive('getFunctions')->andReturn(['result']);
        $module->shouldReceive('getGlobalAliases')->andReturn([]);
        $module->shouldReceive('call')->once()->andReturn($syntax);

        $this->context->functionRegistry->registerModule($module);
        $this->context->functionRegistry->registerUse('sass:custom', 'custom');
        $this->arguments->shouldReceive('expandCallArguments')->once()->with([], $this->env, false)->andReturn([]);
        $this->normalizer->shouldReceive('normalize')->once()->with('custom.result', [])->andReturn([]);
        $this->calculation->shouldReceive('simplifyFunction')->once()->with('custom.result', [], $this->env)->andReturnNull();

        if ($isFinal) {
            $this->values->shouldNotReceive('evaluate');
        } else {
            $this->values->shouldReceive('evaluate')->once()->with($syntax, $this->env)->andReturn($result);
        }

        expect($this->functions->evaluate(new FunctionNode('custom.result'), $this->env))->toBe($result);
    })->with([
        [new StringNode('none'), true],
        [new StringNode('var(--red)'), false],
        [new FunctionNode('var', [new StringNode('--red')]), false],
    ]);

    it('loads a configured module through the narrow contract with a custom meta alias', function () {
        $node          = new FunctionNode('tools.load', [new StringNode('theme')]);
        $size          = new NumberNode(12, 'px');
        $configuration = new MapNode([new MapPair(new StringNode('size'), $size)]);
        $reference     = new ModuleReference(scope: new Scope());

        $this->arguments->shouldReceive('resolveCallArguments')->once()->with($node->arguments, $this->env)
            ->andReturn(new ResolvedCallArguments([new StringNode('theme')], ['with' => $configuration]));
        $this->modules->shouldReceive('loadModuleReference')->once()->with('theme', ['size' => $size])
            ->andReturn($reference);

        expect($this->functions->evaluate($node, $this->env))->toBe($reference);
    });

    it('returns builtin references without loading a file', function () {
        $node  = new FunctionNode('tools.load', [new StringNode('sass:math')]);
        $scope = new Scope();

        $this->env->getCurrentScope()->addModule('math', $scope);
        $this->arguments->shouldReceive('resolveCallArguments')->once()->with($node->arguments, $this->env)
            ->andReturn(new ResolvedCallArguments([new StringNode('sass:math')], []));
        $this->modules->shouldNotReceive('loadModuleReference');

        $result = $this->functions->evaluate($node, $this->env);

        expect($result)->toBeInstanceOf(ModuleReference::class);
        /** @var ModuleReference $result */
        expect($result->scope)->toBe($scope)->and($result->builtinName)->toBe('math');
    });

    it('propagates module resolution failures from the loader', function () {
        $node = new FunctionNode('tools.load', [new StringNode('missing')]);

        $this->arguments->shouldReceive('resolveCallArguments')->once()->with($node->arguments, $this->env)
            ->andReturn(new ResolvedCallArguments([new StringNode('missing')], []));
        $this->modules->shouldReceive('loadModuleReference')->once()->with('missing', [])
            ->andThrow(ModuleResolutionException::importNotFound('missing'));

        expect(fn() => $this->functions->evaluate($node, $this->env))
            ->toThrow(ModuleResolutionException::class, 'File to import not found or unreadable: missing');
    });

    it('keeps function depth on the active session through nested execution and failures', function (bool $viaReference, bool $innerFails) {
        $context   = $this->context;
        $functions = $this->functions;

        $env = new Environment();
        $env->getCurrentScope()->defineFunction('work', [], []);

        $invoke = static function (Environment $env) use ($functions, $viaReference): AstNode {
            if ($viaReference) {
                $reference = new FunctionReference('work', lockedDefinition: $env->getCurrentScope()->getFunction('work'));

                return $functions->evaluateInvocation(new FunctionInvocation($reference, []), $env);
            }

            return $functions->evaluate(new FunctionNode('work'), $env);
        };

        $events = [];

        $this->arguments->shouldReceive('resolveCallArguments')->times(3)
            ->andReturn(new ResolvedCallArguments([], []));

        $this->userFunctions->shouldReceive('executeDefinition')->times(3)
            ->andReturnUsing(static function () use ($context, $invoke, $innerFails, &$events): NumberNode {
                $state    = $context->moduleState();
                $source   = $context->currentSourceFile();
                $events[] = [$source, $state->callDepth];

                if ($source === 'outer.scss') {
                    $previous   = $context->enterCompilation('inner.scss');
                    $innerState = $context->moduleState();

                    $innerEnv = new Environment();
                    $innerEnv->getCurrentScope()->defineFunction('work', [], []);

                    try {
                        if ($innerFails) {
                            expect(fn() => $invoke($innerEnv))->toThrow(RuntimeException::class, 'inner failed');
                        } else {
                            expect($invoke($innerEnv))->toEqual(new NumberNode(1));
                        }
                    } finally {
                        $context->leaveCompilation($previous);
                    }

                    expect($context->moduleState())->toBe($state)
                        ->and($state->callDepth)->toBe(100)
                        ->and($innerState->callDepth)->toBe(0);
                } elseif ($source === 'inner.scss' && $innerFails) {
                    throw new RuntimeException('inner failed');
                }

                return new NumberNode($state->callDepth);
            });

        $context->moduleState()->callDepth = 23;

        $idle = $context->enterCompilation('outer.scss');

        $outerState = $context->moduleState();
        $outerState->callDepth = 99;

        expect($invoke($env))->toEqual(new NumberNode(100))
            ->and($outerState->callDepth)->toBe(99);

        $previous = $context->enterCompilation('next.scss');

        expect($invoke($env))->toEqual(new NumberNode(1))
            ->and($context->moduleState()->callDepth)->toBe(0)
            ->and($outerState->callDepth)->toBe(99)
            ->and($events)->toBe([['outer.scss', 100], ['inner.scss', 1], ['next.scss', 1]]);

        $context->leaveCompilation($previous);
        $context->leaveCompilation($idle);

        expect($context->moduleState()->callDepth)->toBe(23);
    })->with([false, true])->with([false, true]);

    it('rolls back the recursion limit before executing and uses a fresh counter in the next session', function () {
        $context = $this->context;

        $env = new Environment();
        $env->getCurrentScope()->defineFunction('work', [], []);

        $node = new FunctionNode('work');

        $this->arguments->shouldReceive('resolveCallArguments')->twice()->with([], $env)
            ->andReturn(new ResolvedCallArguments([], []));
        $this->userFunctions->shouldReceive('executeDefinition')->once()
            ->andReturnUsing(static function () use ($context): NumberNode {
                expect($context->moduleState()->callDepth)->toBe(1);

                return new NumberNode(1);
            });

        $context->enterCompilation('limited.scss');

        $limited = $context->moduleState();
        $limited->callDepth = 100;

        expect(fn() => $this->functions->evaluate($node, $env))
            ->toThrow(MaxIterationsExceededException::class, '@function exceeded maximum iteration limit.');
        expect($limited->callDepth)->toBe(100);

        $context->enterCompilation('next.scss');

        expect($this->functions->evaluate($node, $env))->toEqual(new NumberNode(1))
            ->and($context->moduleState()->callDepth)->toBe(0)
            ->and($limited->callDepth)->toBe(100);
    });
});
