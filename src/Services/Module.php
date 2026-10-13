<?php

declare(strict_types=1);

namespace Bugo\SCSS\Services;

use Bugo\SCSS\Builtins\FunctionRegistry;
use Bugo\SCSS\Exceptions\MaxIterationsExceededException;
use Bugo\SCSS\Exceptions\ModuleResolutionException;
use Bugo\SCSS\LoaderInterface;
use Bugo\SCSS\Nodes\AstNode;
use Bugo\SCSS\Nodes\ForwardNode;
use Bugo\SCSS\Nodes\RootNode;
use Bugo\SCSS\Nodes\UseNode;
use Bugo\SCSS\Parser\Syntax;
use Bugo\SCSS\Runtime\Environment;
use Bugo\SCSS\Runtime\ModuleReference;
use Bugo\SCSS\Runtime\Scope;
use Bugo\SCSS\States\ExtendsState;
use Bugo\SCSS\States\LoadedModule;
use Bugo\SCSS\States\ModuleState;
use Bugo\SCSS\Utils\NameNormalizer;
use Closure;
use Throwable;

use function array_keys;
use function array_map;
use function array_merge;
use function dirname;
use function str_starts_with;
use function substr;

final readonly class Module implements ModuleReferenceLoaderInterface
{
    /**
     * @param Closure(): ModuleState $moduleState
     * @param Closure(): ExtendsState $extendsState
     * @param Closure(RootNode, Environment, Syntax): string $compileModuleBody
     */
    public function __construct(
        private FunctionRegistry $functionRegistry,
        private Closure $moduleState,
        private Closure $extendsState,
        private LoaderInterface $loader,
        private ModulePathResolver $paths,
        private CompilerFrontend $frontend,
        private Closure $compileModuleBody,
        private ForwardCacheKeyBuilder $forwardKeys,
        private AstValueEvaluatorInterface $slashDivision,
        private ForwardConfigurationResolver $forwardConfiguration,
        private ModuleExportMerger $exports,
        private ConfigurableVariableCollector $configurableVariables,
    ) {}

    public function state(): ModuleState
    {
        return ($this->moduleState)();
    }

    public function incrementCallDepth(): void
    {
        $state = $this->state();

        if ($state->callDepth >= 100) {
            throw new MaxIterationsExceededException('@include');
        }

        $state->callDepth++;
    }

    public function decrementCallDepth(): void
    {
        $this->state()->callDepth--;
    }

    public function handleUse(UseNode $node, Environment $env): string
    {
        $state = $this->state();

        if ($state->importEvaluationDepth === 0) {
            $state->hasUseDirective = true;
        }

        if (str_starts_with($node->path, 'sass:')) {
            if ($node->configuration !== []) {
                throw ModuleResolutionException::builtInModuleConfiguration($node->path);
            }

            $this->functionRegistry->registerUse($node->path, $node->namespace);

            $moduleName = substr($node->path, 5);
            $alias      = $node->namespace ?? $moduleName;

            if ($alias === '*') {
                return '';
            }

            $variables   = $this->functionRegistry->moduleVariablesByAlias($alias) ?? [];
            $moduleScope = new Scope();

            foreach ($variables as $name => $value) {
                $moduleScope->setVariable($name, $value);
            }

            $env->getCurrentScope()->addModule($alias, $moduleScope);
            $env->getGlobalScope()->addModule($alias, $moduleScope);

            return '';
        }

        $namespace = $node->namespace ?? ModuleUrl::deriveNamespace($node->path);
        $loaded    = $state->getByNamespace($namespace);

        if ($node->configuration === [] && $loaded !== null) {
            $env->getCurrentScope()->addModule($namespace, $loaded->scope);
            $env->getGlobalScope()->addModule($namespace, $loaded->scope);

            return '';
        }

        if ($namespace !== '*' && $env->getCurrentScope()->hasModuleLocal($namespace)) {
            throw ModuleResolutionException::duplicateNamespace($namespace);
        }

        $file = $this->paths->load($node->path);

        $this->loader->addPath(dirname($file->path));

        $moduleId = $file->path;

        if ($namespace === '*' && $node->configuration === [] && isset($state->anonymousUseModules[$moduleId])) {
            return '';
        }

        $loadedById = $state->getById($moduleId);

        if ($node->configuration === [] && $loadedById !== null) {
            $state->addByNamespace($namespace, $loadedById);

            $env->getCurrentScope()->addModule($namespace, $loadedById->scope);
            $env->getGlobalScope()->addModule($namespace, $loadedById->scope);

            return '';
        }

        if ($node->configuration === []) {
            $forwardKey = $this->forwardKeys->build($node->path, [], $env);

            if (isset($state->forwardedModules[$forwardKey])) {
                $moduleData = $state->forwardedModules[$forwardKey];

                $state->addByNamespace($namespace, new LoadedModule($moduleId, $moduleData['scope'], $moduleData['css']));

                $state->emittedUseCss[$moduleId] = true;

                $env->getCurrentScope()->addModule($namespace, $moduleData['scope']);
                $env->getGlobalScope()->addModule($namespace, $moduleData['scope']);

                return '';
            }
        }

        if (isset($state->loadingFiles[$moduleId])) {
            throw ModuleResolutionException::circularDependency($moduleId);
        }

        $syntax    = SyntaxDetector::detect($file->path, $file->content);
        $moduleAst = $this->parseModuleAst($file->path, $file->content, $syntax);

        if ($node->configuration !== []) {
            $defaultVars = $this->configurableVariables->collect($moduleAst);

            foreach (array_keys($node->configuration) as $configName) {
                if (! isset($defaultVars[NameNormalizer::normalize($configName)])) {
                    throw ModuleResolutionException::nonConfigurableVariable($configName, $moduleId);
                }
            }
        }

        $moduleEnv = new Environment();

        $incomingConfig = array_map(
            fn($valueNode): AstNode => $this->slashDivision->evaluate($valueNode, $env),
            $node->configuration,
        );

        if ($incomingConfig !== []) {
            $moduleEnv->getCurrentScope()->setConfiguredVariables($incomingConfig);
            $moduleEnv->getCurrentScope()->setIncomingConfiguration($incomingConfig);
        }

        GlobalVariableSlotInitializer::initialize($moduleAst->children, $moduleEnv->getCurrentScope());

        $state->loadingFiles[$moduleId] = true;

        $extends          = ($this->extendsState)();
        $previousExtends  = $extends->enterModuleScope($moduleId);
        $previousModuleId = $state->currentModuleId;

        $state->currentModuleId = $moduleId;

        try {
            $compiledCss = ($this->compileModuleBody)($moduleAst, $moduleEnv, $syntax);
        } finally {
            $state->currentModuleId = $previousModuleId;

            $extends->leaveModuleScope($previousExtends);

            unset($state->loadingFiles[$moduleId]);
        }

        if ($namespace === '*') {
            foreach (array_keys($moduleEnv->getCurrentScope()->getVariables()) as $name) {
                if (NameNormalizer::isPrivate($name)) {
                    continue;
                }

                if ($moduleEnv->getCurrentScope()->isImportedMember($name)) {
                    continue;
                }

                $env->getCurrentScope()->setVariableLocal($name, $moduleEnv->getCurrentScope()->getVariable($name));
                $env->getCurrentScope()->markImportedMember($name);
                $env->getCurrentScope()->trackImportedVariable($name, $moduleEnv->getCurrentScope(), $name);
            }

            foreach ($moduleEnv->getCurrentScope()->getMixins() as $name => $mixin) {
                if (NameNormalizer::isPrivate($name)) {
                    continue;
                }

                if ($moduleEnv->getCurrentScope()->isImportedMember($name)) {
                    continue;
                }

                $env->getCurrentScope()->setMixin($name, $mixin);
                $env->getCurrentScope()->markImportedMember($name);
            }

            foreach ($moduleEnv->getCurrentScope()->getFunctions() as $name => $function) {
                if (NameNormalizer::isPrivate($name)) {
                    continue;
                }

                if ($moduleEnv->getCurrentScope()->isImportedMember($name)) {
                    continue;
                }

                $env->getCurrentScope()->setFunction($name, $function);
                $env->getCurrentScope()->markImportedMember($name);
            }

            $state->anonymousUseModules[$moduleId] = new LoadedModule($moduleId, $moduleEnv->getCurrentScope(), $compiledCss);

            if (isset($state->emittedUseCss[$moduleId]) || isset($state->emittedModuleCss[$moduleId])) {
                return '';
            }

            $state->emittedUseCss[$moduleId]    = true;
            $state->emittedModuleCss[$moduleId] = true;

            return $compiledCss;
        }

        if ($node->configuration === []) {
            $state->registerModule($namespace, $moduleId, $moduleEnv->getCurrentScope(), $compiledCss);
        } else {
            $state->addByNamespace($namespace, new LoadedModule($moduleId, $moduleEnv->getCurrentScope(), $compiledCss));
        }

        $env->getCurrentScope()->addModule($namespace, $moduleEnv->getCurrentScope());
        $env->getGlobalScope()->addModule($namespace, $moduleEnv->getCurrentScope());

        return '';
    }

    public function handleForward(ForwardNode $node, Environment $env): string
    {
        $path  = $node->path;
        $state = $this->state();

        if (! str_starts_with($path, 'sass:')) {
            $resolvedPath = $this->paths->resolve($path);

            if ($resolvedPath !== null) {
                $path = $resolvedPath;
            }
        }

        $resolvedConfiguration = $this->forwardConfiguration->resolve($node, $env);

        if (str_starts_with($path, 'sass:')) {
            $env->getCurrentScope()->addForwardedBuiltin(substr($path, 5), $node->prefix);
        }

        if ($this->importEvaluationDepth() > 0) {
            $resolvedConfiguration = $this->forwardConfiguration->applyImportVariables($node, $env, $resolvedConfiguration);

            $prefix = $node->prefix ?? '';

            if ($prefix === '' && $resolvedConfiguration === [] && ! $env->getCurrentScope()->isModuleRootScope()) {
                $defaultKey = $this->forwardKeys->build($path, [], $env);

                if (! isset($state->forwardedModules[$defaultKey])) {
                    $resolvedConfiguration = $env->getCurrentScope()->getVariables();
                }
            }
        }

        $forwardKey = $this->forwardKeys->build($path, $resolvedConfiguration, $env);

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

            $namespace = ModuleUrl::deriveNamespace($path);
            $moduleId  = $this->loader->load($path)->path;

            if ($node->configuration !== [] || ! $state->hasNamespace($namespace)) {
                $state->addByNamespace($namespace, new LoadedModule($moduleId, $moduleData['scope'], $moduleData['css']));
            }
        }

        $moduleData = $state->forwardedModules[$forwardKey];

        if (! ($this->importEvaluationDepth() === 0 && $state->currentModuleId === '')) {
            $this->exports->merge(
                $moduleData['scope'],
                $env->getCurrentScope(),
                $node->prefix,
                $node->visibility,
                $node->members,
                $this->importEvaluationDepth() > 0,
            );
        }

        return $forwardKey;
    }

    /**
     * @param array<string, AstNode> $configuration
     */
    public function loadModuleReference(string $path, array $configuration = []): ModuleReference
    {
        $resolvedPath = $this->paths->resolve($path) ?? $path;
        $loaded       = $this->state()->getById($resolvedPath);

        if ($loaded !== null) {
            return new ModuleReference(scope: $loaded->scope);
        }

        $state              = $this->state();
        $previousImportRoot = $state->currentImportRoot;

        $state->currentImportRoot = $resolvedPath;

        try {
            $result = $this->loadAndEvaluateModule($resolvedPath, $configuration);
        } finally {
            $state->currentImportRoot = $previousImportRoot;
        }

        $namespace = ModuleUrl::deriveNamespace($path);

        $state->registerModule($namespace, $resolvedPath, $result['scope'], $result['css']);

        return new ModuleReference(scope: $result['scope']);
    }

    /**
     * @param array<string, AstNode> $configuration
     * @param array<string, AstNode> $initialVariables
     * @return array{scope: Scope, css: string, cached?: bool}
     */
    public function loadAndEvaluateModule(
        string $path,
        array $configuration = [],
        bool $fromImport = false,
        bool $compileCss = true,
        array $initialVariables = [],
    ): array {
        $file = $fromImport ? $this->loader->load($path, true) : $this->paths->load($path);

        $this->loader->addPath(dirname($file->path));

        $state = $this->state();

        if ($fromImport && ModuleUrl::isImportOnly($file->path)) {
            $cached = $state->importedModules[$file->path] ?? null;

            if ($cached !== null) {
                return ['scope' => $cached->scope, 'css' => $cached->css, 'cached' => true];
            }
        }

        $syntax       = SyntaxDetector::detect($file->path, $file->content);
        $moduleAst    = $this->frontend->parse($file->content, $syntax)->ast;
        $moduleEnv    = new Environment();

        $moduleEnv->getCurrentScope()->markAsModuleRootScope();

        foreach ($initialVariables as $name => $value) {
            $moduleEnv->getCurrentScope()->setVariableLocal($name, $value);
        }

        if ($configuration !== []) {
            $moduleEnv->getCurrentScope()->setConfiguredVariables($configuration);
        }

        $moduleEnv->getCurrentScope()->setIncomingConfiguration(array_merge($initialVariables, $configuration));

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

            $state->currentImportRoot = $file->path;

            $previousEmittedSnapshot = $state->importEmittedSnapshot;

            $state->importEmittedSnapshot = $emittedCss;
        }

        $extends          = ($this->extendsState)();
        $importRoot       = $state->currentImportRoot;
        $hasBranchScope   = $importRoot === $file->path
            && isset($extends->moduleScopesImport[$importRoot][$file->path]);

        $previousExtends = $fromImport
            ? null
            : ($importRoot === $file->path
                ? ($hasBranchScope
                    ? $extends->enterImportModuleScope($importRoot, $file->path)
                    : null)
                : $extends->enterModuleScope($file->path));

        $previousModuleId = $state->currentModuleId;

        if (! $fromImport) {
            $state->currentModuleId = $file->path;
        }

        GlobalVariableSlotInitializer::initialize($moduleAst->children, $moduleEnv->getCurrentScope());

        try {
            $css = $compileCss ? ($this->compileModuleBody)($moduleAst, $moduleEnv, $syntax) : '';
        } finally {
            $state->currentModuleId = $previousModuleId;

            $extends->leaveModuleScope($previousExtends);

            if ($emittedCss !== null) {
                $state->importEvaluationDepth--;
                unset($state->loadingFiles[$file->path]);

                $state->restoreEmittedCssState($emittedCss);

                $state->currentImportRoot = $previousImportRoot;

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

    public function moduleCssInBranch(string $moduleId, string $branchRoot): string
    {
        $state = $this->state();

        if (isset($state->branchModuleCss[$branchRoot][$moduleId])) {
            return $state->branchModuleCss[$branchRoot][$moduleId];
        }

        if (isset($state->branchCompileFiles[$branchRoot][$moduleId])) {
            return '';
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

        $moduleEnv = new Environment();

        $moduleEnv->getCurrentScope()->markAsModuleRootScope();

        $extends            = ($this->extendsState)();
        $previousImportRoot = $state->currentImportRoot;
        $previousModuleId   = $state->currentModuleId;
        $previousExtends    = $extends->enterImportModuleScope($branchRoot, $moduleId);

        $state->currentImportRoot = $branchRoot;
        $state->currentModuleId   = $moduleId;

        try {
            $css = ($this->compileModuleBody)($ast, $moduleEnv, $syntax);
        } finally {
            $state->branchSessionDepth--;
            $state->currentImportRoot = $previousImportRoot;
            $state->currentModuleId   = $previousModuleId;

            $extends->leaveModuleScope($previousExtends);
        }

        return $state->branchModuleCss[$branchRoot][$moduleId] = $css;
    }

    /**
     * @param callable(array<int, AstNode>): string $compileChildren
     */
    public function inlineImportedFile(string $path, callable $compileChildren): ?string
    {
        $file = $this->loader->load($path, true);

        $this->loader->addPath(dirname($file->path));

        $resolvedPath = $file->path;
        $syntax       = SyntaxDetector::detect($resolvedPath, $file->content);

        if ($syntax === Syntax::CSS) {
            return null;
        }

        $state = $this->state();

        if (isset($state->loadingFiles[$resolvedPath])) {
            throw ModuleResolutionException::circularDependency($resolvedPath);
        }

        $ast = $this->frontend->parse($file->content, $syntax)->ast;

        $state->loadingFiles[$resolvedPath] = true;
        $state->importEvaluationDepth++;

        try {
            return $compileChildren($ast->children);
        } finally {
            $state->importEvaluationDepth--;

            unset($state->loadingFiles[$resolvedPath]);
        }
    }

    public function importEvaluationDepth(): int
    {
        return $this->state()->importEvaluationDepth;
    }

    private function findLoadedByPath(string $path): ?LoadedModule
    {
        try {
            $moduleId = $this->loader->load($path)->path;
        } catch (Throwable) {
            return null;
        }

        return $this->state()->getById($moduleId);
    }

    private function parseModuleAst(string $path, string $source, Syntax $syntax): RootNode
    {
        $prefetched = $this->state()->prefetchedAst($path);

        if ($prefetched instanceof RootNode) {
            return $prefetched;
        }

        return $this->frontend->parse($source, $syntax)->ast;
    }

}
