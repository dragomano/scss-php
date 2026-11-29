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

use function array_key_exists;
use function array_map;
use function array_replace;

final class Scope
{
    private readonly VariableRegistry $variables;

    private ?RuleExecutionState $ruleExecutionState = null;

    private ?ContentBlock $contentBlock = null;

    private ?Scope $moduleGlobalTarget = null;

    private ?CallableDefinitionMap $mixins = null;

    private ?CallableDefinitionMap $functions = null;

    /** @var array<string, ImportedCallable<CallableDefinition|BuiltinFunctionBinding>> */
    private array $functionImports = [];

    /** @var array<string, ImportedCallable<CallableDefinition|BuiltinMixinBinding>> */
    private array $mixinImports = [];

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

    /** @var array<string, array{scope: Scope, name: string}> */
    private array $forwardedVariables = [];

    /** @var array<string, array{scope: Scope, name: string}> */
    private array $forwardedFunctions = [];

    /** @var array<string, array{scope: Scope, name: string}> */
    private array $forwardedMixins = [];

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
        $normalized = [];

        foreach ($configured as $name => $value) {
            $normalized[$this->normalizeName($name)] = $value;
        }

        $this->configuredVariables = $normalized;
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
        $name = $this->normalizeName($name);

        if ($global) {
            $this->getGlobalScope()->setVariableForce(
                $name,
                $value,
                $default,
                $line,
                $valuePosition,
            );

            return;
        }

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

        $this->variables->set($name, $value, $line, $valuePosition);
    }

    public function setVariableLocal(
        string $name,
        SassValue $value,
        bool $default = false,
        int $line = 1,
        ?SourceMapOrigin $valuePosition = null,
    ): void {
        $name = $this->normalizeName($name);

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

        $existingScope = $this->findScopeForVariable($name);

        if ($existingScope !== null
            && $existingScope !== $this
            && ! ($existingScope->importedVariables[$name]->isStarUse ?? false)
            && $this->isWriteThroughTarget($existingScope)
        ) {
            $existingScope->setVariableLocal($name, $value, false, $line, $valuePosition);

            return;
        }

        $this->variables->set($name, $value, $line, $valuePosition);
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

    public function findVariableBinding(string $name): VariableEntry|RawVariableBinding|null
    {
        $normalized = $this->normalizeName($name);
        $scope      = $this->findScopeForVariable($normalized);

        return $scope?->variableBinding($normalized);
    }

    public function findVariableEntry(string $name): ?VariableEntry
    {
        $normalized = $this->normalizeName($name);
        $scope      = $this->findScopeForVariable($normalized);

        if ($scope === null) {
            return null;
        }

        $import = $scope->importedVariables[$normalized] ?? null;

        if ($import !== null && $import->isStarUse) {
            $origin = $import->resolve($normalized);

            return $origin->scope->moduleVariableEntry($origin->name);
        }

        return $scope->variables->get($normalized);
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

        $origin = $this->forwardedVariables[$name] ?? null;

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

        $origin = $this->forwardedVariables[$name] ?? null;

        $forwarded = $origin !== null
            ? $origin['scope']->findModuleVariableOrigin($origin['name'])
            : null;

        return $forwarded ?? ($hasLocal ? ['scope' => $this, 'name' => $name] : null);
    }

    /** @return array<string, array{scope: Scope, name: string}> */
    public function getModuleVariableOrigins(): array
    {
        $origins = [];

        foreach ($this->forwardedVariables as $name => $_origin) {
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

        foreach ($this->forwardedVariables as $name => $_origin) {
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
        $name = $this->normalizeName($name);

        if (NameNormalizer::isPrivate($name)) {
            return null;
        }

        $definition = $this->functions?->get($name);

        if (
            $definition !== null
            && ! $this->isImportedMemberNormalized($name, ModuleMemberKind::Function)
        ) {
            return $definition;
        }

        $origin = $this->forwardedFunctions[$name] ?? null;

        return $origin !== null ? $origin['scope']->findModuleFunction($origin['name']) : null;
    }

    /** @return array<string, CallableDefinition> */
    public function getModuleFunctions(): array
    {
        return $this->moduleCallables(
            $this->functions,
            $this->forwardedFunctions,
            ModuleMemberKind::Function,
        );
    }

    public function findModuleMixin(string $name): ?CallableDefinition
    {
        $name = $this->normalizeName($name);

        if (NameNormalizer::isPrivate($name)) {
            return null;
        }

        $definition = $this->mixins?->get($name);

        if (
            $definition !== null
            && ! $this->isImportedMemberNormalized($name, ModuleMemberKind::Mixin)
        ) {
            return $definition;
        }

        $origin = $this->forwardedMixins[$name] ?? null;

        return $origin !== null ? $origin['scope']->findModuleMixin($origin['name']) : null;
    }

    /** @return array<string, CallableDefinition> */
    public function getModuleMixins(): array
    {
        return $this->moduleCallables(
            $this->mixins,
            $this->forwardedMixins,
            ModuleMemberKind::Mixin,
        );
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
        $name   = $this->normalizeName($name);
        $target = $global ? $this->getGlobalScope() : $this;

        ($target->mixins ??= new CallableDefinitionMap())->set($name, $definition);

        unset($target->importedMembers[ModuleMemberKind::Mixin->value][$name]);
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
        $mixin = $this->findMixin($name);

        if ($mixin === null) {
            throw UndefinedSymbolException::mixin($this->normalizeName($name));
        }

        return $mixin->definition;
    }

    public function hasMixin(string $name): bool
    {
        return $this->findMixin($name) !== null;
    }

    public function findMixin(string $name): ?ScopedCallableDefinition
    {
        $name  = $this->normalizeName($name);
        $scope = $this;

        do {
            $definition = $scope->mixins?->get($name);

            if ($definition !== null) {
                return new ScopedCallableDefinition($definition, $scope);
            }

            $scope = $scope->parent;
        } while ($scope !== null);

        $scope = $this;

        do {
            $import = $scope->mixinImports[$name] ?? null;

            if ($import !== null) {
                $mixin = $import->resolve($name, ModuleMemberKind::Mixin);

                return $mixin instanceof CallableDefinition
                    ? new ScopedCallableDefinition($mixin, $scope)
                    : null;
            }

            $scope = $scope->parent;
        } while ($scope !== null);

        return $this->getGlobalScope()->importingScope?->findMixin($name);
    }

    /** @return array<string, CallableDefinition> */
    public function getMixins(): array
    {
        $mixins = [];

        foreach ($this->mixins ?? [] as $name => $definition) {
            $mixins[$name] = $definition;
        }

        foreach ($this->mixinImports as $name => $import) {
            if (
                ! isset($mixins[$name])
                && ! $import->isAmbiguous
                && $import->callable instanceof CallableDefinition
            ) {
                $mixins[$name] = $import->callable;
            }
        }

        return $mixins;
    }

    public function setFunction(
        string $name,
        CallableDefinition $definition,
        bool $global = false,
    ): void {
        $name = $this->normalizeName($name);

        $this->getGlobalScope()->definedFunctionNames[$name] = true;

        $target = $global ? $this->getGlobalScope() : $this;

        ($target->functions ??= new CallableDefinitionMap())->set($name, $definition);

        unset($target->importedMembers[ModuleMemberKind::Function->value][$name]);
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
        $function = $this->findFunction($name);

        if ($function === null) {
            throw UndefinedSymbolException::function($this->normalizeName($name));
        }

        return $function->definition;
    }

    public function hasFunction(string $name): bool
    {
        return $this->findFunction($name) !== null;
    }

    public function findFunction(string $name): ?ScopedCallableDefinition
    {
        $name   = $this->normalizeName($name);
        $global = $this->getGlobalScope();

        if (! isset($global->definedFunctionNames[$name])) {
            return $global->importingScope?->findFunction($name);
        }

        $scope = $this;

        do {
            $definition = $scope->functions?->get($name);

            if ($definition !== null) {
                return new ScopedCallableDefinition($definition, $scope);
            }

            $scope = $scope->parent;
        } while ($scope !== null);

        $scope = $this;

        do {
            $import = $scope->functionImports[$name] ?? null;

            if ($import !== null) {
                $function = $import->resolve($name, ModuleMemberKind::Function);

                return $function instanceof CallableDefinition
                    ? new ScopedCallableDefinition($function, $scope)
                    : null;
            }

            $scope = $scope->parent;
        } while ($scope !== null);

        return $global->importingScope?->findFunction($name);
    }

    /** @return array<string, CallableDefinition> */
    public function getFunctions(): array
    {
        $functions = [];

        foreach ($this->functions ?? [] as $name => $definition) {
            $functions[$name] = $definition;
        }

        foreach ($this->functionImports as $name => $import) {
            if (
                ! isset($functions[$name])
                && ! $import->isAmbiguous
                && $import->callable instanceof CallableDefinition
            ) {
                $functions[$name] = $import->callable;
            }
        }

        return $functions;
    }

    public function importModuleFunction(
        string $name,
        CallableDefinition|BuiltinFunctionBinding $function,
    ): void {
        $name = $this->normalizeName($name);

        if ($function instanceof CallableDefinition) {
            $this->getGlobalScope()->definedFunctionNames[$name] = true;
        }

        $this->functionImports[$name] = isset($this->functionImports[$name])
            ? $this->functionImports[$name]->withStarUse($function)
            : new ImportedCallable($function, true);
    }

    public function importBuiltinFunction(string $name, BuiltinFunctionBinding $binding): void
    {
        $name = $this->normalizeName($name);

        $this->functionImports[$name] = new ImportedCallable($binding, false);
    }

    public function findImportedBuiltinFunction(string $name): ?BuiltinFunctionBinding
    {
        if ($this->functionImports === []) {
            return $this->parent?->findImportedBuiltinFunction($name);
        }

        $name   = $this->normalizeName($name);
        $import = $this->functionImports[$name] ?? null;

        if ($import === null) {
            return $this->parent?->findImportedBuiltinFunction($name);
        }

        $function = $import->resolve($name, ModuleMemberKind::Function);

        return $function instanceof BuiltinFunctionBinding ? $function : null;
    }

    public function importBuiltinMixin(string $name, BuiltinMixinBinding $binding): void
    {
        $this->mixinImports[$this->normalizeName($name)] = new ImportedCallable(
            $binding,
            false,
        );
    }

    public function importModuleMixin(
        string $name,
        CallableDefinition|BuiltinMixinBinding $mixin,
    ): void {
        $name = $this->normalizeName($name);

        $this->mixinImports[$name] = isset($this->mixinImports[$name])
            ? $this->mixinImports[$name]->withStarUse($mixin)
            : new ImportedCallable($mixin, true);
    }

    public function findImportedBuiltinMixin(string $name): ?BuiltinMixinBinding
    {
        if ($this->mixinImports === []) {
            return $this->parent?->findImportedBuiltinMixin($name);
        }

        $name   = $this->normalizeName($name);
        $import = $this->mixinImports[$name] ?? null;

        if ($import === null) {
            return $this->parent?->findImportedBuiltinMixin($name);
        }

        $mixin = $import->resolve($name, ModuleMemberKind::Mixin);

        return $mixin instanceof BuiltinMixinBinding ? $mixin : null;
    }

    public function captureCallableImports(Scope $target): Scope
    {
        $imports = $this->collectFunctionImports();
        $mixins  = $this->collectMixinImports();

        if ($imports === [] && $mixins === []) {
            return $target;
        }

        $scope = new self($target);

        $scope->functionImports = $imports;
        $scope->mixinImports    = $mixins;

        foreach ($imports as $name => $import) {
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
        return $this->forwardedFunctions !== [] || $this->forwardedBuiltins !== [];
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
        $this->forwardedVariables[NameNormalizer::normalize($name)] = [
            'scope' => $originScope,
            'name'  => $originName,
        ];
    }

    public function findForwardedFunction(string $name): ?CallableDefinition
    {
        $origin = $this->forwardedFunctions[NameNormalizer::normalize($name)] ?? null;

        return $origin !== null ? $origin['scope']->findModuleFunction($origin['name']) : null;
    }

    public function trackForwardedFunction(
        string $name,
        Scope $originScope,
        string $originName,
    ): void {
        $this->forwardedFunctions[NameNormalizer::normalize($name)] = [
            'scope' => $originScope,
            'name'  => $originName,
        ];
    }

    public function trackForwardedMixin(
        string $name,
        Scope $originScope,
        string $originName,
    ): void {
        $this->forwardedMixins[NameNormalizer::normalize($name)] = [
            'scope' => $originScope,
            'name'  => $originName,
        ];
    }

    public function findForwardedMixin(string $name): ?CallableDefinition
    {
        $origin = $this->forwardedMixins[NameNormalizer::normalize($name)] ?? null;

        return $origin !== null ? $origin['scope']->findModuleMixin($origin['name']) : null;
    }

    /** @return array{scope: Scope, name: string}|null */
    public function findForwardedVariableOrigin(string $name): ?array
    {
        $normalized = NameNormalizer::normalize($name);

        return $this->forwardedVariables[$normalized] ?? null;
    }

    private function isExportedMember(string $name, ModuleMemberKind $kind): bool
    {
        return ! NameNormalizer::isPrivate($name)
            && ! $this->isImportedMemberNormalized($name, $kind);
    }

    private function isImportedMemberNormalized(string $name, ModuleMemberKind $kind): bool
    {
        return isset($this->importedMembers[$kind->value][$name])
            || (
                $kind === ModuleMemberKind::Variable
                && ($this->importedVariables[$name]->isStarUse ?? false)
            )
            || (
                $kind === ModuleMemberKind::Function
                && isset($this->functionImports[$name])
                && $this->functions?->get($name) === null
            )
            || (
                $kind === ModuleMemberKind::Mixin
                && isset($this->mixinImports[$name])
                && $this->mixins?->get($name) === null
            );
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

        $origin = $this->forwardedVariables[$name] ?? null;

        return $origin !== null
            ? $origin['scope']->moduleVariableEntry($this->normalizeName($origin['name']))
            : null;
    }

    /**
     * @param array<string, array{scope: Scope, name: string}> $forwarded
     * @return array<string, CallableDefinition>
     */
    private function moduleCallables(
        ?CallableDefinitionMap $local,
        array $forwarded,
        ModuleMemberKind $kind,
    ): array {
        $definitions = [];

        foreach ($forwarded as $name => $origin) {
            if (NameNormalizer::isPrivate($name)) {
                continue;
            }

            $definition = $kind === ModuleMemberKind::Function
                ? $origin['scope']->findModuleFunction($origin['name'])
                : $origin['scope']->findModuleMixin($origin['name']);

            if ($definition !== null) {
                $definitions[$name] = $definition;
            }
        }

        foreach ($local ?? [] as $name => $definition) {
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
            if ($scope->variables->has(
                $name,
            ) || ($scope->importedVariables[$name]->isStarUse ?? false)) {
                return $scope;
            }

            $scope = $scope->parent;
        } while ($scope !== null);

        return null;
    }

    private function hasNonNullVariableNormalized(string $name): bool
    {
        $scope = $this->findScopeForVariable($name);

        return $scope?->variableBinding($name)?->isNull() === false;
    }

    private function hasVariableNormalized(string $name): bool
    {
        $scope = $this->findScopeForVariable($name);

        if ($scope === null) {
            return false;
        }

        $import = $scope->importedVariables[$name] ?? null;

        if ($import !== null && $import->isStarUse) {
            $import->resolve($name);
        }

        return true;
    }

    private function findVariableDefinitionNormalized(string $name): ?VariableDefinition
    {
        $scope   = $this->findScopeForVariable($name);
        $binding = $scope?->variableBinding($name);

        return $scope !== null && $binding !== null
            ? new VariableDefinition($scope, $binding->line())
            : null;
    }

    /** @return array<string, ImportedCallable<CallableDefinition|BuiltinFunctionBinding>> */
    private function collectFunctionImports(): array
    {
        return array_replace(
            $this->parent?->collectFunctionImports() ?? [],
            $this->functionImports,
        );
    }

    /** @return array<string, ImportedCallable<CallableDefinition|BuiltinMixinBinding>> */
    private function collectMixinImports(): array
    {
        return array_replace(
            $this->parent?->collectMixinImports() ?? [],
            $this->mixinImports,
        );
    }

    private function setVariableForce(
        string $name,
        SassValue $value,
        bool $default,
        int $line,
        ?SourceMapOrigin $valuePosition,
    ): void {
        if ($this->assignImportedVariable($name, $value, $default, $line, $valuePosition)) {
            return;
        }

        if ($default && $this->variables->has($name)) {
            if (! $this->variables->getBinding($name)->isNull()) {
                return;
            }
        }

        if ($default) {
            $configured = $this->getConfiguredVariableDefault($name);

            if ($configured !== null) {
                $value         = $configured->value;
                $valuePosition = $configured->valuePosition;
            }
        }

        $this->variables->set($name, $value, $line, $valuePosition);
    }

    private function variableBinding(string $name): VariableEntry|RawVariableBinding|null
    {
        $import = $this->importedVariables[$name] ?? null;

        if ($import !== null && $import->isStarUse) {
            $origin = $import->resolve($name);

            return $origin->scope->moduleVariableEntry($origin->name);
        }

        return $this->variables->getBinding($name);
    }

    private function assignImportedVariable(
        string $name,
        SassValue $value,
        bool $default,
        int $line,
        ?SourceMapOrigin $valuePosition,
    ): bool {
        $import = $this->importedVariables[$name] ?? null;

        if ($import === null || ! $import->isStarUse) {
            return false;
        }

        $origin = $import->resolve($name);
        $entry  = $origin->scope->moduleVariableEntry($origin->name);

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
