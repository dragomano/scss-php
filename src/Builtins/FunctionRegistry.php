<?php

declare(strict_types=1);

namespace Bugo\SCSS\Builtins;

use Bugo\SCSS\Builtins\Color\Support\LegacyColorArguments;
use Bugo\SCSS\Exceptions\DeferToCssFunctionException;
use Bugo\SCSS\Nodes\AstNode;
use Bugo\SCSS\Nodes\NamedArgumentNode;
use Bugo\SCSS\Parser\Support\NameHelper;
use Bugo\SCSS\Runtime\BuiltinCallContext;
use Bugo\SCSS\Runtime\BuiltinFunctionBinding;
use Bugo\SCSS\States\BuiltinModuleBindings;
use Bugo\SCSS\Utils\NameNormalizer;
use Closure;

use function in_array;
use function is_string;
use function str_starts_with;
use function strtolower;
use function substr;

final class FunctionRegistry
{
    /** @var array<string, ModuleInterface> */
    private array $modules = [];

    /** @var array<string, class-string<ModuleInterface>|Closure(): ModuleInterface> */
    private array $moduleFactories = [];

    /** @var array<string, array{0: string, 1: string}> */
    private array $globalAliases = [];

    /** @var array<string, array<'module'|'global', array<string, BuiltinFunctionBinding>>> */
    private array $functionBindings = [];

    private bool $allDefaultModulesLoaded = false;

    private const DEFAULT_MODULE_CLASSES = [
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
        foreach (self::DEFAULT_MODULE_CLASSES as $moduleName => $class) {
            $this->moduleFactories[$moduleName] = $class;
        }

        foreach ($modules as $module) {
            $this->registerModule($module);
        }
    }

    public function registerModule(ModuleInterface $module): void
    {
        $moduleName = $module->getName();

        if (($this->modules[$moduleName] ?? null) !== $module) {
            unset($this->functionBindings[$moduleName]);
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

    /**
     * @param array<int, AstNode|NamedArgumentNode> $arguments
     */
    public function tryCall(
        string $name,
        array $arguments,
        ?BuiltinCallContext $context = null,
    ): ?AstNode {
        $lowerName = strtolower($name);

        if ($name !== $lowerName && LegacyColorArguments::supportsFunction($lowerName)) {
            return null;
        }

        $name = $lowerName;

        [$positional, $named] = $this->splitArguments($arguments);

        $callContext = $this->withBuiltinDisplayName($context, $name);

        if (NameHelper::hasNamespace($name)) {
            $parts = NameHelper::splitNamespacedName($name);
            $alias = $parts['namespace'];

            $function   = $this->normalizeName($parts['member']);
            $moduleName = $this->moduleBindings->aliases[$alias] ?? null;

            if ($moduleName === null) {
                return null;
            }

            $module = $this->loadModule($moduleName);

            if (! in_array($function, $module->getFunctions(), true)) {
                return null;
            }

            try {
                return $module->call($function, $positional, $named, $callContext);
            } catch (DeferToCssFunctionException $e) {
                if ($moduleName === 'color') {
                    return null;
                }

                throw $e;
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
        }

        if ($target === null) {
            return null;
        }

        [$moduleName, $function] = $target;

        $module = $this->loadModule($moduleName);

        try {
            return $module->call($function, $positional, $named, $callContext);
        } catch (DeferToCssFunctionException) {
            return null;
        }
    }

    /**
     * @param array<int, AstNode|NamedArgumentNode> $arguments
     */
    public function tryCallForwardedBuiltin(
        string $moduleName,
        string $function,
        array $arguments,
        ?BuiltinCallContext $context = null,
    ): ?AstNode {
        $module = $this->getModule($moduleName);

        if ($module === null) {
            return null;
        }

        $matchedFunction = $this->findModuleFunction($module, $function);

        if ($matchedFunction === null) {
            return null;
        }

        [$positional, $named] = $this->splitArguments($arguments);

        try {
            return $module->call($matchedFunction, $positional, $named, $this->withBuiltinDisplayName($context, $matchedFunction));
        } catch (DeferToCssFunctionException) {
            return null;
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

            $function = $this->findModuleFunction($module, $functionName);

            return $function === null
                ? null
                : $this->functionBinding($module->getName(), $function);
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

    /**
     * @return array<string, AstNode>|null
     */
    public function moduleVariablesByAlias(string $alias): ?array
    {
        $module = $this->resolveModuleByAlias($alias);

        return $module?->getVariables();
    }

    public function isBuiltinAlias(string $alias): bool
    {
        return isset($this->moduleBindings->aliases[$alias]);
    }

    public function resolveModuleAlias(string $alias): ?string
    {
        return $this->moduleBindings->aliases[$alias] ?? null;
    }

    /**
     * @param array<int, AstNode|NamedArgumentNode> $arguments
     * @return array{0: array<int, AstNode>, 1: array<string, AstNode>}
     */
    private function splitArguments(array $arguments): array
    {
        $positional = [];
        $named      = [];

        foreach ($arguments as $argument) {
            if ($argument instanceof NamedArgumentNode) {
                $named[$argument->name] = $argument->value;

                continue;
            }

            $positional[] = $argument;
        }

        return [$positional, $named];
    }

    private function hasModule(string $moduleName): bool
    {
        return isset($this->modules[$moduleName]) || isset($this->moduleFactories[$moduleName]);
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

        $factory = $this->moduleFactories[$moduleName];
        $module  = is_string($factory) ? new $factory() : $factory();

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
        foreach ($this->moduleBindings->starModules as $moduleName) {
            $module   = $this->loadModule($moduleName);
            $function = $this->findModuleFunction($module, $functionName);

            if ($function !== null) {
                return [$moduleName, $function];
            }
        }

        return null;
    }

    private function findModuleFunction(ModuleInterface $module, string $functionName): ?string
    {
        $normalizedName = $this->normalizeName($functionName);

        foreach ($module->getFunctions() as $function) {
            if ($this->normalizeName($function) === $normalizedName) {
                return $function;
            }
        }

        return null;
    }

    private function functionBinding(
        string $moduleName,
        string $function,
        ?string $globalName = null,
    ): BuiltinFunctionBinding {
        $kind = $globalName === null ? 'module' : 'global';
        $key  = $globalName ?? $function;

        return $this->functionBindings[$moduleName][$kind][$key]
            ??= new BuiltinFunctionBinding($moduleName, $function, $globalName);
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

        return $this->globalAliases[$functionName] ?? null;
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
