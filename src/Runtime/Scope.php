<?php

declare(strict_types=1);

namespace Bugo\SCSS\Runtime;

use Bugo\SCSS\Exceptions\CannotModifyBuiltInVariableException;
use Bugo\SCSS\Exceptions\ModuleResolutionException;
use Bugo\SCSS\Exceptions\UndefinedSymbolException;
use Bugo\SCSS\Nodes\ArgumentNode;
use Bugo\SCSS\Nodes\AstNode;
use Bugo\SCSS\SourceMap\SourceMapOrigin;
use Bugo\SCSS\Utils\NameNormalizer;
use Bugo\SCSS\Values\SassValue;

use function array_combine;
use function array_key_exists;
use function array_keys;
use function array_map;
use function array_replace;

final class Scope
{
    private readonly VariableRegistry $variables;

    private ?RuleExecutionState $ruleExecutionState = null;

    private ?ContentBlock $contentBlock = null;

    private ?Scope $moduleGlobalTarget = null;

    /** @var array<string, CallableDefinitionMap> */
    private array $callables = [];

    /**
     * @var array<string, array<string, ImportedCallable<CallableDefinition|BuiltinFunctionBinding|BuiltinMixinBinding>>>
     */
    private array $callableImports = [];

    /** @var array<string, Scope> */
    private array $modules = [];

    /** @var list<ForwardedBuiltinModule> */
    private array $forwardedBuiltins = [];

    /** @var array<string, array<string, true>> */
    private array $importedMembers = [];

    /** @var array<string, true> */
    private array $definedFunctionNames = [];

    /** @var array<string, ImportedVariable> */
    private array $importedVariables = [];

    /** @var array<string, array<string, array{scope: Scope, name: string}>> */
    private array $forwardedMembers = [];

    /** @var array<string, VariableEntry> */
    private array $incomingConfiguration = [];

    /** @var array<string, VariableEntry> */
    private array $configuredVariables = [];

    private ?Scope $globalScope = null;

    private bool $insideCssFunctionBody = false;

    private bool $flowControlScope = false;

    private bool $callableBody = false;

    private bool $moduleRootScope = false;

    private bool $builtinModuleScope = false;

    public function __construct(
        private readonly ?Scope $parent = null,
        private readonly ?Scope $importingScope = null,
        private readonly ?string $callableDirectory = null,
    ) {
        $this->variables = new VariableRegistry();
    }

    public function getParent(): ?Scope
    {
        return $this->parent;
    }

    /** An empty directory uses the loader's default search paths. */
    public function callableDirectory(): ?string
    {
        return $this->callableDirectory ?? $this->parent?->callableDirectory();
    }

    public function ruleExecutionState(): RuleExecutionState
    {
        return $this->ruleExecutionState ??= new RuleExecutionState(
            $this->parent?->ruleExecutionState(),
        );
    }

    public function contentBlock(): ?ContentBlock
    {
        return $this->contentBlock ?? $this->parent?->contentBlock();
    }

    public function setContentBlock(ContentBlock $contentBlock): void
    {
        $this->contentBlock = $contentBlock;
    }

    public function moduleGlobalTarget(): ?Scope
    {
        return $this->moduleGlobalTarget ?? $this->parent?->moduleGlobalTarget();
    }

    public function setModuleGlobalTarget(Scope $target): void
    {
        $this->moduleGlobalTarget = $target;
    }

    public function setInsideCssFunctionBody(bool $flag): void
    {
        $this->insideCssFunctionBody = $flag;
    }

    public function isInsideCssFunctionBody(): bool
    {
        return $this->insideCssFunctionBody;
    }

    public function markAsFlowControlScope(): void
    {
        $this->flowControlScope = true;
    }

    public function markAsCallableBody(): void
    {
        $this->callableBody = true;
    }

    public function isFlowControlScope(): bool
    {
        return $this->flowControlScope;
    }

    public function markAsModuleRootScope(): void
    {
        $this->moduleRootScope = true;
    }

    public function isModuleRootScope(): bool
    {
        return $this->moduleRootScope;
    }

    public function markAsBuiltinModuleScope(): void
    {
        $this->builtinModuleScope = true;
    }

    public function isBuiltinModuleScope(): bool
    {
        return $this->builtinModuleScope;
    }

    /** @param array<string, VariableEntry> $configuration */
    public function setIncomingConfiguration(array $configuration): void
    {
        $this->incomingConfiguration = $configuration;
    }

    /** @return array<string, VariableEntry> */
    public function getIncomingConfiguration(): array
    {
        return $this->incomingConfiguration;
    }

    /** @param array<string, VariableEntry> $configured */
    public function setConfiguredVariables(array $configured): void
    {
        $this->configuredVariables = array_combine(
            array_map($this->normalizeName(...), array_keys($configured)),
            $configured,
        );
    }

    public function getConfiguredVariableDefault(string $name): ?VariableEntry
    {
        $normalized = $this->normalizeName($name);
        $scope      = $this;

        do {
            $value = $scope->configuredVariables[$normalized] ?? null;

            if ($value !== null) {
                return $value->isNull() ? null : $value;
            }

            $scope = $scope->parent;
        } while ($scope !== null);

        return null;
    }

    /** @return array<string, VariableEntry> */
    public function getConfiguredVariables(): array
    {
        return $this->configuredVariables;
    }

    public function getGlobalScope(): Scope
    {
        if ($this->globalScope !== null) {
            return $this->globalScope;
        }

        $current = $this;

        while ($current->parent !== null) {
            $current = $current->parent;
        }

        return $this->globalScope = $current;
    }

    public function setVariable(
        string $name,
        SassValue $value,
        bool $global = false,
        bool $default = false,
        int $line = 1,
        ?SourceMapOrigin $valuePosition = null,
    ): void {
        $name   = $this->normalizeName($name);
        $target = $global ? $this->getGlobalScope() : $this;

        $target->assign($name, $value, $default, $line, $valuePosition, writeThrough: false);
    }

    public function setVariableLocal(
        string $name,
        SassValue $value,
        bool $default = false,
        int $line = 1,
        ?SourceMapOrigin $valuePosition = null,
    ): void {
        $this->assign(
            $this->normalizeName($name),
            $value,
            $default,
            $line,
            $valuePosition,
            true,
        );
    }

    public function getVariable(string $name): SassValue
    {
        return $this->findVariableEntry($name)->value
            ?? throw UndefinedSymbolException::variable($this->normalizeName($name));
    }

    public function setVariableExpression(
        string $name,
        AstNode $expression,
        bool $default = false,
        int $line = 1,
    ): void {
        $name = $this->normalizeName($name);

        if ($default) {
            if ($this->hasNonNullVariableNormalized($name)) {
                return;
            }

            $configured = $this->getConfiguredVariableDefault($name);

            if ($configured !== null) {
                $this->variables->set(
                    $name,
                    $configured->value,
                    $line,
                    $configured->valuePosition,
                );

                return;
            }
        }

        $this->variables->setExpression($name, $expression, $line);
    }

    public function hasNonNullVariable(string $name): bool
    {
        return $this->hasNonNullVariableNormalized($this->normalizeName($name));
    }

    public function findVariableBinding(
        string $name,
        ?Scope $evaluationRoot = null,
    ): VariableEntry|RawVariableBinding|null {
        $normalized = $this->normalizeName($name);
        $scope      = $this->findScopeForVariable($normalized);

        if ($evaluationRoot !== null && $evaluationRoot->importingScope !== null) {
            $usesGlobal = $scope === null || $scope === $this->getGlobalScope();

            if ($usesGlobal) {
                $legacy = $this->legacyGlobalScope($name, $evaluationRoot);

                return $legacy?->variables->findBinding($normalized)
                    ?? $scope?->variableBinding($normalized);
            }
        }

        return $scope?->variableBinding($normalized);
    }

    public function legacyGlobalScope(string $name, Scope $evaluationRoot): ?Scope
    {
        $global = $this->getGlobalScope();

        // Legacy imports share globals with the importer, while @use bindings stay lexical.
        return $evaluationRoot->importsFrom($global)
            && $global->starImport($this->normalizeName($name)) === null
            ? $evaluationRoot
            : null;
    }

    public function findVariableEntry(string $name): ?VariableEntry
    {
        $normalized = $this->normalizeName($name);
        $scope      = $this->findScopeForVariable($normalized);

        if ($scope === null) {
            return null;
        }

        $origin = $scope->starImport($normalized)?->resolve($normalized);

        return $origin !== null
            ? $origin->scope->moduleVariableEntry($origin->name)
            : $scope->variables->get($normalized);
    }

    /**
     * @return array<string, SassValue>
     */
    public function getVariables(): array
    {
        return array_map(
            static fn(VariableEntry $entry): SassValue => $entry->value,
            $this->getVariableEntries(),
        );
    }

    /** @return array<string, VariableEntry> */
    public function getVariableEntries(): array
    {
        $variables = $this->variables->all();

        foreach ($this->importedVariables as $name => $import) {
            if ($import->isStarUse && ! $import->isAmbiguous) {
                $entry = $import->scope->moduleVariableEntry($import->name);

                if ($entry !== null) {
                    $variables[$name] = $entry;
                }
            }
        }

        return $variables;
    }

    public function initializeGlobalVariableSlot(string $name): void
    {
        $this->variables->initializeGlobalSlot($this->normalizeName($name));
    }

    /** @return array{scope: Scope, name: string}|null */
    public function findModuleVariableAssignmentTarget(string $name): ?array
    {
        $name = $this->normalizeName($name);

        if (
            $this->variables->has($name)
            && isset($this->importedVariables[$name])
            && ! $this->isImportedMemberNormalized($name, ModuleMemberKind::Variable)
        ) {
            return ['scope' => $this, 'name' => $name];
        }

        $origin = $this->forwardedMembers[ModuleMemberKind::Variable->value][$name] ?? null;

        if ($origin !== null) {
            return $origin['scope']->findModuleVariableAssignmentTarget($origin['name']);
        }

        return $this->variables->has($name)
        && $this->isExportedMember($name, ModuleMemberKind::Variable)
            ? ['scope' => $this, 'name' => $name]
            : null;
    }

    public function findModuleVariableEntry(string $name): ?VariableEntry
    {
        return $this->moduleVariableEntry($this->normalizeName($name));
    }

    /** @return array{scope: Scope, name: string}|null */
    public function findModuleVariableOrigin(string $name): ?array
    {
        $name = $this->normalizeName($name);

        if (NameNormalizer::isPrivate($name)) {
            return null;
        }

        $hasLocal = ! $this->isImportedMemberNormalized($name, ModuleMemberKind::Variable)
            && $this->variables->has($name);

        if ($hasLocal && isset($this->importedVariables[$name])) {
            return ['scope' => $this, 'name' => $name];
        }

        $origin = $this->forwardedMembers[ModuleMemberKind::Variable->value][$name] ?? null;

        $forwarded = $origin !== null
            ? $origin['scope']->findModuleVariableOrigin($origin['name'])
            : null;

        return $forwarded ?? ($hasLocal ? ['scope' => $this, 'name' => $name] : null);
    }

    /** @return array<string, array{scope: Scope, name: string}> */
    public function getModuleVariableOrigins(): array
    {
        $origins   = [];
        $forwarded = $this->forwardedMembers[ModuleMemberKind::Variable->value] ?? [];

        foreach ($forwarded as $name => $_origin) {
            $origin = $this->findModuleVariableOrigin($name);

            if ($origin !== null) {
                $origins[$name] = $origin;
            }
        }

        foreach ($this->variables->names() as $name) {
            if (! isset($origins[$name]) && $this->isExportedMember(
                $name,
                ModuleMemberKind::Variable,
            )) {
                $origins[$name] = ['scope' => $this, 'name' => $name];
            }
        }

        return $origins;
    }

    /** @return array<string, SassValue> */
    public function getModuleVariables(): array
    {
        $variables = [];
        $forwarded = $this->forwardedMembers[ModuleMemberKind::Variable->value] ?? [];

        foreach ($forwarded as $name => $_origin) {
            $entry = $this->moduleVariableEntry($name);

            if ($entry !== null) {
                $variables[$name] = $entry->value;
            }
        }

        foreach ($this->variables->all() as $name => $entry) {
            if ($this->isExportedMember($name, ModuleMemberKind::Variable)) {
                $variables[$name] = $entry->value;
            }
        }

        return $variables;
    }

    public function findModuleFunction(string $name): ?CallableDefinition
    {
        return $this->findModuleCallable($name, ModuleMemberKind::Function);
    }

    /** @return array<string, CallableDefinition> */
    public function getModuleFunctions(): array
    {
        return $this->moduleCallables(ModuleMemberKind::Function);
    }

    public function findModuleMixin(string $name): ?CallableDefinition
    {
        return $this->findModuleCallable($name, ModuleMemberKind::Mixin);
    }

    /** @return array<string, CallableDefinition> */
    public function getModuleMixins(): array
    {
        return $this->moduleCallables(ModuleMemberKind::Mixin);
    }

    public function hasVariable(string $name): bool
    {
        return $this->hasVariableNormalized($this->normalizeName($name));
    }

    public function hasVariableSlot(string $name): bool
    {
        return $this->findScopeForVariable($this->normalizeName($name)) !== null;
    }

    public function findVariableDefinition(string $name): ?VariableDefinition
    {
        return $this->findVariableDefinitionNormalized($this->normalizeName($name));
    }

    public function setMixin(
        string $name,
        CallableDefinition $definition,
        bool $global = false,
    ): void {
        $this->setCallable($name, $definition, ModuleMemberKind::Mixin, $global);
    }

    /**
     * @param array<int, ArgumentNode> $arguments
     * @param array<int, AstNode> $body
     */
    public function defineMixin(
        string $name,
        array $arguments,
        array $body,
        bool $global = false,
        ?Scope $closureScope = null,
        int $line = 1,
        ?string $importDirectory = null,
    ): void {
        $this->setMixin(
            $name,
            new CallableDefinition(
                $arguments,
                $body,
                $closureScope ?? $this,
                $line,
                $importDirectory,
            ),
            $global,
        );
    }

    public function getMixin(string $name): CallableDefinition
    {
        $definition = $this->findMixin($name);

        if ($definition === null) {
            throw UndefinedSymbolException::mixin($this->normalizeName($name));
        }

        return $definition->definition;
    }

    public function hasMixin(string $name): bool
    {
        return $this->findMixin($name) !== null;
    }

    public function findMixin(string $name): ?ScopedCallableDefinition
    {
        return $this->findCallable($this->normalizeName($name), ModuleMemberKind::Mixin);
    }

    /** @return array<string, CallableDefinition> */
    public function getMixins(): array
    {
        return $this->mergeCallables(ModuleMemberKind::Mixin);
    }

    public function setFunction(
        string $name,
        CallableDefinition $definition,
        bool $global = false,
    ): void {
        $this->setCallable($name, $definition, ModuleMemberKind::Function, $global);
    }

    /**
     * @param array<int, ArgumentNode> $arguments
     * @param array<int, AstNode> $body
     */
    public function defineFunction(
        string $name,
        array $arguments,
        array $body,
        bool $global = false,
        ?Scope $closureScope = null,
        int $line = 1,
        ?string $importDirectory = null,
    ): void {
        $this->setFunction(
            $name,
            new CallableDefinition(
                $arguments,
                $body,
                $closureScope ?? $this,
                $line,
                $importDirectory,
            ),
            $global,
        );
    }

    public function getFunction(string $name): CallableDefinition
    {
        $definition = $this->findFunction($name);

        if ($definition === null) {
            throw UndefinedSymbolException::function($this->normalizeName($name));
        }

        return $definition->definition;
    }

    public function hasFunction(string $name): bool
    {
        return $this->findFunction($name) !== null;
    }

    public function findFunction(string $name): ?ScopedCallableDefinition
    {
        return $this->findCallable($this->normalizeName($name), ModuleMemberKind::Function);
    }

    /** @return array<string, CallableDefinition> */
    public function getFunctions(): array
    {
        return $this->mergeCallables(ModuleMemberKind::Function);
    }

    public function importModuleFunction(
        string $name,
        CallableDefinition|BuiltinFunctionBinding $function,
    ): void {
        $this->importCallable($name, $function, ModuleMemberKind::Function, starUse: true);
    }

    public function importBuiltinFunction(string $name, BuiltinFunctionBinding $binding): void
    {
        $this->importCallable($name, $binding, ModuleMemberKind::Function, starUse: false);
    }

    public function findImportedBuiltinFunction(string $name): ?BuiltinFunctionBinding
    {
        $function = $this->findImportedCallable($name, ModuleMemberKind::Function);

        return $function instanceof BuiltinFunctionBinding ? $function : null;
    }

    public function importBuiltinMixin(string $name, BuiltinMixinBinding $binding): void
    {
        $this->importCallable($name, $binding, ModuleMemberKind::Mixin, starUse: false);
    }

    public function importModuleMixin(
        string $name,
        CallableDefinition|BuiltinMixinBinding $mixin,
    ): void {
        $this->importCallable($name, $mixin, ModuleMemberKind::Mixin, starUse: true);
    }

    public function findImportedBuiltinMixin(string $name): ?BuiltinMixinBinding
    {
        $mixin = $this->findImportedCallable($name, ModuleMemberKind::Mixin);

        return $mixin instanceof BuiltinMixinBinding ? $mixin : null;
    }

    public function captureCallableImports(Scope $target): Scope
    {
        $imports = $this->collectCallableImports();

        if ($imports === []) {
            return $target;
        }

        $scope = new self($target);
        $scope->callableImports = $imports;

        foreach ($imports[ModuleMemberKind::Function->value] ?? [] as $name => $import) {
            if ($import->callable instanceof CallableDefinition) {
                $scope->getGlobalScope()->definedFunctionNames[$name] = true;
            }
        }

        return $scope;
    }

    public function addModule(string $namespace, Scope $moduleScope): void
    {
        $this->modules[$namespace] = $moduleScope;
    }

    public function hasModuleLocal(string $namespace): bool
    {
        return array_key_exists($namespace, $this->modules);
    }

    public function getModule(string $namespace): ?Scope
    {
        return $this->modules[$namespace] ?? $this->parent?->getModule($namespace);
    }

    public function addForwardedBuiltin(ForwardedBuiltinModule $module): void
    {
        $this->forwardedBuiltins[] = $module;
    }

    /** @return list<ForwardedBuiltinModule> */
    public function getForwardedBuiltins(): array
    {
        return $this->forwardedBuiltins;
    }

    public function hasForwardedFunctionSources(): bool
    {
        return isset($this->forwardedMembers[ModuleMemberKind::Function->value])
            || $this->forwardedBuiltins !== [];
    }

    public function markImportedMember(string $name, ModuleMemberKind $kind): void
    {
        $this->importedMembers[$kind->value][NameNormalizer::normalize($name)] = true;
    }

    public function isImportedMember(string $name, ModuleMemberKind $kind): bool
    {
        return $this->isImportedMemberNormalized(NameNormalizer::normalize($name), $kind);
    }

    public function trackImportedVariable(
        string $name,
        Scope $originScope,
        string $originName,
    ): void {
        $name = NameNormalizer::normalize($name);

        ($this->importedVariables[$name] ?? null)?->resolve($name);

        $this->importedVariables[$name] = new ImportedVariable(
            $originScope,
            $originName,
            false,
        );
    }

    /** @return array{scope: Scope, name: string}|null */
    public function findLegacyImportedVariableOrigin(string $name): ?array
    {
        $normalized = NameNormalizer::normalize($name);
        $scope      = $this;

        do {
            $origin = $scope->importedVariables[$normalized] ?? null;

            if ($origin !== null) {
                if ($origin->isStarUse) {
                    return null;
                }

                $origin->resolve($normalized);

                return ['scope' => $origin->scope, 'name' => $origin->name];
            }

            $scope = $scope->parent;
        } while ($scope !== null);

        return null;
    }

    public function importModuleVariable(string $name, Scope $scope, string $originName): void
    {
        $name       = $this->normalizeName($name);
        $originName = $this->normalizeName($originName);

        $this->variables->discardGlobalSlot($name);

        if ($this->variables->has($name)) {
            throw ModuleResolutionException::importedVariableConflict($name);
        }

        $this->importedVariables[$name] = isset($this->importedVariables[$name])
            ? $this->importedVariables[$name]->withStarUse($scope, $originName)
            : new ImportedVariable($scope, $originName, true);
    }

    public function trackForwardedVariable(
        string $name,
        Scope $originScope,
        string $originName,
    ): void {
        $this->trackForwarded($name, $originScope, $originName, ModuleMemberKind::Variable);
    }

    public function findForwardedFunction(string $name): ?CallableDefinition
    {
        $name = $this->normalizeName($name);

        return $this->forwardedCallable($name, ModuleMemberKind::Function);
    }

    public function trackForwardedFunction(
        string $name,
        Scope $originScope,
        string $originName,
    ): void {
        $this->trackForwarded($name, $originScope, $originName, ModuleMemberKind::Function);
    }

    public function trackForwardedMixin(
        string $name,
        Scope $originScope,
        string $originName,
    ): void {
        $this->trackForwarded($name, $originScope, $originName, ModuleMemberKind::Mixin);
    }

    public function findForwardedMixin(string $name): ?CallableDefinition
    {
        return $this->forwardedCallable($this->normalizeName($name), ModuleMemberKind::Mixin);
    }

    /** @return array{scope: Scope, name: string}|null */
    public function findForwardedVariableOrigin(string $name): ?array
    {
        $name = $this->normalizeName($name);

        return $this->forwardedMembers[ModuleMemberKind::Variable->value][$name] ?? null;
    }

    /** Returns the import only when it was made with `@use ... as *`. */
    private function starImport(string $name): ?ImportedVariable
    {
        $import = $this->importedVariables[$name] ?? null;

        return $import?->isStarUse === true ? $import : null;
    }

    private function setCallable(
        string $name,
        CallableDefinition $definition,
        ModuleMemberKind $kind,
        bool $global,
    ): void {
        $name = $this->normalizeName($name);

        if ($kind === ModuleMemberKind::Function) {
            $this->getGlobalScope()->definedFunctionNames[$name] = true;
        }

        $target = $global ? $this->getGlobalScope() : $this;

        $definitions = $target->callables[$kind->value] ??= new CallableDefinitionMap();
        $definitions->set($name, $definition);

        unset($target->importedMembers[$kind->value][$name]);
    }

    private function findCallable(
        string $name,
        ModuleMemberKind $kind,
    ): ?ScopedCallableDefinition {
        $global = $kind === ModuleMemberKind::Function ? $this->getGlobalScope() : null;

        if ($global !== null && ! isset($global->definedFunctionNames[$name])) {
            return $global->importingScope?->findCallable($name, $kind);
        }

        // Definitions in any lexical scope take precedence over imports.
        for ($scope = $this; $scope !== null; $scope = $scope->parent) {
            $definition = ($scope->callables[$kind->value] ?? null)?->get($name);

            if ($definition !== null) {
                return new ScopedCallableDefinition($definition, $scope);
            }
        }

        $scope = $this->findScopeForCallableImport($name, $kind);

        if ($scope !== null) {
            $callable = $scope->callableImports[$kind->value][$name]->resolve($name, $kind);

            return $callable instanceof CallableDefinition
                ? new ScopedCallableDefinition($callable, $scope)
                : null;
        }

        $global ??= $this->getGlobalScope();

        return $global->importingScope?->findCallable($name, $kind);
    }

    private function importCallable(
        string $name,
        CallableDefinition|BuiltinFunctionBinding|BuiltinMixinBinding $callable,
        ModuleMemberKind $kind,
        bool $starUse,
    ): void {
        $name = $this->normalizeName($name);

        if ($kind === ModuleMemberKind::Function && $callable instanceof CallableDefinition) {
            $this->getGlobalScope()->definedFunctionNames[$name] = true;
        }

        $existing = $starUse ? ($this->callableImports[$kind->value][$name] ?? null) : null;

        $this->callableImports[$kind->value][$name] = $existing?->withStarUse($callable)
            ?? new ImportedCallable($callable, $starUse);
    }

    private function findScopeForCallableImport(string $name, ModuleMemberKind $kind): ?Scope
    {
        for ($scope = $this; $scope !== null; $scope = $scope->parent) {
            if (isset($scope->callableImports[$kind->value][$name])) {
                return $scope;
            }
        }

        return null;
    }

    private function findImportedCallable(
        string $name,
        ModuleMemberKind $kind,
    ): CallableDefinition|BuiltinFunctionBinding|BuiltinMixinBinding|null {
        $name  = $this->normalizeName($name);
        $scope = $this->findScopeForCallableImport($name, $kind);

        return $scope?->callableImports[$kind->value][$name]->resolve($name, $kind);
    }

    private function trackForwarded(
        string $name,
        Scope $originScope,
        string $originName,
        ModuleMemberKind $kind,
    ): void {
        $this->forwardedMembers[$kind->value][$this->normalizeName($name)] = [
            'scope' => $originScope,
            'name'  => $originName,
        ];
    }

    private function findModuleCallable(
        string $name,
        ModuleMemberKind $kind,
    ): ?CallableDefinition {
        $name = $this->normalizeName($name);

        if (NameNormalizer::isPrivate($name)) {
            return null;
        }

        $definition = ($this->callables[$kind->value] ?? null)?->get($name);

        if ($definition !== null && ! $this->isImportedMemberNormalized($name, $kind)) {
            return $definition;
        }

        return $this->forwardedCallable($name, $kind);
    }

    private function forwardedCallable(
        string $name,
        ModuleMemberKind $kind,
    ): ?CallableDefinition {
        $origin = $this->forwardedMembers[$kind->value][$name] ?? null;

        return $origin !== null
            ? $origin['scope']->findModuleCallable($origin['name'], $kind)
            : null;
    }

    /** @return array<string, CallableDefinition> */
    private function mergeCallables(ModuleMemberKind $kind): array
    {
        $result = [];

        foreach ($this->callables[$kind->value] ?? [] as $name => $definition) {
            $result[$name] = $definition;
        }

        foreach ($this->callableImports[$kind->value] ?? [] as $name => $import) {
            if (
                ! isset($result[$name])
                && ! $import->isAmbiguous
                && $import->callable instanceof CallableDefinition
            ) {
                $result[$name] = $import->callable;
            }
        }

        return $result;
    }

    private function isExportedMember(string $name, ModuleMemberKind $kind): bool
    {
        return ! NameNormalizer::isPrivate($name)
            && ! $this->isImportedMemberNormalized($name, $kind);
    }

    private function isImportedMemberNormalized(string $name, ModuleMemberKind $kind): bool
    {
        if (isset($this->importedMembers[$kind->value][$name])) {
            return true;
        }

        if ($kind === ModuleMemberKind::Variable) {
            return $this->starImport($name) !== null;
        }

        return isset($this->callableImports[$kind->value][$name])
            && ($this->callables[$kind->value] ?? null)?->get($name) === null;
    }

    private function moduleVariableEntry(string $name): ?VariableEntry
    {
        if (NameNormalizer::isPrivate($name)) {
            return null;
        }

        $entry = $this->isImportedMemberNormalized($name, ModuleMemberKind::Variable)
            ? null
            : $this->variables->find($name);

        if ($entry !== null) {
            return $entry;
        }

        $origin = $this->forwardedMembers[ModuleMemberKind::Variable->value][$name] ?? null;

        return $origin !== null
            ? $origin['scope']->moduleVariableEntry($this->normalizeName($origin['name']))
            : null;
    }

    /** @return array<string, CallableDefinition> */
    private function moduleCallables(ModuleMemberKind $kind): array
    {
        $definitions = [];

        foreach ($this->forwardedMembers[$kind->value] ?? [] as $name => $origin) {
            if (NameNormalizer::isPrivate($name)) {
                continue;
            }

            $definition = $origin['scope']->findModuleCallable($origin['name'], $kind);

            if ($definition !== null) {
                $definitions[$name] = $definition;
            }
        }

        foreach ($this->callables[$kind->value] ?? [] as $name => $definition) {
            if ($this->isExportedMember($name, $kind)) {
                $definitions[$name] = $definition;
            }
        }

        return $definitions;
    }

    private function isWriteThroughTarget(Scope $target): bool
    {
        if ($target === $this->getGlobalScope()) {
            return $this->flowControlScope && $this->isSemiGlobalPath($target);
        }

        $scope = $this;

        while ($scope !== null && $scope !== $target) {
            if ($scope->callableBody) {
                return false;
            }

            $scope = $scope->parent;
        }

        return true;
    }

    private function isSemiGlobalPath(Scope $target): bool
    {
        $scope = $this->parent;

        while ($scope !== null && $scope !== $target) {
            if (! $scope->flowControlScope) {
                return false;
            }

            $scope = $scope->parent;
        }

        return $scope === $target;
    }

    private function findScopeForVariable(string $name): ?Scope
    {
        $scope = $this;

        do {
            if ($scope->variables->has($name) || $scope->starImport($name) !== null) {
                return $scope;
            }

            $scope = $scope->parent;
        } while ($scope !== null);

        return null;
    }

    private function importsFrom(Scope $global): bool
    {
        for ($scope = $this->importingScope; $scope !== null; $scope = $scope->importingScope) {
            if ($scope === $global) {
                return true;
            }
        }

        return false;
    }

    private function hasNonNullVariableNormalized(string $name): bool
    {
        return $this->findScopeForVariable($name)?->variableBinding($name)?->isNull() === false;
    }

    private function hasVariableNormalized(string $name): bool
    {
        $scope = $this->findScopeForVariable($name);
        $scope?->starImport($name)?->resolve($name);

        return $scope !== null;
    }

    private function findVariableDefinitionNormalized(string $name): ?VariableDefinition
    {
        $scope   = $this->findScopeForVariable($name);
        $binding = $scope?->variableBinding($name);

        return $scope !== null && $binding !== null
            ? new VariableDefinition($scope, $binding->line())
            : null;
    }

    /**
     * @return array<string, array<string, ImportedCallable<CallableDefinition|BuiltinFunctionBinding|BuiltinMixinBinding>>>
     */
    private function collectCallableImports(): array
    {
        $imports = $this->parent?->collectCallableImports() ?? [];

        foreach ($this->callableImports as $kind => $local) {
            $imports[$kind] = array_replace($imports[$kind] ?? [], $local);
        }

        return $imports;
    }

    /**
     * With $writeThrough the value goes to an enclosing scope that already owns the variable,
     * when the scope kinds allow it.
     */
    private function assign(
        string $name,
        SassValue $value,
        bool $default,
        int $line,
        ?SourceMapOrigin $valuePosition,
        bool $writeThrough,
    ): void {
        if ($this->assignImportedVariable($name, $value, $default, $line, $valuePosition)) {
            return;
        }

        if ($default) {
            if ($this->hasNonNullVariableNormalized($name)) {
                return;
            }

            $configured = $this->getConfiguredVariableDefault($name);

            if ($configured !== null) {
                $value         = $configured->value;
                $valuePosition = $configured->valuePosition;
            }
        }

        $existingScope = $writeThrough ? $this->findScopeForVariable($name) : null;

        if (
            $existingScope !== null
            && $existingScope !== $this
            && $existingScope->starImport($name) === null
            && $this->isWriteThroughTarget($existingScope)
        ) {
            $existingScope->setVariableLocal($name, $value, false, $line, $valuePosition);

            return;
        }

        $this->variables->set($name, $value, $line, $valuePosition);
    }

    private function variableBinding(string $name): VariableEntry|RawVariableBinding|null
    {
        $origin = $this->starImport($name)?->resolve($name);

        return $origin !== null
            ? $origin->scope->moduleVariableEntry($origin->name)
            : $this->variables->getBinding($name);
    }

    private function assignImportedVariable(
        string $name,
        SassValue $value,
        bool $default,
        int $line,
        ?SourceMapOrigin $valuePosition,
    ): bool {
        $origin = $this->starImport($name)?->resolve($name);

        if ($origin === null) {
            return false;
        }

        $entry = $origin->scope->moduleVariableEntry($origin->name);

        if ($default && $entry !== null && ! $entry->isNull()) {
            return true;
        }

        $target = $origin->scope->findModuleVariableAssignmentTarget($origin->name)
            ?? ['scope' => $origin->scope, 'name' => $origin->name];

        if ($target['scope']->isBuiltinModuleScope()) {
            throw new CannotModifyBuiltInVariableException();
        }

        $target['scope']->setVariableLocal(
            $target['name'],
            $value,
            $default,
            $line,
            $valuePosition,
        );

        return true;
    }

    private function normalizeName(string $name): string
    {
        return NameNormalizer::normalize($name);
    }
}
