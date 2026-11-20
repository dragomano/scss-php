<?php

declare(strict_types=1);

namespace Bugo\SCSS\Builtins;

use Bugo\SCSS\Exceptions\DuplicateArgumentException;
use Bugo\SCSS\Exceptions\InvalidArgumentTypeException;
use Bugo\SCSS\Exceptions\MissingArgumentException;
use Bugo\SCSS\Exceptions\MissingFunctionArgumentsException;
use Bugo\SCSS\Exceptions\ModuleResolutionException;
use Bugo\SCSS\Exceptions\UnknownSassFunctionException;
use Bugo\SCSS\Nodes\AstNode;
use Bugo\SCSS\Nodes\AtRootNode;
use Bugo\SCSS\Nodes\ContentNode;
use Bugo\SCSS\Nodes\DirectiveNode;
use Bugo\SCSS\Nodes\EachNode;
use Bugo\SCSS\Nodes\ForNode;
use Bugo\SCSS\Nodes\IfNode;
use Bugo\SCSS\Nodes\IncludeNode;
use Bugo\SCSS\Nodes\RuleNode;
use Bugo\SCSS\Nodes\SupportsNode;
use Bugo\SCSS\Nodes\WhileNode;
use Bugo\SCSS\Output\ValueSerializer;
use Bugo\SCSS\Parser\Support\NameHelper;
use Bugo\SCSS\Runtime\BuiltinCallContext;
use Bugo\SCSS\Runtime\BuiltinMixinBinding;
use Bugo\SCSS\Runtime\ModuleMemberKind;
use Bugo\SCSS\Runtime\ResolvedCallArguments;
use Bugo\SCSS\Runtime\Scope;
use Bugo\SCSS\Runtime\ScopedCallableDefinition;
use Bugo\SCSS\Runtime\VariableDefinition;
use Bugo\SCSS\Services\BuiltinMixinResolver;
use Bugo\SCSS\Values\SassArgumentList;
use Bugo\SCSS\Values\SassBoolean;
use Bugo\SCSS\Values\SassCalculation;
use Bugo\SCSS\Values\SassCssFunction;
use Bugo\SCSS\Values\SassFunctionRef;
use Bugo\SCSS\Values\SassList;
use Bugo\SCSS\Values\SassMap;
use Bugo\SCSS\Values\SassMixin;
use Bugo\SCSS\Values\SassModule;
use Bugo\SCSS\Values\SassNumber;
use Bugo\SCSS\Values\SassString;
use Bugo\SCSS\Values\SassValue;
use Bugo\SCSS\Values\SassValueType;
use LogicException;

use function array_diff;
use function array_map;
use function array_slice;
use function array_values;
use function count;
use function get_debug_type;
use function implode;
use function in_array;
use function str_starts_with;

final class SassMetaModule extends AbstractModule
{
    private const SUPPORTED_FEATURES = [
        'global-variable-shadowing',
        'extend-selector-pseudoclass',
        'units-level-3',
        'at-error',
        'custom-property',
    ];

    private const FUNCTIONS = [
        'accepts-content',
        'calc-args',
        'calc-name',
        'call',
        'content-exists',
        'feature-exists',
        'function-exists',
        'get-function',
        'get-mixin',
        'get-module',
        'global-variable-exists',
        'inspect',
        'keywords',
        'mixin-exists',
        'module-functions',
        'module-mixins',
        'module-variables',
        'type-of',
        'variable-exists',
    ];

    /**
     * @var array<string, array<string, bool>>
     */
    private const PARAMETERS = [
        'accepts-content'        => ['mixin' => true],
        'calc-args'              => ['calc' => true],
        'calc-name'              => ['calc' => true],
        'content-exists'         => [],
        'feature-exists'         => ['feature' => true],
        'function-exists'        => ['name' => true, 'module' => false],
        'get-function'           => ['name' => true, 'css' => false, 'module' => false],
        'get-mixin'              => ['name' => true, 'module' => false],
        'get-module'             => ['module' => true],
        'global-variable-exists' => ['name' => true, 'module' => false],
        'inspect'                => ['value' => true],
        'keywords'               => ['args' => true],
        'mixin-exists'           => ['name' => true, 'module' => false],
        'module-functions'       => ['module' => true],
        'module-mixins'          => ['module' => true],
        'module-variables'       => ['module' => true],
        'type-of'                => ['value' => true],
        'variable-exists'        => ['name' => true, 'module' => false],
    ];

    public function getName(): string
    {
        return 'meta';
    }

    public function getFunctions(): array
    {
        return self::FUNCTIONS;
    }

    public function getGlobalAliases(): array
    {
        return $this->globalAliases(array_values(array_diff(
            self::FUNCTIONS,
            ['calc-args', 'calc-name', 'get-module'],
        )));
    }

    /**
     * @param array<int, SassValue> $positional
     * @param array<array-key, SassValue> $named
     */
    public function call(
        string $name,
        array $positional,
        array $named,
        ?BuiltinCallContext $context = null,
    ): SassValue {
        $previousContext = $this->beginBuiltinCall($name, $context);

        try {
            if ($name === 'call') {
                return $this->callFunction($positional, $named, $context);
            }

            $parameters = self::PARAMETERS[$name] ?? null;
            $positional = BuiltinArgumentBinder::bind(
                $positional,
                $named,
                $parameters ?? [],
                $parameters === null
                    ? null
                    : count($parameters),
            )->validatedPositional();

            return match ($name) {
                'accepts-content'        => $this->acceptsContent(
                    $positional,
                    $context,
                ),
                'calc-args'              => $this->calcArgs($positional),
                'calc-name'              => $this->calcName($positional),
                'content-exists'         => $this->contentExists($context),
                'feature-exists'         => $this->featureExists($positional, $context),
                'function-exists'        => $this->functionExists(
                    $positional,
                    $named,
                    $context,
                ),
                'get-function'           => $this->getFunction($positional, $named, $context),
                'get-mixin'              => $this->getMixin($positional, $named, $context),
                'get-module'             => $this->getModule($positional, $context),
                'global-variable-exists' => $this->globalVariableExists(
                    $positional,
                    $named,
                    $context,
                ),
                'inspect'                => $this->inspect($positional),
                'keywords'               => $this->keywords($positional),
                'mixin-exists'           => $this->mixinExists($positional, $named, $context),
                'module-functions'       => $this->moduleFunctions($positional, $context),
                'module-mixins'          => $this->moduleMixins($positional, $context),
                'module-variables'       => $this->moduleVariables($positional, $context),
                'type-of'                => $this->typeOf($positional),
                'variable-exists'        => $this->variableExists(
                    $positional,
                    $context,
                    $named,
                ),
                default                  => throw new UnknownSassFunctionException(
                    'meta',
                    $name,
                ),
            };
        } finally {
            $this->endBuiltinCall($previousContext);
        }
    }

    /**
     * @param array<int, SassValue> $positional
     */
    private function acceptsContent(
        array $positional,
        ?BuiltinCallContext $context,
    ): SassValue {
        $mixinArg = $positional[0];

        if (
            $mixinArg instanceof SassMixin
            && $mixinArg->lockedDefinition === null
            && $mixinArg->builtinBinding !== null
        ) {
            return SassBoolean::fromBool($mixinArg->builtinBinding === BuiltinMixinBinding::Apply);
        }

        $reference = $this->mixinReferenceName($mixinArg);

        if ($reference === null) {
            return SassBoolean::fromBool(false);
        }

        $mixinBody = $mixinArg instanceof SassMixin
            && $mixinArg->lockedDefinition !== null
            ? $mixinArg->lockedDefinition->body
            : $this->resolveMixinBody($this->scopeFromContext($context), $reference);

        if ($mixinBody === null) {
            if ($reference === 'meta.apply') {
                return SassBoolean::fromBool(true);
            }

            return SassBoolean::fromBool(false);

        }

        return SassBoolean::fromBool($this->mixinBodyAcceptsContent($mixinBody));
    }

    /**
     * @param array<int, SassValue> $positional
     */
    private function calcArgs(array $positional): SassValue
    {
        $calc = $positional[0];

        if (! ($calc instanceof SassCalculation)) {
            throw new MissingFunctionArgumentsException(
                $this->builtinErrorContext('meta.calc-args'),
                'a calculation function value',
            );
        }

        $args = [];

        foreach ($calc->arguments as $argument) {
            if ($argument instanceof SassNumber) {
                $args[] = $argument;
            } elseif ($argument instanceof SassCalculation && SassCalculation::isCalculationFunctionName($argument->name)) {
                $args[] = $argument;
            } else {
                $args[] = new SassString($this->formatValue($argument), false);
            }
        }

        return new SassList($args, 'comma');
    }

    /**
     * @param array<int, SassValue> $positional
     */
    private function calcName(array $positional): SassValue
    {
        $calc = $positional[0];

        if (! ($calc instanceof SassCalculation)) {
            throw new MissingFunctionArgumentsException(
                $this->builtinErrorContext('meta.calc-name'),
                'a calculation function value',
            );
        }

        return new SassString($calc->name, true);
    }

    /**
     * @param array<int, SassValue> $positional
     * @param array<array-key, SassValue> $named
     */
    private function callFunction(
        array $positional,
        array $named,
        ?BuiltinCallContext $context,
    ): SassValue {
        if (isset($named['function'])) {
            if (isset($positional[0])) {
                throw new DuplicateArgumentException('function');
            }

            $positional[0] = $named['function'];

            unset($named['function']);
        }

        $original = $positional[0] ?? null;

        if ($original === null) {
            throw new MissingArgumentException('function');
        }

        if (! $original instanceof SassFunctionRef && ! $original instanceof SassString) {
            throw new InvalidArgumentTypeException(
                'meta.call() $function',
                'a function reference or string',
                $this->typeOfValue($original)->value,
            );
        }

        if ($context === null || $context->registry === null) {
            throw new LogicException('meta.call requires a function registry context.');
        }

        $resolvedArguments = new ResolvedCallArguments(array_slice($positional, 1), $named);

        $invoker     = $context->functionInvoker;
        $environment = $context->environment;

        if ($invoker === null || $environment === null) {
            throw new LogicException(
                'meta.call requires a function invocation context.',
            );
        }

        return $invoker->invokeFunctionReference(
            $original instanceof SassFunctionRef ? $original : new SassFunctionRef($original->value),
            $resolvedArguments,
            $environment,
            $context->callLine ?? 0,
            $context->logWarning,
        );
    }

    private function contentExists(?BuiltinCallContext $context): SassValue
    {
        $scope   = $this->scopeFromContext($context);
        $content = $scope->contentBlock();

        return SassBoolean::fromBool($content !== null && $content->hasContent);
    }

    /**
     * @param array<int, SassValue> $positional
     */
    private function featureExists(array $positional, ?BuiltinCallContext $context): SassValue
    {
        if (! ($positional[0] instanceof SassString)) {
            throw new MissingFunctionArgumentsException(
                $this->builtinErrorContext('meta.feature-exists'),
                'a feature name string',
            );
        }

        $this->warnAboutDeprecatedMetaFunction($context, 'feature-exists', $positional);

        return SassBoolean::fromBool(in_array(
            $positional[0]->value,
            self::SUPPORTED_FEATURES,
            true,
        ));
    }

    /**
     * @param array<int, SassValue> $positional
     * @param array<array-key, SassValue> $named
     */
    private function functionExists(
        array $positional,
        array $named,
        ?BuiltinCallContext $context,
    ): SassValue {
        $this->warnAboutDeprecatedMetaFunction($context, 'function-exists', $positional);

        $name   = $this->requiredString($positional, 'meta.function-exists');
        $scope  = $this->scopeFromContext($context);
        $module = $this->resolveModule($positional, $named, $scope);

        if ($module !== null) {
            $moduleName = $module->name;

            $hasBuiltinModuleAlias = $moduleName !== null
                && $context?->registry?->resolveModuleAlias($moduleName) !== null;

            if (! $hasBuiltinModuleAlias && $module->scope === null) {
                throw ModuleResolutionException::unknownNamespace($moduleName ?? '');
            }

            if (
                $moduleName !== null
                && $context?->registry?->hasFunction($name, $moduleName) === true
            ) {
                return SassBoolean::fromBool(true);
            }

            return SassBoolean::fromBool(
                $module->scope?->findModuleFunction($name) !== null
                || (
                    $module->scope !== null
                    && $context?->registry?->resolveForwardedFunctionBinding($module->scope, $name) !== null
                ),
            );
        }

        $definition = $scope->findFunction($name);
        $hasUser    = $this->isDeclaredBeforeCall($definition, $context, true);

        if ($definition !== null) {
            return SassBoolean::fromBool(
                $hasUser || $context?->registry?->hasFunction($name) === true,
            );
        }

        $hasBuiltin = $scope->findImportedBuiltinFunction($name) !== null
            || $context?->registry?->hasFunction($name) === true;

        return SassBoolean::fromBool($hasUser || $hasBuiltin);
    }

    /**
     * @param array<int, SassValue> $positional
     * @param array<array-key, SassValue> $named
     */
    private function getFunction(
        array $positional,
        array $named,
        ?BuiltinCallContext $context,
    ): SassValue {
        $name     = $this->requiredString($positional, 'meta.get-function');
        $cssValue = $named['css'] ?? null;

        if ($cssValue instanceof SassBoolean && $cssValue->value) {
            return new SassFunctionRef($name, css: true);
        }

        $scope      = $this->scopeFromContext($context);
        $moduleNode = $named['module'] ?? null;

        $module = $moduleNode === null
            ? null
            : $this->resolveModuleValue($moduleNode, $scope);

        if ($module !== null) {
            $moduleName = $module->name;

            $builtinBinding = $moduleName !== null
                ? $context?->registry?->resolveBuiltinFunctionBinding($name, $moduleName)
                : null;

            $moduleScope      = $module->scope;
            $lockedDefinition = $moduleScope?->findModuleFunction($name);

            if ($builtinBinding === null && $lockedDefinition !== null) {
                return new SassFunctionRef(
                    $name,
                    $moduleName,
                    $moduleScope,
                    $lockedDefinition,
                );
            }

            if ($builtinBinding === null && $moduleScope !== null) {
                $builtinBinding = $context?->registry?->resolveForwardedFunctionBinding($moduleScope, $name);
            }

            if ($builtinBinding === null) {
                throw ModuleResolutionException::callableNotFound(
                    $this->builtinErrorContext('meta.get-function'),
                    $name,
                    $moduleName,
                );
            }

            return new SassFunctionRef(
                $name,
                module: $moduleName,
                builtinBinding: $builtinBinding,
            );
        }

        $definition = $scope->findFunction($name);

        if ($definition !== null) {
            return new SassFunctionRef(
                $name,
                capturedScope: $scope,
                lockedDefinition: $definition->definition,
            );
        }

        $builtinBinding = $scope->findImportedBuiltinFunction($name)
            ?? $context?->registry?->resolveBuiltinFunctionBinding($name);

        if ($builtinBinding === null) {
            throw ModuleResolutionException::callableNotFound(
                $this->builtinErrorContext('meta.get-function'),
                $name,
            );
        }

        return new SassFunctionRef($name, builtinBinding: $builtinBinding);
    }

    /**
     * @param array<int, SassValue> $positional
     * @param array<array-key, SassValue> $named
     */
    private function getMixin(
        array $positional,
        array $named,
        ?BuiltinCallContext $context,
    ): SassValue {
        $name   = $this->requiredString($positional, 'meta.get-mixin');
        $scope  = $this->scopeFromContext($context);
        $module = $this->resolveModule($positional, $named, $scope);

        if ($module !== null) {
            $moduleScope      = $module->scope;
            $moduleName       = $module->name;
            $lockedDefinition = $moduleScope?->findModuleMixin($name);

            if ($lockedDefinition !== null) {
                $refName = $moduleName !== null ? $moduleName . '.' . $name : $name;

                return new SassMixin($refName, $lockedDefinition);
            }

            $binding = BuiltinMixinResolver::resolve(
                $moduleScope,
                $name,
                $context?->registry?->resolveModuleAlias($moduleName ?? '') ?? $moduleName,
            );

            if ($binding !== null) {
                return new SassMixin(
                    $moduleName !== null ? $moduleName . '.' . $name : $name,
                    builtinBinding: $binding,
                );
            }

            throw ModuleResolutionException::callableNotFound(
                $this->builtinErrorContext('meta.get-mixin'),
                $name,
                $moduleName,
            );
        }

        $lockedDefinition = $scope->findMixin($name)?->definition;

        if ($lockedDefinition !== null) {
            return new SassMixin($name, $lockedDefinition);
        }

        $binding = $scope->findImportedBuiltinMixin($name);

        if ($binding !== null) {
            return new SassMixin($name, builtinBinding: $binding);
        }

        throw ModuleResolutionException::callableNotFound(
            $this->builtinErrorContext('meta.get-mixin'),
            $name,
        );
    }

    /**
     * @param array<int, SassValue> $positional
     */
    private function getModule(array $positional, ?BuiltinCallContext $context): SassValue
    {
        $name  = $this->requiredString($positional, 'meta.get-module');
        $scope = $this->scopeFromContext($context);

        $builtinName = $context?->registry?->resolveModuleAlias($name);
        $moduleScope = $scope->getModule($name);

        if ($builtinName !== null) {
            return new SassModule(scope: $moduleScope, builtinName: $builtinName);
        }

        if ($moduleScope !== null) {
            return new SassModule(scope: $moduleScope);
        }

        throw ModuleResolutionException::unknownNamespace($name);
    }

    /**
     * @param array<int, SassValue> $positional
     * @param array<array-key, SassValue> $named
     */
    private function globalVariableExists(
        array $positional,
        array $named,
        ?BuiltinCallContext $context,
    ): SassValue {
        $this->warnAboutDeprecatedMetaFunction(
            $context,
            'global-variable-exists',
            $positional,
        );

        $name   = $this->requiredString($positional, 'meta.global-variable-exists');
        $scope  = $this->scopeFromContext($context);
        $module = $this->resolveModule($positional, $named, $scope);

        if ($module !== null) {
            $moduleScope = $this->requireModuleScope($module);

            return SassBoolean::fromBool($moduleScope->findModuleVariableEntry($name) !== null);
        }

        return SassBoolean::fromBool(
            $this->variableIsVisibleAtCallSite($scope->getGlobalScope(), $name, $context),
        );
    }

    /**
     * @param array<int, SassValue> $positional
     */
    private function inspect(array $positional): SassValue
    {
        return new SassString($this->formatForInspect($positional[0]));
    }

    /**
     * @param array<int, SassValue> $positional
     */
    private function keywords(array $positional): SassMap
    {
        $value = $positional[0];

        if (! $value instanceof SassArgumentList) {
            throw new InvalidArgumentTypeException(
                $this->builtinCallReference('meta.keywords'),
                'arglist',
                $this->typeOfValue($value)->value,
            );
        }

        $pairs = [];

        foreach ($value->keywords as $name => $keywordValue) {
            $pairs[] = ['key' => new SassString((string) $name), 'value' => $keywordValue];
        }

        return new SassMap($pairs);
    }

    /**
     * @param array<int, SassValue> $positional
     * @param array<array-key, SassValue> $named
     */
    private function mixinExists(
        array $positional,
        array $named,
        ?BuiltinCallContext $context,
    ): SassValue {
        $this->warnAboutDeprecatedMetaFunction($context, 'mixin-exists', $positional);

        $name   = $this->requiredString($positional, 'meta.mixin-exists');
        $scope  = $this->scopeFromContext($context);
        $module = $this->resolveModule($positional, $named, $scope);

        if ($module !== null) {
            $moduleScope = $this->requireModuleScope($module);

            return SassBoolean::fromBool(
                $moduleScope->findModuleMixin($name) !== null
                || BuiltinMixinResolver::resolve(
                    $moduleScope,
                    $name,
                    $context?->registry?->resolveModuleAlias($module->name ?? '') ?? $module->name,
                ) !== null,
            );
        }

        return SassBoolean::fromBool($this->mixinIsVisibleAtCallSite($scope, $name, $context));
    }

    /**
     * @param array<int, SassValue> $positional
     */
    private function moduleFunctions(array $positional, ?BuiltinCallContext $context): SassValue
    {
        $module = $this->resolveModuleValue(
            $positional[0],
            $this->scopeFromContext($context),
        );

        $moduleName = $module->name;

        if ($moduleName !== null && $context !== null && $context->registry !== null) {
            $registry         = $context->registry;
            $builtinFunctions = $registry->moduleFunctionsByAlias($moduleName);

            if ($builtinFunctions !== null) {
                $pairs = [];

                foreach ($builtinFunctions as $function) {
                    $pairs[] = ['key' => new SassString($function, true), 'value' => new SassFunctionRef(
                        $function,
                        $moduleName,
                        builtinBinding: $registry->resolveBuiltinFunctionBinding($function, $moduleName),
                    )];
                }

                return new SassMap($pairs);
            }
        }

        $moduleScope = $this->requireModuleScope($module);
        $pairs       = [];

        foreach ($context?->registry?->forwardedFunctionBindings($moduleScope) ?? [] as $name => $binding) {
            $pairs[] = ['key' => new SassString($name, true), 'value' => new SassFunctionRef($name, $moduleName, builtinBinding: $binding)];
        }

        foreach ($moduleScope->getModuleFunctions() as $name => $function) {
            $pairs[] = ['key' => new SassString($name, true), 'value' => new SassFunctionRef(
                $name,
                $moduleName,
                $moduleScope,
                $function,
            )];
        }

        return new SassMap($pairs);
    }

    /**
     * @param array<int, SassValue> $positional
     */
    private function moduleMixins(array $positional, ?BuiltinCallContext $context): SassValue
    {
        $module = $this->resolveModuleValue(
            $positional[0],
            $this->scopeFromContext($context),
        );

        $moduleName = $module->name;

        $isMeta = $moduleName !== null
            && $context?->registry?->resolveModuleAlias($moduleName) === 'meta';

        $scope = $module->scope;

        if ($scope === null && ! $isMeta) {
            throw ModuleResolutionException::unknownNamespace($moduleName ?? '');
        }

        $prefix = $moduleName !== null ? $moduleName . '.' : '';
        $pairs  = [];

        foreach (BuiltinMixinResolver::exports($scope, $isMeta ? 'meta' : null) as $name => $binding) {
            $pairs[] = ['key' => new SassString($name, true), 'value' => new SassMixin($prefix . $name, builtinBinding: $binding)];
        }

        foreach ($scope?->getModuleMixins() ?? [] as $name => $mixin) {
            $pairs[] = ['key' => new SassString($name, true), 'value' => new SassMixin(
                $prefix . $name,
                $mixin,
            )];
        }

        return new SassMap($pairs);
    }

    /**
     * @param array<int, SassValue> $positional
     */
    private function moduleVariables(array $positional, ?BuiltinCallContext $context): SassValue
    {
        $module = $this->resolveModuleValue($positional[0], $this->scopeFromContext($context));
        $scope  = $this->requireModuleScope($module);
        $pairs  = [];

        foreach ($scope->getModuleVariables() as $name => $value) {
            $pairs[] = ['key' => new SassString($name, true), 'value' => $value];
        }

        return new SassMap($pairs);
    }

    /**
     * @param array<int, SassValue> $positional
     */
    private function typeOf(array $positional): SassValue
    {
        return new SassString($this->typeOfValue($positional[0])->value);
    }

    /**
     * @param array<int, SassValue> $positional
     * @param array<array-key, SassValue> $named
     */
    private function variableExists(
        array $positional,
        ?BuiltinCallContext $context,
        array $named = [],
    ): SassValue {
        $this->warnAboutDeprecatedMetaFunction($context, 'variable-exists', $positional);

        $name   = $this->requiredString($positional, 'meta.variable-exists');
        $scope  = $this->scopeFromContext($context);
        $module = $this->resolveModule($positional, $named, $scope);

        if ($module !== null) {
            $moduleScope = $this->requireModuleScope($module);

            return SassBoolean::fromBool($moduleScope->findModuleVariableEntry($name) !== null);
        }

        return SassBoolean::fromBool($this->variableIsVisibleAtCallSite($scope, $name, $context));
    }

    /**
     * @param array<int, SassValue> $positional
     */
    private function warnAboutDeprecatedMetaFunction(
        ?BuiltinCallContext $context,
        string $name,
        array $positional,
    ): void {
        if (! ($this->activeBuiltinContext?->isGlobalBuiltinCall() ?? true)) {
            return;
        }

        $suggestions = 'meta.' . $name . '(' . implode(', ', $this->describeArguments($positional)) . ')';

        $context?->warnAboutDeprecatedBuiltinFunction(
            $this->activeBuiltinContext->builtinDisplayName ?? 'meta.' . $name,
            $suggestions,
        );
    }

    /**
     * @return array<int, AstNode>|null
     */
    private function resolveMixinBody(Scope $scope, string $reference): ?array
    {
        if (NameHelper::hasNamespace($reference)) {
            $parts       = NameHelper::splitNamespacedName($reference);
            $moduleScope = $scope->getModule($parts['namespace']);

            return $moduleScope?->findModuleMixin($parts['member'])?->body;
        }

        if (! $scope->hasMixin($reference)) {
            return null;
        }

        $mixinData = $scope->getMixin($reference);

        return $mixinData->body;
    }

    /**
     * @param array<array-key, AstNode> $body
     */
    private function mixinBodyAcceptsContent(array $body): bool
    {
        foreach ($body as $node) {
            if ($node instanceof ContentNode) {
                return true;
            }

            if ($this->nodeContainsContentDirective($node)) {
                return true;
            }
        }

        return false;
    }

    private function nodeContainsContentDirective(AstNode $node): bool
    {
        if ($node instanceof IncludeNode) {
            return $this->mixinBodyAcceptsContent($node->contentBlock);
        }

        if (
            $node instanceof DirectiveNode
            || $node instanceof EachNode
            || $node instanceof ForNode
            || $node instanceof WhileNode
            || $node instanceof SupportsNode
            || $node instanceof AtRootNode
        ) {
            return $this->mixinBodyAcceptsContent($node->body);
        }

        if ($node instanceof IfNode) {
            if (
                $this->mixinBodyAcceptsContent($node->body)
                || $this->mixinBodyAcceptsContent($node->elseBody)
            ) {
                return true;
            }

            foreach ($node->elseIfBranches as $branch) {
                if ($this->mixinBodyAcceptsContent($branch->body)) {
                    return true;
                }
            }
        }

        if ($node instanceof RuleNode) {
            return $this->mixinBodyAcceptsContent($node->children);
        }

        return false;
    }

    /**
     * @param array<int, SassValue> $positional
     */
    private function requiredString(array $positional, string $context): string
    {
        if (! ($positional[0] instanceof SassString)) {
            throw new MissingFunctionArgumentsException(
                $this->builtinErrorContext($context),
                'a string argument',
            );
        }

        return $positional[0]->value;
    }

    private function mixinReferenceName(SassValue $value): ?string
    {
        if ($value instanceof SassMixin) {
            return $value->name;
        }

        if ($value instanceof SassString) {
            return $value->value;
        }

        return null;
    }

    /**
     * @param array<int, SassValue> $arguments
     * @return array<int, string>
     */
    private function describeArguments(array $arguments): array
    {
        return array_map($this->formatValue(...), $arguments);
    }

    private function mixinIsVisibleAtCallSite(
        Scope $scope,
        string $name,
        ?BuiltinCallContext $context,
    ): bool {
        $definition = $scope->findMixin($name);

        return $definition !== null
            ? $this->isDeclaredBeforeCall($definition, $context, true)
            : $scope->findImportedBuiltinMixin($name) !== null;
    }

    private function variableIsVisibleAtCallSite(
        Scope $scope,
        string $name,
        ?BuiltinCallContext $context,
    ): bool {
        $definition = $scope->findVariableDefinition($name);

        return $definition !== null && (
            $definition->scope->isImportedMember($name, ModuleMemberKind::Variable)
            || $this->isDeclaredBeforeCall($definition, $context)
        );
    }

    private function isDeclaredBeforeCall(
        ScopedCallableDefinition|VariableDefinition|null $definition,
        ?BuiltinCallContext $context,
        bool $allowCapturedScope = false,
    ): bool {
        if ($definition === null) {
            return false;
        }

        $callLine = $context?->callLine;

        if ($callLine === null) {
            return true;
        }

        if ($allowCapturedScope && $definition instanceof ScopedCallableDefinition) {
            if ($definition->isCapturedOutsideScope()) {
                return true;
            }

            return $definition->line() < $callLine;
        }

        return $definition->line() < $callLine;
    }

    /**
     * @param array<int, SassValue> $positional
     * @param array<array-key, SassValue> $named
     */
    private function resolveModule(
        array $positional,
        array $named,
        Scope $scope,
    ): ?ResolvedModule {
        $moduleNode = $named['module'] ?? ($positional[1] ?? null);

        return $moduleNode === null ? null : $this->resolveModuleValue($moduleNode, $scope);
    }

    private function resolveModuleValue(SassValue $moduleNode, Scope $scope): ResolvedModule
    {
        if ($moduleNode instanceof SassModule) {
            return new ResolvedModule($moduleNode->scope, $moduleNode->builtinName);
        }

        if (! ($moduleNode instanceof SassString)) {
            throw new InvalidArgumentTypeException(
                'meta module argument',
                'string',
                get_debug_type($moduleNode),
            );
        }

        return new ResolvedModule($scope->getModule($moduleNode->value), $moduleNode->value);
    }

    private function requireModuleScope(ResolvedModule $module): Scope
    {
        if ($module->scope === null) {
            throw ModuleResolutionException::unknownNamespace($module->name ?? '');
        }

        return $module->scope;
    }

    private function scopeFromContext(?BuiltinCallContext $context): Scope
    {
        if ($context === null || $context->environment === null) {
            throw new LogicException('Meta functions require compiler evaluation context.');
        }

        $environment = $context->environment;

        return $environment->getCurrentScope();
    }

    private function formatValue(SassValue $node): string
    {
        static $serializer = null;

        if (! $serializer instanceof ValueSerializer) {
            $serializer = new ValueSerializer();
        }

        return $serializer->serialize($node);
    }

    private function typeOfValue(SassValue $value): SassValueType
    {
        if ($value instanceof SassCssFunction) {
            return $value->name === 'url' ? SassValueType::String : SassValueType::Function;
        }

        return SassValueType::fromValue($value);
    }

    private function formatForInspect(SassValue $node): string
    {
        if ($node instanceof SassArgumentList) {
            return $this->inspectList(
                new SassList($node->items, $node->separator, $node->bracketed),
            );
        }

        if ($node instanceof SassList) {
            return $this->inspectList($node);
        }

        if ($node instanceof SassMap) {
            return $this->inspectMap($node);
        }

        return $this->formatValue($node);
    }

    private function inspectList(SassList $node): string
    {
        $items = [];

        foreach ($node->items as $item) {
            $items[] = $this->inspectListItem($item, $node->separator);
        }

        if ($items === []) {
            return $node->bracketed ? '[]' : '()';
        }

        $sep = match ($node->separator) {
            'comma' => ', ',
            'slash' => ' / ',
            default => ' ',
        };

        $result = implode($sep, $items);

        if ($node->bracketed) {
            if (count($items) === 1 && $node->separator === 'comma') {
                return '[' . $result . ',]';
            }

            return '[' . $result . ']';
        }

        if (count($items) === 1) {
            if ($node->separator === 'comma') {
                return '(' . $result . ',)';
            }

            if ($node->separator === 'slash') {
                return '(' . $items[0] . '/)';
            }
        }

        return $result;
    }

    private function inspectListItem(SassValue $node, string $parentSeparator): string
    {
        if ($node instanceof SassList) {
            $inner = $this->inspectList($node);

            if (str_starts_with($inner, '(') || str_starts_with($inner, '[')) {
                return $inner;
            }

            if (
                $node->separator === 'comma'
                || $node->parenthesized
                || $parentSeparator === 'space'
            ) {
                return '(' . $inner . ')';
            }

            return $inner;
        }

        if ($node instanceof SassMap) {
            return $this->inspectMap($node);
        }

        return $this->formatValue($node);
    }

    private function inspectMap(SassMap $node): string
    {
        $parts = [];

        foreach ($node->pairs as $pair) {
            $parts[] = $this->inspectMapItem($pair['key'])
                . ': '
                . $this->inspectMapItem($pair['value']);
        }

        return '(' . implode(', ', $parts) . ')';
    }

    private function inspectMapItem(SassValue $node): string
    {
        if ($node instanceof SassArgumentList) {
            $node = new SassList($node->items, $node->separator, $node->bracketed);
        }

        if ($node instanceof SassList && $node->separator === 'comma' && ! $node->bracketed) {
            return '(' . $this->inspectList($node) . ')';
        }

        return $this->formatForInspect($node);
    }
}
