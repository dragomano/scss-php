<?php

declare(strict_types=1);

namespace Bugo\SCSS\Builtins;

use Bugo\SCSS\Exceptions\DeferToCssFunctionException;
use Bugo\SCSS\Exceptions\ModuleResolutionException;
use Bugo\SCSS\Parser\Support\NameHelper;
use Bugo\SCSS\Runtime\BuiltinCallContext;
use Bugo\SCSS\Runtime\BuiltinFunctionBinding;
use Bugo\SCSS\Runtime\CallableDefinition;
use Bugo\SCSS\Runtime\ForwardedBuiltinModule;
use Bugo\SCSS\Runtime\ModuleForwardRule;
use Bugo\SCSS\Runtime\ModuleMemberKind;
use Bugo\SCSS\Runtime\ResolvedCallArguments;
use Bugo\SCSS\Runtime\Scope;
use Bugo\SCSS\States\BuiltinModuleBindings;
use Bugo\SCSS\Utils\NameNormalizer;
use Bugo\SCSS\Values\SassCalculation;
use Bugo\SCSS\Values\SassValue;
use Generator;
use LogicException;
use WeakMap;

use function in_array;
use function str_starts_with;
use function strtolower;
use function substr;

/**
 * @phpstan-type BuiltinFunctionOrigin array{module: ModuleInterface, moduleName: string, name: string}
 * @psalm-type BuiltinFunctionOrigin array{module: ModuleInterface, moduleName: string, name: string}
 */
final class FunctionRegistry
{
    /** @var array<string, ModuleInterface> */
    private array $modules = [];

    /** @var array<string, array{0: string, 1: string}> */
    private array $globalAliases = [];

    /** @var array<string, array<'module'|'global', array<string, BuiltinFunctionBinding>>> */
    private array $functionBindings = [];

    /** @var WeakMap<BuiltinFunctionBinding, ModuleInterface> */
    private WeakMap $boundModules;

    private bool $allDefaultModulesLoaded = false;

    private const array DEFAULT_MODULE_CLASSES = [
        'color'    => SassColorModule::class,
        'list'     => SassListModule::class,
        'map'      => SassMapModule::class,
        'math'     => SassMathModule::class,
        'meta'     => SassMetaModule::class,
        'selector' => SassSelectorModule::class,
        'string'   => SassStringModule::class,
    ];

    /**
     * @param iterable<ModuleInterface> $modules
     */
    public function __construct(
        iterable $modules = [],
        private BuiltinModuleBindings $moduleBindings = new BuiltinModuleBindings(),
    ) {
        /** @var WeakMap<BuiltinFunctionBinding, ModuleInterface> $boundModules */
        $boundModules = new WeakMap();

        $this->boundModules = $boundModules;

        foreach ($modules as $module) {
            $this->registerModule($module);
        }
    }

    public function registerModule(ModuleInterface $module): void
    {
        $moduleName = $module->getName();
        $registered = $this->modules[$moduleName] ?? null;

        if ($registered !== null && $registered !== $module) {
            unset($this->functionBindings[$moduleName]);

            foreach ($this->globalAliases as $alias => [$owner]) {
                if ($owner === $moduleName) {
                    unset($this->globalAliases[$alias]);
                }
            }
        }

        $this->modules[$moduleName] = $module;

        $this->allDefaultModulesLoaded = $this->allDefaultModulesLoaded
            || $this->areAllDefaultModulesLoaded();

        foreach ($module->getGlobalAliases() as $global => $function) {
            $this->globalAliases[$this->normalizeName($global)] = [$moduleName, $function];
        }
    }

    public function bindModules(BuiltinModuleBindings $bindings): void
    {
        $this->moduleBindings = $bindings;
    }

    public function registerUse(string $path, ?string $namespace): void
    {
        if (! str_starts_with($path, 'sass:')) {
            return;
        }

        $moduleName = substr($path, 5);

        if (! $this->hasModule($moduleName)) {
            return;
        }

        $alias = $namespace ?? $moduleName;

        if ($alias === '*') {
            if (! in_array($moduleName, $this->moduleBindings->starModules, true)) {
                $this->moduleBindings->starModules[] = $moduleName;
            }

            return;
        }

        $this->moduleBindings->aliases[$alias] = $moduleName;
    }

    public function tryCall(
        string $name,
        ResolvedCallArguments $arguments,
        ?BuiltinCallContext $context = null,
    ): ?SassValue {
        $callContext = $this->withBuiltinDisplayName($context, $name);

        if (NameHelper::hasNamespace($name)) {
            $parts = NameHelper::splitNamespacedName($name);
            $alias = $parts['namespace'];

            $moduleName = $this->moduleBindings->aliases[$alias] ?? null;

            if ($moduleName === null) {
                return null;
            }

            $module   = $this->loadModule($moduleName);
            $function = $this->findModuleFunction($module, $parts['member']);

            if ($function === null) {
                return null;
            }

            try {
                return $module->call(
                    $function,
                    $arguments->positional,
                    $arguments->named,
                    $callContext,
                );
            } catch (DeferToCssFunctionException $deferToCssFunctionException) {
                return $this->resolveCssDeferral(
                    $deferToCssFunctionException,
                    $moduleName === 'color',
                );
            }
        }

        $target = $this->resolveStarModuleFunction($name);

        if ($target !== null) {
            $callContext = $this->withBuiltinDisplayName(
                $context,
                $target[0] . '.' . $target[1],
            );
        } else {
            $target = $this->resolveGlobalAlias($name);

            if ($target === null && SassCalculation::isCalculationFunctionName($name)) {
                $target = $this->resolveGlobalAlias(strtolower($name));
            }
        }

        if ($target === null) {
            return null;
        }

        [$moduleName, $function] = $target;

        $module = $this->loadModule($moduleName);

        try {
            return $module->call(
                $function,
                $arguments->positional,
                $arguments->named,
                $callContext,
            );
        } catch (DeferToCssFunctionException $deferToCssFunctionException) {
            return $this->resolveCssDeferral($deferToCssFunctionException, true);
        }
    }

    public function tryCallBinding(
        BuiltinFunctionBinding $binding,
        ResolvedCallArguments $arguments,
        ?BuiltinCallContext $context = null,
    ): ?SassValue {
        $module = $this->boundModules[$binding] ?? null;

        if ($module === null) {
            throw new LogicException(
                'Builtin function binding was not created by this registry.',
            );
        }

        $callContext = $this->withBuiltinDisplayName(
            $context,
            $binding->globalName ?? $binding->module . '.' . $binding->name,
        );

        try {
            return $module->call(
                $binding->name,
                $arguments->positional,
                $arguments->named,
                $callContext,
            );
        } catch (DeferToCssFunctionException $deferToCssFunctionException) {
            return $this->resolveCssDeferral(
                $deferToCssFunctionException,
                $binding->globalName !== null || $binding->module === 'color',
            );
        }
    }

    public function resolveForwardedBuiltinFunctionBinding(
        string $moduleName,
        string $function,
    ): ?BuiltinFunctionBinding {
        $module = $this->getModule($moduleName);

        return $module === null ? null : $this->moduleFunctionBinding($module, $function);
    }

    public function resolveForwardedFunctionBinding(
        Scope $scope,
        string $function,
    ): ?BuiltinFunctionBinding {
        $forwards = $scope->getForwardedBuiltins();

        if ($forwards === []) {
            return null;
        }

        $origin = $this->findForwardedFunctionOrigin($forwards, $function);

        return $origin === null
            ? null
            : $this->functionBinding($origin['moduleName'], $origin['name']);
    }

    /**
     * @param list<ForwardedBuiltinModule>|null $forwards
     * @return array<string, BuiltinFunctionBinding>
     */
    public function forwardedFunctionBindings(
        Scope $scope,
        ?array $forwards = null,
        ?ModuleForwardRule $rule = null,
    ): array {
        $bindings = [];

        foreach ($this->forwardedFunctionOrigins(
            $scope,
            $forwards,
            $rule,
        ) as $name => $origin) {
            $binding = $this->functionBinding($origin['moduleName'], $origin['name']);

            if (isset($bindings[$name]) && $bindings[$name] !== $binding) {
                throw ModuleResolutionException::forwardedMemberConflict(
                    $name,
                    ModuleMemberKind::Function,
                );
            }

            $bindings[$name] = $binding;
        }

        return $bindings;
    }

    /** @return array<string, BuiltinFunctionBinding> */
    public function moduleFunctionBindings(string $moduleName): array
    {
        $module   = $this->getModule($moduleName);
        $bindings = [];

        foreach ($module?->getFunctions() ?? [] as $name) {
            if (! NameNormalizer::isPrivate($name)) {
                $bindings[NameNormalizer::normalize($name)] = $this->functionBinding(
                    $moduleName,
                    $name,
                );
            }
        }

        return $bindings;
    }

    /** @return array<string, CallableDefinition|BuiltinFunctionBinding> */
    public function moduleFunctionExports(Scope $scope, ?ModuleForwardRule $rule = null): array
    {
        return $this->userFunctionExports($scope, $rule)
            + $this->forwardedFunctionBindings($scope, rule: $rule);
    }

    public function validateFunctionForward(
        Scope $from,
        Scope $to,
        ModuleForwardRule $rule,
    ): void {
        $functions = $this->userFunctionExports($from, $rule);

        foreach ($this->forwardedFunctionOrigins($from, rule: $rule) as $name => $origin) {
            if (isset($functions[$name]) && $functions[$name] !== $origin) {
                throw ModuleResolutionException::forwardedMemberConflict(
                    $name,
                    ModuleMemberKind::Function,
                );
            }

            $functions[$name] = $origin;
        }

        if (! $to->hasForwardedFunctionSources()) {
            return;
        }

        $forwards = $to->getForwardedBuiltins();

        foreach ($functions as $name => $function) {
            $existing = $to->findForwardedFunction($name)
                ?? $this->findForwardedFunctionOrigin($forwards, $name);

            if ($existing !== null && $existing !== $function) {
                throw ModuleResolutionException::forwardedMemberConflict(
                    $name,
                    ModuleMemberKind::Function,
                );
            }
        }
    }

    public function hasFunction(string $functionName, ?string $moduleAlias = null): bool
    {
        if ($moduleAlias !== null) {
            $module = $this->resolveModuleByAlias($moduleAlias);

            if ($module === null) {
                return false;
            }

            return $this->findModuleFunction($module, $functionName) !== null;
        }

        if (isset($this->globalAliases[$this->normalizeName($functionName)])) {
            return true;
        }

        return $this->resolveGlobalAlias($functionName) !== null
            || $this->resolveStarModuleFunction($functionName) !== null;
    }

    public function resolveBuiltinFunctionBinding(
        string $functionName,
        ?string $moduleAlias = null,
    ): ?BuiltinFunctionBinding {
        if ($moduleAlias !== null) {
            $module = $this->resolveModuleByAlias($moduleAlias);

            if ($module === null) {
                return null;
            }

            return $this->moduleFunctionBinding($module, $functionName);
        }

        $star = $this->resolveStarModuleFunction($functionName);

        if ($star !== null) {
            return $this->functionBinding($star[0], $star[1]);
        }

        $global = $this->resolveGlobalAlias($functionName);

        return $global === null
            ? null
            : $this->functionBinding(
                $global[0],
                $global[1],
                $this->normalizeName($functionName),
            );
    }

    /**
     * @return array<int, string>|null
     */
    public function moduleFunctionsByAlias(string $alias): ?array
    {
        $module = $this->resolveModuleByAlias($alias);

        return $module?->getFunctions();
    }

    /** @return array<string, SassValue> */
    public function moduleVariables(string $moduleName): array
    {
        $module = $this->getModule($moduleName);

        return $module?->getVariables() ?? [];
    }

    public function isBuiltinAlias(string $alias): bool
    {
        return isset($this->moduleBindings->aliases[$alias]);
    }

    public function resolveModuleAlias(string $alias): ?string
    {
        return $this->moduleBindings->aliases[$alias] ?? null;
    }

    private function resolveCssDeferral(
        DeferToCssFunctionException $exception,
        bool $canDefer,
    ): null {
        if (! $canDefer) {
            throw $exception;
        }

        return null;
    }

    private function hasModule(string $moduleName): bool
    {
        return isset($this->modules[$moduleName]) || isset(self::DEFAULT_MODULE_CLASSES[$moduleName]);
    }

    private function areAllDefaultModulesLoaded(): bool
    {
        foreach (self::DEFAULT_MODULE_CLASSES as $moduleName => $_class) {
            if (! isset($this->modules[$moduleName])) {
                return false;
            }
        }

        return true;
    }

    private function getModule(string $moduleName): ?ModuleInterface
    {
        if (! $this->hasModule($moduleName)) {
            return null;
        }

        return $this->loadModule($moduleName);
    }

    private function loadModule(string $moduleName): ModuleInterface
    {
        if (isset($this->modules[$moduleName])) {
            return $this->modules[$moduleName];
        }

        $class  = self::DEFAULT_MODULE_CLASSES[$moduleName];
        $module = new $class();

        $this->registerModule($module);

        return $module;
    }

    private function resolveModuleByAlias(string $alias): ?ModuleInterface
    {
        return $this->getModule($this->moduleBindings->aliases[$alias] ?? $alias);
    }

    /**
     * @return array{0: string, 1: string}|null
     */
    private function resolveStarModuleFunction(string $functionName): ?array
    {
        $target = null;

        foreach ($this->moduleBindings->starModules as $moduleName) {
            $module   = $this->loadModule($moduleName);
            $function = $this->findModuleFunction($module, $functionName);

            if ($function !== null) {
                $candidate = [$moduleName, $function];

                if ($target !== null && $target !== $candidate) {
                    throw ModuleResolutionException::ambiguousMember(
                        $functionName,
                        ModuleMemberKind::Function,
                    );
                }

                $target = $candidate;
            }
        }

        return $target;
    }

    /**
     * @param list<ForwardedBuiltinModule>|null $forwards
     * @return Generator<string, BuiltinFunctionOrigin>
     */
    private function forwardedFunctionOrigins(
        Scope $scope,
        ?array $forwards = null,
        ?ModuleForwardRule $rule = null,
    ): Generator {
        foreach ($forwards ?? $scope->getForwardedBuiltins() as $forwarded) {
            $module = $this->getModule($forwarded->module);

            if ($module === null) {
                continue;
            }

            $moduleName = $module->getName();

            foreach ($module->getFunctions() as $function) {
                $name = $forwarded->exportCallableName($function);

                if ($name === null || $scope->findModuleFunction($name) !== null) {
                    continue;
                }

                if ($rule !== null) {
                    if (! $rule->allows($name, false)) {
                        continue;
                    }

                    $name = NameNormalizer::normalize($rule->exportName($name));
                }

                yield $name => [
                    'module'     => $module,
                    'moduleName' => $moduleName,
                    'name'       => $function,
                ];
            }
        }
    }

    /** @return array<string, CallableDefinition> */
    private function userFunctionExports(Scope $scope, ?ModuleForwardRule $rule): array
    {
        $functions = [];

        foreach ($scope->getModuleFunctions() as $name => $definition) {
            if ($rule === null || $rule->allows($name, false)) {
                $functions[NameNormalizer::normalize(
                    $rule?->exportName($name) ?? $name,
                )] = $definition;
            }
        }

        return $functions;
    }

    /**
     * @param list<ForwardedBuiltinModule> $forwards
     * @return BuiltinFunctionOrigin|null
     */
    private function findForwardedFunctionOrigin(array $forwards, string $function): ?array
    {
        foreach ($forwards as $forwarded) {
            $name = $forwarded->resolveCallableName($function);

            if ($name === null) {
                continue;
            }

            $module = $this->getModule($forwarded->module);

            if ($module === null) {
                continue;
            }

            $matchedFunction = $this->findModuleFunction($module, $name);

            if ($matchedFunction !== null) {
                return [
                    'module'     => $module,
                    'moduleName' => $module->getName(),
                    'name'       => $matchedFunction,
                ];
            }
        }

        return null;
    }

    private function findModuleFunction(ModuleInterface $module, string $functionName): ?string
    {
        $normalizedName = $this->normalizeName($functionName);

        if (
            $module instanceof AbstractModule
            && in_array($module::class, self::DEFAULT_MODULE_CLASSES, true)
        ) {
            $definition = BuiltinFunctionCatalog::for(
                $module::class,
            )->definitions[$normalizedName] ?? null;

            if ($definition === null || ! $definition['function']->exported) {
                return null;
            }

            return $definition['function']->name;
        }

        foreach ($module->getFunctions() as $function) {
            if ($this->normalizeName($function) === $normalizedName) {
                return $function;
            }
        }

        return null;
    }

    private function moduleFunctionBinding(
        ModuleInterface $module,
        string $function,
    ): ?BuiltinFunctionBinding {
        $matchedFunction = $this->findModuleFunction($module, $function);

        return $matchedFunction === null
            ? null
            : $this->functionBinding($module->getName(), $matchedFunction);
    }

    private function functionBinding(
        string $moduleName,
        string $function,
        ?string $globalName = null,
    ): BuiltinFunctionBinding {
        $kind    = $globalName === null ? 'module' : 'global';
        $key     = $globalName ?? $function;
        $binding = $this->functionBindings[$moduleName][$kind][$key] ?? null;

        if ($binding === null) {
            $binding = new BuiltinFunctionBinding($moduleName, $function, $globalName);

            $this->functionBindings[$moduleName][$kind][$key] = $binding;

            $this->boundModules[$binding] = $this->loadModule($moduleName);
        }

        return $binding;
    }

    /**
     * @return array{0: string, 1: string}|null
     */
    private function resolveGlobalAlias(string $functionName): ?array
    {
        $functionName = $this->normalizeName($functionName);

        if (isset($this->globalAliases[$functionName])) {
            return $this->globalAliases[$functionName];
        }

        if (! $this->allDefaultModulesLoaded) {
            foreach (self::DEFAULT_MODULE_CLASSES as $moduleName => $_class) {
                $this->getModule($moduleName);
            }
        }

        // Psalm keeps the earlier "not set" narrowing of the property across method calls.
        $aliases = $this->globalAliases;

        return $aliases[$functionName] ?? null;
    }

    private function withBuiltinDisplayName(
        ?BuiltinCallContext $context,
        string $name,
    ): BuiltinCallContext {
        if ($context !== null) {
            return $context->withBuiltinDisplayName($name);
        }

        return new BuiltinCallContext(builtinDisplayName: $name);
    }

    private function normalizeName(string $name): string
    {
        return NameNormalizer::normalize($name);
    }
}
