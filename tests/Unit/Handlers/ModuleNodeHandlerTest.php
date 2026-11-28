<?php

declare(strict_types=1);

use Bugo\SCSS\Builtins\FunctionRegistry;
use Bugo\SCSS\Handlers\ModuleNodeHandler;
use Bugo\SCSS\Nodes\ForwardNode;
use Bugo\SCSS\Nodes\ImportNode;
use Bugo\SCSS\Nodes\UseNode;
use Bugo\SCSS\Output\RawChunk;
use Bugo\SCSS\Selector\NestedSelectorCombiner;
use Bugo\SCSS\Selector\SelectorTokenizer;
use Bugo\SCSS\Services\ImportedCssQualifier;
use Bugo\SCSS\Services\Module;
use Bugo\SCSS\Services\ModuleExportMerger;
use Bugo\SCSS\States\ModuleState;
use Tests\Support\RuntimeFactory;

it('qualifies used and forwarded CSS before emitting or deferring it', function (
    UseNode|ForwardNode $node,
    string $childSelector,
    bool $isDeferred,
) {
    $runtime = RuntimeFactory::createRuntime([__DIR__ . '/../../fixtures']);

    $ctx = RuntimeFactory::context();
    $ctx->env->getCurrentScope()->ruleExecutionState()->setParentSelector('.host, .panel');

    $deferral = $runtime->render()->outputState()->deferral;
    $deferral->atRootStack = $isDeferred ? [[]] : [];

    $css = $runtime->dispatcher()->compileWithContext($node, $ctx);

    if ($isDeferred) {
        expect($css)->toBe('')
            ->and($deferral->atRootStack[0])->toHaveCount(1);
        $chunk = $deferral->atRootStack[0][0];
        expect($chunk)->toBeInstanceOf(RawChunk::class);
        /** @var RawChunk $chunk */
        $css = $chunk->content();
    }

    expect($css)->toContain('.host ' . $childSelector . ', .panel ' . $childSelector)
        ->and($runtime->dispatcher()->compileWithContext($node, $ctx))->toBe('');

    if ($isDeferred) {
        expect($deferral->atRootStack[0])->toHaveCount(1);
    }
})->with([
    'use output'       => [
        new UseNode('_configurable_with_css.scss', 'cfg'),
        '.configurable-sample',
        false,
    ],
    'use deferral'     => [
        new UseNode('_configurable_with_css.scss', 'cfg'),
        '.configurable-sample',
        true,
    ],
    'forward output'   => [new ForwardNode('_forwarded.scss'), '.from-forwarded', false],
    'forward deferral' => [new ForwardNode('_forwarded.scss'), '.from-forwarded', true],
]);

it('handles @import, @forward and @use css emission', function () {
    $runtime = RuntimeFactory::createRuntime([__DIR__ . '/../../fixtures']);
    $ctx     = RuntimeFactory::context();

    $imported  = $runtime->dispatcher()->compileWithContext(
        new ImportNode(['"_imported.scss"']),
        $ctx,
    );
    $forwarded = $runtime->dispatcher()->compileWithContext(
        new ForwardNode('_forwarded.scss'),
        $ctx,
    );

    $use = new UseNode('_configurable_with_css.scss', 'cfg');

    $runtime->module()->handleUse($use, $ctx->env);

    $used      = $runtime->dispatcher()->compileWithContext($use, $ctx);
    $usedAgain = $runtime->dispatcher()->compileWithContext($use, $ctx);

    expect($imported)->toContain('.from-import')
        ->and($forwarded)->toContain('.from-forwarded')
        ->and($used)->toContain('.configurable-sample')
        ->and($usedAgain)->toBe('');
});

it('does not emit forwarded css twice for the same module', function () {
    $runtime = RuntimeFactory::createRuntime([__DIR__ . '/../../fixtures']);
    $ctx     = RuntimeFactory::context();

    $node = new ForwardNode('_forwarded.scss');

    $first  = $runtime->dispatcher()->compileWithContext($node, $ctx);
    $second = $runtime->dispatcher()->compileWithContext($node, $ctx);

    expect($first)->toContain('.from-forwarded')
        ->and($second)->toBe('');
});

it('adds newlines between sequential css and sass imports', function () {
    $runtime = RuntimeFactory::createRuntime([__DIR__ . '/../../fixtures']);
    $ctx     = RuntimeFactory::context();

    $cssImports = $runtime->dispatcher()->compileWithContext(
        new ImportNode(['"a.css"', '"b.css"']),
        $ctx,
    );

    $sassImports = $runtime->dispatcher()->compileWithContext(
        new ImportNode(['"_imported.scss"', '"_forwarded.scss"']),
        $ctx,
    );

    expect($cssImports)->toBe("@import \"a.css\";\n@import \"b.css\";")
        ->and($sassImports)->toContain(
            ".from-import {\n  value: imported;\n}\n.from-forwarded {",
        );
});

it('adds a newline between css and sass imports in the same directive', function () {
    $runtime = RuntimeFactory::createRuntime([__DIR__ . '/../../fixtures']);
    $ctx     = RuntimeFactory::context();

    $result = $runtime->dispatcher()->compileWithContext(
        new ImportNode(['"a.css"', '"_imported.scss"']),
        $ctx,
    );

    expect($result)->toContain("@import \"a.css\";\n.from-import {");
});

it('qualifies imported sass css with the current parent selector', function () {
    $runtime = RuntimeFactory::createRuntime([__DIR__ . '/../../fixtures']);
    $ctx     = RuntimeFactory::context();

    $ctx->env->getCurrentScope()->ruleExecutionState()->setParentSelector('.wrapper');

    $result = $runtime->dispatcher()->compileWithContext(
        new ImportNode(['"_imported.scss"']),
        $ctx,
    );

    expect($result)->toContain('.wrapper .from-import');
});

it('qualifies imported plain css with the current parent selector', function () {
    $runtime = RuntimeFactory::createRuntime([__DIR__ . '/../../fixtures']);
    $ctx     = RuntimeFactory::context();

    $ctx->env->getCurrentScope()->ruleExecutionState()->setParentSelector('.wrapper');

    $result = $runtime->dispatcher()->compileWithContext(
        new ImportNode(['"plain_import"']),
        $ctx,
    );

    expect($result)->toContain('.wrapper .plain');
});

it('does not emit used css twice for the same module', function () {
    $runtime = RuntimeFactory::createRuntime([__DIR__ . '/../../fixtures']);
    $ctx     = RuntimeFactory::context();

    $use = new UseNode('_configurable_with_css.scss', 'cfg');

    $first  = $runtime->dispatcher()->compileWithContext($use, $ctx);
    $second = $runtime->dispatcher()->compileWithContext($use, $ctx);

    expect($first)->toContain('.configurable-sample')
        ->and($second)->toBe('');
});

it('returns empty string when namespace is absent from loaded modules state', function () {
    // Module::handleUse() always populates loadedModules for non-sass:, non-wildcard paths.
    $runtime = RuntimeFactory::createRuntime([__DIR__ . '/../../fixtures']);
    $ctx     = RuntimeFactory::context();
    $use     = new UseNode('_configurable_with_css.scss', 'cfg');

    $moduleState = new ModuleState();

    $module = mock(Module::class);
    $module->shouldReceive('handleUse')->once()->andReturn(new RawChunk(''));
    $module->shouldReceive('state')->andReturn($moduleState);

    $handler = new ModuleNodeHandler(
        RuntimeFactory::createInterpolation($runtime),
        $module,
        new ModuleExportMerger(),
        new FunctionRegistry(),
        $runtime->render(),
        $runtime->selector(),
        $runtime->deferredChunks(),
        new ImportedCssQualifier(new NestedSelectorCombiner(new SelectorTokenizer())),
        $runtime->text(),
    );

    expect($handler->handleUse($use, $ctx))->toBe('');
});

it('skips sass imports that resolve to an empty path', function () {
    $runtime = RuntimeFactory::createRuntime([__DIR__ . '/../../fixtures']);
    $ctx     = RuntimeFactory::context();

    $module = mock(Module::class);
    $module->shouldNotReceive('loadAndEvaluateModule');
    $exports = mock(ModuleExportMerger::class);
    $exports->shouldNotReceive('merge');

    $handler = new ModuleNodeHandler(
        RuntimeFactory::createInterpolation($runtime),
        $module,
        $exports,
        new FunctionRegistry(),
        $runtime->render(),
        $runtime->selector(),
        $runtime->deferredChunks(),
        new ImportedCssQualifier(new NestedSelectorCombiner(new SelectorTokenizer())),
        $runtime->text(),
    );

    expect($handler->handleImport(new ImportNode(['""']), $ctx))->toBe('');
});
