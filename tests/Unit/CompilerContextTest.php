<?php

declare(strict_types=1);

use Bugo\SCSS\Builtins\FunctionRegistry;
use Bugo\SCSS\CompilerContext;
use Bugo\SCSS\Nodes\ColorNode;
use Bugo\SCSS\Output\OutputOptimizer;
use Bugo\SCSS\Output\OutputRenderer;
use Bugo\SCSS\Output\ValueSerializer;
use Bugo\SCSS\Runtime\CompilationSession;
use Bugo\SCSS\Runtime\ResolvedCallArguments;
use Bugo\SCSS\SourceMap\SourceMapGenerator;
use Bugo\SCSS\States\ConditionCacheState;
use Bugo\SCSS\States\ModuleState;
use Bugo\SCSS\States\OutputState;
use Bugo\SCSS\States\SourceMapState;
use Bugo\SCSS\Style;
use Bugo\SCSS\Values\SassNumber;
use Bugo\SCSS\Values\ValueFactory;

describe('CompilerContext', function () {
    it('keeps bound readers on the active session through nested and successive runs', function () {
        $ctx        = new CompilerContext();
        $output     = $ctx->outputState(...);
        $modules    = $ctx->moduleState(...);
        $extends    = $ctx->extendsState(...);
        $mappings   = $ctx->sourceMapState(...);
        $sourceFile = $ctx->currentSourceFile(...);
        $idle       = $ctx->session();

        $ctx->enterCompilation('outer.scss');

        $outer = $ctx->session();

        $output()->cssImports[] = '@import "outer.css";';
        $modules()->currentModuleId = 'outer';
        $extends()->extendMap['.base'] = [['source' => '.outer', 'priority' => 0]];
        $mappings()->startCollection();
        $mappings()->generatedColumn = 7;

        $previous = $ctx->enterCompilation('inner.scss');

        expect($sourceFile())->toBe('inner.scss')
            ->and($modules())->toBe($ctx->session()->moduleState)
            ->and($modules()->currentModuleId)->toBe('')
            ->and($output())->toBe($ctx->session()->outputState)
            ->and($output()->cssImports)->toBe([])
            ->and($extends())->toBe($ctx->session()->outputState->extends)
            ->and($extends()->extendMap)->toBe([])
            ->and($mappings())->toBe($ctx->session()->sourceMapState)
            ->and($mappings()->collectMappings)->toBeFalse()
            ->and($mappings()->generatedColumn)->toBe(0);

        $output()->cssImports[] = '@import "inner.css";';
        $extends()->extendMap['.base'] = [['source' => '.inner', 'priority' => 0]];

        $ctx->leaveCompilation($previous);

        expect($sourceFile())->toBe('outer.scss')
            ->and($modules())->toBe($outer->moduleState)
            ->and($modules()->currentModuleId)->toBe('outer')
            ->and($output())->toBe($outer->outputState)
            ->and($output()->cssImports)->toBe(['@import "outer.css";'])
            ->and($extends())->toBe($outer->outputState->extends)
            ->and($extends()->extendMap['.base'][0]['source'])->toBe('.outer')
            ->and($mappings())->toBe($outer->sourceMapState)
            ->and($mappings()->collectMappings)->toBeTrue()
            ->and($mappings()->generatedColumn)->toBe(7);

        $ctx->leaveCompilation($idle);

        expect($sourceFile())->toBe('input.scss')
            ->and($modules())->toBe($idle->moduleState)
            ->and($output())->toBe($idle->outputState)
            ->and($extends())->toBe($idle->outputState->extends)
            ->and($mappings())->toBe($idle->sourceMapState);

        $ctx->enterCompilation('next.scss');

        expect($sourceFile())->toBe('next.scss')
            ->and($modules())->not->toBe($outer->moduleState)
            ->and($modules()->currentModuleId)->toBe('')
            ->and($output())->not->toBe($outer->outputState)
            ->and($output()->cssImports)->toBe([])
            ->and($extends()->extendMap)->toBe([])
            ->and($mappings()->collectMappings)->toBeFalse();
    });

    it('creates with default dependencies', function () {
        $ctx = new CompilerContext();

        expect($ctx->functionRegistry)->toBeInstanceOf(FunctionRegistry::class)
            ->and($ctx->valueFactory)->toBeInstanceOf(ValueFactory::class)
            ->and($ctx->session()->moduleState)->toBeInstanceOf(ModuleState::class)
            ->and($ctx->session()->outputState)->toBeInstanceOf(OutputState::class)
            ->and($ctx->session()->conditionCacheState)->toBeInstanceOf(ConditionCacheState::class)
            ->and($ctx->session()->sourceMapState)->toBeInstanceOf(SourceMapState::class)
            ->and($ctx->sourceMapGenerator)->toBeInstanceOf(SourceMapGenerator::class)
            ->and($ctx->optimizer)->toBeInstanceOf(OutputOptimizer::class)
            ->and($ctx->renderer)->toBeInstanceOf(OutputRenderer::class);
    });

    it('has default source file name', function () {
        $ctx = new CompilerContext();

        expect($ctx->session()->currentSourceFile)->toBe('input.scss');
    });

    it('accepts custom source file name', function () {
        $ctx = new CompilerContext(currentSession: new CompilationSession(currentSourceFile: 'style.scss'));

        expect($ctx->session()->currentSourceFile)->toBe('style.scss');
    });

    it('allows overriding dependencies', function () {
        $registry = new FunctionRegistry();
        $ctx      = new CompilerContext(functionRegistry: $registry);

        expect($ctx->functionRegistry)->toBe($registry);
    });

    it('stores explicitly provided value factory as is', function () {
        $valueFactory = new ValueFactory();
        $ctx          = new CompilerContext(valueFactory: $valueFactory);

        expect($ctx->valueFactory)->toBe($valueFactory)
            ->and((new ValueSerializer())->serialize($ctx->valueFactory->fromAst(new ColorNode('rgb(255, 0, 0)')), Style::COMPRESSED))
            ->toBe('#f00');
    });

    it('starts with fresh compilation state and keeps permanent services', function () {
        $ctx      = new CompilerContext();
        $idle     = $ctx->session();
        $registry = $ctx->functionRegistry;
        $factory  = $ctx->valueFactory;

        for ($level = 0; $level < 5; $level++) {
            $idle->callableDepth->enter('@include');
        }

        $idle->outputState->cssImports[] = '@import "old.css";';
        $idle->conditionCacheState->split['old'] = ['old'];
        $idle->sourceMapState->generatedLine = 9;

        $registry->registerUse('sass:math', 'old');

        $previous = $ctx->enterCompilation('new.scss');

        expect($previous)->toBe($idle)
            ->and($ctx->session())->not->toBe($idle)
            ->and($ctx->session()->currentSourceFile)->toBe('new.scss')
            ->and($ctx->callableDepth()->depth())->toBe(0)
            ->and($ctx->session()->outputState->cssImports)->toBe([])
            ->and($ctx->session()->conditionCacheState->split)->toBe([])
            ->and($ctx->session()->sourceMapState->generatedLine)->toBe(1)
            ->and($registry->resolveModuleAlias('old'))->toBeNull()
            ->and($ctx->functionRegistry)->toBe($registry)
            ->and($ctx->valueFactory)->toBe($factory);

        $ctx->leaveCompilation($previous);

        expect($ctx->session())->toBe($idle)
            ->and($registry->resolveModuleAlias('old'))->toBe('math')
            ->and($idle->callableDepth->depth())->toBe(5);
    });

    it('restores the outer session and builtin bindings after a nested failure', function () {
        $ctx  = new CompilerContext();
        $idle = $ctx->enterCompilation('outer.scss');

        $outer = $ctx->session();
        $outer->outputState->cssImports[] = '@import "outer.css";';

        $ctx->functionRegistry->registerUse('sass:math', 'calc');
        $ctx->functionRegistry->registerUse('sass:math', '*');

        $previous = $ctx->enterCompilation('inner.scss');

        $ctx->functionRegistry->registerUse('sass:list', 'calc');

        try {
            expect($ctx->functionRegistry->resolveModuleAlias('calc'))->toBe('list');

            throw new RuntimeException('inner failure');
        } catch (RuntimeException $exception) {
            expect($exception->getMessage())->toBe('inner failure');
        } finally {
            $ctx->leaveCompilation($previous);
        }

        expect($ctx->session())->toBe($outer)
            ->and($ctx->session()->currentSourceFile)->toBe('outer.scss')
            ->and($ctx->session()->outputState->cssImports)->toBe(['@import "outer.css";'])
            ->and($ctx->functionRegistry->resolveModuleAlias('calc'))->toBe('math')
            ->and($ctx->functionRegistry->tryCall('div', new ResolvedCallArguments([new SassNumber(8), new SassNumber(2)], [])))
            ->toEqual(new SassNumber(4));

        $ctx->leaveCompilation($idle);

        expect($ctx->session())->toBe($idle);
    });
});
