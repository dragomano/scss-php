<?php

declare(strict_types=1);

namespace Bugo\SCSS\Handlers\Block;

use Bugo\SCSS\Builtins\FunctionRegistry;
use Bugo\SCSS\Exceptions\DuplicateArgumentException;
use Bugo\SCSS\Exceptions\InvalidArgumentTypeException;
use Bugo\SCSS\Exceptions\MissingFunctionArgumentsException;
use Bugo\SCSS\Exceptions\ModuleResolutionException;
use Bugo\SCSS\Exceptions\UndefinedSymbolException;
use Bugo\SCSS\Nodes\ArgumentNode;
use Bugo\SCSS\Nodes\AstNode;
use Bugo\SCSS\Nodes\IncludeNode;
use Bugo\SCSS\Output\OutputChunk;
use Bugo\SCSS\Parser\Support\NameHelper;
use Bugo\SCSS\Runtime\BuiltinMixinBinding;
use Bugo\SCSS\Runtime\CallableDefinition;
use Bugo\SCSS\Runtime\ContentBlock;
use Bugo\SCSS\Runtime\ResolvedCallArguments;
use Bugo\SCSS\Runtime\Scope;
use Bugo\SCSS\Runtime\TraversalContext;
use Bugo\SCSS\Services\AstValueEvaluatorInterface;
use Bugo\SCSS\Services\BuiltinMixinResolver;
use Bugo\SCSS\Services\CallableParameterBinder;
use Bugo\SCSS\Services\CallArgumentResolver;
use Bugo\SCSS\Services\ImportedCssQualifier;
use Bugo\SCSS\Services\MetaModuleConfiguration;
use Bugo\SCSS\Services\Module;
use Bugo\SCSS\Services\Render;
use Bugo\SCSS\Services\Selector;
use Bugo\SCSS\States\CallableDepth;
use Bugo\SCSS\Values\SassMixin;
use Bugo\SCSS\Values\SassModule;
use Bugo\SCSS\Values\SassString;
use Bugo\SCSS\Values\SassValue;
use Bugo\SCSS\Values\SassValueType;
use Closure;

use function array_slice;
use function str_contains;

final readonly class MixinHandler
{
    /** @param Closure(): CallableDepth $callableDepth */
    public function __construct(
        private CallableParameterBinder $parameterBinder,
        private AstValueEvaluatorInterface $defaultValues,
        private CallArgumentResolver $callArguments,
        private FunctionRegistry $registry,
        private Module $module,
        private Closure $callableDepth,
        private Selector $selector,
        private DeferredChunkManager $chunks,
        private ImportedCssQualifier $importedCss,
        private Render $render,
        private MetaModuleConfiguration $moduleConfiguration,
        private bool $dartSassCompatibility = false,
    ) {}

    public function handleInclude(IncludeNode $node, TraversalContext $ctx): string
    {
        [$mixin, $moduleScopeForInclude] = $this->resolveMixin(
            $node->namespace,
            $node->name,
            $ctx->env->getCurrentScope(),
        );

        if ($mixin === null) {
            throw UndefinedSymbolException::mixin($node->name);
        }

        $resolved = $this->callArguments->resolveCallArguments(
            $node->arguments,
            $ctx->env,
            callSite: $node,
        );

        if ($mixin instanceof BuiltinMixinBinding) {
            return $this->invokeBuiltinMixin($mixin, $resolved, $node, $ctx);
        }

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

    private function invokeBuiltinMixin(
        BuiltinMixinBinding $binding,
        ResolvedCallArguments $arguments,
        IncludeNode $node,
        TraversalContext $ctx,
    ): string {
        if ($arguments->positional !== [] && $arguments->named !== []) {
            foreach ($binding->parameterNames() as $index => $name) {
                if (isset($arguments->positional[$index], $arguments->named[$name])) {
                    throw new DuplicateArgumentException($name);
                }
            }
        }

        return match ($binding) {
            BuiltinMixinBinding::Apply => $this->applyMixin($arguments, $node, $ctx),
            BuiltinMixinBinding::LoadCss => $this->loadMetaCss($arguments, $ctx),
            BuiltinMixinBinding::Css => $this->emitMetaCss($arguments, $ctx),
        };
    }

    private function applyMixin(
        ResolvedCallArguments $resolved,
        IncludeNode $node,
        TraversalContext $ctx,
    ): string {
        $first = $resolved->positional[0] ?? $resolved->named['mixin'] ?? null;

        if ($first === null) {
            throw MissingFunctionArgumentsException::required('meta.apply', '$mixin');
        }

        if (! ($first instanceof SassMixin)) {
            throw new InvalidArgumentTypeException(
                'meta.apply() $mixin',
                'a mixin reference',
                SassValueType::fromValue($first)->value,
            );
        }

        $restPositional = array_slice($resolved->positional, 1);
        $restNamed      = $resolved->named;

        unset($restNamed['mixin']);

        if ($first->lockedDefinition !== null) {
            $mixin = $first->lockedDefinition;

            $moduleScopeForInclude = null;
        } elseif ($first->builtinBinding !== null) {
            $mixin = $first->builtinBinding;

            $moduleScopeForInclude = null;
        } else {
            [$namespace, $name] = $this->parseMixinReference($first->name);

            [$mixin, $moduleScopeForInclude] = $this->resolveMixin(
                $namespace,
                $name,
                $ctx->env->getCurrentScope(),
            );
        }

        if ($mixin === null) {
            throw UndefinedSymbolException::mixin($first->name);
        }

        if ($mixin instanceof BuiltinMixinBinding) {
            return $this->invokeBuiltinMixin(
                $mixin,
                new ResolvedCallArguments(
                    $restPositional,
                    $restNamed,
                    $resolved->separator,
                ),
                $node,
                $ctx,
            );
        }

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

    private function loadMetaCss(ResolvedCallArguments $resolved, TraversalContext $ctx): string
    {
        $urlNode  = $resolved->positional[0] ?? $resolved->named['url'] ?? null;

        if (! ($urlNode instanceof SassString)) {
            return '';
        }

        $configuration = $this->moduleConfiguration->fromArguments(
            $resolved,
            $this->dartSassCompatibility ? 'meta.load-css()' : null,
        );

        $css = $this->module->loadIncludedCss(
            $urlNode->value,
            $configuration,
            $ctx->env->getCurrentScope()->callableDirectory(),
        );

        return $this->emitModuleCss($css, $ctx);
    }

    private function emitMetaCss(ResolvedCallArguments $resolved, TraversalContext $ctx): string
    {
        $moduleArg = $resolved->positional[0] ?? $resolved->named['module'] ?? null;

        if ($moduleArg instanceof SassString) {
            $moduleArg = $moduleArg->value;

            if ($this->dartSassCompatibility) {
                $scope = $ctx->env->getCurrentScope()->getModule($moduleArg);

                if ($scope === null) {
                    throw ModuleResolutionException::unknownNamespace($moduleArg);
                }

                $moduleArg = new SassModule(scope: $scope);
            }
        } elseif (! $moduleArg instanceof SassModule) {
            return '';
        }

        return $this->emitModuleCss($this->module->loadedCss($moduleArg), $ctx);
    }

    private function emitModuleCss(OutputChunk $css, TraversalContext $ctx): string
    {
        if ($css->content() === '') {
            return '';
        }

        $parentSelector = $this->selector->getCurrentParentSelector($ctx->env);

        if ($parentSelector !== null && $parentSelector !== '') {
            $qualifiedCss = $this->importedCss->qualify($css->content(), $parentSelector);
            $css          = $this->render->transformOutput($css, $qualifiedCss);

            if ($this->chunks->appendDeferredBubblingChunk($css)) {
                return '';
            }
        }

        $output = '';

        $this->render->appendOutputChunk($output, $css);

        return $output;
    }

    /**
     * @param array<int, SassValue> $resolvedPositional
     * @param array<array-key, SassValue> $resolvedNamed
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
        $depth = ($this->callableDepth)();

        $depth->enter('@include');

        try {
            $includeCallScope = $ctx->env->getCurrentScope();

            $ctx->env->enterScope($mixin->closureScope, $mixin->importDirectory);

            try {
                $ctx->env->getCurrentScope()->markAsCallableBody();

                $childCtx       = new TraversalContext($ctx->env, $ctx->indent);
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
                    && $parentSelector !== ''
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

                $rest = $this->parameterBinder->bind(
                    $mixin->arguments,
                    $resolvedPositional,
                    $resolvedNamed,
                    $executionScope,
                    fn(AstNode $defaultValue): SassValue => $this->defaultValues->evaluate(
                        $defaultValue,
                        $ctx->env,
                    ),
                    $restSeparator,
                );

                $result = $this->chunks->compileBodyChunks(
                    $mixin->body,
                    $childCtx,
                    $includeCallScope,
                );

                $ctx->env->keywordAccess->requireUsed($rest);
            } finally {
                $ctx->env->exitScope();
            }
        } finally {
            $depth->leave();
        }

        return $result;
    }

    /**
     * @return array{0: CallableDefinition|BuiltinMixinBinding|null, 1: Scope|null}
     */
    private function resolveMixin(?string $namespace, string $name, Scope $scope): array
    {
        if ($namespace === null || $namespace === '') {
            $scopedMixin = $scope->findMixin($name);

            if ($scopedMixin !== null) {
                return [$scopedMixin->definition, null];
            }

            return [$scope->findImportedBuiltinMixin($name), null];
        }

        $moduleScope = $scope->getModule($namespace);

        if ($moduleScope !== null) {
            $definition = $moduleScope->findModuleMixin($name);

            if ($definition !== null) {
                return [$definition, $moduleScope];
            }
        }

        return [
            BuiltinMixinResolver::resolve(
                $moduleScope,
                $name,
                $this->registry->resolveModuleAlias($namespace),
            ),
            null,
        ];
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
}
