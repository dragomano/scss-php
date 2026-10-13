<?php

declare(strict_types=1);

namespace Bugo\SCSS\Handlers\Block;

use Bugo\SCSS\Builtins\FunctionRegistry;
use Bugo\SCSS\Exceptions\UndefinedSymbolException;
use Bugo\SCSS\Nodes\ArgumentNode;
use Bugo\SCSS\Nodes\AstNode;
use Bugo\SCSS\Nodes\IncludeNode;
use Bugo\SCSS\Nodes\MapNode;
use Bugo\SCSS\Nodes\StringNode;
use Bugo\SCSS\Output\RawChunk;
use Bugo\SCSS\Parser\Support\NameHelper;
use Bugo\SCSS\Runtime\CallableDefinition;
use Bugo\SCSS\Runtime\ContentBlock;
use Bugo\SCSS\Runtime\MixinReference;
use Bugo\SCSS\Runtime\ModuleReference;
use Bugo\SCSS\Runtime\Scope;
use Bugo\SCSS\Runtime\TraversalContext;
use Bugo\SCSS\Services\Evaluator;
use Bugo\SCSS\Services\ImportedCssQualifier;
use Bugo\SCSS\Services\Module;
use Bugo\SCSS\Services\ModulePathResolver;
use Bugo\SCSS\Services\ModuleUrl;
use Bugo\SCSS\Services\Selector;

use function array_slice;
use function str_contains;
use function str_starts_with;

final readonly class MixinHandler
{
    public function __construct(
        private Evaluator $evaluation,
        private FunctionRegistry $registry,
        private Module $module,
        private ModulePathResolver $paths,
        private Selector $selector,
        private DeferredChunkManager $chunks,
        private ImportedCssQualifier $importedCss,
    ) {}

    public function handleInclude(IncludeNode $node, TraversalContext $ctx): string
    {
        if ($this->isMetaApply($node)) {
            return $this->handleMetaApply($node, $ctx);
        }

        if ($this->isMetaLoadCss($node)) {
            return $this->handleMetaLoadCss($node, $ctx);
        }

        if ($this->isMetaCss($node)) {
            return $this->handleMetaCss($node, $ctx);
        }

        [$mixin, $moduleScopeForInclude] = $this->resolveMixin(
            $node->namespace,
            $node->name,
            $ctx->env->getCurrentScope(),
        );

        if ($mixin === null) {
            throw UndefinedSymbolException::mixin($node->name);
        }

        $resolved           = $this->evaluation->resolveCallArguments($node->arguments, $ctx->env);
        $restSeparator      = $resolved->separator;
        $resolvedPositional = $resolved->positional;
        $resolvedNamed      = $resolved->named;

        return $this->compileMixin(
            $mixin,
            $moduleScopeForInclude,
            $resolvedPositional,
            $resolvedNamed,
            $node->contentBlock,
            $node->contentArguments,
            $node->hasContent,
            $ctx,
            $restSeparator,
        );
    }

    private function isMetaApply(IncludeNode $node): bool
    {
        return $node->name === 'apply'
            && $node->namespace !== null
            && $this->registry->resolveModuleAlias($node->namespace) === 'meta';
    }

    private function isMetaLoadCss(IncludeNode $node): bool
    {
        return $node->name === 'load-css'
            && $node->namespace !== null
            && $this->registry->resolveModuleAlias($node->namespace) === 'meta';
    }

    private function isMetaCss(IncludeNode $node): bool
    {
        return $node->name === 'css'
            && $node->namespace !== null
            && $this->registry->resolveModuleAlias($node->namespace) === 'meta';
    }

    private function handleMetaApply(IncludeNode $node, TraversalContext $ctx): string
    {
        $resolved = $this->evaluation->resolveCallArguments($node->arguments, $ctx->env);
        $first    = $resolved->positional[0] ?? $resolved->named['mixin'] ?? null;

        if ((! ($first instanceof StringNode) && ! ($first instanceof MixinReference))) {
            return '';
        }

        $mixinName = $first instanceof MixinReference ? $first->name : $first->value;

        if ($first instanceof MixinReference && $first->lockedDefinition !== null) {
            $mixin = $first->lockedDefinition;

            $moduleScopeForInclude = null;
        } else {
            [$namespace, $name] = $this->parseMixinReference($mixinName);

            [$mixin, $moduleScopeForInclude] = $this->resolveMixin($namespace, $name, $ctx->env->getCurrentScope());
        }

        if ($mixin === null) {
            return '';
        }

        $restPositional = $first instanceof MixinReference
            ? array_slice($resolved->positional, 1)
            : $resolved->positional;

        $restNamed = $resolved->named;

        unset($restNamed['mixin']);

        return $this->compileMixin(
            $mixin,
            $moduleScopeForInclude,
            $restPositional,
            $restNamed,
            $node->contentBlock,
            $node->contentArguments,
            $node->hasContent,
            $ctx,
        );
    }

    private function handleMetaLoadCss(IncludeNode $node, TraversalContext $ctx): string
    {
        $resolved = $this->evaluation->resolveCallArguments($node->arguments, $ctx->env);
        $urlNode  = $resolved->positional[0] ?? $resolved->named['url'] ?? null;

        if (! ($urlNode instanceof StringNode)) {
            return '';
        }

        $configuration = $this->metaLoadCssConfiguration($resolved->named['with'] ?? null);

        $path = $urlNode->value;

        if (! str_starts_with($path, 'sass:')) {
            $resolvedPath = $this->paths->resolve($path);

            if ($resolvedPath !== null) {
                $path = $resolvedPath;
            }
        }

        $moduleState = $this->module->state();

        $previousImportRoot = $moduleState->currentImportRoot;

        $moduleState->currentImportRoot = $path;

        try {
            $result = $this->module->loadAndEvaluateModule(
                $path,
                $configuration,
            );
        } finally {
            $moduleState->currentImportRoot = $previousImportRoot;
        }

        $css = $result['css'];

        if ($configuration !== []) {
            $state     = $this->module->state();
            $namespace = ModuleUrl::deriveNamespace($urlNode->value);

            if (! $state->hasNamespace($namespace)) {
                $state->registerModule($namespace, $path, $result['scope'], $css);
            }
        }

        return $this->emitModuleCss($css, $ctx);
    }

    private function handleMetaCss(IncludeNode $node, TraversalContext $ctx): string
    {
        $resolved  = $this->evaluation->resolveCallArguments($node->arguments, $ctx->env);
        $moduleArg = $resolved->positional[0] ?? $resolved->named['module'] ?? null;

        if ($moduleArg instanceof ModuleReference) {
            $scope  = $moduleArg->scope;
            $loaded = $scope !== null ? $this->module->state()->findByScope($scope) : null;

            return $this->emitModuleCss($loaded !== null ? $loaded->css : '', $ctx);
        }

        if (! ($moduleArg instanceof StringNode)) {
            return '';
        }

        $loaded = $this->module->state()->getByNamespace(
            ModuleUrl::deriveNamespace($moduleArg->value),
        );

        return $this->emitModuleCss($loaded !== null ? $loaded->css : '', $ctx);
    }

    private function emitModuleCss(string $css, TraversalContext $ctx): string
    {
        if ($css === '') {
            return '';
        }

        $parentSelector = $this->selector->getCurrentParentSelector($ctx->env);

        if ($parentSelector !== null && $parentSelector !== '') {
            $qualifiedCss = $this->importedCss->qualify($css, $parentSelector);

            if ($this->chunks->appendDeferredBubblingChunk(new RawChunk($qualifiedCss))) {
                return '';
            }

            return $qualifiedCss;
        }

        return $css;
    }

    /**
     * @param array<int, AstNode> $resolvedPositional
     * @param array<string, AstNode> $resolvedNamed
     * @param array<int, AstNode> $contentBlock
     * @param array<int, ArgumentNode> $contentArguments
     */
    private function compileMixin(
        CallableDefinition $mixin,
        ?Scope $moduleScopeForInclude,
        array $resolvedPositional,
        array $resolvedNamed,
        array $contentBlock,
        array $contentArguments,
        bool $hasContent,
        TraversalContext $ctx,
        string $restSeparator = 'comma',
    ): string {
        $this->module->incrementCallDepth();

        $includeCallScope = $ctx->env->getCurrentScope();

        $ctx->env->enterScope($mixin->closureScope);
        $ctx->env->getCurrentScope()->markAsCallableBody();

        $childCtx = new TraversalContext($ctx->env, $ctx->indent);

        try {
            $executionScope = $ctx->env->getCurrentScope();

            if ($moduleScopeForInclude instanceof Scope) {
                $executionScope->setModuleGlobalTarget($moduleScopeForInclude);
            }

            $callRuleState  = $includeCallScope->ruleExecutionState();
            $executionState = $executionScope->ruleExecutionState();
            $parentSelector = $callRuleState->parentSelector();

            if ($parentSelector !== null) {
                $executionState->setParentSelector($parentSelector);
            }

            if (
                $callRuleState->isInsideAtRootWithoutRule()
                && $parentSelector !== null
                && $parentSelector->value !== ''
            ) {
                $executionState->setStripIncludedRuleParent(true);
            }

            $atRootContext = $callRuleState->atRootContext();

            if ($atRootContext !== null) {
                $executionState->setAtRootContext($atRootContext);
            }

            $atRuleStack = $callRuleState->atRuleStack();

            if ($atRuleStack !== null) {
                $executionState->setAtRuleStack($atRuleStack);
            }

            $executionScope->setContentBlock(new ContentBlock(
                $hasContent,
                $contentBlock,
                $contentArguments,
                $includeCallScope,
            ));

            $this->evaluation->bindParametersToCurrentScope(
                $mixin->arguments,
                $resolvedPositional,
                $resolvedNamed,
                $executionScope,
                $ctx->env,
                $restSeparator,
            );

            $output = $this->chunks->compileBodyChunks($mixin->body, $childCtx, $includeCallScope);
        } finally {
            $ctx->env->exitScope();

            $this->module->decrementCallDepth();
        }

        return $output;
    }

    /**
     * @return array{0: CallableDefinition|null, 1: Scope|null}
     */
    private function resolveMixin(?string $namespace, string $name, Scope $scope): array
    {
        if ($namespace === null || $namespace === '') {
            $scopedMixin = $scope->findMixin($name);

            if ($scopedMixin !== null) {
                return [$scopedMixin->definition, null];
            }

            return [null, null];
        }

        $moduleScope = $scope->getModule($namespace);

        if ($moduleScope !== null) {
            $scopedMixin = $moduleScope->findMixin($name);

            if ($scopedMixin !== null) {
                return [$scopedMixin->definition, $moduleScope];
            }
        }

        return [null, null];
    }

    /**
     * @return array{0: string|null, 1: string}
     */
    private function parseMixinReference(string $reference): array
    {
        if (! str_contains($reference, '.')) {
            return [null, $reference];
        }

        $parts = NameHelper::splitQualifiedName($reference);

        return [$parts['namespace'], $parts['member'] ?? ''];
    }

    /**
     * @return array<string, AstNode>
     */
    private function metaLoadCssConfiguration(?AstNode $value): array
    {
        if (! $value instanceof MapNode) {
            return [];
        }

        $configuration = [];

        foreach ($value->pairs as $pair) {
            if (! ($pair->key instanceof StringNode)) {
                continue;
            }

            $configuration[$pair->key->value] = $pair->value;
        }

        return $configuration;
    }
}
