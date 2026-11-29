<?php

declare(strict_types=1);

use Bugo\SCSS\CompilerContext;
use Bugo\SCSS\Exceptions\ModuleResolutionException;
use Bugo\SCSS\LoadedFile;
use Bugo\SCSS\Nodes\ForwardNode;
use Bugo\SCSS\Nodes\RootNode;
use Bugo\SCSS\Nodes\StringNode;
use Bugo\SCSS\Nodes\UseNode;
use Bugo\SCSS\Parser;
use Bugo\SCSS\Parser\Syntax;
use Bugo\SCSS\Runtime\ArgumentListKeywordAccess;
use Bugo\SCSS\Runtime\Environment;
use Bugo\SCSS\Runtime\Scope;
use Bugo\SCSS\Runtime\VariableEntry;
use Bugo\SCSS\Services\AstValueEvaluatorInterface;
use Bugo\SCSS\Services\CompilerFrontend;
use Bugo\SCSS\Services\ConfigurableVariableCollector;
use Bugo\SCSS\Services\Evaluation\ValueEvaluatorInterface;
use Bugo\SCSS\Services\ForwardConfigurationResolver;
use Bugo\SCSS\Services\Module;
use Bugo\SCSS\Services\ModuleExportMerger;
use Bugo\SCSS\Services\ModuleForwardValidator;
use Bugo\SCSS\Services\ModulePathResolver;
use Bugo\SCSS\Services\VariableResolver;
use Bugo\SCSS\Values\SassBoolean;
use Bugo\SCSS\Values\SassNull;
use Bugo\SCSS\Values\SassString;
use Tests\Support\MemoryLoader;
use Tests\Support\RuntimeFactory;

describe('Module body execution', function () {
    beforeEach(function () {
        $this->context = new CompilerContext();

        $this->loader = new MemoryLoader([
            '/theme.scss'          => '.theme { size: 1px; }',
            '/theme.sass'          => ".theme\n  size: 1px",
            '/theme.css'           => '.theme { size: 1px; }',
            '/_outer.scss'         => '$size: 1px;',
            '/_inner.scss'         => '$size: 2px;',
            '/_legacy.import.scss' => '$size: 3px;',
        ]);

        $this->paths = new ModulePathResolver(
            $this->loader,
            fn(string $path): ?LoadedFile => $this->context->moduleState()->prefetchedFile(
                $path,
            ),
            fn(): ?string => $this->context->moduleState()->importDirectory,
        );

        $this->slashDivision = mock(AstValueEvaluatorInterface::class);

        $this->makeModule = fn(Closure $compileBody): Module => new Module(
            $this->context->functionRegistry,
            $this->context->moduleState(...),
            fn(): ArgumentListKeywordAccess => $this->context->session()->keywordAccess,
            $this->context->extendsState(...),
            $this->paths,
            new CompilerFrontend(new Parser()),
            $compileBody,
            new ForwardConfigurationResolver($this->slashDivision, new VariableResolver(mock(
                ValueEvaluatorInterface::class,
            ))),
            new ModuleExportMerger(),
            new ConfigurableVariableCollector($this->loader, new CompilerFrontend(
                new Parser(),
            )),
            new ModuleForwardValidator($this->context->functionRegistry),
            RuntimeFactory::createRuntime(context: $this->context)->render(),
        );
    });

    it(
        'shares builtin export bindings within the current compilation without executing a body',
        function () {
            $module = ($this->makeModule)(static function (): never {
                throw new LogicException('A builtin module has no stylesheet body.');
            });
            $env = new Environment();
            $module->handleUse(new UseNode('sass:math', 'numbers'), $env);
            $first = $env->getCurrentScope()->getModule('numbers');
            $module->handleUse(new UseNode('sass:math', 'other'), $env);
            $loaded = $module->loadAndEvaluateModule('sass:math');
            $module->handleForward(new ForwardNode('sass:math', 'x-', 'show', ['$x-pi']), $env);

            expect($first)->toBeInstanceOf(Scope::class);
            /** @var Scope $first */
            expect($env->getCurrentScope()->isBuiltinModuleScope())->toBeFalse()
                ->and($first->isBuiltinModuleScope())->toBeTrue()
                ->and($first->isModuleRootScope())->toBeTrue()
                ->and($env->getCurrentScope()->getModule('other'))->toBe($first)
                ->and($loaded['scope'])->toBe($first)
                ->and($loaded['css']->content())->toBe('')
                ->and($env->getCurrentScope()->findModuleVariableOrigin('x-pi'))->toBe(
                    ['scope' => $first, 'name' => 'pi'],
                )
                ->and($env->getCurrentScope()->findModuleVariableEntry('x-pi'))
                ->toBe($first->findVariableEntry('pi'));

            $previous = $this->context->enterCompilation('nested.scss');

            try {
                expect($module->loadAndEvaluateModule('sass:math')['scope'])->not->toBe($first);
            } finally {
                $this->context->leaveCompilation($previous);
            }

            expect($module->loadAndEvaluateModule('sass:math')['scope'])->toBe($first);
        },
    );

    it('restores nested inline forward contexts when compilation fails', function () {
        $module = ($this->makeModule)(static fn(): string => '');
        $first = new Scope();
        $second = new Scope();

        expect(fn() => $module->inlineImportedFile('outer', $first, function () use (
            $module,
            $first,
            $second
        ): string {
            expect($module->state()->inlineForwardContexts)->toHaveCount(1)
                ->and($module->state()->inlineForwardContexts[0])->toBe(
                    ['target' => $first, 'exports' => null],
                );
            $module->inlineImportedFile(
                'inner',
                $second,
                function () use ($module): string {
                    expect($module->state()->inlineForwardContexts)->toHaveCount(2);

                    return '';
                },
            );
            expect($module->state()->inlineForwardContexts)->toHaveCount(1);

            throw new RuntimeException('stop inline compilation');
        }))->toThrow(RuntimeException::class, 'stop inline compilation');

        expect($module->state()->inlineForwardContexts)->toBe([])
            ->and($module->importEvaluationDepth())->toBe(0)
            ->and($module->inlineImportedFile(
                'inner',
                $second,
                static fn(): string => 'recovered',
            )?->content(), )->toBe('recovered')
            ->and($module->state()->inlineForwardContexts)->toBe([]);
    });

    it(
        'prepares global slots before use or load execution, including disabled css compilation',
        function (string $operation) {
            $this->loader = new MemoryLoader([
                '/_slots.scss' => <<<'SCSS'
                @mixin unused { $from_mixin: unresolved($missing) !global; }
                @if $missing { $body_slot: 1px !global; }
                @else if $other { $branch_slot: 2px !global; }
                @else { $else_slot: 3px !global; }
                $ordinary: 1px;
                SCSS,
            ]);

            $this->paths = new ModulePathResolver(
                $this->loader,
                static fn(string $path): ?LoadedFile => null,
            );

            $executed = false;

            $verify = static function (Environment $env): void {
                foreach (['from-mixin', 'body-slot', 'else-slot', 'branch-slot'] as $name) {
                    expect(
                        $env->getCurrentScope()->findVariableEntry($name)?->value,
                    )->toBeInstanceOf(
                        SassNull::class,
                    );
                }

                expect($env->getCurrentScope()->hasVariable('ordinary'))->toBeFalse();
            };

            $module = ($this->makeModule)(static function (RootNode $ast, Environment $env) use (
                $verify,
                &$executed
            ): string {
                $executed = true;
                $verify($env);

                return 'executed';
            });

            if ($operation === 'use') {
                $module->handleUse(new UseNode('slots'), new Environment());
            } else {
                $result = $module->loadAndEvaluateModule(
                    'slots',
                    compileCss: $operation !== 'prepare',
                );

                foreach (['from-mixin', 'body-slot', 'else-slot', 'branch-slot'] as $name) {
                    expect($result['scope']->findVariableEntry($name)?->value)->toBeInstanceOf(
                        SassNull::class,
                    );
                }
            }

            expect($executed)->toBe($operation !== 'prepare');
        },
    )->with(['use', 'load', 'prepare']);

    it(
        'preserves initial variables while preparing global slots without executing the module',
        function () {
            $this->loader = new MemoryLoader(
                ['/_slots.scss' => '@mixin unused { $preset: 2px !global; $fresh: 3px !global; }'],
            );

            $this->paths = new ModulePathResolver(
                $this->loader,
                static fn(string $path): ?LoadedFile => null,
            );

            $module = ($this->makeModule)(static function (): string {
                throw new LogicException('The module body must not execute.');
            });

            $preset = SassBoolean::fromBool(false);

            $result = $module->loadAndEvaluateModule(
                'slots',
                compileCss: false,
                initialVariables: ['preset' => new VariableEntry($preset)],
            );

            expect($result['scope']->findVariableEntry('preset')?->value)->toBe($preset)
                ->and($result['scope']->findVariableEntry('fresh')?->value)->toBeInstanceOf(
                    SassNull::class,
                );
        },
    );

    it(
        'passes the parsed body, module environment and syntax to execution',
        function (string $path, Syntax $syntax) {
            $context = $this->context;

            $module = ($this->makeModule)(static function (
                RootNode $ast,
                Environment $env,
                Syntax $actualSyntax,
            ) use ($context, $path, $syntax): string {
                expect($ast->children)->toHaveCount(1)
                    ->and($actualSyntax)->toBe($syntax)
                    ->and($context->session()->moduleState->currentModuleId)->toBe('/' . $path);

                $env->getCurrentScope()->setVariableLocal('result', new SassString('executed'));

                return $actualSyntax->value;
            });

            $result = $module->loadAndEvaluateModule($path);

            expect($result['css']->content())->toBe($syntax->value)
                ->and($result['scope']->getVariable('result'))->toEqual(
                    new SassString('executed'),
                );
        },
    )->with([
        ['theme.scss', Syntax::SCSS],
        ['theme.sass', Syntax::SASS],
        ['theme.css', Syntax::CSS],
    ]);

    it(
        'rejects non-default configuration before evaluating it or executing the body',
        function () {
            $this->slashDivision->shouldNotReceive('evaluate');

            $module = ($this->makeModule)(static function (): string {
                throw new LogicException('The module body must not execute.');
            });

            expect(fn() => $module->handleUse(
                new UseNode('outer', configuration: ['size' => new StringNode('$undefined')]),
                new Environment(),
            ))->toThrow(ModuleResolutionException::class);
            expect($this->context->moduleState()->loadingFiles)->toBeEmpty();
        },
    );

    it('does not execute the body when only preparing a module scope', function () {
        $module = ($this->makeModule)(static function (): string {
            throw new LogicException('The module body must not execute.');
        });

        $result = $module->loadAndEvaluateModule(
            'theme.scss',
            compileCss: false,
            initialVariables: ['preset' => new VariableEntry(new SassString('ready'))],
        );

        expect($result['css']->content())->toBe('')
            ->and($result['scope']->getVariable('preset'))->toEqual(new SassString('ready'));
    });

    it('restores use and extends context when body execution fails', function () {
        $state   = $this->context->session()->moduleState;
        $extends = $this->context->session()->outputState->extends;

        $state->currentModuleId = 'caller';

        $extends->selectorContexts = ['caller' => ['outer' => true]];
        $extends->moduleScopes['/theme.scss'] = $extends->captureScope();
        $extends->moduleScopes['/theme.scss']['selectorContexts'] = ['module' => ['inner' => true]];

        $module = ($this->makeModule)(static function () use ($state, $extends): string {
            expect($state->currentModuleId)->toBe('/theme.scss')
                ->and($state->loadingFiles)->toHaveKey('/theme.scss')
                ->and($extends->selectorContexts)->toBe(['module' => ['inner' => true]]);

            throw new RuntimeException('body failed');
        });

        expect(fn() => $module->handleUse(new UseNode('theme.scss'), new Environment()))
            ->toThrow(RuntimeException::class, 'body failed');
        expect($state->currentModuleId)->toBe('caller')
            ->and($state->loadingFiles)->toBeEmpty()
            ->and($state->getById('/theme.scss'))->toBeNull()
            ->and($extends->selectorContexts)->toBe(['caller' => ['outer' => true]]);
    });

    it(
        'restores legacy import context and emitted css after an execution failure',
        function () {
            $state = $this->context->session()->moduleState;
            $state->currentModuleId = 'caller';
            $state->currentImportRoot = 'parent';
            $state->importEvaluationDepth = 3;
            $state->emittedUseCss = ['kept' => true];

            $module = ($this->makeModule)(static function () use ($state): string {
                expect($state->currentImportRoot)->toBe('/theme.scss')
                    ->and($state->currentModuleId)->toBe('caller')
                    ->and($state->importEvaluationDepth)->toBe(4);
                $state->emittedUseCss['temporary'] = true;

                throw new RuntimeException('import failed');
            });

            expect(fn() => $module->loadAndEvaluateModule('theme.scss', fromImport: true))
                ->toThrow(RuntimeException::class, 'import failed');
            expect($state->currentModuleId)->toBe('caller')
                ->and($state->currentImportRoot)->toBe('parent')
                ->and($state->importEvaluationDepth)->toBe(3)
                ->and($state->loadingFiles)->toBeEmpty()
                ->and($state->emittedUseCss)->toBe(['kept' => true])
                ->and($state->importEmittedSnapshot)->toBeNull();
        },
    );

    it(
        'keeps module and extends state on the active session during nested execution',
        function (string $operation, bool $innerFails) {
            $context = $this->context;
            $execute = static fn(Module $module): string => match ($operation) {
                'use'    => $module->handleUse(
                    new UseNode('theme.scss'),
                    new Environment(),
                )->content(),
                'load'   => $module->loadAndEvaluateModule('theme.scss')['css']->content(),
                'branch' => $module->moduleCssInBranch('/theme.scss', 'parent')->content(),
                'import' => $module->loadAndEvaluateModule(
                    'theme.scss',
                    fromImport: true,
                )['css']->content(),
            };

            $prepare = static function () use ($context): void {
                $state   = $context->moduleState();
                $extends = $context->extendsState();

                $state->currentModuleId = 'caller';
                $state->currentImportRoot = 'parent';
                $state->emittedUseCss = ['kept' => true];

                $extends->selectorContexts = ['caller' => ['outer' => true]];
                $extends->moduleScopes['/theme.scss'] = $extends->captureScope();
                $extends->moduleScopes['/theme.scss']['selectorContexts'] = ['module' => ['inner' => true]];
            };

            $events = [];
            $module = ($this->makeModule)(static function () use (
                $context,
                $execute,
                $prepare,
                $operation,
                $innerFails,
                &$module,
                &$events
            ): string {
                $session = $context->session();
                $source  = $context->currentSourceFile();

                $events[] = $source;

                expect($session->moduleState->currentModuleId)->toBe(
                    $operation === 'import' ? 'caller' : '/theme.scss',
                )
                    ->and($session->outputState->extends->selectorContexts)
                    ->toBe(
                        $operation === 'import' ? ['caller' => ['outer' => true]] : ['module' => ['inner' => true]],
                    );

                if ($source === 'outer.scss') {
                    $previous = $context->enterCompilation('inner.scss');
                    $inner    = $context->session();

                    $prepare();

                    try {
                        if ($innerFails) {
                            expect(fn() => $execute($module))->toThrow(
                                RuntimeException::class,
                                'inner failed',
                            );
                        } else {
                            expect($execute($module))->toBe(
                                $operation === 'use' ? '' : 'inner.scss',
                            );
                        }
                    } finally {
                        $context->leaveCompilation($previous);
                    }

                    expect($context->session())->toBe($session)
                        ->and($inner->moduleState->currentModuleId)->toBe('caller')
                        ->and($inner->moduleState->currentImportRoot)->toBe('parent')
                        ->and($inner->moduleState->importEvaluationDepth)->toBe(0)
                        ->and($inner->moduleState->branchSessionDepth)->toBe(0)
                        ->and($inner->moduleState->loadingFiles)->toBeEmpty()
                        ->and($inner->outputState->extends->selectorContexts)->toBe(
                            ['caller' => ['outer' => true]],
                        );
                } elseif ($innerFails) {
                    throw new RuntimeException('inner failed');
                }

                return $source;
            });

            $idle  = $context->enterCompilation('outer.scss');
            $outer = $context->session();

            $prepare();

            expect($execute($module))->toBe($operation === 'use' ? '' : 'outer.scss')
                ->and($events)->toBe(['outer.scss', 'inner.scss'])
                ->and($outer->moduleState->currentModuleId)->toBe('caller')
                ->and($outer->moduleState->currentImportRoot)->toBe('parent')
                ->and($outer->moduleState->importEvaluationDepth)->toBe(0)
                ->and($outer->moduleState->branchSessionDepth)->toBe(0)
                ->and($outer->moduleState->loadingFiles)->toBeEmpty()
                ->and($outer->moduleState->emittedUseCss)->toHaveKey('kept')
                ->and($outer->outputState->extends->selectorContexts)->toBe(
                    ['caller' => ['outer' => true]],
                );

            $context->leaveCompilation($idle);

            expect($module->state())->toBe($idle->moduleState)
                ->and($module->state()->getById('/theme.scss'))->toBeNull();
        },
    )->with(['use', 'load', 'branch', 'import'])->with([false, true]);

    it('uses prefetched syntax and builtin bindings from each active session', function () {
        $context = $this->context;
        $seen    = [];

        $module = ($this->makeModule)(static function (RootNode $ast) use (
            $context,
            &$seen
        ): string {
            $seen[] = $ast;

            return $context->currentSourceFile();
        });

        $outerAst = new RootNode();
        $innerAst = new RootNode();

        $idle = $context->enterCompilation('outer.scss');

        $module->state()->prefetchModule(
            '',
            'prefetched',
            '/_prefetched.scss',
            'invalid source {',
            $outerAst,
        );
        $module->handleUse(new UseNode('sass:math', 'tools'), new Environment());

        expect(
            $module->handleUse(new UseNode('prefetched'), new Environment())->content(),
        )->toBe(
            '',
        )
            ->and($module->state()->getById('/_prefetched.scss')?->css->content())->toBe(
                'outer.scss',
            );
        $previous = $context->enterCompilation('inner.scss');
        $module->state()->prefetchModule(
            '',
            'prefetched',
            '/_prefetched.scss',
            'invalid source {',
            $innerAst,
        );

        $module->handleUse(new UseNode('sass:list', 'tools'), new Environment());

        expect(
            $module->handleUse(new UseNode('prefetched'), new Environment())->content(),
        )->toBe(
            '',
        )
            ->and($module->state()->getById('/_prefetched.scss')?->css->content())->toBe(
                'inner.scss',
            )
            ->and($context->functionRegistry->resolveModuleAlias('tools'))->toBe('list');

        $context->leaveCompilation($previous);

        expect(
            $module->handleUse(new UseNode('prefetched'), new Environment())->content(),
        )->toBe(
            '',
        )
            ->and($seen)->toBe([$outerAst, $innerAst])
            ->and($context->functionRegistry->resolveModuleAlias('tools'))->toBe('math');

        $context->leaveCompilation($idle);
        $context->enterCompilation('next.scss');

        expect($this->paths->resolve('prefetched'))->toBeNull()
            ->and($module->state()->prefetchedAsts)->toBeEmpty()
            ->and($module->state()->getById('/_prefetched.scss'))->toBeNull()
            ->and($context->functionRegistry->resolveModuleAlias('tools'))->toBeNull();
    });

    it('isolates import-only caches across nested and successive sessions', function () {
        $context = $this->context;
        $events  = [];

        $module = ($this->makeModule)(static function () use ($context, &$events): string {
            $events[] = $context->currentSourceFile();

            return $context->currentSourceFile();
        });

        $context->enterCompilation('outer.scss');

        $outer    = $module->loadAndEvaluateModule('legacy', fromImport: true);
        $previous = $context->enterCompilation('inner.scss');
        $inner    = $module->loadAndEvaluateModule('legacy', fromImport: true);

        expect($inner['css']->content())->toBe('inner.scss')
            ->and($inner['scope'])->not->toBe($outer['scope']);

        $context->leaveCompilation($previous);

        $cached = $module->loadAndEvaluateModule('legacy', fromImport: true);

        expect($cached['cached'])->toBeTrue()
            ->and($cached['scope'])->toBe($outer['scope'])
            ->and($cached['css']->content())->toBe('outer.scss');

        $context->enterCompilation('next.scss');

        $next = $module->loadAndEvaluateModule('legacy', fromImport: true);

        expect($next['css']->content())->toBe('next.scss')
            ->and($next['scope'])->not->toBe($outer['scope'])
            ->and($events)->toBe(['outer.scss', 'inner.scss', 'next.scss']);
    });

    it('restores nested reference loading and reuses the resulting scopes', function () {
        $state = $this->context->session()->moduleState;
        $state->currentModuleId = 'caller';
        $state->currentImportRoot = 'parent';

        $events = [];
        $module = ($this->makeModule)(static function (RootNode $ast, Environment $env) use (
            $state,
            &$module,
            &$events
        ): string {
            $events[] = $state->currentModuleId;

            if ($state->currentModuleId === '/_outer.scss') {
                $inner = $module->loadModuleReference('inner');

                $env->getCurrentScope()->setVariableLocal('inner', $inner);
                expect($state->currentModuleId)->toBe('/_outer.scss')
                    ->and($state->currentImportRoot)->toBe('/_outer.scss');
            }

            return '';
        });

        $first  = $module->loadModuleReference('outer');
        $second = $module->loadModuleReference('outer');

        expect($first->scope)->toBe($second->scope)
            ->and($events)->toBe(['/_outer.scss', '/_inner.scss'])
            ->and($state->currentModuleId)->toBe('caller')
            ->and($state->currentImportRoot)->toBe('parent');
    });
});
