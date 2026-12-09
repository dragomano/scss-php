<?php

declare(strict_types=1);

namespace Bugo\SCSS\Handlers;

use Bugo\SCSS\Exceptions\ExtendOutsideStyleRuleException;
use Bugo\SCSS\Handlers\Block\DeferredChunkManager;
use Bugo\SCSS\NodeDispatcherInterface;
use Bugo\SCSS\Nodes\AstNode;
use Bugo\SCSS\Nodes\AtRootNode;
use Bugo\SCSS\Nodes\CommentNode;
use Bugo\SCSS\Nodes\ContentNode;
use Bugo\SCSS\Nodes\DirectiveNode;
use Bugo\SCSS\Nodes\RuleNode;
use Bugo\SCSS\Output\DeferredAtRuleChunk;
use Bugo\SCSS\Output\GroupStartChunk;
use Bugo\SCSS\Output\OutputChunk;
use Bugo\SCSS\Output\RawChunk;
use Bugo\SCSS\Runtime\AtRuleContextEntry;
use Bugo\SCSS\Runtime\Environment;
use Bugo\SCSS\Runtime\Scope;
use Bugo\SCSS\Runtime\TraversalContext;
use Bugo\SCSS\Services\AstValueEvaluatorInterface;
use Bugo\SCSS\Services\AtRootCompiler;
use Bugo\SCSS\Services\CallableParameterBinder;
use Bugo\SCSS\Services\CallArgumentResolver;
use Bugo\SCSS\Services\CssCommentRemover;
use Bugo\SCSS\Services\CssPreludeWhitespace;
use Bugo\SCSS\Services\Interpolation;
use Bugo\SCSS\Services\MediaQueryMerger;
use Bugo\SCSS\Services\Render;
use Bugo\SCSS\Services\Selector;
use Bugo\SCSS\Services\Text;
use Bugo\SCSS\Services\VariableDeclarationApplierInterface;
use Bugo\SCSS\Utils\NameNormalizer;
use Bugo\SCSS\Values\SassValue;

use function array_reverse;
use function count;
use function in_array;
use function ltrim;
use function str_contains;
use function str_ends_with;
use function str_starts_with;
use function strlen;
use function strtolower;
use function substr;
use function substr_count;
use function trim;

final readonly class AtRuleNodeHandler
{
    public function __construct(
        private NodeDispatcherInterface $dispatcher,
        private CallableParameterBinder $parameterBinder,
        private AstValueEvaluatorInterface $defaultValues,
        private CallArgumentResolver $callArguments,
        private VariableDeclarationApplierInterface $variableDeclarationApplier,
        private Render $render,
        private Selector $selector,
        private DeferredChunkManager $chunks,
        private Interpolation $interpolation,
        private Text $text,
        private MediaQueryMerger $mediaQueries,
        private AtRootCompiler $atRoot,
    ) {}

    public function handleAtRoot(AtRootNode $node, TraversalContext $ctx): string
    {
        $saved        = $this->render->savePosition();
        $ruleWasEmpty = ! $this->render->outputState()->deferral->currentRuleHasOutput;
        $atRootResult = $this->atRoot->compile($node, $ctx->env);
        $chunk        = $atRootResult['chunk'];

        $deferredChunk = new GroupStartChunk(
            $this->render->createDeferredChunk($chunk, $saved),
            isEarly: $ruleWasEmpty,
        );

        if ($chunk === '') {
            $this->render->restorePosition($saved);

            return '';
        }

        if ($atRootResult['escapeLevels'] > 0) {
            $outputState      = $this->render->outputState();
            $atRuleStackIndex = count($outputState->deferral->atRuleStack) - 1;

            if ($atRuleStackIndex >= 0) {
                $this->render->restorePosition($saved);

                $outputState
                    ->deferral
                    ->atRuleStack[$atRuleStackIndex][] = new DeferredAtRuleChunk(
                        $atRootResult['escapeLevels'],
                        $chunk,
                    );

                return '';
            }
        }

        if ($ctx->env->getCurrentScope()->ruleExecutionState()->parentSelector() === null) {
            return $chunk;
        }

        $outputState = $this->render->outputState();
        $stackIndex  = count($outputState->deferral->atRootStack) - 1;

        if ($stackIndex >= 0) {
            $this->render->restorePosition($saved);

            $outputState->deferral->atRootStack[$stackIndex][] = $deferredChunk;

            return '';
        }

        return $chunk;
    }

    public function handleContent(ContentNode $node, TraversalContext $ctx): string
    {
        $executionEntryScope = $ctx->env->getCurrentScope();
        $content             = $executionEntryScope->contentBlock();

        if ($content === null || ! $content->hasContent) {
            return '';
        }

        $contentBlock     = $content->body;
        $contentArguments = $content->arguments;
        $contentScope     = $content->closureScope;

        $executionRuleState     = $executionEntryScope->ruleExecutionState();
        $mixinParentSelector    = $executionRuleState->parentSelector();
        $moduleGlobalTarget     = $executionEntryScope->moduleGlobalTarget();
        $atRuleStack            = $executionRuleState->atRuleStack() ?? [];
        $isDirectAtRootContent  = $executionRuleState->isInsideAtRootWithoutRule();
        $ruleIsCloserThanAtRule = $executionRuleState->isEnclosingRuleCloserThanAtRule();

        $resolved = $this->callArguments->resolveCallArguments(
            $node->arguments,
            $ctx->env,
            callSite: $node,
        );

        $ctx->env->enterScope($contentScope);

        $childScope = $ctx->env->getCurrentScope();
        $childScope->markAsCallableBody();

        if ($mixinParentSelector !== null) {
            $childScope->ruleExecutionState()->setParentSelector($mixinParentSelector);
        }

        if (
            $isDirectAtRootContent
            && $mixinParentSelector !== null
            && $mixinParentSelector !== ''
        ) {
            $childScope->ruleExecutionState()->setStripIncludedRuleParent(true);
        }

        if ($moduleGlobalTarget instanceof Scope) {
            $childScope->setModuleGlobalTarget($moduleGlobalTarget);
        }

        if ($atRuleStack !== []) {
            $childScope->ruleExecutionState()->setAtRuleStack($atRuleStack);
        }

        try {
            $rest = $this->parameterBinder->bind(
                $contentArguments,
                $resolved->positional,
                $resolved->named,
                $childScope,
                fn(AstNode $defaultValue): SassValue => $this->defaultValues->evaluate(
                    $defaultValue,
                    $ctx->env,
                ),
            );

            if ($contentBlock === []) {
                $ctx->env->keywordAccess->requireUsed($rest);

                return '';
            }

            $contentVarsBefore     = $contentScope->getVariables();
            $contentParameterNames = [];

            foreach ($contentArguments as $argument) {
                $contentParameterNames[] = NameNormalizer::normalize($argument->name);
            }

            $output     = '';
            $first      = true;
            $contentCtx = $ctx;

            if (
                $mixinParentSelector !== null
                && ! $isDirectAtRootContent
                && ! $ruleIsCloserThanAtRule
                && $this->shouldWrapContentInParentRule($atRuleStack)
            ) {
                $wrappedContent = new RuleNode($mixinParentSelector, $contentBlock);

                $compiled = $this->dispatcher->compileWithContext($wrappedContent, $contentCtx);

                if ($compiled !== '') {
                    $this->render->appendChunk($output, $compiled, $wrappedContent);
                }

                $ctx->env->keywordAccess->requireUsed($rest);

                return $output;
            }

            if (
                $atRuleStack === []
                || (
                    $ruleIsCloserThanAtRule
                    && ! $executionRuleState->isInsideKeyframes()
                )
            ) {
                $childScope->ruleExecutionState()->setParentRuleHasRenderedChildren(
                    $this->render->outputState()->deferral->currentRuleHasOutput,
                );

                $output = $this->chunks->compileBodyChunks(
                    $contentBlock,
                    $contentCtx,
                    $contentScope,
                );
            } else {
                foreach ($contentBlock as $child) {
                    $compiled = $this->render->trimAndAdjustState(
                        $this->dispatcher->compileWithContext($child, $contentCtx),
                    );

                    if ($compiled === '') {
                        continue;
                    }

                    if (! $first) {
                        $this->render->appendChunk($output, "\n");
                    }

                    $this->render->appendChunk($output, $compiled, $child);

                    $first = false;
                }
            }

            $ctx->env->keywordAccess->requireUsed($rest);
        } finally {
            $childSnapshotAfter = $childScope->getVariables();

            $ctx->env->exitScope();
        }

        $executionScope = $ctx->env->getCurrentScope();

        foreach ($childSnapshotAfter as $name => $value) {
            if (isset($contentVarsBefore[$name]) && $contentVarsBefore[$name] !== $value) {
                if (in_array($name, $contentParameterNames, true)) {
                    continue;
                }

                $contentScope->setVariableLocal($name, $value);
                $executionScope->setVariableLocal($name, $value);
            }
        }

        return $output;
    }

    public function handleDirective(DirectiveNode $node, TraversalContext $ctx): string
    {
        $prefix = $this->render->indentPrefix($ctx->indent);

        $directiveName = str_contains($node->name, '#{')
            ? $this->interpolation->interpolateText($node->name, $ctx->env, $node)
            : $node->name;

        if ($node->name === 'charset') {
            return '';
        }

        $output          = '';
        $prelude         = '';
        $resolvedPrelude = '';

        if ($node->prelude !== '') {
            $isKeyframes = $this->isKeyframesName($directiveName);

            if ($isKeyframes || str_contains($node->name, '#{')) {
                // For @keyframes and interpolated names, only interpolate #{} but don't resolve $var references
                $resolvedPrelude = str_contains($node->prelude, '#{')
                    ? $this->interpolation->interpolateText($node->prelude, $ctx->env, $node)
                    : $node->prelude;

                $resolvedPrelude = CssPreludeWhitespace::normalize($resolvedPrelude);
            } else {
                $lowerName = strtolower($node->name);

                if ($lowerName === 'media') {
                    $resolvedPrelude = $this->text->normalizeMediaQueryPrelude(
                        $this->text->evaluateMediaFeatureOperands(
                            $this->text->resolveDirectivePrelude(
                                $node->prelude,
                                $ctx->env,
                                $node,
                            ),
                            $ctx->env,
                            $node,
                        ),
                    );
                } elseif ($lowerName === '-moz-document') {
                    $resolvedPrelude = CssCommentRemover::stripAll(
                        $this->interpolatePreludeOnly($node, $ctx->env),
                    );
                } else {
                    $resolvedPrelude = $this->interpolatePreludeOnly($node, $ctx->env);

                    if ($node->hasBlock) {
                        $resolvedPrelude = CssCommentRemover::stripExceptTrailing(
                            $resolvedPrelude,
                        );
                    } else {
                        $resolvedPrelude = CssCommentRemover::stripLeading($resolvedPrelude);
                    }

                    $resolvedPrelude = CssPreludeWhitespace::normalize($resolvedPrelude);
                }
            }

            $prelude = $resolvedPrelude === '' ? '' : ' ' . $resolvedPrelude;
        }

        if (! $node->hasBlock) {
            $this->render->appendChunk(
                $output,
                $prefix . '@' . $directiveName . $prelude . ';',
                $node,
            );

            return $output;
        }

        $outputState = $this->render->outputState();
        $outputState->deferral->atRuleStack[] = [];

        /** @var list<array{chunk: OutputChunk, isMerged: bool}> $orderedChunks */
        $orderedChunks      = [];
        $parentSegmentSaved = $this->render->savePosition();
        $hasParentContent   = false;
        $parentAtRuleStack  = $ctx->env->getCurrentScope()->ruleExecutionState()->atRuleStack() ?? [];

        $currentAtRuleStack   = $parentAtRuleStack;
        $currentAtRuleStack[] = AtRuleContextEntry::directive(
            $this->isKeyframesName($directiveName)
                ? strtolower($directiveName)
                : strtolower($node->name),
            trim($resolvedPrelude),
        );

        $ctx->env->enterScope();
        $ctx->env->getCurrentScope()->ruleExecutionState()->setAtRuleStack($currentAtRuleStack);

        $bodyCtx   = new TraversalContext($ctx->env, $ctx->indent + 1);
        $mergedCtx = $ctx;

        try {
            /**
             * @var array<int, AstNode> $body
             */
            $body = $node->body;

            // For keyframes with comment-only body, output compact format { /**/ }
            if (
                $this->isCommentOnlyBody($body)
                && (
                    $this->isKeyframesName($directiveName)
                    || $this->isOnlyEmptyLoudCommentBody($body)
                )
            ) {
                $this->render->appendChunk(
                    $output,
                    $prefix . '@' . $directiveName . $prelude . ' { /**/ }',
                    $node,
                );

                $orderedChunks[] = [
                    'chunk'    => $this->render->createDeferredChunk(
                        $output,
                        $parentSegmentSaved,
                    ),
                    'isMerged' => false,
                ];

                $this->render->restorePosition($parentSegmentSaved);

                $ctx->env->exitScope();

                $this->atRoot->drainEscapes();

                $result = '';

                $this->appendResolvedChunk($result, $orderedChunks[0]['chunk']);

                return $result;
            }

            foreach ($body as $child) {
                if ($this->variableDeclarationApplier->apply($child, $ctx->env)) {
                    continue;
                }

                if (
                    strtolower($node->name) === 'media'
                    && $child instanceof DirectiveNode
                    && strtolower($child->name) === 'media'
                ) {
                    $childPrelude = $this->text->normalizeMediaQueryPrelude(
                        $this->text->evaluateMediaFeatureOperands(
                            $this->text->resolveDirectivePrelude(
                                $child->prelude,
                                $ctx->env,
                                $child,
                            ),
                            $ctx->env,
                            $child,
                        ),
                    );

                    $mergedPrelude = $this->mediaQueries->merge(
                        trim($resolvedPrelude),
                        $childPrelude,
                    );

                    if ($mergedPrelude === '') {
                        continue;
                    }

                    if ($mergedPrelude !== null) {
                        if ($hasParentContent) {
                            $this->render->appendChunk($output, "\n" . $prefix . '}');

                            $orderedChunks[] = [
                                'chunk'    => $this->render->createDeferredChunk(
                                    $output,
                                    $parentSegmentSaved,
                                ),
                                'isMerged' => false,
                            ];

                            $this->render->restorePosition($parentSegmentSaved);

                            $output             = '';
                            $hasParentContent   = false;
                            $parentSegmentSaved = $this->render->savePosition();
                        }

                        $mergedNode = new DirectiveNode(
                            'media',
                            $mergedPrelude,
                            $child->body,
                            true,
                        );

                        $saved = $this->render->savePosition();

                        $ruleState = $ctx->env->getCurrentScope()->ruleExecutionState();
                        $ruleState->setAtRuleStack($parentAtRuleStack);

                        try {
                            $mergedChunk = $this->render->trimTrailingNewlines(
                                $this->dispatcher->compileWithContext($mergedNode, $mergedCtx),
                            );
                        } finally {
                            $ruleState->setAtRuleStack($currentAtRuleStack);
                        }

                        $deferredMergedChunk = $this->render->createDeferredChunk(
                            $mergedChunk,
                            $saved,
                        );

                        $this->render->restorePosition($saved);

                        if ($mergedChunk !== '') {
                            $orderedChunks[] = [
                                'chunk'    => $deferredMergedChunk,
                                'isMerged' => true,
                            ];
                        }

                        continue;
                    }
                }

                if (! $hasParentContent) {
                    $parentSegmentSaved = $this->render->savePosition();

                    $this->render->appendChunk(
                        $output,
                        $prefix . '@' . $directiveName . $prelude . ' {',
                        $node,
                    );
                }

                $collectMappings     = $this->render->collectSourceMappings();
                $preCompileSaved     = null;
                $lengthBeforeNewline = strlen($output);

                if ($collectMappings) {
                    $preCompileSaved = $this->render->savePosition();

                    $this->render->appendChunk($output, "\n");
                }

                $compiled = $this->render->trimAndAdjustState(
                    $this->dispatcher->compileWithContext($child, $bodyCtx),
                );

                if ($compiled === '') {
                    if (! $hasParentContent) {
                        $this->render->restorePosition($parentSegmentSaved);

                        $output = '';
                    } elseif ($preCompileSaved !== null) {
                        $this->render->restorePosition($preCompileSaved);

                        $output = substr($output, 0, $lengthBeforeNewline);
                    }

                    continue;
                }

                $inlineComment = $child instanceof CommentNode
                    && ! $hasParentContent
                    && ! $collectMappings
                    && $child->layoutLine() === $node->layoutLine() + substr_count(
                        $node->prelude,
                        "\n",
                    );

                if (! $collectMappings) {
                    $this->render->appendChunk($output, $inlineComment ? ' ' : "\n");
                }

                $output .= $inlineComment ? ltrim($compiled) : $compiled;

                $hasParentContent = true;
            }
        } finally {
            $ctx->env->exitScope();
        }

        $outsideChunks = $this->atRoot->drainEscapes();

        if ($hasParentContent) {
            if (! $this->render->collectSourceMappings()) {
                $output = $this->selector->optimizeAdjacentSiblingRuleBlocks($output);
            }

            $this->render->appendChunk($output, "\n" . $prefix . '}');

            $orderedChunks[] = [
                'chunk'    => $this->render->createDeferredChunk($output, $parentSegmentSaved),
                'isMerged' => false,
            ];

            $this->render->restorePosition($parentSegmentSaved);
        } elseif (
            ! in_array(
                strtolower($node->name),
                ['media', 'supports'],
                true,
            )
            && ! $this->escapedChunksReopenDirective($outsideChunks, $directiveName)
        ) {
            $emptyOutput = $prefix . '@' . $directiveName . $prelude . ' {}';

            $orderedChunks[] = [
                'chunk'    => $this->render->createDeferredChunk(
                    $emptyOutput,
                    $parentSegmentSaved,
                ),
                'isMerged' => false,
            ];
        }

        if ($orderedChunks === []) {
            if ($outsideChunks === []) {
                return '';
            }

            $separator = "\n" . Render::CONTINUATION_MARK;
            $result    = '';

            foreach ($outsideChunks as $index => $chunk) {
                if ($index > 0) {
                    $this->render->appendChunk($result, $separator);
                }

                $this->appendResolvedChunk($result, new RawChunk($chunk));
            }

            return $result;
        }

        $result    = '';
        $separator = "\n" . Render::CONTINUATION_MARK;

        foreach ($orderedChunks as $index => $entry) {
            if ($index > 0) {
                $previous = $orderedChunks[$index - 1];

                $this->render->appendChunk(
                    $result,
                    $previous['isMerged'] && ! $entry['isMerged'] ? "\n" : $separator,
                );
            }

            $this->appendResolvedChunk($result, $entry['chunk']);
        }

        foreach ($outsideChunks as $chunk) {
            $this->render->appendChunk($result, $separator);
            $this->appendResolvedChunk($result, new RawChunk($chunk));
        }

        return $result;
    }

    public function handleExtend(TraversalContext $ctx): string
    {
        if ($ctx->env->getCurrentScope()->ruleExecutionState()->parentSelector() === null) {
            throw new ExtendOutsideStyleRuleException();
        }

        return '';
    }

    private function appendResolvedChunk(string &$output, OutputChunk $chunk): void
    {
        $this->render->appendOutputChunk($output, $chunk);
    }

    /**
     * @param array<int, string> $outsideChunks
     */
    private function escapedChunksReopenDirective(
        array $outsideChunks,
        string $directiveName,
    ): bool {
        $needle = strtolower('@' . $directiveName);

        foreach ($outsideChunks as $chunk) {
            if (str_starts_with(ltrim($chunk), $needle)) {
                return true;
            }
        }

        return false;
    }

    private function interpolatePreludeOnly(DirectiveNode $node, Environment $env): string
    {
        return str_contains($node->prelude, '#{')
            ? $this->interpolation->interpolateText($node->prelude, $env, $node)
            : $node->prelude;
    }

    private function isKeyframesName(string $name): bool
    {
        $name = strtolower($name);

        return $name === 'keyframes'
            || str_ends_with($name, '-keyframes');
    }

    /**
     * @param array<int, AstNode> $body
     */
    private function isCommentOnlyBody(array $body): bool
    {
        if ($body === []) {
            return true;
        }

        foreach ($body as $child) {
            if (! $child instanceof CommentNode) {
                return false;
            }
        }

        return true;
    }

    /**
     * @param array<int, AstNode> $body
     */
    private function isOnlyEmptyLoudCommentBody(array $body): bool
    {
        if ($body === [] || count($body) > 1) {
            return false;
        }

        foreach ($body as $child) {
            if (! $child instanceof CommentNode || $child->value !== '') {
                return false;
            }
        }

        return true;
    }

    /**
     * @param list<AtRuleContextEntry> $atRuleStack
     */
    private function shouldWrapContentInParentRule(array $atRuleStack): bool
    {
        foreach (array_reverse($atRuleStack) as $entry) {
            if ($entry->type === 'supports') {
                return true;
            }

            if ($entry->type !== 'directive') {
                continue;
            }

            return $entry->name !== 'font-face' && ! $this->isKeyframesName($entry->name ?? '');
        }

        return false;
    }
}
