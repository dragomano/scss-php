<?php

declare(strict_types=1);

namespace Bugo\SCSS\Services;

use Bugo\SCSS\Builtins\Color\Conversion\HexColorConverter;
use Bugo\SCSS\Builtins\Color\Support\ColorChannelList;
use Bugo\SCSS\Builtins\FunctionRegistry;
use Bugo\SCSS\Exceptions\MaxIterationsExceededException;
use Bugo\SCSS\Exceptions\ModuleResolutionException;
use Bugo\SCSS\Nodes\AstNode;
use Bugo\SCSS\Nodes\FunctionNode;
use Bugo\SCSS\Nodes\ListNode;
use Bugo\SCSS\Nodes\MapNode;
use Bugo\SCSS\Nodes\NumberNode;
use Bugo\SCSS\Nodes\StringNode;
use Bugo\SCSS\Nodes\VariableReferenceNode;
use Bugo\SCSS\Parser\Support\NameHelper;
use Bugo\SCSS\Runtime\BuiltinCallContext;
use Bugo\SCSS\Runtime\CallableDefinition;
use Bugo\SCSS\Runtime\ColorFunctionValue;
use Bugo\SCSS\Runtime\Environment;
use Bugo\SCSS\Runtime\FunctionInvocation;
use Bugo\SCSS\Runtime\ModuleReference;
use Bugo\SCSS\Runtime\ResolvedCssFunction;
use Bugo\SCSS\States\ModuleState;
use Bugo\SCSS\Style;
use Bugo\SCSS\Utils\NameNormalizer;
use Bugo\SCSS\Values\AstValueInspector;
use Bugo\SCSS\Values\CssValueValidator;
use Bugo\SCSS\Values\SassCalculation;
use Closure;
use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;
use Throwable;

use function array_map;
use function count;
use function implode;
use function min;
use function str_contains;
use function str_starts_with;
use function strlen;
use function strtolower;
use function substr;

final readonly class FunctionCallEvaluator
{
    private const STRING_FUNCTION_NAMES = [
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

    /** @param Closure(): ModuleState $moduleState */
    public function __construct(
        private FunctionRegistry $functionRegistry,
        private Closure $moduleState,
        private Style $style,
        private UserFunctionExecutor $userFunction,
        private CallArgumentResolver $callArguments,
        private CalculationEvaluator $calculation,
        private CalculationArgumentNormalizerInterface $calculationArgumentNormalizer,
        private ConditionalEvaluator $conditional,
        private HexColorConverter $hexColorConverter,
        private DiagnosticDirectiveHandlerInterface $diagnosticHandler,
        private AstValueEvaluatorInterface $valueEvaluator,
        private AstValueFormatterInterface $valueFormatter,
        private AstValueEvaluatorInterface $slashDivisionValueEvaluator,
        private LoggerInterface $logger,
        private ModuleReferenceLoaderInterface $moduleLoader,
    ) {}

    /**
     * @throws Throwable
     */
    public function evaluate(FunctionNode $node, Environment $env): AstNode
    {
        if ($node instanceof ColorFunctionValue) {
            return $node;
        }

        if ($node->dynamicName !== null) {
            $dynamicNameNode = $this->valueEvaluator->evaluate($node->dynamicName, $env);

            $node = new FunctionNode(
                name: $this->valueFormatter->format($dynamicNameNode, $env),
                arguments: $node->arguments,
                line: $node->line,
            );

            return $this->evaluateDynamicNameCssFunction($node, $env);
        }

        if (str_starts_with($node->name, '--') || NameHelper::isSpecialCssFunctionName($node->name)) {
            return $this->evaluateBuiltinOrCssFunction($node, $env);
        }

        if ($this->isMetaLoad($node, $env)) {
            return $this->handleMetaLoad($node, $env);
        }

        $resolvedUserFunction = $this->resolveUserFunction($node, $env);

        if ($resolvedUserFunction !== null) {
            return $this->executeUserFunction($node, $resolvedUserFunction, $env);
        }

        $forwardedBuiltin = $this->resolveForwardedBuiltin($node, $env);

        if ($forwardedBuiltin !== null) {
            return $forwardedBuiltin;
        }

        return $this->evaluateBuiltinOrCssFunction($node, $env);
    }

    public function evaluateInvocation(FunctionInvocation $invocation, Environment $env): AstNode
    {
        $reference  = $invocation->reference;
        $name       = $reference->module === null ? $reference->name : $reference->module . '.' . $reference->name;
        $node       = new FunctionNode($name, $invocation->arguments, $invocation->line);
        $definition = $reference->lockedDefinition
            ?? $reference->capturedScope?->findFunction($reference->name)?->definition;

        if ($definition !== null) {
            return $this->executeUserFunction($node, ['name' => $name, 'definition' => $definition], $env);
        }

        return $this->evaluate($node, $env);
    }

    private function isMetaLoad(FunctionNode $node, Environment $env): bool
    {
        if (! NameHelper::hasNamespace($node->name)) {
            return false;
        }

        $parts = NameHelper::splitQualifiedName($node->name);

        if (NameNormalizer::normalize($parts['member'] ?? '') !== 'load') {
            return false;
        }

        if ($env->getCurrentScope()->getModule($parts['namespace']) === null) {
            return false;
        }

        return $this->functionRegistry->resolveModuleAlias($parts['namespace']) === 'meta';
    }

    private function handleMetaLoad(FunctionNode $node, Environment $env): AstNode
    {
        $resolved = $this->callArguments->resolveCallArguments($node->arguments, $env);
        $urlNode  = $resolved->positional[0] ?? $resolved->named['url'] ?? null;

        if (! ($urlNode instanceof StringNode)) {
            return $node;
        }

        $configuration = $this->extractWithConfiguration($resolved->named['with'] ?? null);
        $path          = $urlNode->value;

        if (str_starts_with($path, 'sass:')) {
            if ($configuration !== []) {
                throw ModuleResolutionException::builtInModuleConfiguration($path);
            }

            $builtinName = substr($path, 5);
            $moduleScope = $env->getCurrentScope()->getModule($builtinName);

            return new ModuleReference(scope: $moduleScope, builtinName: $builtinName);
        }

        return $this->moduleLoader->loadModuleReference($path, $configuration);
    }

    /**
     * @return array<string, AstNode>
     */
    private function extractWithConfiguration(?AstNode $value): array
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

    private function resolveForwardedBuiltin(FunctionNode $node, Environment $env): ?AstNode
    {
        if (! NameHelper::hasNamespace($node->name)) {
            return null;
        }

        $parts     = NameHelper::splitQualifiedName($node->name);
        $namespace = $parts['namespace'];
        $member    = $parts['member'] ?? '';

        if ($member === '') {
            return null;
        }

        $moduleScope = $env->getCurrentScope()->getModule($namespace);

        if ($moduleScope === null) {
            return null;
        }

        $normalizedMember = NameNormalizer::normalize($member);

        foreach ($moduleScope->getForwardedBuiltins() as $forwarded) {
            $prefix = $forwarded['prefix'] ?? null;
            $prefix = $prefix === null ? null : NameNormalizer::normalize($prefix);

            $candidate = $normalizedMember;

            if ($prefix !== null && $prefix !== '') {
                if (! str_starts_with($normalizedMember, $prefix)) {
                    continue;
                }

                $candidate = substr($normalizedMember, strlen($prefix));

                if ($candidate === '') {
                    continue;
                }
            }

            $context = new BuiltinCallContext(
                $env,
                $this->functionRegistry,
                $this->buildWarningEmitter($env, $node),
                null,
                $node->arguments,
                $node->line,
            );

            $result = $this->functionRegistry->tryCallForwardedBuiltin(
                $forwarded['module'],
                $candidate,
                $node->arguments,
                $context,
            );

            if ($result !== null) {
                return $result;
            }
        }

        return null;
    }

    /**
     * @return array{name: string, definition: CallableDefinition}|null
     */
    private function resolveUserFunction(FunctionNode $node, Environment $env): ?array
    {
        $currentScope     = $env->getCurrentScope();
        $userFunction     = null;
        $userFunctionName = $node->name;

        if (NameHelper::hasNamespace($node->name)) {
            $parts = NameHelper::splitQualifiedName($node->name);

            $namespace    = $parts['namespace'];
            $functionName = $parts['member'] ?? '';
            $moduleScope  = $currentScope->getModule($namespace);

            if ($functionName !== '' && $moduleScope !== null) {
                $userFunction = $moduleScope->findFunction($functionName)?->definition;
            }

            if ($userFunction !== null) {
                $userFunctionName = $functionName;
            }
        }

        $userFunction ??= $currentScope->findFunction($node->name)?->definition;

        if ($userFunction === null) {
            return null;
        }

        return [
            'name'       => $userFunctionName,
            'definition' => $userFunction,
        ];
    }

    /**
     * @param array{name: string, definition: CallableDefinition} $resolvedUserFunction
     */
    private function executeUserFunction(FunctionNode $node, array $resolvedUserFunction, Environment $env): AstNode
    {
        $resolved             = $this->callArguments->resolveCallArguments($node->arguments, $env);
        $positionalArguments  = $resolved->positional;
        $namedArguments       = $resolved->named;
        $restSeparator        = $resolved->separator;

        $state = ($this->moduleState)();

        if (++$state->callDepth > 100) {
            $state->callDepth--;

            throw new MaxIterationsExceededException('@function');
        }

        try {
            return $this->userFunction->executeDefinition(
                $resolvedUserFunction['name'],
                $resolvedUserFunction['definition'],
                $positionalArguments,
                $namedArguments,
                $env,
                $restSeparator,
            );
        } finally {
            $state->callDepth--;
        }
    }

    private function isFinalSerializedColorResult(FunctionNode $node): bool
    {
        $name = strtolower($node->name);

        if ($name === 'hsl' || $name === 'hsla') {
            foreach ($node->arguments as $argument) {
                if ($argument instanceof ListNode) {
                    foreach ($argument->items as $item) {
                        if ($item instanceof StringNode && AstValueInspector::isNoneKeyword($item)) {
                            return true;
                        }
                    }

                    continue;
                }

                if ($argument instanceof NumberNode && ! $argument->isLiteral) {
                    return true;
                }
            }

            return false;
        }

        if ($name !== 'rgb' && $name !== 'rgba') {
            return false;
        }

        $hasPercentage = false;
        $hasMissing    = false;

        foreach ($node->arguments as $argument) {
            if ($argument instanceof ListNode) {
                foreach ($argument->items as $item) {
                    if ($item instanceof StringNode) {
                        if (AstValueInspector::isNoneKeyword($item)) {
                            $hasMissing = true;
                        }
                    }
                }

                continue;
            }

            if ($argument instanceof StringNode) {
                if (AstValueInspector::isNoneKeyword($argument)) {
                    $hasMissing = true;

                    continue;
                }

                return false;
            }

            if (! $argument instanceof NumberNode) {
                return false;
            }

            if ($argument->unit === '%') {
                $hasPercentage = true;
            }
        }

        return $hasPercentage || $hasMissing;
    }

    private function evaluateDynamicNameCssFunction(FunctionNode $node, Environment $env): AstNode
    {
        $arguments = $this->callArguments->expandCssCallArguments(
            $node->arguments,
            $env,
            SassCalculation::isCalculationFunctionName($node->name),
        );

        CssValueValidator::validateArguments($arguments);

        $cssName = $this->namespaceMember($node->name);

        if (str_contains($node->name, ':')) {
            $cssName = $node->name;
        }

        return new FunctionNode(
            name: $cssName,
            arguments: $this->calculationArgumentNormalizer->normalize($cssName, $arguments),
            line: $node->line,
            parenthesized: $node->parenthesized,
        );
    }

    private function namespaceMember(string $name): string
    {
        if (
            ! NameHelper::hasNamespace($name)
            || str_contains($name, '(')
            || str_contains($name, ')')
            || str_contains($name, '"')
            || str_contains($name, "'")
            || str_contains($name, '/')
        ) {
            return $name;
        }

        return NameHelper::splitNamespacedName($name)['member'];
    }

    /**
     * @throws Throwable
     */
    private function evaluateBuiltinOrCssFunction(FunctionNode $node, Environment $env): AstNode
    {
        $lowerName = strtolower($node->name);

        if ($lowerName === 'not' && count($node->arguments) === 1) {
            $logical = $this->conditional->evaluateLogicalList(
                new ListNode([new StringNode('not'), $node->arguments[0]], 'space'),
                $env,
            );

            if ($logical !== null) {
                return $logical;
            }
        }

        $isModernIf = $lowerName === 'if' && $node->modernSyntax;

        $preserveColorAlpha = ColorChannelList::preservesCallAlpha(
            $lowerName,
            count($node->arguments),
        );

        if ($isModernIf) {
            $arguments = $node->arguments;
        } else {
            try {
                $arguments = $this->callArguments->expandCallArguments(
                    $preserveColorAlpha
                        ? array_map(ColorChannelList::preserveAlpha(...), $node->arguments)
                        : $node->arguments,
                    $env,
                    SassCalculation::isCalculationFunctionName($node->name),
                );
            } catch (Throwable $expandFailure) {
                if ($lowerName === 'if' && ! $node->modernSyntax) {
                    $inlineFallback = $this->conditional->evaluateInlineIfFunction(
                        $node->name,
                        $node->arguments,
                        $env,
                    );

                    if ($inlineFallback !== null) {
                        return $inlineFallback;
                    }
                }

                throw $expandFailure;
            }

            $arguments = $this->calculationArgumentNormalizer->normalize(
                $node->name,
                $arguments,
            );

            $this->restoreCalcParenthesized($arguments, $node->arguments);

            if (
                ($lowerName === 'channel' || $lowerName === 'color.channel')
                && isset($node->arguments[0])
                && $node->arguments[0] instanceof FunctionNode
                && strtolower($node->arguments[0]->name) === 'hwb'
            ) {
                $arguments[0] = $node->arguments[0];
            }
        }

        if ($lowerName === 'if' && count($arguments) >= 2 && ! $node->modernSyntax) {
            $rawCond = $node->arguments[0] ?? $arguments[0];
            $condStr = $rawCond instanceof VariableReferenceNode
                ? '$' . $rawCond->name
                : $this->valueFormatter->format($arguments[0], $env);

            $suggestion = 'if(sass(' . $condStr . '): ' . $this->valueFormatter->format($arguments[1], $env);

            if (isset($arguments[2])) {
                $suggestion .= '; else: ' . $this->valueFormatter->format($arguments[2], $env);
            }

            $suggestion .= ')';

            $this->diagnosticHandler->handle(
                DiagnosticType::WARNING,
                new StringNode(implode(' ', [
                    'The Sass if() syntax is deprecated in favor of the modern CSS syntax.',
                    'Use `' . $suggestion . '` instead.',
                ])),
                $env,
                $node,
            );
        }

        if ($lowerName === 'if') {
            $inlineIf = $this->conditional->evaluateInlineIfFunction(
                $node->name,
                $node->arguments,
                $env,
            );

            if ($inlineIf !== null) {
                return $inlineIf;
            }
        }

        if ($lowerName === 'url') {
            $urlFunction = $this->conditional->evaluateSpecialUrlFunction(
                $node->name,
                $arguments,
                $env,
            );

            if ($urlFunction !== null) {
                return $urlFunction;
            }
        }

        $simplifiedFunction = $this->calculation->simplifyFunction(
            $node->name,
            $arguments,
            $env,
        );

        $context = new BuiltinCallContext(
            $env,
            $this->functionRegistry,
            $this->buildWarningEmitter($env, $node),
            null,
            $node->arguments,
            $node->line,
        );

        $preferBuiltin = $lowerName === 'max' || $lowerName === 'min' || $lowerName === 'clamp';

        if (! $preferBuiltin && $simplifiedFunction !== null) {
            return $simplifiedFunction;
        }

        $resolved = $this->functionRegistry->tryCall(
            $node->name,
            isset(self::STRING_FUNCTION_NAMES[$lowerName])
                ? $this->stringifyCssFunctionArguments($arguments, $env)
                : $arguments,
            $context,
        );

        if ($resolved !== null) {
            if ($resolved instanceof FunctionInvocation) {
                return $this->valueEvaluator->evaluate($resolved, $env);
            }

            if ($resolved instanceof ResolvedCssFunction) {
                return $resolved;
            }

            if ($this->isSlashTriple($resolved)) {
                return $this->slashDivisionValueEvaluator->evaluate($resolved, $env);
            }

            if ($resolved instanceof FunctionNode && $resolved->name !== $node->name) {
                if (! $this->isFinalSerializedColorResult($resolved)) {
                    return $this->valueEvaluator->evaluate($resolved, $env);
                }

                return $resolved;
            }

            return $resolved;
        }

        if ($preferBuiltin && $simplifiedFunction !== null) {
            return $simplifiedFunction;
        }

        $cssName = $this->namespaceMember($node->name);

        if (str_contains($node->name, ':')) {
            $cssName = $node->name;
        }

        $fallbackArguments = ! $isModernIf
            && $cssName === $node->name
            && ! $preserveColorAlpha
            && $this->callArguments->canReuseCallArgumentsForCss($node->arguments)
            ? $arguments
            : $this->callArguments->expandCssCallArguments(
                $node->arguments,
                $env,
                SassCalculation::isCalculationFunctionName($node->name),
            );

        CssValueValidator::validateArguments($fallbackArguments);

        $fallback = new ResolvedCssFunction(
            name: $cssName,
            arguments: $this->calculationArgumentNormalizer->normalize($cssName, $fallbackArguments),
            line: $node->line,
            parenthesized: $node->parenthesized,
        );

        if ($this->style === Style::COMPRESSED) {
            $compressedColor = $this->hexColorConverter->tryConvert($fallback);

            if ($compressedColor !== null) {
                return $compressedColor;
            }
        }

        return $fallback;
    }

    /**
     * @param array<int, AstNode> $arguments
     *
     * @return array<int, AstNode>
     */
    private function stringifyCssFunctionArguments(array $arguments, Environment $env): array
    {
        foreach ($arguments as $index => $argument) {
            if ($argument instanceof FunctionNode) {
                $arguments[$index] = new StringNode($this->valueFormatter->format($argument, $env));
            }
        }

        return $arguments;
    }

    private function isSlashTriple(AstNode $node): bool
    {
        if (
            ! $node instanceof ListNode
            || $node->separator !== 'space'
            || count($node->items) !== 3
        ) {
            return false;
        }

        [$first, $mid, $last] = $node->items;

        return $first instanceof NumberNode
            && $mid instanceof StringNode
            && $mid->value === '/'
            && $last instanceof NumberNode;
    }

    /**
     * @param array<int, AstNode> $arguments
     * @param array<int, AstNode> $originalArguments
     */
    private function restoreCalcParenthesized(array $arguments, array $originalArguments): void
    {
        if ($arguments === [] || $originalArguments === []) {
            return;
        }

        $count = min(count($arguments), count($originalArguments));

        for ($i = 0; $i < $count; $i++) {
            $original = $originalArguments[$i];

            if (! ($original instanceof FunctionNode
                || $original instanceof ListNode
                || $original instanceof NumberNode)
            ) {
                continue;
            }

            if ($original->parenthesized <= 0) {
                continue;
            }

            $arg = $arguments[$i];

            if (
                $arg instanceof FunctionNode
                || $arg instanceof ListNode
                || $arg instanceof NumberNode
            ) {
                $arg->parenthesized = $original->parenthesized;
            }
        }
    }

    /**
     * @return Closure(string): void|null
     */
    private function buildWarningEmitter(Environment $env, FunctionNode $node): ?Closure
    {
        if ($this->logger instanceof NullLogger) {
            return null;
        }

        return function (string $message) use ($env, $node): void {
            $this->diagnosticHandler->handle(DiagnosticType::WARNING, new StringNode($message), $env, $node);
        };
    }
}
