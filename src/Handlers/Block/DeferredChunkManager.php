<?php

declare(strict_types=1);

namespace Bugo\SCSS\Handlers\Block;

use Bugo\SCSS\Handlers\Rule\RuleCompilationContext;
use Bugo\SCSS\NodeDispatcherInterface;
use Bugo\SCSS\Nodes\AstNode;
use Bugo\SCSS\Nodes\AtRootNode;
use Bugo\SCSS\Nodes\DeclarationNode;
use Bugo\SCSS\Nodes\DirectiveNode;
use Bugo\SCSS\Nodes\ModuleVarDeclarationNode;
use Bugo\SCSS\Nodes\RuleNode;
use Bugo\SCSS\Nodes\StatementNode;
use Bugo\SCSS\Nodes\SupportsNode;
use Bugo\SCSS\Nodes\VariableDeclarationNode;
use Bugo\SCSS\Output\DeferredAtRuleChunk;
use Bugo\SCSS\Output\DeferredChunk;
use Bugo\SCSS\Output\GroupStartChunk;
use Bugo\SCSS\Output\OutputChunk;
use Bugo\SCSS\Output\RawChunk;
use Bugo\SCSS\Runtime\AtRuleContextEntry;
use Bugo\SCSS\Runtime\Environment;
use Bugo\SCSS\Runtime\Scope;
use Bugo\SCSS\Runtime\TraversalContext;
use Bugo\SCSS\Selector\BubblingNodeNormalizer;
use Bugo\SCSS\Selector\NestedSelectorCombiner;
use Bugo\SCSS\Services\AtRootCompiler;
use Bugo\SCSS\Services\Interpolation;
use Bugo\SCSS\Services\MediaQueryMerger;
use Bugo\SCSS\Services\NestedPropertyCompiler;
use Bugo\SCSS\Services\NestedPropertyParser;
use Bugo\SCSS\Services\Render;
use Bugo\SCSS\Services\Selector;
use Bugo\SCSS\Services\Text;
use Bugo\SCSS\Services\VariableDeclarationApplierInterface;
use Bugo\SCSS\States\SourceMapState;
use Bugo\SCSS\Style;

use function array_slice;
use function array_splice;
use function array_values;
use function count;
use function max;
use function str_contains;
use function str_replace;
use function strtolower;
use function trim;

final readonly class DeferredChunkManager
{
    public function __construct(
        private NodeDispatcherInterface $dispatcher,
        private Style $style,
        private VariableDeclarationApplierInterface $variableDeclarationApplier,
        private Render $render,
        private Selector $selector,
        private Interpolation $interpolation,
        private NestedSelectorCombiner $nestedSelectors,
        private Text $text,
        private MediaQueryMerger $mediaQueries,
        private NestedPropertyCompiler $nestedProperties,
        private BubblingNodeNormalizer $bubblingNodes,
        private AtRootCompiler $atRoot,
        private bool $dartSassCompatibility = false,
    ) {}

    /**
     * @param list<OutputChunk> $leadingRootChunks
     * @param list<OutputChunk> $trailingRootChunks
     */
    public function buildRuleResult(
        string $output,
        array $leadingRootChunks,
        array $trailingRootChunks,
    ): string {
        $result   = '';
        $previous = null;

        foreach ($leadingRootChunks as $chunk) {
            if ($result !== '') {
                $this->render->appendChunk(
                    $result,
                    $this->separatorBetween($previous, $chunk),
                );
            }

            $this->appendResolvedChunk($result, $chunk);

            $previous = $chunk;
        }

        if ($output !== '') {
            $ruleOutput = $this->render->trimTrailingNewlines($output);

            if ($ruleOutput !== '') {
                if ($result !== '') {
                    $result .= $this->separatorBetween($previous, new RawChunk(''));
                }

                $result  .= $ruleOutput;
                $previous = null;
            }
        }

        foreach ($trailingRootChunks as $chunk) {
            if ($result !== '') {
                $this->render->appendChunk(
                    $result,
                    $this->separatorBetween($previous, $chunk),
                );
            }

            $this->appendResolvedChunk($result, $chunk);

            $previous = $chunk;
        }

        if ($this->style === Style::EXPANDED) {
            if ($result === '') {
                return '';
            }

            if ($this->render->collectSourceMappings()) {
                $dummy = '';

                $this->render->appendChunk($dummy, "\n");
            }

            return $result . "\n";
        }

        return $result;
    }

    public function appendDeferredAtRuleChunk(int $levels, string $chunk): bool
    {
        $atRuleStackIndex = count($this->render->outputState()->deferral->atRuleStack) - 1;

        if ($atRuleStackIndex < 0) {
            return false;
        }

        $this->render->outputState()
            ->deferral
            ->atRuleStack[$atRuleStackIndex][] = new DeferredAtRuleChunk($levels, $chunk);

        return true;
    }

    /**
     * @param list<OutputChunk> $leadingRootChunks
     * @param list<OutputChunk> $trailingRootChunks
     */
    public function collectRuleBubblingChunk(
        array &$leadingRootChunks,
        array &$trailingRootChunks,
        bool $hasRenderedChildren,
        string $selector,
        Scope $scope,
        AstNode $child,
        TraversalContext $ctx,
        bool $hasStandaloneNestedRuleChunks = false,
    ): void {
        /** @var StatementNode $child */
        $bubblingNode = $this->bubblingNodes->normalize($child, $selector);
        $saved        = $this->render->savePosition();

        if ($child instanceof DirectiveNode && strtolower($child->name) === 'media') {
            $atRuleStack = $ctx->env
                ->getCurrentScope()
                ->ruleExecutionState()
                ->atRuleStack() ?? [];

            $parentMediaPrelude = $this->findLastMediaPrelude($atRuleStack);

            if ($parentMediaPrelude !== null && $bubblingNode instanceof DirectiveNode) {
                ['chunk' => $chunk, 'deferredChunk' => $deferredChunk] = $this->compileMergedMediaChunk(
                    $atRuleStack,
                    $parentMediaPrelude,
                    $bubblingNode,
                    $child,
                    $scope,
                    $ctx,
                    $saved,
                );

                if ($chunk !== '') {
                    $this->render->restorePosition($saved);

                    if ($this->appendDeferredAtRuleChunk(1, $chunk)) {
                        return;
                    }

                    if ($hasRenderedChildren || $hasStandaloneNestedRuleChunks) {
                        $trailingRootChunks[] = $deferredChunk;
                    } else {
                        $leadingRootChunks[] = $deferredChunk;
                    }
                }

                return;
            }
        }

        $chunk = $this->render->trimAndAdjustState(
            $this->dispatcher->compileWithContext($bubblingNode, $ctx),
        );

        if ($chunk !== '') {
            $deferredChunk = $this->render->createDeferredChunk($chunk, $saved);

            if ($hasRenderedChildren || $hasStandaloneNestedRuleChunks) {
                $this->render->restorePosition($saved);

                $trailingRootChunks[] = $deferredChunk;

                return;
            }

            $leadingRootChunks[] = $deferredChunk;
        }
    }

    public function collectRuleAtRootChunk(
        RuleCompilationContext $rule,
        AtRootNode $child,
    ): void {
        $preparedChunk = $this->prepareAtRootChunk(
            $child,
            $rule->outerCtx,
            $this->dartSassCompatibility ? $rule->outerCtx->indent : null,
        );

        $chunk = $preparedChunk['deferredChunk'];

        $this->render->restorePosition($preparedChunk['saved']);

        if (
            $preparedChunk['splitParentRule']
            && (
                $rule->hasRenderedChildren
                || $chunk !== null
            )
        ) {
            $this->appendInterleavedRuleChunks(
                $rule->output,
                $rule->hasRenderedChildren,
                $rule->prefix,
                $rule->containsStandaloneNestedRuleChunks,
                $chunk === null ? [] : [$chunk],
            );

            return;
        }

        if ($chunk === null) {
            return;
        }

        if ($preparedChunk['escapeLevels'] > 0) {
            if (
                ! $this->appendDeferredAtRuleChunk(
                    $preparedChunk['escapeLevels'],
                    $chunk->content(),
                )
            ) {
                $rule->trailingRootChunks[] = $chunk;
            }

            return;
        }

        if ($chunk->isEarly) {
            $rule->leadingRootChunks[] = $chunk;

            return;
        }

        $rule->trailingRootChunks[] = $chunk;
    }

    /**
     * @param list<OutputChunk> $leadingRootChunks
     */
    public function interleaveDeferredRootChunks(
        string &$output,
        bool &$hasRenderedChildren,
        string $prefix,
        bool &$containsStandaloneNestedRuleChunks,
        int $deferredAtRootCount,
        array &$leadingRootChunks,
    ): void {
        $outputState      = $this->render->outputState();
        $atRootStackIndex = count($outputState->deferral->atRootStack) - 1;

        if ($atRootStackIndex < 0) {
            return;
        }

        /** @var list<OutputChunk> $stack */
        $stack = $outputState->deferral->atRootStack[$atRootStackIndex];

        /** @var list<OutputChunk> $newChunks */
        $newChunks = array_splice($stack, $deferredAtRootCount);

        $outputState->deferral->atRootStack[$atRootStackIndex] = $stack;

        $interleaved = [];

        foreach ($newChunks as $chunk) {
            if ($chunk instanceof GroupStartChunk && $chunk->isEarly) {
                $leadingRootChunks[] = $chunk;

                continue;
            }

            $interleaved[] = $chunk;
        }

        if ($interleaved !== []) {
            $this->appendInterleavedRuleChunks(
                $output,
                $hasRenderedChildren,
                $prefix,
                $containsStandaloneNestedRuleChunks,
                $interleaved,
            );
        }
    }

    public function appendIncludeAtRootChunk(
        string &$output,
        bool &$first,
        AtRootNode $child,
        TraversalContext $ctx,
    ): void {
        $preparedChunk = $this->prepareAtRootChunk($child, $ctx);
        $chunk         = $preparedChunk['deferredChunk'];

        if ($chunk === null) {
            $this->render->restorePosition($preparedChunk['saved']);

            return;
        }

        if ($preparedChunk['escapeLevels'] > 0) {
            $this->render->restorePosition($preparedChunk['saved']);

            if (
                ! $this->appendDeferredAtRuleChunk(
                    $preparedChunk['escapeLevels'],
                    $chunk->content(),
                )
                && $ctx->env->getCurrentScope()->ruleExecutionState()->parentSelector() === null
            ) {
                $this->appendOutputChunk($output, $first, $chunk);
            }

            return;
        }

        if ($this->appendDeferredRootChunk($chunk)) {
            $this->render->restorePosition($preparedChunk['saved']);

            return;
        }

        if ($ctx->env->getCurrentScope()->ruleExecutionState()->parentSelector() === null) {
            $this->appendOutputChunk($output, $first, $chunk);
        }
    }

    public function appendIncludeBubblingChunk(
        string &$output,
        bool &$first,
        AstNode $child,
        TraversalContext $ctx,
        bool $hasRenderedChildren = false,
        bool $flushToOutput = false,
    ): void {
        /** @var StatementNode $child */
        $parentSelector = $this->selector->getCurrentParentSelector($ctx->env);

        $bubblingNode = $parentSelector === null || $parentSelector === ''
            ? $child
            : $this->bubblingNodes->normalize($child, $parentSelector);

        if ($child instanceof DirectiveNode && strtolower($child->name) === 'media') {
            $atRuleStack = $ctx->env
                ->getCurrentScope()
                ->ruleExecutionState()
                ->atRuleStack() ?? [];

            $parentMediaPrelude = $this->findLastMediaPrelude($atRuleStack);

            if ($parentMediaPrelude !== null && $bubblingNode instanceof DirectiveNode) {
                $saved = $this->render->savePosition();

                ['chunk' => $chunk, 'deferredChunk' => $deferredChunk] = $this->compileMergedMediaChunk(
                    $atRuleStack,
                    $parentMediaPrelude,
                    $bubblingNode,
                    $child,
                    $ctx->env->getCurrentScope(),
                    new TraversalContext($ctx->env, max(0, $ctx->indent - count($atRuleStack))),
                    $saved,
                );

                $this->render->restorePosition($saved);

                if ($chunk === '') {
                    return;
                }

                if ($this->appendDeferredAtRuleChunk(1, $chunk)) {
                    return;
                }

                $this->appendOutputChunk($output, $first, $deferredChunk);

                return;
            }
        }

        $outerCtx      = new TraversalContext($ctx->env, max(0, $ctx->indent - 1));
        $preparedChunk = $this->prepareCompiledChunk($bubblingNode, $outerCtx);

        if ($preparedChunk === null) {
            return;
        }

        $stackIndex = count($this->render->outputState()->deferral->bubblingStack) - 1;

        if ($stackIndex >= 0 && ! $flushToOutput) {
            if ($this->shouldDeferBubblingChunkToTrailingRoot($child, $hasRenderedChildren)) {
                $this->render->restorePosition($preparedChunk['saved']);

                $atRootStackIndex = count(
                    $this->render->outputState()->deferral->atRootStack,
                ) - 1;

                if ($atRootStackIndex >= 0) {
                    $this->render->outputState()
                        ->deferral
                        ->atRootStack[$atRootStackIndex][] = $preparedChunk['deferredChunk'];
                } else {
                    $this->appendDeferredBubblingChunk($preparedChunk['deferredChunk']);
                }
            } else {
                $this->appendDeferredBubblingChunk($preparedChunk['deferredChunk']);
            }

            return;
        }

        $this->appendOutputChunk($output, $first, $preparedChunk['deferredChunk']);
    }

    public function appendIncludedRuleChunk(
        string &$output,
        bool &$first,
        RuleNode $child,
        TraversalContext $ctx,
        bool $flushToOutput = false,
    ): void {
        $parentSelector = $this->selector->getCurrentParentSelector($ctx->env);
        $childSelector  = $this->resolveRuleSelector($child, $ctx);

        $saved = $this->render->collectSourceMappings()
            ? $this->render->savePosition()
            : null;

        $mappedChunk = null;

        try {
            $compiled = $this->compileNestedPropertyBlock(
                $child,
                $childSelector,
                $ctx,
                $ctx->indent,
            );

            if ($saved !== null && $compiled !== null) {
                $mappedChunk = $this->render->createDeferredChunk($compiled, $saved);
            }
        } finally {
            if ($saved !== null) {
                $this->render->restorePosition($saved);
            }
        }

        if ($compiled !== null && $compiled !== '') {
            $this->appendOutputChunk(
                $output,
                $first,
                $mappedChunk ?? new RawChunk($compiled),
            );

            return;
        }

        $ruleNode = $child;

        if ($parentSelector !== null && $parentSelector !== '') {
            $resolvedSelector = $this->resolveIncludedRuleSelector(
                $childSelector,
                $parentSelector,
                $ctx,
            );

            if ($resolvedSelector !== null) {
                $ruleNode = new RuleNode(
                    $resolvedSelector,
                    $child->children,
                    $child->line,
                    $child->column,
                );
            }
        }

        $outerCtx = new TraversalContext(
            $ctx->env,
            $parentSelector !== null && $parentSelector !== ''
                ? max(0, $ctx->indent - 1)
                : $ctx->indent,
        );

        $preparedChunk = $this->prepareCompiledChunk($ruleNode, $outerCtx);

        if ($preparedChunk === null) {
            return;
        }

        if (
            ! $flushToOutput
            && $this->appendDeferredRootChunk($preparedChunk['deferredChunk'])
        ) {
            $this->render->restorePosition($preparedChunk['saved']);

            return;
        }

        $this->appendOutputChunk($output, $first, $preparedChunk['deferredChunk']);
    }

    public function appendOutputChunk(string &$output, bool &$first, OutputChunk $chunk): void
    {
        if (! $first) {
            $this->render->appendChunk($output, "\n" . Render::CONTINUATION_MARK);
        }

        $this->appendResolvedChunk($output, $chunk);

        $first = false;
    }

    public function appendDeferredRootChunk(OutputChunk $chunk): bool
    {
        $stackIndex = count($this->render->outputState()->deferral->atRootStack) - 1;

        if ($stackIndex < 0) {
            return false;
        }

        $this->render->outputState()->deferral->atRootStack[$stackIndex][] = $chunk;

        return true;
    }

    public function appendDeferredBubblingChunk(OutputChunk $chunk): bool
    {
        $stackIndex = count($this->render->outputState()->deferral->bubblingStack) - 1;

        if ($stackIndex < 0) {
            return false;
        }

        $this->render->outputState()->deferral->bubblingStack[$stackIndex][] = $chunk;

        return true;
    }

    public function resolveRuleSelector(RuleNode $node, TraversalContext $ctx): string
    {
        return str_contains($node->selector, '#{')
            ? $this->interpolation->interpolateText($node->selector, $ctx->env, $node)
            : $node->selector;
    }

    public function compileNestedPropertyBlock(
        RuleNode $node,
        string $selector,
        TraversalContext $ctx,
        int $indent,
    ): ?string {
        $nestedProperty = NestedPropertyParser::parse($selector);

        if ($nestedProperty === null) {
            return null;
        }

        return $this->nestedProperties->compile(
            $node->children,
            $ctx->env,
            $indent,
            $nestedProperty['property'],
            $nestedProperty['value'],
            $node,
        );
    }

    /**
     * @param list<OutputChunk> $trailingRootChunks
     */
    public function collectNestedRuleChunk(
        string &$output,
        bool &$hasRenderedChildren,
        string $prefix,
        string $selector,
        RuleNode $node,
        RuleNode $child,
        bool &$containsStandaloneNestedRuleChunks,
        array &$trailingRootChunks,
        TraversalContext $ctx,
    ): void {
        $childSelector = $this->resolveRuleSelector($child, $ctx);

        $saved = $this->render->collectSourceMappings()
            ? $this->render->savePosition()
            : null;

        $mappedChunk = null;

        try {
            $compiled = $this->compileNestedPropertyBlock(
                $child,
                $childSelector,
                $ctx,
                $ctx->indent + 1,
            );

            if ($saved !== null && $compiled !== null) {
                $mappedChunk = $this->render->createDeferredChunk($compiled, $saved);
            }
        } finally {
            if ($saved !== null) {
                $this->render->restorePosition($saved);
            }
        }

        if ($compiled !== null && $compiled !== '') {
            if (! $hasRenderedChildren) {
                $formattedSelector = str_replace("\n", "\n" . $prefix, $selector);

                $this->render->appendChunk($output, $prefix . $formattedSelector . ' {', $node);

                $hasRenderedChildren = true;

                $this->render->outputState()->deferral->currentRuleHasOutput = true;
            }

            $this->render->appendChunk($output, "\n");

            if ($mappedChunk !== null) {
                $this->render->appendDeferredChunk($output, $mappedChunk);
            } else {
                $this->render->appendChunk($output, $compiled, $child);
            }

            return;
        }

        $resolvedNestedSelector = str_contains($childSelector, '&')
            ? $this->selector->resolveNestedSelector($childSelector, $selector)
            : $this->nestedSelectors->combine($childSelector, $selector);

        $nestedRuleNode = new RuleNode(
            $resolvedNestedSelector,
            $child->children,
            $child->line,
            $child->column,
        );

        $preparedChunk = $this->prepareCompiledChunk($nestedRuleNode, $ctx);

        if ($preparedChunk !== null) {
            $this->render->restorePosition($preparedChunk['saved']);

            if ($hasRenderedChildren) {
                $output = $this->render->trimTrailingNewlines($output);

                $this->render->appendChunk($output, "\n" . $prefix . '}');

                $hasRenderedChildren = false;
            }

            if ($trailingRootChunks !== []) {
                foreach ($trailingRootChunks as $rootChunk) {
                    if ($output !== '') {
                        $this->render->appendChunk($output, "\n" . Render::CONTINUATION_MARK);
                    }

                    $this->appendResolvedChunk($output, $rootChunk);
                }

                $trailingRootChunks = [];
            }

            if ($output !== '') {
                $this->render->appendChunk($output, "\n" . Render::CONTINUATION_MARK);
            }

            $this->appendResolvedChunk($output, $preparedChunk['deferredChunk']);

            $this->render->outputState()->deferral->currentRuleHasOutput = true;

            $containsStandaloneNestedRuleChunks = true;
        }
    }

    /**
     * @param string $selector
     * @param Scope $scope
     * @param AstNode $child
     * @param TraversalContext $ctx
     * @return DeferredChunk|null
     */
    public function compileInterleavedBubblingChunk(
        string $selector,
        Scope $scope,
        AstNode $child,
        TraversalContext $ctx,
    ): ?DeferredChunk {
        /** @var StatementNode $child */
        $bubblingNode = $this->bubblingNodes->normalize($child, $selector);
        $saved        = $this->render->savePosition();

        if ($child instanceof DirectiveNode && strtolower($child->name) === 'media') {
            $atRuleStack = $ctx->env->getCurrentScope()
                ->ruleExecutionState()
                ->atRuleStack() ?? [];

            $parentMediaPrelude = $this->findLastMediaPrelude($atRuleStack);

            if ($parentMediaPrelude !== null && $bubblingNode instanceof DirectiveNode) {
                ['chunk' => $chunk, 'deferredChunk' => $deferredChunk] = $this->compileMergedMediaChunk(
                    $atRuleStack,
                    $parentMediaPrelude,
                    $bubblingNode,
                    $child,
                    $scope,
                    $ctx,
                    $saved,
                );

                $this->render->restorePosition($saved);

                if ($chunk !== '') {
                    if ($this->appendDeferredAtRuleChunk(1, $chunk)) {
                        return null;
                    }

                    return $deferredChunk;
                }

                return null;
            }
        }

        $chunk = $this->render->trimAndAdjustState(
            $this->dispatcher->compileWithContext($bubblingNode, $ctx),
        );

        if ($chunk === '') {
            $this->render->restorePosition($saved);

            return null;
        }

        $deferredChunk = $this->render->createDeferredChunk($chunk, $saved);

        $this->render->restorePosition($saved);

        return $deferredChunk;
    }

    public function appendResolvedChunk(string &$output, OutputChunk $chunk): void
    {
        $this->render->appendOutputChunk($output, $chunk);
    }

    /**
     * @param array<int, AstNode> $body
     */
    public function compileBodyChunks(
        array $body,
        TraversalContext $ctx,
        Scope $callScope,
    ): string {
        $output       = '';
        $first        = true;
        $ruleState    = $callScope->ruleExecutionState();
        $parentOpened = $ruleState->parentRuleHasRenderedChildren();
        $parentReopen = false;
        $blockSplit   = false;
        $parentPrefix = $this->render->indentPrefix(max(0, $ctx->indent - 1));

        foreach ($body as $childIndex => $child) {
            if ($this->variableDeclarationApplier->apply($child, $ctx->env)) {
                continue;
            }

            if ($child instanceof AtRootNode) {
                $this->appendIncludeAtRootChunk($output, $first, $child, $ctx);

                continue;
            }

            if (BubblingNodeNormalizer::isBubbling($child)) {
                $parentHasRendered = $ruleState->parentRuleHasRenderedChildren();

                if (
                    $this->shouldSplitParentRuleBlock(
                        $body,
                        $childIndex,
                        $output,
                        $parentOpened,
                        $parentReopen,
                        $ctx->env,
                    )
                ) {
                    $this->closeParentRuleBlock($output, $parentPrefix);

                    $parentOpened = false;
                    $parentReopen = true;
                    $blockSplit   = true;
                }

                $this->appendIncludeBubblingChunk(
                    $output,
                    $first,
                    $child,
                    $ctx,
                    $parentHasRendered,
                    $blockSplit,
                );

                continue;
            }

            if ($child instanceof RuleNode) {
                if (
                    $this->shouldSplitParentRuleBlock(
                        $body,
                        $childIndex,
                        $output,
                        $parentOpened,
                        $parentReopen,
                        $ctx->env,
                    )
                ) {
                    $this->closeParentRuleBlock($output, $parentPrefix);

                    $parentOpened = false;
                    $parentReopen = true;
                    $blockSplit   = true;
                }

                $this->appendIncludedRuleChunk($output, $first, $child, $ctx, $blockSplit);

                continue;
            }

            $savedPosition = null;

            if (
                $this->render->collectSourceMappings()
                && ! $child instanceof DeclarationNode
            ) {
                $savedPosition = $this->render->savePosition();
            }

            $compiled = $this->dispatcher->compileWithContext($child, $ctx);

            if ($compiled === '') {
                continue;
            }

            $deferredChunk = null;

            if (! $child instanceof DeclarationNode) {
                $compiled = $this->render->trimAndAdjustState($compiled);

                if ($savedPosition !== null) {
                    $deferredChunk = $this->render->createDeferredChunk(
                        $compiled,
                        $savedPosition,
                    );

                    $this->render->restorePosition($savedPosition);
                }
            }

            if ($parentReopen && $output !== '') {
                $parentSelector = $this->selector->getCurrentParentSelector($ctx->env);

                if ($parentSelector !== null && $parentSelector !== '') {
                    $formattedSelector = str_replace(
                        "\n",
                        "\n" . $parentPrefix,
                        $parentSelector,
                    );
                    $this->render->appendChunk(
                        $output,
                        "\n" . $parentPrefix . $formattedSelector . ' {',
                    );

                    $parentReopen = false;
                    $parentOpened = true;
                    $blockSplit   = false;
                }
            }

            if (! $first) {
                $this->render->appendChunk($output, "\n");
            }

            if ($child instanceof DeclarationNode) {
                $this->render->appendChunk($output, $compiled, $child);
            } elseif ($deferredChunk !== null) {
                $this->render->appendDeferredChunk($output, $deferredChunk);
            } else {
                $output .= $compiled;
            }

            $first = false;
        }

        // Nested content can record a split on the same rule state.
        if ($blockSplit) {
            $ruleState->setIncludeBlockWasSplit(true);
        }

        return $output;
    }

    /**
     * @param list<OutputChunk> $chunks
     */
    private function appendInterleavedRuleChunks(
        string &$output,
        bool &$hasRenderedChildren,
        string $prefix,
        bool &$containsStandaloneNestedRuleChunks,
        array $chunks,
    ): void {
        if ($hasRenderedChildren) {
            $this->closeParentRuleBlock($output, $prefix);

            $hasRenderedChildren = false;
        }

        foreach ($chunks as $chunk) {
            if ($output !== '') {
                $this->render->appendChunk($output, "\n" . Render::CONTINUATION_MARK);
            }

            $this->appendResolvedChunk($output, $chunk);
        }

        $containsStandaloneNestedRuleChunks = true;

        $this->render->outputState()->deferral->currentRuleHasOutput = true;
    }

    private function closeParentRuleBlock(string &$output, string $parentPrefix): void
    {
        $output = $this->render->trimTrailingNewlines($output);

        $this->render->appendChunk($output, "\n" . $parentPrefix . '}');
    }

    private function resolveIncludedRuleSelector(
        string $childSelector,
        string $parentSelector,
        TraversalContext $ctx,
    ): ?string {
        if (str_contains($childSelector, '&')) {
            return $this->selector->resolveNestedSelector($childSelector, $parentSelector);
        }

        if ($ctx->env->getCurrentScope()->ruleExecutionState()->stripsIncludedRuleParent()) {
            return null;
        }

        return $this->nestedSelectors->combine($childSelector, $parentSelector);
    }

    /**
     * @param array<int, AstNode> $body
     */
    private function shouldSplitParentRuleBlock(
        array $body,
        int $childIndex,
        string $output,
        bool $parentOpened,
        bool $parentReopen,
        Environment $env,
    ): bool {
        if ($output === '') {
            return false;
        }

        if ($parentOpened) {
            return true;
        }

        if ($parentReopen) {
            return false;
        }

        $parentSelector = $this->selector->getCurrentParentSelector($env);

        if ($parentSelector === null || $parentSelector === '') {
            return false;
        }

        return $this->hasNonRuleSiblingAfter($body, $childIndex);
    }

    /**
     * @param array<int, AstNode> $body
     */
    private function hasNonRuleSiblingAfter(array $body, int $childIndex): bool
    {
        $siblings = array_slice($body, $childIndex + 1, null, true);

        foreach ($siblings as $sibling) {
            if (
                $sibling instanceof VariableDeclarationNode
                || $sibling instanceof ModuleVarDeclarationNode
                || $sibling instanceof RuleNode
            ) {
                continue;
            }

            return true;
        }

        return false;
    }

    /**
     * @param list<AtRuleContextEntry> $stack
     */
    private function findLastMediaPrelude(array $stack): ?string
    {
        for ($index = count($stack) - 1; $index >= 0; $index--) {
            $entry = $stack[$index];

            if ($entry->type !== 'directive' || $entry->name !== 'media') {
                continue;
            }

            return trim($entry->prelude ?? '');
        }

        return null;
    }

    /**
     * @param list<AtRuleContextEntry> $stack
     * @return list<AtRuleContextEntry>
     */
    private function removeLastMediaEntryFromAtRuleStack(array $stack): array
    {
        for ($index = count($stack) - 1; $index >= 0; $index--) {
            $entry = $stack[$index];

            if ($entry->type === 'directive' && $entry->name === 'media') {
                unset($stack[$index]);

                break;
            }
        }

        return array_values($stack);
    }

    private function shouldDeferBubblingChunkToTrailingRoot(
        AstNode $node,
        bool $hasRenderedChildren = false,
    ): bool {
        if ($node instanceof SupportsNode) {
            return true;
        }

        if ($node instanceof RuleNode && $node->selector === '@font-face') {
            return $hasRenderedChildren;
        }

        if (! $node instanceof DirectiveNode) {
            return false;
        }

        $name = strtolower($node->name);

        if ($name === 'media') {
            return true;
        }

        if (str_contains($name, 'keyframes')) {
            return $hasRenderedChildren;
        }

        return false;
    }

    /**
     * @return array{
     *     deferredChunk:?GroupStartChunk,
     *     escapeLevels:int,
     *     splitParentRule:bool,
     *     saved:array{0: int, 1: int, 2: int, 3: SourceMapState}
     * }
     */
    private function prepareAtRootChunk(
        AtRootNode $child,
        TraversalContext $ctx,
        ?int $directRuleIndent = null,
    ): array {
        $saved        = $this->render->savePosition();
        $ruleWasEmpty = ! $this->render->outputState()->deferral->currentRuleHasOutput;
        $atRootResult = $this->atRoot->compile($child, $ctx->env, $directRuleIndent);
        $chunk        = $atRootResult['chunk'];

        return [
            'deferredChunk'   => $chunk === '' ? null : new GroupStartChunk(
                $this->render->createDeferredChunk($chunk, $saved),
                fromInclude: true,
                isEarly: $ruleWasEmpty,
            ),
            'escapeLevels'    => $atRootResult['escapeLevels'],
            'splitParentRule' => $atRootResult['splitParentRule'],
            'saved'           => $saved,
        ];
    }

    /**
     * @return array{
     *     chunk:string,
     *     deferredChunk:DeferredChunk,
     *     saved:array{0: int, 1: int, 2: int, 3: SourceMapState}
     * }|null
     */
    private function prepareCompiledChunk(AstNode $node, TraversalContext $ctx): ?array
    {
        $saved = $this->render->savePosition();
        $chunk = $this->render->trimAndAdjustState(
            $this->dispatcher->compileWithContext($node, $ctx),
        );

        if ($chunk === '') {
            $this->render->restorePosition($saved);

            return null;
        }

        return [
            'chunk'         => $chunk,
            'deferredChunk' => $this->render->createDeferredChunk($chunk, $saved),
            'saved'         => $saved,
        ];
    }

    /**
     * @param list<AtRuleContextEntry> $atRuleStack
     * @param array{0: int, 1: int, 2: int, 3: SourceMapState} $saved
     * @return array{
     *     chunk:string,
     *     deferredChunk:DeferredChunk
     * }
     */
    private function compileMergedMediaChunk(
        array $atRuleStack,
        string $parentMediaPrelude,
        DirectiveNode $bubblingNode,
        DirectiveNode $child,
        Scope $scope,
        TraversalContext $ctx,
        array $saved,
    ): array {
        $childPrelude  = $this->text->resolveDirectivePrelude(
            $child->prelude,
            $ctx->env,
            $child,
        );
        $mergedPrelude = $this->mediaQueries->merge($parentMediaPrelude, $childPrelude)
            ?? $this->mediaQueries->combine($parentMediaPrelude, $childPrelude);

        $mergedNode = new DirectiveNode('media', $mergedPrelude, $bubblingNode->body, true);

        $ruleState = $scope->ruleExecutionState();
        $ruleState->setAtRuleStack($this->removeLastMediaEntryFromAtRuleStack($atRuleStack));

        $outerCtx = new TraversalContext($ctx->env, max(0, $ctx->indent - 1));

        try {
            $chunk = $this->render->trimAndAdjustState(
                $this->dispatcher->compileWithContext($mergedNode, $outerCtx),
            );
        } finally {
            $ruleState->setAtRuleStack($atRuleStack);
        }

        return [
            'chunk'         => $chunk,
            'deferredChunk' => $this->render->createDeferredChunk($chunk, $saved),
        ];
    }

    private function separatorBetween(?OutputChunk $previous, OutputChunk $chunk): string
    {
        if (
            $previous instanceof GroupStartChunk
            && (
                $chunk instanceof GroupStartChunk
                || $previous->fromInclude
            )
        ) {
            return "\n";
        }

        return "\n" . Render::CONTINUATION_MARK;
    }
}
