<?php

declare(strict_types=1);

namespace Bugo\SCSS\Services;

use Bugo\SCSS\Builtins\FunctionRegistry;
use Bugo\SCSS\Exceptions\ModuleResolutionException;
use Bugo\SCSS\Nodes\AstNode;
use Bugo\SCSS\Nodes\ForwardNode;
use Bugo\SCSS\Nodes\RootNode;
use Bugo\SCSS\Nodes\UseNode;
use Bugo\SCSS\Output\OutputChunk;
use Bugo\SCSS\Output\RawChunk;
use Bugo\SCSS\Parser\Syntax;
use Bugo\SCSS\Runtime\ArgumentListKeywordAccess;
use Bugo\SCSS\Runtime\Environment;
use Bugo\SCSS\Runtime\ForwardedBuiltinModule;
use Bugo\SCSS\Runtime\ModuleForwardRule;
use Bugo\SCSS\Runtime\Scope;
use Bugo\SCSS\Runtime\VariableEntry;
use Bugo\SCSS\States\ExtendsState;
use Bugo\SCSS\States\LoadedModule;
use Bugo\SCSS\States\ModuleState;
use Bugo\SCSS\Utils\NameNormalizer;
use Bugo\SCSS\Values\SassModule;
use Bugo\SCSS\Values\SassValue;
use Closure;
use Override;
use Throwable;

use function array_keys;
use function array_map;
use function array_merge;
use function array_pop;
use function array_slice;
use function count;
use function dirname;
use function str_starts_with;
use function substr;

final readonly class Module implements ModuleReferenceLoaderInterface
{
    /**
     * @param Closure(): ArgumentListKeywordAccess $keywordAccess
     * @param Closure(): ModuleState $moduleState
     * @param Closure(): ExtendsState $extendsState
     * @param Closure(RootNode, Environment, Syntax, string): string $compileModuleBody
     */
    public function __construct(
        private FunctionRegistry $functionRegistry,
        private Closure $moduleState,
        private Closure $keywordAccess,
        private Closure $extendsState,
        private ModulePathResolver $paths,
        private CompilerFrontend $frontend,
        private Closure $compileModuleBody,
        private ForwardConfigurationResolver $forwardConfiguration,
        private ModuleExportMerger $exports,
        private ConfigurableVariableCollector $configurableVariables,
        private ModuleForwardValidator $forwardValidator,
        private Render $render,
    ) {}

    public function state(): ModuleState
    {
        return ($this->moduleState)();
    }

    public function handleUse(UseNode $node, Environment $env): OutputChunk
    {
        $state = $this->state();

        if ($state->importEvaluationDepth === 0) {
            $state->hasUseDirective = true;
        }

        if (str_starts_with($node->path, 'sass:')) {
            if ($node->configuration !== []) {
                throw ModuleResolutionException::builtInModuleConfiguration($node->path);
            }

            $moduleName = substr($node->path, 5);
            $alias      = $node->namespace ?? $moduleName;

            if ($alias === '*') {
                $moduleScope = $this->builtinModuleScope($moduleName);

                $this->importModuleVariables($moduleScope, $env->getCurrentScope());

                foreach ($this->functionRegistry->moduleFunctionBindings(
                    $moduleName,
                ) as $name => $binding) {
                    $env->getCurrentScope()->importModuleFunction($name, $binding);
                }

                foreach (BuiltinMixinResolver::exports(
                    null,
                    $moduleName,
                ) as $name => $binding) {
                    $env->getCurrentScope()->importModuleMixin($name, $binding);
                }

                return new RawChunk('');
            }

            $this->functionRegistry->registerUse($node->path, $node->namespace);

            $moduleScope = $this->builtinModuleScope($moduleName);

            $env->getCurrentScope()->addModule($alias, $moduleScope);
            $env->getGlobalScope()->addModule($alias, $moduleScope);

            return new RawChunk('');
        }

        $namespace = $node->namespace ?? ModuleUrl::deriveNamespace($node->path);
        $loaded    = $namespace === '*' ? null : $state->getByNamespace($namespace);

        if ($node->configuration === [] && $loaded !== null) {
            $env->getCurrentScope()->addModule($namespace, $loaded->scope);
            $env->getGlobalScope()->addModule($namespace, $loaded->scope);

            return new RawChunk('');
        }

        if ($namespace !== '*' && $env->getCurrentScope()->hasModuleLocal($namespace)) {
            throw ModuleResolutionException::duplicateNamespace($namespace);
        }

        $file = $this->paths->load($node->path);

        $moduleId = $file->path;

        if (
            $namespace === '*'
            && $node->configuration === []
            && isset($state->anonymousUseModules[$moduleId])
        ) {
            $this->importModuleMembers($state->anonymousUseModules[$moduleId]->scope, $env);

            return new RawChunk('');
        }

        $loadedById = $state->getById($moduleId);

        if ($node->configuration === [] && $loadedById !== null) {
            if ($namespace === '*') {
                $this->importModuleMembers($loadedById->scope, $env);

                $state->anonymousUseModules[$moduleId] = $loadedById;

                return new RawChunk('');
            }

            $state->addByNamespace($namespace, $loadedById);

            $env->getCurrentScope()->addModule($namespace, $loadedById->scope);
            $env->getGlobalScope()->addModule($namespace, $loadedById->scope);

            return new RawChunk('');
        }

        if ($namespace !== '*' && $node->configuration === []) {
            $forwardKey = $node->path;

            if (isset($state->forwardedModules[$forwardKey])) {
                $moduleData = $state->forwardedModules[$forwardKey];

                $state->addByNamespace(
                    $namespace,
                    new LoadedModule(
                        $moduleId,
                        $moduleData['scope'],
                        $moduleData['css'],
                    ),
                );

                $state->emittedUseCss[$moduleId] = true;

                $env->getCurrentScope()->addModule($namespace, $moduleData['scope']);
                $env->getGlobalScope()->addModule($namespace, $moduleData['scope']);

                return new RawChunk('');
            }
        }

        if (isset($state->loadingFiles[$moduleId])) {
            throw ModuleResolutionException::circularDependency($moduleId);
        }

        $syntax    = SyntaxDetector::detect($file->path, $file->content);
        $moduleAst = $this->parseModuleAst($file->path, $file->content, $syntax);

        if ($node->configuration !== []) {
            $defaultVars = $this->configurableVariables->collect(
                $moduleAst,
                dirname($moduleId),
            );

            foreach (array_keys($node->configuration) as $configName) {
                if (! isset($defaultVars[NameNormalizer::normalize($configName)])) {
                    throw ModuleResolutionException::nonConfigurableVariable(
                        $configName,
                        $moduleId,
                    );
                }
            }
        }

        $moduleEnv = new Environment(keywordAccess: ($this->keywordAccess)());

        $incomingConfig = array_map(
            fn(AstNode $valueNode): VariableEntry => $this->forwardConfiguration->evaluateEntry(
                $valueNode,
                $env,
            ),
            $node->configuration,
        );

        if ($incomingConfig !== []) {
            $moduleEnv->getCurrentScope()->setConfiguredVariables($incomingConfig);
            $moduleEnv->getCurrentScope()->setIncomingConfiguration($incomingConfig);
        }

        GlobalVariableSlotInitializer::initialize(
            $moduleAst->children,
            $moduleEnv->getCurrentScope(),
        );

        $state->loadingFiles[$moduleId] = true;

        $extends                 = ($this->extendsState)();
        $previousExtends         = $extends->enterModuleScope($moduleId);
        $previousModuleId        = $state->currentModuleId;
        $previousImportDirectory = $state->importDirectory;

        $state->currentModuleId = $moduleId;
        $state->importDirectory = dirname($moduleId);

        try {
            $compiledCss = $this->captureModuleBody($moduleAst, $moduleEnv, $syntax, $moduleId);
        } finally {
            $state->currentModuleId = $previousModuleId;
            $state->importDirectory = $previousImportDirectory;

            $extends->leaveModuleScope($previousExtends);

            unset($state->loadingFiles[$moduleId]);
        }

        if ($namespace === '*') {
            $this->importModuleMembers($moduleEnv->getCurrentScope(), $env);

            $state->anonymousUseModules[$moduleId] = new LoadedModule(
                $moduleId,
                $moduleEnv->getCurrentScope(),
                $compiledCss,
            );

            if (
                isset($state->emittedUseCss[$moduleId])
                || isset($state->emittedModuleCss[$moduleId])
            ) {
                return new RawChunk('');
            }

            $state->emittedUseCss[$moduleId]    = true;
            $state->emittedModuleCss[$moduleId] = true;

            return $compiledCss;
        }

        if ($node->configuration === []) {
            $state->registerModule(
                $namespace,
                $moduleId,
                $moduleEnv->getCurrentScope(),
                $compiledCss,
            );
        } else {
            $state->addByNamespace(
                $namespace,
                new LoadedModule(
                    $moduleId,
                    $moduleEnv->getCurrentScope(),
                    $compiledCss,
                ),
            );
        }

        $env->getCurrentScope()->addModule($namespace, $moduleEnv->getCurrentScope());
        $env->getGlobalScope()->addModule($namespace, $moduleEnv->getCurrentScope());

        return new RawChunk('');
    }

    public function handleForward(ForwardNode $node, Environment $env): string
    {
        $path      = $node->path;
        $state     = $this->state();
        $isBuiltin = str_starts_with($path, 'sass:');

        if (! $isBuiltin) {
            $resolvedPath = $this->paths->resolve($path);

            if ($resolvedPath !== null) {
                $path = $resolvedPath;
            }
        }

        $resolvedConfiguration = $this->forwardConfiguration->resolve($node, $env);

        if ($this->importEvaluationDepth() > 0 && ! $isBuiltin) {
            $resolvedConfiguration = $this->forwardConfiguration->applyImportVariables(
                $node,
                $env,
                $resolvedConfiguration,
            );

            $prefix = $node->prefix ?? '';

            if (
                $prefix === ''
                && $resolvedConfiguration === []
                && ! $env->getCurrentScope()->isModuleRootScope()
            ) {
                if (! isset($state->forwardedModules[$path])) {
                    $resolvedConfiguration = $env->getCurrentScope()->getVariableEntries();
                }
            }
        }

        $forwardKey = $state->forwardCacheKey(
            $path,
            array_map(
                static fn(VariableEntry $entry): SassValue => $entry->value,
                $resolvedConfiguration,
            ),
        );

        if ($resolvedConfiguration === [] && ! isset($state->forwardedModules[$forwardKey])) {
            foreach (array_keys($state->forwardedModules) as $cachedKey) {
                if (str_starts_with($cachedKey, $path . "\0")) {
                    $forwardKey = $cachedKey;

                    break;
                }
            }
        }

        if (! isset($state->forwardedModules[$forwardKey])) {
            $existing = $resolvedConfiguration === []
                ? $this->findLoadedByPath($path)
                : null;

            if ($existing !== null) {
                $moduleData = [
                    'scope' => $existing->scope,
                    'css'   => $existing->css,
                ];
            } else {
                $evaluated = $this->loadAndEvaluateModule($path, $resolvedConfiguration);

                $moduleData = [
                    'scope' => $evaluated['scope'],
                    'css'   => $evaluated['css'],
                ];
            }

            $state->forwardedModules[$forwardKey] = $moduleData;

            $namespace    = ModuleUrl::deriveNamespace($path);
            $moduleId     = $this->paths->load($path)->path;
            $loadedModule = new LoadedModule(
                $moduleId,
                $moduleData['scope'],
                $moduleData['css'],
            );

            if ($node->configuration !== [] || ! $state->hasNamespace($namespace)) {
                $state->addByNamespace($namespace, $loadedModule);
            } else {
                $state->addById($loadedModule);
            }
        }

        $moduleData = $state->forwardedModules[$forwardKey];
        $target     = $env->getCurrentScope();

        $rule = new ModuleForwardRule($node->prefix, $node->visibility, $node->members);

        $context       = array_pop($state->inlineForwardContexts);
        $forwardTarget = $target;

        if ($context !== null) {
            if ($context['target'] === $target) {
                $forwardTarget = $context['exports'] ??= new Scope();
            }

            $state->inlineForwardContexts[] = $context;
        }

        $this->forwardValidator->validate($moduleData['scope'], $forwardTarget, $rule);

        if ($forwardTarget !== $target) {
            $this->exports->merge(
                $moduleData['scope'],
                $forwardTarget,
                $node->prefix,
                $node->visibility,
                $node->members,
            );
        }

        $this->exports->merge(
            $moduleData['scope'],
            $target,
            $node->prefix,
            $node->visibility,
            $node->members,
            $this->importEvaluationDepth() > 0,
        );

        return $forwardKey;
    }

    /**
     * @param array<string, VariableEntry> $configuration
     */
    #[Override]
    public function loadModuleReference(
        string $path,
        array $configuration = [],
        ?string $callableDirectory = null,
    ): SassModule {
        $resolvedPath = $this->paths->load($path, callableDirectory: $callableDirectory)->path;
        $loaded       = $this->state()->getById($resolvedPath);

        if ($loaded !== null) {
            return new SassModule(scope: $loaded->scope);
        }

        $state     = $this->state();
        $result    = $this->evaluateAtImportRoot($resolvedPath, $configuration, $state);
        $namespace = ModuleUrl::deriveNamespace($path);

        $state->registerModule($namespace, $resolvedPath, $result['scope'], $result['css']);

        return new SassModule(scope: $result['scope']);
    }

    /** @param array<string, VariableEntry> $configuration */
    public function loadIncludedCss(
        string $url,
        array $configuration,
        ?string $callableDirectory = null,
    ): OutputChunk {
        $path = str_starts_with($url, 'sass:')
            ? $url
            : $this->paths->load($url, callableDirectory: $callableDirectory)->path;

        $result = $this->evaluateAtImportRoot(
            $path,
            $configuration,
            $this->state(),
        );
        $css    = $result['css'];

        if ($configuration !== []) {
            $state     = $this->state();
            $namespace = ModuleUrl::deriveNamespace($url);

            if (! $state->hasNamespace($namespace)) {
                $state->registerModule($namespace, $path, $result['scope'], $css);
            }
        }

        return $css;
    }

    public function loadedCss(SassModule|string $module): OutputChunk
    {
        if ($module instanceof SassModule) {
            $scope  = $module->scope;
            $loaded = $scope !== null ? $this->state()->findByScope($scope) : null;
        } else {
            $loaded = $this->state()->getByNamespace(ModuleUrl::deriveNamespace($module));
        }

        return $loaded->css ?? new RawChunk('');
    }

    /**
     * @param array<string, VariableEntry> $configuration
     * @param array<string, VariableEntry> $initialVariables
     * @return array{scope: Scope, css: OutputChunk, cached?: bool}
     */
    public function loadAndEvaluateModule(
        string $path,
        array $configuration = [],
        bool $fromImport = false,
        bool $compileCss = true,
        array $initialVariables = [],
        ?Scope $importingScope = null,
    ): array {
        if (str_starts_with($path, 'sass:')) {
            if ($configuration !== []) {
                throw ModuleResolutionException::builtInModuleConfiguration($path);
            }

            return ['scope' => $this->builtinModuleScope(
                substr($path, 5),
            ), 'css' => new RawChunk('')];
        }

        $file  = $this->paths->load($path, $fromImport);
        $state = $this->state();

        if ($fromImport && ModuleUrl::isImportOnly($file->path)) {
            $cached = $state->importedModules[$file->path] ?? null;

            if ($cached !== null) {
                return ['scope' => $cached->scope, 'css' => $cached->css, 'cached' => true];
            }
        }

        $syntax    = SyntaxDetector::detect($file->path, $file->content);
        $moduleAst = $this->frontend->parse($file->content, $syntax, $file->path)->ast;

        $this->render->registerSource($file->path, $file->content, $moduleAst);

        $moduleEnv = new Environment(
            new Scope(
                importingScope: $fromImport && $syntax !== Syntax::CSS ? $importingScope : null,
            ),
            ($this->keywordAccess)(),
        );

        $moduleEnv->getCurrentScope()->markAsModuleRootScope();

        foreach ($initialVariables as $name => $value) {
            $moduleEnv->getCurrentScope()->setVariableLocal(
                $name,
                $value->value,
                valuePosition: $value->valuePosition,
            );
        }

        if ($configuration !== []) {
            $moduleEnv->getCurrentScope()->setConfiguredVariables($configuration);
        }

        $moduleEnv->getCurrentScope()->setIncomingConfiguration(
            array_merge($initialVariables, $configuration),
        );

        $emittedCss              = null;
        $previousImportRoot      = '';
        $previousEmittedSnapshot = null;

        if ($fromImport) {
            $resolvedPath = $file->path;

            if (isset($state->loadingFiles[$resolvedPath])) {
                throw ModuleResolutionException::circularDependency($resolvedPath);
            }

            $state->loadingFiles[$resolvedPath] = true;
            $state->importEvaluationDepth++;

            $emittedCss         = $state->takeEmittedCssState();
            $previousImportRoot = $state->currentImportRoot;

            $state->currentImportRoot     = $file->path;
            $previousEmittedSnapshot      = $state->importEmittedSnapshot;
            $state->importEmittedSnapshot = $emittedCss;
        }

        $extends        = ($this->extendsState)();
        $importRoot     = $state->currentImportRoot;
        $hasBranchScope = $importRoot === $file->path
            && isset($extends->moduleScopesImport[$importRoot][$file->path]);

        $previousExtends = $fromImport
            ? null
            : ($importRoot === $file->path
                ? ($hasBranchScope
                    ? $extends->enterImportModuleScope($importRoot, $file->path)
                    : null)
                : $extends->enterModuleScope($file->path));

        $previousModuleId        = $state->currentModuleId;
        $previousImportDirectory = $state->importDirectory;

        if (! $fromImport) {
            $state->currentModuleId = $file->path;
        }

        GlobalVariableSlotInitializer::initialize(
            $moduleAst->children,
            $moduleEnv->getCurrentScope(),
        );

        $state->importDirectory = dirname($file->path);

        try {
            $css = $compileCss
                ? $this->captureModuleBody($moduleAst, $moduleEnv, $syntax, $file->path)
                : new RawChunk('');
        } finally {
            $state->currentModuleId = $previousModuleId;
            $state->importDirectory = $previousImportDirectory;

            $extends->leaveModuleScope($previousExtends);

            if ($emittedCss !== null) {
                $state->importEvaluationDepth--;

                unset($state->loadingFiles[$file->path]);

                $state->restoreEmittedCssState($emittedCss);

                $state->currentImportRoot     = $previousImportRoot;
                $state->importEmittedSnapshot = $previousEmittedSnapshot;
            }
        }

        if ($fromImport && ModuleUrl::isImportOnly($file->path)) {
            $state->importedModules[$file->path] = new LoadedModule(
                $file->path,
                $moduleEnv->getCurrentScope(),
                $css,
            );
        }

        return [
            'scope' => $moduleEnv->getCurrentScope(),
            'css'   => $css,
        ];
    }

    public function moduleCssInBranch(string $moduleId, string $branchRoot): OutputChunk
    {
        $state = $this->state();

        if (isset($state->branchModuleCss[$branchRoot][$moduleId])) {
            return $state->branchModuleCss[$branchRoot][$moduleId];
        }

        if (isset($state->branchCompileFiles[$branchRoot][$moduleId])) {
            return new RawChunk('');
        }

        $state->branchCompileFiles[$branchRoot][$moduleId] = true;

        $isSessionRoot = $state->branchSessionDepth === 0;

        if ($isSessionRoot) {
            $state->branchEmittedCss[$branchRoot] = [];
        }

        $state->branchSessionDepth++;

        $file   = $this->paths->load($moduleId);
        $syntax = SyntaxDetector::detect($file->path, $file->content);
        $ast    = $this->parseModuleAst($file->path, $file->content, $syntax);

        $moduleEnv = new Environment(keywordAccess: ($this->keywordAccess)());
        $moduleEnv->getCurrentScope()->markAsModuleRootScope();

        $extends                 = ($this->extendsState)();
        $previousImportRoot      = $state->currentImportRoot;
        $previousModuleId        = $state->currentModuleId;
        $previousImportDirectory = $state->importDirectory;
        $previousExtends         = $extends->enterImportModuleScope($branchRoot, $moduleId);

        $state->currentImportRoot = $branchRoot;
        $state->currentModuleId   = $moduleId;
        $state->importDirectory   = dirname($file->path);

        try {
            $css = $this->captureModuleBody($ast, $moduleEnv, $syntax, $moduleId);
        } finally {
            $state->branchSessionDepth--;

            $state->currentImportRoot = $previousImportRoot;
            $state->currentModuleId   = $previousModuleId;
            $state->importDirectory   = $previousImportDirectory;

            $extends->leaveModuleScope($previousExtends);
        }

        return $state->branchModuleCss[$branchRoot][$moduleId] = $css;
    }

    /**
     * @param callable(array<int, AstNode>): string $compileChildren
     */
    public function inlineImportedFile(
        string $path,
        Scope $targetScope,
        callable $compileChildren,
    ): ?OutputChunk {
        $file         = $this->paths->load($path, true);
        $resolvedPath = $file->path;
        $syntax       = SyntaxDetector::detect($resolvedPath, $file->content);

        if ($syntax === Syntax::CSS) {
            return null;
        }

        $state = $this->state();

        if (isset($state->loadingFiles[$resolvedPath])) {
            throw ModuleResolutionException::circularDependency($resolvedPath);
        }

        $ast = $this->frontend->parse($file->content, $syntax, $file->path)->ast;

        $this->render->registerSource($file->path, $file->content, $ast);

        $state->loadingFiles[$resolvedPath] = true;
        $state->importEvaluationDepth++;

        $forwardCount = count($targetScope->getForwardedBuiltins());

        $state->inlineForwardContexts[] = ['target' => $targetScope, 'exports' => null];

        $previousImportDirectory = $state->importDirectory;
        $state->importDirectory   = dirname($resolvedPath);

        try {
            $css = $this->render->captureOutput(
                fn(): string => $compileChildren($ast->children),
            );

            $forwards = array_slice($targetScope->getForwardedBuiltins(), $forwardCount);

            foreach ($this->functionRegistry->forwardedFunctionBindings(
                $targetScope,
                $forwards,
            ) as $name => $binding) {
                $targetScope->importBuiltinFunction($name, $binding);
            }

            foreach (BuiltinMixinResolver::exports(
                $targetScope,
                forwards: $forwards,
            ) as $name => $binding) {
                $targetScope->importBuiltinMixin($name, $binding);
            }

            return $css;
        } finally {
            $state->importDirectory = $previousImportDirectory;

            array_pop($state->inlineForwardContexts);

            $state->importEvaluationDepth--;

            unset($state->loadingFiles[$resolvedPath]);
        }
    }

    public function importEvaluationDepth(): int
    {
        return $this->state()->importEvaluationDepth;
    }

    /**
     * @param array<string, VariableEntry> $configuration
     * @return array{scope: Scope, css: OutputChunk, cached?: bool}
     */
    private function evaluateAtImportRoot(
        string $path,
        array $configuration,
        ModuleState $state,
    ): array {
        $previousImportRoot = $state->currentImportRoot;

        $state->currentImportRoot = $path;

        try {
            return $this->loadAndEvaluateModule($path, $configuration);
        } finally {
            $state->currentImportRoot = $previousImportRoot;
        }
    }

    private function builtinModuleScope(string $moduleName): Scope
    {
        $path   = 'sass:' . $moduleName;
        $state  = $this->state();
        $loaded = $state->getById($path);

        if ($loaded !== null) {
            return $loaded->scope;
        }

        $scope = new Scope();
        $scope->markAsModuleRootScope();
        $scope->markAsBuiltinModuleScope();
        $scope->addForwardedBuiltin(new ForwardedBuiltinModule($moduleName));

        foreach ($this->functionRegistry->moduleVariables($moduleName) as $name => $value) {
            $scope->setVariableLocal($name, $value);
        }

        $state->addById(new LoadedModule($path, $scope, new RawChunk('')));

        return $scope;
    }

    private function importModuleVariables(Scope $source, Scope $target): void
    {
        foreach ($source->getModuleVariableOrigins() as $name => $_origin) {
            $target->importModuleVariable($name, $source, $name);
        }
    }

    private function importModuleMembers(Scope $scope, Environment $env): void
    {
        $this->importModuleVariables($scope, $env->getCurrentScope());

        foreach ($scope->getModuleMixins() as $name => $mixin) {
            $env->getCurrentScope()->importModuleMixin($name, $mixin);
        }

        foreach (BuiltinMixinResolver::exports($scope) as $name => $binding) {
            $env->getCurrentScope()->importModuleMixin($name, $binding);
        }

        foreach ($this->functionRegistry->moduleFunctionExports($scope) as $name => $function) {
            $env->getCurrentScope()->importModuleFunction($name, $function);
        }
    }

    private function findLoadedByPath(string $path): ?LoadedModule
    {
        try {
            $moduleId = $this->paths->load($path)->path;
        } catch (Throwable) {
            return null;
        }

        return $this->state()->getById($moduleId);
    }

    private function parseModuleAst(string $path, string $source, Syntax $syntax): RootNode
    {
        $prefetched = $this->state()->prefetchedAst($path);
        $ast        = $prefetched ?? $this->frontend->parse($source, $syntax, $path)->ast;

        $this->render->registerSource($path, $source, $ast);

        return $ast;
    }

    private function captureModuleBody(
        RootNode $ast,
        Environment $env,
        Syntax $syntax,
        string $moduleId,
    ): OutputChunk {
        return $this->render->captureOutput(
            fn(): string => ($this->compileModuleBody)($ast, $env, $syntax, $moduleId),
        );
    }
}
