<?php

declare(strict_types=1);

namespace Bugo\SCSS\Services;

use Bugo\SCSS\Nodes\AstNode;
use Bugo\SCSS\Parser\Support\StringHelper;
use Bugo\SCSS\Runtime\Environment;
use Bugo\SCSS\Selector\SelectorHelper;
use Bugo\SCSS\Selector\SelectorTokenizer;
use Bugo\SCSS\Style;

use function count;
use function ltrim;
use function str_contains;
use function str_ends_with;
use function strlen;
use function substr;
use function trim;

final readonly class Selector
{
    private SelectorRuleOptimizer $optimizer;

    public function __construct(
        private Style $style,
        private SelectorTokenizer $tokenizer,
        private ExtendsResolver $extends,
        private bool $reduceDeclarations = true,
        private bool $canonicalCompressedSyntax = false,
    ) {
        $this->optimizer = new SelectorRuleOptimizer();
    }

    public function canonicalizeSelectorEscapes(string $selector): string
    {
        return $this->tokenizer->canonicalizeSelectorEscapes($selector);
    }

    public function normalizeSelectorAttributes(string $selector): string
    {
        return $this->tokenizer->normalizeSelectorAttributes($selector);
    }

    public function normalizePseudoArguments(string $selector): string
    {
        return $this->tokenizer->normalizePseudoArguments($selector);
    }

    /**
     * @param list<int> $protectedIndices
     */
    public function normalizeNthArguments(string $selector, array $protectedIndices = []): string
    {
        return $this->tokenizer->normalizeNthArguments($selector, $protectedIndices);
    }

    /**
     * @return list<int>
     */
    public function findFullyInterpolatedNthIndices(string $selector): array
    {
        return $this->tokenizer->findFullyInterpolatedNthIndices($selector);
    }

    public function normalizeAdjacentSelectorCompounds(string $selector): string
    {
        return $this->tokenizer->normalizeAdjacentSelectorCompounds($selector);
    }

    public function collectExtends(AstNode $node, Environment $env): void
    {
        $this->extends->collectExtends($node, $env);
    }

    public function getCurrentParentSelector(Environment $env): ?string
    {
        $parentSelector = $env->getCurrentScope()->ruleExecutionState()->parentSelector();

        if ($parentSelector === null) {
            return null;
        }

        return trim($parentSelector);
    }

    /**
     * @return array<int, string>
     */
    public function splitTopLevelSelectorList(string $selector, bool $trim = true): array
    {
        return $this->tokenizer->splitAtTopLevel($selector, [','], handleQuotes: true, trim: $trim);
    }

    public function resolveNestedSelector(string $selector, string $parentSelector): string
    {
        return SelectorHelper::resolveNested($selector, $parentSelector);
    }

    public function applyExtendsToSelector(string $selector): string
    {
        if (! $this->extends->hasCollectedExtends() && ! str_contains($selector, '%')) {
            return $selector;
        }

        return $this->extends->applyExtendsToSelector($selector);
    }

    public function normalizeSelectorList(string $selector): string
    {
        $parts = $this->splitTopLevelSelectorList($selector, trim: false);

        if ($parts === []) {
            return $selector;
        }

        $keepIndices = [];

        foreach ($parts as $i => $part) {
            if (trim($part) !== '') {
                $keepIndices[] = $i;
            }
        }

        if ($keepIndices === []) {
            return $selector;
        }

        $result = StringHelper::trimPreservingEscapeTerminator($parts[$keepIndices[0]]);
        $count  = count($keepIndices);

        for ($idx = 1; $idx < $count; $idx++) {
            $prev       = $keepIndices[$idx - 1];
            $curr       = $keepIndices[$idx];
            $hasNewline = false;

            for ($j = $prev + 1; $j < $curr; $j++) {
                if (str_contains($parts[$j], "\n")) {
                    $hasNewline = true;

                    break;
                }
            }

            if (! $hasNewline && str_ends_with($parts[$prev], "\n")) {
                $hasNewline = true;
            }

            if (! $hasNewline) {
                $currPart    = $parts[$curr];
                $currTrimmed = ltrim($currPart);
                $leadingLen  = strlen($currPart) - strlen($currTrimmed);
                $leading     = substr($currPart, 0, $leadingLen);

                if (str_contains($leading, "\n")) {
                    $hasNewline = true;
                }
            }

            $result .= $hasNewline ? ",\n" : ', ';
            $result .= StringHelper::trimPreservingEscapeTerminator($parts[$curr]);
        }

        return $result;
    }

    public function optimizeRuleBlock(string $ruleBlock): string
    {
        return $this->optimizer->optimizeRuleBlock($ruleBlock, $this->style === Style::COMPRESSED && $this->reduceDeclarations);
    }

    public function optimizeAdjacentSiblingRuleBlocks(string $block): string
    {
        return $this->canonicalCompressedSyntax ? $block : $this->optimizer->optimizeAdjacentSiblingRuleBlocks($block);
    }

    public function hasBogusTopLevelCombinatorSequence(string $selector): bool
    {
        return $this->tokenizer->hasBogusTopLevelCombinatorSequence($selector);
    }

    public function hasAdjacentCompoundSelectors(string $selector): bool
    {
        return $this->tokenizer->hasAdjacentCompoundSelectors($selector);
    }

    public function hasBogusSelectorPseudoCombinator(string $selector): bool
    {
        return $this->tokenizer->hasBogusSelectorPseudoCombinator($selector);
    }

}
