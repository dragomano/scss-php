<?php

declare(strict_types=1);

namespace Bugo\SCSS\Services;

use Bugo\SCSS\Builtins\Color\Support\ColorChannelList;
use Bugo\SCSS\Builtins\FunctionRegistry;
use Bugo\SCSS\Exceptions\InvalidCssValueException;
use Bugo\SCSS\Exceptions\ModuleResolutionException;
use Bugo\SCSS\Exceptions\UndefinedSymbolException;
use Bugo\SCSS\Exceptions\UnknownSassFunctionException;
use Bugo\SCSS\Nodes\FunctionNode;
use Bugo\SCSS\Nodes\ListNode;
use Bugo\SCSS\Nodes\SpreadArgumentNode;
use Bugo\SCSS\Nodes\StringNode;
use Bugo\SCSS\Nodes\VariableReferenceNode;
use Bugo\SCSS\Output\CssArgumentSerializer;
use Bugo\SCSS\Output\ValueSerializerInterface;
use Bugo\SCSS\Parser\Support\NameHelper;
use Bugo\SCSS\Runtime\BuiltinCallContext;
use Bugo\SCSS\Runtime\BuiltinFunctionBinding;
use Bugo\SCSS\Runtime\CallableDefinition;
use Bugo\SCSS\Runtime\Environment;
use Bugo\SCSS\Runtime\FunctionInvokerInterface;
use Bugo\SCSS\Runtime\ResolvedCallArguments;
use Bugo\SCSS\Runtime\Scope;
use Bugo\SCSS\Style;
use Bugo\SCSS\Values\CssFunctionResult;
use Bugo\SCSS\Values\CssValueValidator;
use Bugo\SCSS\Values\SassCalculation;
use Bugo\SCSS\Values\SassCssFunction;
use Bugo\SCSS\Values\SassFunctionRef;
use Bugo\SCSS\Values\SassModule;
use Bugo\SCSS\Values\SassNull;
use Bugo\SCSS\Values\SassString;
use Bugo\SCSS\Values\SassValue;
use Closure;
use Override;
use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;
use Throwable;

use function array_map;
use function count;
use function ctype_alnum;
use function ctype_alpha;
use function str_contains;
use function str_ends_with;
use function str_starts_with;
use function strlen;
use function strtolower;
use function substr;

/**
 * @phpstan-type ResolvedUserFunction array{name: string, definition: CallableDefinition}
 * @psalm-type ResolvedUserFunction array{name: string, definition: CallableDefinition}
 */
final readonly class FunctionCallEvaluator implements FunctionInvokerInterface
{
    private const array STRING_FUNCTION_NAMES = [
        'quote'                => true,
        'str-index'            => true,
        'str-insert'           => true,
        'str-length'           => true,
        'str-slice'            => true,
        'string.index'         => true,
        'string.insert'        => true,
        'string.length'        => true,
        'string.quote'         => true,
        'string.slice'         => true,
        'string.split'         => true,
        'string.to-lower-case' => true,
        'string.to-upper-case' => true,
        'string.unquote'       => true,
        'to-lower-case'        => true,
        'to-upper-case'        => true,
        'unquote'              => true,
    ];

    public function __construct(
        private FunctionRegistry $functionRegistry,
        private Style $style,
        private UserFunctionExecutor $userFunction,
        private CallArgumentResolver $callArguments,
        private CssArgumentEvaluator $cssArguments,
        private CalculationEvaluator $calculation,
        private ConditionalEvaluator $conditional,
        private DiagnosticService $diagnostics,
        private AstValueEvaluatorInterface $valueEvaluator,
        private SlashDivisionEvaluator $slashDivisionValueEvaluator,
        private LoggerInterface $logger,
        private ModuleReferenceLoaderInterface $moduleLoader,
        private ValueSerializerInterface $valueSerializer,
        private MetaModuleConfiguration $moduleConfiguration,
        private bool $dartSassCompatibility = false,
    ) {}

    /**
     * @throws Throwable
     */
    public function evaluate(FunctionNode $node, Environment $env): SassValue
    {
        if ($env->plainCss && ($node->name === 'alpha' || $node->name === 'opacity')) {
            return $this->evaluateCssFunction($node, $env);
        }

        if ($node->dynamicName !== null) {
            $dynamicNameNode = $this->valueEvaluator->evaluate($node->dynamicName, $env);

            $node = new FunctionNode(
                name: $this->valueSerializer->serialize($dynamicNameNode, $this->style),
                arguments: $node->arguments,
                line: $node->line,
            );

            return $this->evaluateCssFunction($node, $env);
        }

        if (
            str_starts_with($node->name, '--')
            || NameHelper::isSpecialCssFunctionName($node->name)
        ) {
            return $this->evaluateBuiltinOrCssFunction($node, $env);
        }

        $currentScope = $env->getCurrentScope();

        if (str_ends_with($node->name, '.load') && NameHelper::hasNamespace($node->name)) {
            $parts     = NameHelper::splitQualifiedName($node->name);
            $namespace = $parts['namespace'];

            if (
                $currentScope->getModule($namespace) !== null
                && $this->functionRegistry->resolveModuleAlias($namespace) === 'meta'
            ) {
                return $this->handleMetaLoad($node, $env);
            }
        }

        $name      = $node->name;
        $namespace = null;

        if (NameHelper::hasNamespace($name)) {
            $parts     = NameHelper::splitQualifiedName($name);
            $namespace = $parts['namespace'];
            $name      = $parts['member'] ?? '';
        }

        $target = $this->resolveFunctionTarget($name, $currentScope, $namespace);

        if ($target !== null && ! $target instanceof BuiltinFunctionBinding) {
            $arguments = $this->callArguments->resolveCallArguments(
                $node->arguments,
                $env,
                callSite: $node,
            );

            return $this->userFunction->executeDefinition(
                $target['name'],
                $target['definition'],
                $arguments->positional,
                $arguments->named,
                $env,
                $arguments->separator,
            );
        }

        if ($target !== null) {
            return $this->evaluateBuiltinOrCssFunction(
                new FunctionNode(
                    name: $target->module . '.' . $target->name,
                    arguments: $node->arguments,
                    line: $node->line,
                    modernSyntax: $node->modernSyntax,
                    parenthesized: $node->parenthesized,
                ),
                $env,
                $target,
            );
        }

        if ($namespace !== null && $this->isSassIdentifier(
            $namespace,
        ) && $this->isSassIdentifier($name)) {
            $module = $this->functionRegistry->resolveModuleAlias($namespace);
            if ($module === null) {
                throw ModuleResolutionException::unknownNamespace($namespace);
            }

            if (! $this->functionRegistry->hasFunction($name, $namespace)) {
                throw new UnknownSassFunctionException($module, $name);
            }
        }

        return $this->evaluateBuiltinOrCssFunction($node, $env);
    }

    /** @param Closure(string): void|null $logWarning */
    #[Override]
    public function invokeFunctionReference(
        SassFunctionRef $reference,
        ResolvedCallArguments $arguments,
        Environment $env,
        int $line = 0,
        ?Closure $logWarning = null,
    ): SassValue {
        if ($reference->css) {
            return $this->buildCssInvocation($reference->name, $arguments);
        }

        $name = $reference->module === null
            ? $reference->name
            : $reference->module . '.' . $reference->name;

        $definition = $reference->lockedDefinition
            ?? $reference->capturedScope?->findFunction($reference->name)?->definition;

        if ($definition !== null) {
            return $this->userFunction->executeDefinition(
                $name,
                $definition,
                $arguments->positional,
                $arguments->named,
                $env,
                $arguments->separator,
            );
        }

        $target = $reference->builtinBinding
            ?? $this->resolveFunctionTarget(
                $reference->name,
                $env->getCurrentScope(),
                $reference->module,
            );

        if ($target !== null && ! $target instanceof BuiltinFunctionBinding) {
            return $this->userFunction->executeDefinition(
                $target['name'],
                $target['definition'],
                $arguments->positional,
                $arguments->named,
                $env,
                $arguments->separator,
            );
        }

        $binding = $target;

        if (
            $binding === null
            && (
                $reference->module !== null
                || ! str_contains($reference->name, '.')
            )
        ) {
            $binding = $this->functionRegistry->resolveBuiltinFunctionBinding(
                $reference->name,
                $reference->module,
            );
        }

        if ($binding === null) {
            return $this->buildCssInvocation($reference->name, $arguments);
        }

        $context = new BuiltinCallContext(
            environment: $env,
            registry: $this->functionRegistry,
            logWarning: $logWarning ?? $this->buildWarningEmitter($line),
            callLine: $line,
            functionInvoker: $this,
            dartSassCompatibility: $this->dartSassCompatibility,
        );

        $resolved = $this->functionRegistry->tryCallBinding($binding, $arguments, $context);

        if ($resolved instanceof SassCssFunction) {
            return $this->buildCssInvocation(
                $resolved->name,
                new ResolvedCallArguments($resolved->arguments, []),
            );
        }

        if ($resolved !== null) {
            return $resolved;
        }

        return $this->buildCssInvocation($binding->globalName ?? $binding->name, $arguments);
    }

    private function buildCssInvocation(
        string $name,
        ResolvedCallArguments $arguments,
    ): SassString {
        if ($arguments->named !== []) {
            throw InvalidCssValueException::keywordArguments();
        }

        CssValueValidator::validateRestArguments($arguments->positional);

        return CssFunctionResult::fromArgumentTexts(
            $name,
            CssArgumentSerializer::serializeRestArguments(
                $arguments->positional,
                $this->valueSerializer,
            ),
        );
    }

    /** @return ResolvedUserFunction|BuiltinFunctionBinding|null */
    private function resolveFunctionTarget(
        string $name,
        Scope $scope,
        ?string $namespace,
    ): array|BuiltinFunctionBinding|null {
        $moduleScope = $namespace === null ? null : $scope->getModule($namespace);

        if ($moduleScope !== null && $name !== '') {
            $definition = $moduleScope->findModuleFunction($name);

            if ($definition !== null) {
                return ['name' => $name, 'definition' => $definition];
            }
        }

        $qualifiedName = $namespace === null ? $name : $namespace . '.' . $name;
        $definition    = $scope->findFunction($qualifiedName)?->definition;

        if ($definition !== null) {
            return ['name' => $qualifiedName, 'definition' => $definition];
        }

        $binding = $namespace === null
            ? $scope->findImportedBuiltinFunction($name)
            : ($moduleScope !== null && ! $moduleScope->isBuiltinModuleScope() && $name !== ''
                ? $this->functionRegistry->resolveForwardedFunctionBinding($moduleScope, $name)
                : null);

        if ($binding !== null) {
            return $binding;
        }

        if (
            $namespace !== null
            && $moduleScope !== null
            && ! $this->functionRegistry->isBuiltinAlias($namespace)
        ) {
            throw UndefinedSymbolException::function($qualifiedName);
        }

        return null;
    }

    private function isSassIdentifier(string $name): bool
    {
        $length = strlen($name);

        for ($index = 0; $index < $length; $index++) {
            $char = $name[$index];
            if ($char >= "\x80" || $char === '-' || $char === '_') {
                continue;
            }

            if (! ($index === 0 ? ctype_alpha($char) : ctype_alnum($char))) {
                return false;
            }
        }

        return $length > 0;
    }

    private function handleMetaLoad(FunctionNode $node, Environment $env): SassValue
    {
        $resolved = $this->callArguments->resolveCallArguments(
            $node->arguments,
            $env,
            callSite: $node,
        );
        $urlNode  = $resolved->positional[0] ?? $resolved->named['url'] ?? null;

        if (! ($urlNode instanceof SassString)) {
            return new SassCssFunction($node->name, $resolved->positional);
        }

        $configuration = $this->moduleConfiguration->fromArguments(
            $resolved,
            $this->dartSassCompatibility ? 'meta.load()' : null,
        );

        $path = $urlNode->value;

        if (str_starts_with($path, 'sass:')) {
            if ($configuration !== []) {
                throw ModuleResolutionException::builtInModuleConfiguration($path);
            }

            $builtinName = substr($path, 5);
            $moduleScope = $env->getCurrentScope()->getModule($builtinName);

            return new SassModule(scope: $moduleScope, builtinName: $builtinName);
        }

        return $this->moduleLoader->loadModuleReference(
            $path,
            $configuration,
            $env->getCurrentScope()->callableDirectory(),
        );
    }

    private function evaluateCssFunction(
        FunctionNode $node,
        Environment $env,
    ): SassValue {
        $arguments = $this->cssArguments->expandCssCallArguments(
            $node->arguments,
            $env,
            SassCalculation::isCalculationFunctionName($node->name),
        );

        $name = NameHelper::cssFunctionName($node->name);

        CssValueValidator::validateArguments($arguments);

        return new SassCssFunction($name, $arguments, $node->parenthesized);
    }

    /**
     * @throws Throwable
     */
    private function evaluateBuiltinOrCssFunction(
        FunctionNode $node,
        Environment $env,
        ?BuiltinFunctionBinding $binding = null,
    ): SassValue {
        $lowerName = strtolower($node->name);

        if ($binding === null && $lowerName === 'if' && $node->modernSyntax) {
            $value = $this->conditional->evaluateInlineIfFunction(
                $node->name,
                $node->arguments,
                $env,
            );

            if ($value !== null) {
                return $value;
            }
        }

        if ($binding === null && $lowerName === 'not' && count($node->arguments) === 1) {
            $value = $this->conditional->evaluateLogicalList(
                new ListNode([new StringNode('not'), $node->arguments[0]], 'space'),
                $env,
            );

            if ($value !== null) {
                return $value;
            }
        }

        $preserveColorAlpha = ColorChannelList::preservesCallAlpha(
            $lowerName,
            count($node->arguments),
        );

        $sourceArguments = $preserveColorAlpha
            ? array_map(ColorChannelList::preserveAlpha(...), $node->arguments)
            : $node->arguments;

        $isCalculation = SassCalculation::isCalculationFunctionName($node->name);

        try {
            $callArguments = $this->callArguments->resolveCallArguments(
                $sourceArguments,
                $env,
                $isCalculation,
                explicitKeywordsWin: true,
                callSite: $this->spreadWarningSite($node, $binding),
            );
        } catch (Throwable $throwable) {
            if ($binding === null && $lowerName === 'if' && ! $node->modernSyntax) {
                $value = $this->conditional->evaluateInlineIfFunction(
                    $node->name,
                    $node->arguments,
                    $env,
                    allowCssConditions: false,
                );

                if ($value !== null) {
                    return $value;
                }
            }

            throw $throwable;
        }

        if ($binding === null && $lowerName === 'if') {
            if (count($callArguments->positional) >= 2 && ! $node->modernSyntax) {
                $rawCondition = $node->arguments[0] ?? null;

                $condition = $rawCondition instanceof VariableReferenceNode
                    ? '$' . $rawCondition->name
                    : $this->format($callArguments->positional[0]);

                $suggestion = 'if(sass(' . $condition . '): '
                    . $this->format($callArguments->positional[1]);

                if (isset($callArguments->positional[2])) {
                    $suggestion .= '; else: ' . $this->format($callArguments->positional[2]);
                }

                $this->diagnostics->warning(
                    'The Sass if() syntax is deprecated in favor of the modern CSS syntax. '
                    . 'Use `' . $suggestion . ')` instead.',
                    $node->line,
                    $node,
                );
            }

            $value = $this->conditional->evaluateInlineIfFunction(
                $node->name,
                $node->arguments,
                $env,
                allowCssConditions: $node->modernSyntax,
            );

            if ($value !== null) {
                return $value;
            }
        }

        if ($binding === null && $lowerName === 'url') {
            $value = $this->conditional->evaluateSpecialUrlFunction(
                $node->name,
                $callArguments->positional,
                $env,
            );

            if ($value !== null) {
                return $value;
            }
        }

        $simple = null;
        if ($binding === null && $isCalculation && $callArguments->named === []) {
            $simple = $this->calculation->simplifyFunction(
                $lowerName,
                $callArguments->positional,
            );

            if (
                $simple !== null
                && $lowerName !== 'min'
                && $lowerName !== 'max'
                && $lowerName !== 'clamp'
            ) {
                return $simple;
            }
        }

        $context = new BuiltinCallContext(
            $env,
            $this->functionRegistry,
            $this->buildWarningEmitter($node->line, $node),
            null,
            $node->arguments,
            $node->line,
            $this,
            $this->dartSassCompatibility,
        );

        $builtinArguments = isset(self::STRING_FUNCTION_NAMES[$lowerName])
            ? new ResolvedCallArguments(array_map(
                $this->formatStringOperand(...),
                $callArguments->positional,
            ), $callArguments->named)
            : $callArguments;

        $resolved = $binding === null
            ? $this->functionRegistry->tryCall($node->name, $builtinArguments, $context)
            : $this->functionRegistry->tryCallBinding($binding, $builtinArguments, $context);

        if ($resolved !== null) {
            return $this->slashDivisionValueEvaluator->applySlashArithmetic($resolved);
        }

        if ($simple !== null) {
            return $simple;
        }

        $cssName = NameHelper::cssFunctionName($node->name);

        $fallbackArguments = $cssName === $node->name
            && ! $preserveColorAlpha
            && $this->cssArguments->canReuseCallArgumentsForCss($node->arguments)
            ? $callArguments->positional
            : $this->cssArguments->expandCssCallArguments(
                $node->arguments,
                $env,
                $isCalculation,
            );

        CssValueValidator::validateArguments($fallbackArguments);

        return new SassCssFunction($cssName, $fallbackArguments, $node->parenthesized);
    }

    private function formatStringOperand(SassValue $value): SassValue
    {
        return $value instanceof SassCssFunction || $value instanceof SassCalculation
            ? new SassString($this->format($value))
            : $value;
    }

    private function spreadWarningSite(
        FunctionNode $node,
        ?BuiltinFunctionBinding $binding,
    ): ?FunctionNode {
        if ($this->logger instanceof NullLogger) {
            return null;
        }

        if ($binding !== null) {
            return $node;
        }

        foreach ($node->arguments as $argument) {
            if (! $argument instanceof SpreadArgumentNode) {
                continue;
            }

            $parts = NameHelper::splitQualifiedName($node->name);
            $known = $parts['member'] === null
                ? $this->functionRegistry->hasFunction($node->name)
                : $this->functionRegistry->hasFunction($parts['member'], $parts['namespace']);

            return $known ? $node : null;
        }

        return null;
    }

    private function format(SassValue $value): string
    {
        return $value instanceof SassNull
            ? ''
            : $this->valueSerializer->serialize($value, $this->style);
    }

    /**
     * @return Closure(string): void|null
     */
    private function buildWarningEmitter(int $line, ?FunctionNode $origin = null): ?Closure
    {
        if ($this->logger instanceof NullLogger) {
            return null;
        }

        return function (string $message) use ($line, $origin): void {
            $this->diagnostics->warning($message, $line, $origin);
        };
    }
}
