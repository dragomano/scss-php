<?php

declare(strict_types=1);

use Bugo\SCSS\CompilerContext;
use Bugo\SCSS\CompilerOptions;
use Bugo\SCSS\Exceptions\InvalidArgumentTypeException;
use Bugo\SCSS\Exceptions\MaxIterationsExceededException;
use Bugo\SCSS\Exceptions\UndefinedSymbolException;
use Bugo\SCSS\Handlers\Block\DeferredChunkManager;
use Bugo\SCSS\Handlers\Block\MixinHandler;
use Bugo\SCSS\Nodes\CommentNode;
use Bugo\SCSS\Nodes\DeclarationNode;
use Bugo\SCSS\Nodes\FunctionNode;
use Bugo\SCSS\Nodes\IncludeNode;
use Bugo\SCSS\Nodes\MapNode;
use Bugo\SCSS\Nodes\MapPair;
use Bugo\SCSS\Nodes\NamedArgumentNode;
use Bugo\SCSS\Nodes\NumberNode;
use Bugo\SCSS\Nodes\ReturnNode;
use Bugo\SCSS\Nodes\RuleNode;
use Bugo\SCSS\Nodes\StringNode;
use Bugo\SCSS\Nodes\VariableReferenceNode;
use Bugo\SCSS\Runtime\Scope;
use Bugo\SCSS\Runtime\TraversalContext;
use Bugo\SCSS\Selector\NestedSelectorCombiner;
use Bugo\SCSS\Selector\SelectorTokenizer;
use Bugo\SCSS\Services\AstValueEvaluatorInterface;
use Bugo\SCSS\Services\CallableParameterBinder;
use Bugo\SCSS\Services\ImportedCssQualifier;
use Bugo\SCSS\Services\MetaModuleConfiguration;
use Bugo\SCSS\Values\SassArgumentList;
use Bugo\SCSS\Values\SassMixin;
use Bugo\SCSS\Values\SassModule;
use Tests\Support\RuntimeFactory;

beforeEach(function () {
    $this->compilerContext = new CompilerContext();
    $this->compilerContext->functionRegistry->registerUse('sass:meta', 'meta');

    $this->runtime = RuntimeFactory::createRuntime(
        [__DIR__ . '/../../fixtures'],
        context: $this->compilerContext,
    );

    $this->ctx = RuntimeFactory::context();
});

it('throws for unresolved local mixin includes', function () {
    expect(fn() => $this->runtime->dispatcher()->compileWithContext(new IncludeNode(
        null,
        'missing',
    ), $this->ctx), )
        ->toThrow(UndefinedSymbolException::class, 'Undefined mixin: missing');
});

it(
    'shares the recursion limit between a mixin and the function it calls',
    function (int $startingDepth, string $directive) {
        $depth = $this->compilerContext->callableDepth();
        $scope = $this->ctx->env->getCurrentScope();

        $scope->defineFunction(
            'value',
            [],
            [new ReturnNode(new NumberNode(7))],
        );
        $scope->defineMixin(
            'probe',
            [],
            [new DeclarationNode('value', new FunctionNode('value'))],
        );

        for ($level = 0; $level < $startingDepth; $level++) {
            $depth->enter('@function');
        }

        $include = fn(): string => $this->runtime->dispatcher()->compileWithContext(
            new IncludeNode(null, 'probe'),
            $this->ctx,
        );

        expect($include)->toThrow(
            MaxIterationsExceededException::class,
            "$directive exceeded maximum iteration limit.",
        )
            ->and($depth->depth())->toBe($startingDepth)
            ->and($this->ctx->env->getCurrentScope())->toBe($scope);

        for ($level = $startingDepth; $level > 98; $level--) {
            $depth->leave();
        }

        expect($include())->toBe('value: 7;')
            ->and($depth->depth())->toBe(98)
            ->and($this->ctx->env->getCurrentScope())->toBe($scope);
    },
)->with([
    'include reaches the limit'  => [100, '@include'],
    'function reaches the limit' => [99, '@function'],
]);

it('rejects meta.apply when the first argument is not a mixin reference', function () {
    expect(fn() => $this->runtime->dispatcher()->compileWithContext(
        new IncludeNode(
            'meta',
            'apply',
            [new NumberNode(10, 'px')],
        ),
        $this->ctx,
    ))->toThrow(
        InvalidArgumentTypeException::class,
        'meta.apply() $mixin expects a mixin reference, got number.',
    );
});

it('rejects meta.apply when the referenced mixin cannot be resolved', function () {
    $this->ctx->env->getCurrentScope()->setVariableLocal(
        'callback',
        new SassMixin('theme.missing'),
    );

    expect(fn() => $this->runtime->dispatcher()->compileWithContext(
        new IncludeNode(
            'meta',
            'apply',
            [new VariableReferenceNode('callback')],
        ),
        $this->ctx,
    ))->toThrow(UndefinedSymbolException::class, 'Undefined mixin: theme.missing');
});

it('rejects meta.apply when an unqualified referenced mixin cannot be resolved', function () {
    $this->ctx->env->getCurrentScope()->setVariableLocal('callback', new SassMixin('missing'));

    expect(fn() => $this->runtime->dispatcher()->compileWithContext(
        new IncludeNode(
            'meta',
            'apply',
            [new VariableReferenceNode('callback')],
        ),
        $this->ctx,
    ))->toThrow(UndefinedSymbolException::class, 'Undefined mixin: missing');
});

it(
    'preserves the call scope after rejecting other reference and argument list values',
    function (Closure $createValue, string $type, bool $named) {
        $scope = $this->ctx->env->getCurrentScope();
        $value = $createValue();

        $scope->setVariableLocal('saved', $value);
        $scope->defineMixin(
            'valid',
            [],
            [new DeclarationNode('value', new StringNode('ok'))],
        );
        $scope->setVariableLocal('callback', new SassMixin('valid'));

        $source = new VariableReferenceNode('saved');
        $argument = $named ? new NamedArgumentNode('mixin', $source) : $source;

        expect(fn() => $this->runtime->dispatcher()->compileWithContext(
            new IncludeNode(
                'meta',
                'apply',
                [$argument],
            ),
            $this->ctx,
        ))->toThrow(
            InvalidArgumentTypeException::class,
            "meta.apply() \$mixin expects a mixin reference, got $type.",
        );

        expect($this->ctx->env->getCurrentScope())->toBe($scope)
            ->and($scope->findVariableEntry('saved')?->value)->toBe($value)
            ->and($this->compilerContext->callableDepth()->depth())->toBe(0)
            ->and($this->runtime->dispatcher()->compileWithContext(
                new IncludeNode(
                    'meta',
                    'apply',
                    [new VariableReferenceNode('callback')],
                ),
                $this->ctx,
            ))->toBe('value: ok;');
    },
)->with([
    'module'  => [fn() => new SassModule(builtinName: 'meta'), 'module'],
    'arglist' => [fn() => new SassArgumentList(), 'arglist'],
])->with([false, true]);

it(
    'returns an empty string for meta.load-css when the first argument is not a string',
    function () {
        $result = $this->runtime->dispatcher()->compileWithContext(
            new IncludeNode(
                'meta',
                'load-css',
                [new NumberNode(10, 'px')],
            ),
            $this->ctx,
        );

        expect($result)->toBe('');
    },
);

it('returns an empty string for meta.load-css when the loaded module has no css', function () {
    $result = $this->runtime->dispatcher()->compileWithContext(
        new IncludeNode(
            'meta',
            'load-css',
            [new StringNode('functions')],
        ),
        $this->ctx,
    );

    expect($result)->toBe('');
});

it('returns loaded css for meta.load-css without a parent selector', function () {
    $result = $this->runtime->dispatcher()->compileWithContext(
        new IncludeNode(
            'meta',
            'load-css',
            [new StringNode('meta-load-css')],
        ),
        $this->ctx,
    );

    $expected = /** @lang text */ <<<'CSS'
    .loaded-css {
      color: red;
    }
    CSS;

    expect($result)->toEqualCss($expected);
});

it('qualifies loaded css with the parent selector for meta.load-css', function () {
    $this->ctx->env->getCurrentScope()->ruleExecutionState()->setParentSelector('.host');

    $result = $this->runtime->dispatcher()->compileWithContext(
        new IncludeNode(
            'meta',
            'load-css',
            [new StringNode('meta-load-css')],
        ),
        $this->ctx,
    );

    $expected = /** @lang text */ <<<'CSS'
    .host .loaded-css {
      color: red;
    }
    CSS;

    expect($result)->toEqualCss($expected);
});

it('propagates at-root context into mixin execution for nested selector rules', function () {
    $this->ctx->env->getCurrentScope()->defineMixin(
        'compact',
        [],
        [
            new RuleNode('&.compact', [new DeclarationNode('color', new StringNode('red'))]),
        ],
    );
    $this->ctx->env->getCurrentScope()->ruleExecutionState()->setParentSelector('.host');
    $this->ctx->env->getCurrentScope()->ruleExecutionState()->setAtRootContext(true);

    $result = $this->runtime->dispatcher()->compileWithContext(
        new IncludeNode(null, 'compact'),
        $this->ctx,
    );

    $expected = /** @lang text */ <<<'CSS'
    .host.compact {
      color: red;
    }
    CSS;

    expect($result)->toEqualCss($expected)
        ->and($this->compilerContext->callableDepth()->depth())->toBe(0);
});

it('adds a newline between multiple declaration outputs in mixins', function () {
    $this->ctx->env->getCurrentScope()->defineMixin(
        'decls',
        [],
        [
            new DeclarationNode('color', new StringNode('red')),
            new DeclarationNode('background', new StringNode('blue')),
        ],
    );

    $result = $this->runtime->dispatcher()->compileWithContext(
        new IncludeNode(null, 'decls'),
        $this->ctx,
    );

    $expected = /** @lang text */ <<<'CSS'
    color: red;
    background: blue;
    CSS;

    expect($result)->toEqualCss($expected);
});

it(
    'appends non-declaration mixin output directly when source mappings are disabled',
    function () {
        $this->ctx->env->getCurrentScope()->defineMixin(
            'comments',
            [],
            [
                new CommentNode('note', true),
                new CommentNode('again', true),
            ],
        );

        $result = $this->runtime->dispatcher()->compileWithContext(
            new IncludeNode(null, 'comments'),
            $this->ctx,
        );

        expect($result)->toBe("/*!note*/\n/*!again*/");
    },
);

it(
    'defers non-declaration mixin output through deferred chunks when source mappings are enabled',
    function () {
        $compilerContext = new CompilerContext();
        $compilerContext->functionRegistry->registerUse('sass:meta', 'meta');
        $compilerContext->session()->sourceMapState->collectMappings = true;

        $runtime = RuntimeFactory::createRuntime(
            [__DIR__ . '/../../fixtures'],
            new CompilerOptions(sourceMapFile: 'output.css.map'),
            $compilerContext,
        );

        $ctx = RuntimeFactory::context();

        $ctx->env->getCurrentScope()->defineMixin(
            'mixed',
            [],
            [
                new DeclarationNode('color', new StringNode('red')),
                new CommentNode(
                    'note',
                    true,
                    2,
                    3,
                ),
            ],
        );

        $result = $runtime->dispatcher()->compileWithContext(
            new IncludeNode(null, 'mixed'),
            $ctx,
        );

        expect($result)->toBe("color: red;\n/*!note*/")
            ->and($compilerContext->session()->sourceMapState->mappings)->toHaveCount(2);
    },
);

it('resolves unqualified meta.apply mixin references from the current scope', function () {
    $this->ctx->env->getCurrentScope()->setVariableLocal('callback', new SassMixin('plain'));

    $this->ctx->env->getCurrentScope()->defineMixin(
        'plain',
        [],
        [
            new DeclarationNode('color', new StringNode('red')),
        ],
    );

    $result = $this->runtime->dispatcher()->compileWithContext(
        new IncludeNode(
            'meta',
            'apply',
            [new VariableReferenceNode('callback')],
        ),
        $this->ctx,
    );

    expect($result)->toBe('color: red;');
});

it('resolves qualified meta.apply mixin references from module scopes', function () {
    $this->ctx->env->getCurrentScope()->setVariableLocal(
        'callback',
        new SassMixin('theme.box'),
    );

    $moduleScope = new Scope();
    $moduleScope->defineMixin(
        'box',
        [],
        [
            new DeclarationNode('border', new StringNode('1px solid red')),
        ],
    );

    $this->ctx->env->getCurrentScope()->addModule('theme', $moduleScope);

    $result = $this->runtime->dispatcher()->compileWithContext(
        new IncludeNode(
            'meta',
            'apply',
            [new VariableReferenceNode('callback')],
        ),
        $this->ctx,
    );

    expect($result)->toBe('border: 1px solid red;');
});

it('ignores non-map with arguments for meta.load-css configuration', function () {
    $result = $this->runtime->dispatcher()->compileWithContext(
        new IncludeNode(
            'meta',
            'load-css',
            [
                new StringNode('configurable_with_css'),
                new NamedArgumentNode('with', new StringNode('bad')),
            ],
        ),
        $this->ctx,
    );

    $expected = /** @lang text */ <<<'CSS'
    .configurable-sample {
      color: red;
      margin: 8px;
    }
    CSS;

    expect($result)->toEqualCss($expected);
});

it('uses only string keyed with entries for meta.load-css configuration maps', function () {
    $result = $this->runtime->dispatcher()->compileWithContext(
        new IncludeNode(
            'meta',
            'load-css',
            [
                new StringNode('configurable_with_css'),
                new NamedArgumentNode('with', new MapNode([
                    new MapPair(new StringNode('primary'), new StringNode('blue')),
                    new MapPair(new NumberNode(1), new StringNode('ignored')),
                ])),
            ],
        ),
        $this->ctx,
    );

    $expected = /** @lang text */ <<<'CSS'
    .configurable-sample {
      color: blue;
      margin: 8px;
    }
    CSS;

    expect($result)->toEqualCss($expected);
});

it(
    'copies a defined at-root flag from the caller and inherits the definition flag when absent',
    function (?bool $callFlag, bool $expected) {
        $definitionScope = new Scope();
        $definitionScope->ruleExecutionState()->setAtRootContext(true);

        $callScope = $this->ctx->env->getCurrentScope();
        $callScope->defineMixin(
            'probe',
            [],
            [],
            closureScope: $definitionScope,
        );

        if ($callFlag !== null) {
            $callScope->ruleExecutionState()->setAtRootContext($callFlag);
        }

        $chunks = mock(DeferredChunkManager::class);
        $chunks->shouldReceive('compileBodyChunks')->once()->andReturnUsing(
            function (array $body, TraversalContext $ctx, Scope $scope) use (
                $callScope,
                $expected
            ): string {
                expect(
                    $ctx->env->getCurrentScope()->ruleExecutionState()->atRootContext(),
                )->toBe(
                    $expected,
                )
                    ->and($scope)->toBe($callScope);

                return '';
            },
        );

        $handler = new MixinHandler(
            new CallableParameterBinder(),
            mock(AstValueEvaluatorInterface::class),
            RuntimeFactory::createCallArgumentResolver($this->runtime),
            $this->compilerContext->functionRegistry,
            $this->runtime->module(),
            $this->compilerContext->callableDepth(...),
            $this->runtime->selector(),
            $chunks,
            new ImportedCssQualifier(new NestedSelectorCombiner(new SelectorTokenizer())),
            $this->runtime->render(),
            new MetaModuleConfiguration($this->compilerContext->sourceMapState(...)),
        );

        expect($handler->handleInclude(new IncludeNode(null, 'probe'), $this->ctx))->toBe('')
            ->and($this->ctx->env->getCurrentScope())->toBe($callScope)
            ->and($definitionScope->ruleExecutionState()->atRootContext())->toBeTrue()
            ->and($this->compilerContext->callableDepth()->depth())->toBe(0);
    },
)->with([
    'absent caller context' => [null, true],
    'false caller context'  => [false, false],
    'true caller context'   => [true, true],
]);
