<?php

declare(strict_types=1);

use Bugo\SCSS\CompilerContext;
use Bugo\SCSS\Output\RawChunk;
use Bugo\SCSS\Runtime\CompilationSession;
use Bugo\SCSS\Runtime\Scope;
use Bugo\SCSS\States\LoadedModule;
use Bugo\SCSS\States\ModuleState;

describe('ModuleState', function () {
    it('keeps module identity independent of reused namespace aliases', function () {
        $state = new ModuleState();
        $first = new LoadedModule(
            '/first/variables.scss',
            new Scope(),
            new RawChunk('first'),
        );
        $second = new LoadedModule(
            '/second/variables.scss',
            new Scope(),
            new RawChunk('second'),
        );

        $state->addByNamespace('variables', $first);
        $state->addByNamespace('variables', $second);

        expect($state->getByNamespace('variables'))->toBe($second)
            ->and($state->getById($first->id))->toBe($first)
            ->and($state->getById($second->id))->toBe($second)
            ->and($state->findByScope($first->scope))->toBe($first)
            ->and($state->findByScope(new Scope()))->toBeNull();
    });

    it('stores a forwarded module by id without creating a namespace alias', function () {
        $state = new ModuleState();
        $module = new LoadedModule(
            '/forwarded.scss',
            new Scope(),
            new RawChunk('forwarded'),
        );

        $state->addById($module);

        expect($state->getById($module->id))->toBe($module)
            ->and($state->hasNamespace('forwarded'))->toBeFalse()
            ->and($state->findByScope($module->scope))->toBe($module);
    });

    it('initializes with default values', function () {
        $state = new ModuleState();

        expect($state->getByNamespace('any'))->toBeNull()
            ->and($state->getById('any'))->toBeNull()
            ->and($state->importedModules)->toBe([])
            ->and($state->forwardedModules)->toBe([])
            ->and($state->emittedForwardCss)->toBe([])
            ->and($state->emittedUseCss)->toBe([])
            ->and($state->importEvaluationDepth)->toBe(0)
            ->and($state->hasUseDirective)->toBeFalse()
            ->and($state->loadingFiles)->toBe([]);
    });

    it('starts a clean compilation without modifying the previous module state', function () {
        $state = new ModuleState();
        $scope = new Scope();

        $state->registerModule(
            'mod',
            'x',
            $scope,
            new RawChunk(''),
        );
        $state->importEvaluationDepth = 3;
        $state->hasUseDirective = true;
        $state->loadingFiles['file.scss'] = true;
        $state->emittedForwardCss['x'] = true;
        $state->emittedUseCss['y'] = true;

        $ctx = new CompilerContext(currentSession: new CompilationSession(
            moduleState: $state,
        ), );

        $previous = $ctx->enterCompilation('next.scss');
        $state    = $ctx->session()->moduleState;

        expect($state->getByNamespace('mod'))->toBeNull()
            ->and($state->getById('x'))->toBeNull()
            ->and($state->importedModules)->toBe([])
            ->and($state->forwardedModules)->toBe([])
            ->and($state->emittedForwardCss)->toBe([])
            ->and($state->emittedUseCss)->toBe([])
            ->and($state->importEvaluationDepth)->toBe(0)
            ->and($state->hasUseDirective)->toBeFalse()
            ->and($state->loadingFiles)->toBe([]);

        $ctx->leaveCompilation($previous);

        expect($ctx->session()->moduleState)->toBe($previous->moduleState)
            ->and($ctx->session()->moduleState->getByNamespace('mod'))->toBeInstanceOf(
                LoadedModule::class,
            );
    });

    it('can track loading files', function () {
        $state = new ModuleState();
        $state->loadingFiles['style.scss'] = true;

        expect(isset($state->loadingFiles['style.scss']))->toBeTrue()
            ->and(isset($state->loadingFiles['other.scss']))->toBeFalse();
    });

    it('registerModule() stores a module retrievable by namespace and id', function () {
        $state = new ModuleState();
        $scope = new Scope();

        $state->registerModule(
            'theme',
            '/tmp/_theme.scss',
            $scope,
            new RawChunk('.css {}'),
        );

        $byNamespace = $state->getByNamespace('theme');
        $byId        = $state->getById('/tmp/_theme.scss');

        expect($byNamespace)->toBeInstanceOf(LoadedModule::class)
            ->and($byNamespace?->id)->toBe('/tmp/_theme.scss')
            ->and($byNamespace?->scope)->toBe($scope)
            ->and($byNamespace?->css->content())->toBe('.css {}')
            ->and($byId)->toBe($byNamespace);
    });

    it('hasNamespace() returns true only for registered namespaces', function () {
        $state = new ModuleState();
        $scope = new Scope();

        expect($state->hasNamespace('theme'))->toBeFalse();

        $state->registerModule(
            'theme',
            'id',
            $scope,
            new RawChunk(''),
        );

        expect($state->hasNamespace('theme'))->toBeTrue()
            ->and($state->hasNamespace('other'))->toBeFalse();
    });

    it('addByNamespace() re-registers a module under a different namespace', function () {
        $state  = new ModuleState();
        $scope  = new Scope();
        $module = new LoadedModule(
            'id',
            $scope,
            new RawChunk('css'),
        );

        $state->addByNamespace('alias', $module);

        expect($state->getByNamespace('alias'))->toBe($module)
            ->and($state->getById('id'))->toBe($module);
    });

    it('takeEmittedCssState() clears emitted flags and returns them', function () {
        $state = new ModuleState();

        $state->emittedForwardCss['forwarded'] = true;
        $state->emittedUseCss['used']          = true;
        $state->emittedModuleCss['module']     = true;

        $snapshot = $state->takeEmittedCssState();

        expect($snapshot)->toBe([
            'forward' => ['forwarded' => true],
            'use'     => ['used' => true],
            'module'  => ['module' => true],
        ])
            ->and($state->emittedForwardCss)->toBe([])
            ->and($state->emittedUseCss)->toBe([])
            ->and($state->emittedModuleCss)->toBe([]);
    });

    it('restoreEmittedCssState() puts the snapshot back', function () {
        $state = new ModuleState();
        $state->emittedUseCss['inner'] = true;

        $state->restoreEmittedCssState([
            'forward' => ['forwarded' => true],
            'use'     => ['used' => true],
            'module'  => ['module' => true],
        ]);

        expect($state->emittedForwardCss)->toBe(['forwarded' => true])
            ->and($state->emittedUseCss)->toBe(['used' => true])
            ->and($state->emittedModuleCss)->toBe(['module' => true]);
    });
});
