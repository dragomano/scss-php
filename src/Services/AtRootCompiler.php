<?php

declare(strict_types=1);

namespace Bugo\SCSS\Services;

use Bugo\SCSS\NodeDispatcherInterface;
use Bugo\SCSS\Nodes\AstNode;
use Bugo\SCSS\Nodes\AtRootNode;
use Bugo\SCSS\Nodes\DirectiveNode;
use Bugo\SCSS\Nodes\RuleNode;
use Bugo\SCSS\Nodes\SupportsNode;
use Bugo\SCSS\Output\DeferredAtRuleChunk;
use Bugo\SCSS\Runtime\AtRuleContextEntry;
use Bugo\SCSS\Runtime\Environment;
use Bugo\SCSS\Runtime\TraversalContext;
use Bugo\SCSS\Selector\BubblingNodeNormalizer;

use function array_fill_keys;
use function array_pop;
use function array_unique;
use function array_values;
use function count;
use function implode;
use function in_array;
use function strtolower;
use function trim;

final readonly class AtRootCompiler
{
    public function __construct(
        private Render $render,
        private NodeDispatcherInterface $dispatcher,
        private BubblingNodeNormalizer $bubblingNodes,
    ) {}

    /**
     * @return array<int, string>
     */
    public function drainEscapes(): array
    {
        $outputState     = $this->render->outputState();
        $deferredEscapes = array_pop($outputState->deferral->atRuleStack) ?? [];
        $outsideChunks   = [];

        foreach ($deferredEscapes as $deferredEscape) {
            $levels = $deferredEscape->levels;
            $chunk  = $deferredEscape->chunk;

            if ($chunk === '') {
                continue;
            }

            if ($levels <= 1) {
                $outsideChunks[] = $chunk;

                continue;
            }

            $parentAtRuleIndex = count($outputState->deferral->atRuleStack) - 1;

            if ($parentAtRuleIndex >= 0) {
                $outputState->deferral->atRuleStack[$parentAtRuleIndex][] = new DeferredAtRuleChunk(
                    $levels - 1,
                    $chunk,
                );
            } else {
                $outsideChunks[] = $chunk;
            }
        }

        return $outsideChunks;
    }

    public function retainsRule(AtRootNode $node, Environment $env): bool
    {
        $rules = $this->normalizeAtRootQueryRules($node->queryRules);

        if (! $this->shouldKeepAtRootRuleContext($node->queryMode, $rules)) {
            return false;
        }

        $stack = $env->getCurrentScope()->ruleExecutionState()->atRuleStack() ?? [];

        return $this->filterAtRootStackByQuery(
            $stack,
            $node->queryMode,
            $rules,
            true,
        ) === $stack;
    }

    /**
     * @return array{chunk: string, escapeLevels: int, splitParentRule: bool}
     */
    public function compile(
        AtRootNode $node,
        Environment $env,
        ?int $directRuleIndent = null,
    ): array {
        $chunks             = [];
        $parentSelectorText = $env->getCurrentScope()->ruleExecutionState()->parentSelector();
        $parentSelector     = $parentSelectorText === null ? null : trim($parentSelectorText);

        $currentStack = $env->getCurrentScope()->ruleExecutionState()->atRuleStack() ?? [];

        $normalizedRules  = $this->normalizeAtRootQueryRules($node->queryRules);

        $stack = $this->filterAtRootStackByQuery(
            $currentStack,
            $node->queryMode,
            $normalizedRules,
            $directRuleIndent !== null,
        );

        $keepRuleContext = $this->shouldKeepAtRootRuleContext(
            $node->queryMode,
            $normalizedRules,
        );

        $inPlace = $directRuleIndent !== null && ! $keepRuleContext && $stack === $currentStack;

        $escapeLevels = $inPlace ? 0 : count($currentStack);
        $wrappers     = $inPlace ? [] : $stack;
        $rootCtx      = new TraversalContext($env, $inPlace ? $directRuleIndent : 0);

        $deferral          = $this->render->outputState()->deferral;
        $previousRuleCount = $deferral->atRootStyleRuleCount;

        if ($inPlace) {
            $deferral->atRootStyleRuleCount ??= 0;
        }

        $initialRuleCount = $deferral->atRootStyleRuleCount;

        $env->enterScope();
        $env->getCurrentScope()->ruleExecutionState()->setAtRootContext(true);

        if (! $keepRuleContext) {
            $env->getCurrentScope()->ruleExecutionState()->markAtRootWithoutRule();
        }

        try {
            foreach ($node->body as $child) {
                $compiled = $this->compileAtRootChild(
                    $child,
                    $parentSelector,
                    $keepRuleContext,
                    $wrappers,
                    $rootCtx,
                );

                if ($compiled !== '') {
                    $chunks[] = $compiled;
                }
            }
        } finally {
            $compiledStyleRule = $deferral->atRootStyleRuleCount !== $initialRuleCount;

            if ($inPlace && $previousRuleCount === null) {
                $deferral->atRootStyleRuleCount = null;
            }

            $env->exitScope();
        }

        return [
            'chunk'           => implode("\n", $chunks),
            'escapeLevels'    => $escapeLevels,
            'splitParentRule' => $inPlace && ($chunks !== [] || $compiledStyleRule),
        ];
    }

    /**
     * @param list<AtRuleContextEntry> $stack
     * @param array<int, string> $normalizedRules
     * @return list<AtRuleContextEntry>
     */
    private function filterAtRootStackByQuery(
        array $stack,
        ?string $queryMode,
        array $normalizedRules,
        bool $matchRuleAndAtRules,
    ): array {
        if ($queryMode === null || $normalizedRules === []) {
            return $stack;
        }

        if (in_array('all', $normalizedRules, true)) {
            return $queryMode === 'with' ? $stack : [];
        }

        if (! $matchRuleAndAtRules && in_array('rule', $normalizedRules, true)) {
            return $queryMode === 'with' ? [] : $stack;
        }

        $filtered = [];

        foreach ($stack as $entry) {
            $matchesRule = $this->matchesAtRootQueryRule($entry, $normalizedRules);

            if (($queryMode === 'with') === $matchesRule) {
                $filtered[] = $entry;
            }
        }

        return $filtered;
    }

    /**
     * @param array<int, string> $queryRules
     * @return array<int, string>
     */
    private function normalizeAtRootQueryRules(array $queryRules): array
    {
        $normalizedRules = [];

        foreach ($queryRules as $rule) {
            $rule = strtolower(trim($rule));

            if ($rule !== '') {
                $normalizedRules[] = $rule;
            }
        }

        return $this->uniqueValues($normalizedRules);
    }

    /**
     * @param array<int, string> $values
     * @return array<int, string>
     */
    private function uniqueValues(array $values): array
    {
        return array_values(array_unique($values));
    }

    /**
     * @param array<int, string> $rules
     */
    private function matchesAtRootQueryRule(AtRuleContextEntry $entry, array $rules): bool
    {
        if ($entry->type === 'supports') {
            return in_array('supports', $rules, true);
        }

        $name = $entry->name ?? '';

        if ($name !== '' && in_array($name, $rules, true)) {
            return true;
        }

        return false;
    }

    /**
     * @param array<int, string> $normalizedRules
     */
    private function shouldKeepAtRootRuleContext(
        ?string $queryMode,
        array $normalizedRules,
    ): bool {
        if ($queryMode === null || $normalizedRules === []) {
            return false;
        }

        $rulesSet = array_fill_keys($normalizedRules, true);

        if ($queryMode === 'with') {
            return isset($rulesSet['rule']) || isset($rulesSet['all']);
        }

        if ($queryMode === 'without') {
            return ! isset($rulesSet['rule']) && ! isset($rulesSet['all']);
        }

        return false;
    }

    private function normalizeAtRootChild(
        AstNode $child,
        ?string $parentSelector,
        bool $keepRuleContext,
    ): AstNode {
        if (! $keepRuleContext || $parentSelector === null || $parentSelector === '') {
            return $child;
        }

        if ($child instanceof RuleNode) {
            return $this->bubblingNodes->qualifyRule($child, $parentSelector);
        }

        if ($child instanceof AtRootNode) {
            return $child;
        }

        return new RuleNode($parentSelector, [$child]);
    }

    /**
     * @param list<AtRuleContextEntry> $stack
     */
    private function compileAtRootChild(
        AstNode $child,
        ?string $parentSelector,
        bool $keepRuleContext,
        array $stack,
        TraversalContext $rootCtx,
    ): string {
        $rootChild = $this->normalizeAtRootChild($child, $parentSelector, $keepRuleContext);

        $wrappedRootChild = $this->wrapNodeWithAtRuleStack($rootChild, $stack);

        return $this->render->trimTrailingNewlines(
            $this->dispatcher->compileWithContext($wrappedRootChild, $rootCtx),
        );
    }

    /**
     * @param list<AtRuleContextEntry> $stack
     */
    private function wrapNodeWithAtRuleStack(AstNode $node, array $stack): AstNode
    {
        $wrapped = $node;

        for ($index = count($stack) - 1; $index >= 0; $index--) {
            $entry = $stack[$index];

            if ($entry->type === 'supports') {
                $wrapped = new SupportsNode($entry->condition ?? '', [$wrapped]);

                continue;
            }

            $wrapped = new DirectiveNode(
                $entry->name ?? '',
                $entry->prelude ?? '',
                [$wrapped],
                true,
            );
        }

        return $wrapped;
    }
}
