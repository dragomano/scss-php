<?php

declare(strict_types=1);

use Bugo\SCSS\CompilerContext;
use Bugo\SCSS\Handlers\Block\DeferredChunkManager;
use Bugo\SCSS\Handlers\Block\MixinHandler;
use Bugo\SCSS\Nodes\ArgumentNode;
use Bugo\SCSS\Nodes\IncludeNode;
use Bugo\SCSS\Nodes\VariableReferenceNode;
use Bugo\SCSS\Runtime\BuiltinMixinBinding;
use Bugo\SCSS\Runtime\CallableDefinition;
use Bugo\SCSS\Runtime\ResolvedCallArguments;
use Bugo\SCSS\Runtime\Scope;
use Bugo\SCSS\Runtime\TraversalContext;
use Bugo\SCSS\Selector\NestedSelectorCombiner;
use Bugo\SCSS\Selector\SelectorTokenizer;
use Bugo\SCSS\Services\AstValueEvaluatorInterface;
use Bugo\SCSS\Services\CallableParameterBinder;
use Bugo\SCSS\Services\CallArgumentResolver;
use Bugo\SCSS\Services\ImportedCssQualifier;
use Bugo\SCSS\Services\MetaModuleConfiguration;
use Bugo\SCSS\Values\SassMixin;
use Bugo\SCSS\Values\SassString;
use Tests\Support\RuntimeFactory;

describe('Builtin mixin invocation', function () {
    it(
        'passes ready arguments through nested intrinsic apply without resolving them again',
        function (int $depth, bool $locked) {
            $context = new CompilerContext();
            $context->functionRegistry->registerUse('sass:meta', 'meta');

            $runtime     = RuntimeFactory::createRuntime(context: $context);
            $ctx         = RuntimeFactory::context();
            $scope       = $ctx->env->getCurrentScope();
            $payload     = new SassString('#{unresolved()}');
            $definition  = new CallableDefinition(
                [new ArgumentNode('x')],
                [],
                new Scope(),
                1,
            );
            $target      = new SassMixin(
                'missing.target',
                $definition,
                $locked ? BuiltinMixinBinding::Apply : null,
            );
            $arguments   = array_fill(
                0,
                $depth,
                new SassMixin('missing.apply', builtinBinding: BuiltinMixinBinding::Apply),
            );
            $arguments[] = $target;
            $arguments[] = $payload;
            $node        = new IncludeNode(
                'meta',
                'apply',
                [
                    new VariableReferenceNode('raw'),
                ],
                hasContent: true,
            );

            $parameterBinder = mock(CallableParameterBinder::class);
            $parameterBinder->shouldReceive('bind')->once()->andReturnUsing(
                (new CallableParameterBinder())->bind(...),
            );

            $defaultValues = mock(AstValueEvaluatorInterface::class);
            $defaultValues->shouldNotReceive('evaluate');

            $callArguments = mock(CallArgumentResolver::class);
            $callArguments->shouldReceive('resolveCallArguments')->once()->with(
                $node->arguments,
                $ctx->env,
                false,
                false,
                $node,
            )->andReturn(new ResolvedCallArguments($arguments, []));

            $chunks = mock(DeferredChunkManager::class);
            $chunks->shouldReceive('compileBodyChunks')->once()->andReturnUsing(
                function (array $body, TraversalContext $call, Scope $caller) use (
                    $payload,
                    $scope
                ): string {
                    expect($body)->toBe([])
                        ->and($caller)->toBe($scope)
                        ->and($call->env->getCurrentScope()->getVariable('x'))->toBe($payload)
                        ->and(
                            $call->env->getCurrentScope()->contentBlock()?->hasContent,
                        )->toBeTrue();

                    return 'done';
                },
            );

            $handler = new MixinHandler(
                $parameterBinder,
                $defaultValues,
                $callArguments,
                $context->functionRegistry,
                $runtime->module(),
                $context->callableDepth(...),
                $runtime->selector(),
                $chunks,
                new ImportedCssQualifier(new NestedSelectorCombiner(new SelectorTokenizer())),
                $runtime->render(),
                new MetaModuleConfiguration($context->sourceMapState(...)),
            );

            expect($handler->handleInclude($node, $ctx))->toBe('done')
                ->and($ctx->env->getCurrentScope())->toBe($scope)
                ->and($context->callableDepth()->depth())->toBe(0);
        },
    )->with([1, 3])->with([true, false]);
});
