<?php

declare(strict_types=1);

use Bugo\SCSS\Runtime\CompilationSession;

describe('CompilationSession', function () {
    it('owns distinct mutable state for each compilation', function () {
        $first  = new CompilationSession();
        $second = new CompilationSession();

        expect($first->moduleState)->not->toBe($second->moduleState)
            ->and($first->outputState)->not->toBe($second->outputState)
            ->and($first->outputState->extends)->not->toBe($second->outputState->extends)
            ->and($first->outputState->deferral)->not->toBe($second->outputState->deferral)
            ->and($first->conditionCacheState)->not->toBe($second->conditionCacheState)
            ->and($first->sourceMapState)->not->toBe($second->sourceMapState)
            ->and($first->builtinModuleBindings)->not->toBe($second->builtinModuleBindings)
            ->and($first->callableDepth)->not->toBe($second->callableDepth);
    });

    it('keeps source identity with its own state', function () {
        $first  = new CompilationSession(currentSourceFile: 'first.scss');
        $second = new CompilationSession();

        $first->outputState->cssImports[] = '@import "first.css";';

        expect($first->currentSourceFile)->toBe('first.scss')
            ->and($second->currentSourceFile)->toBe('input.scss')
            ->and($second->outputState->cssImports)->toBe([]);
    });
});
