<?php

declare(strict_types=1);

namespace Bugo\SCSS\Runtime;

use Bugo\SCSS\Nodes\StringNode;

use function str_ends_with;

final class RuleExecutionState
{
    private ?bool $declarationGuard = null;

    private ?bool $parentRuleHasRenderedChildren = null;

    private ?bool $includeBlockWasSplit = null;

    private ?StringNode $parentSelector = null;

    /** @var list<AtRuleContextEntry>|null */
    private ?array $atRuleStack = null;

    private bool $atRootWithoutRule = false;

    private ?bool $atRootContext = null;

    private ?bool $stripIncludedRuleParent = null;

    private ?string $extendDirectiveContext = null;

    public function __construct(private readonly ?self $parent = null) {}

    public function extendDirectiveContext(): string
    {
        return $this->extendDirectiveContext ?? $this->parent?->extendDirectiveContext() ?? '';
    }

    public function setExtendDirectiveContext(string $context): void
    {
        $this->extendDirectiveContext = $context;
    }

    public function declarationsAreGuarded(): bool
    {
        return $this->declarationGuard ?? $this->parent?->declarationsAreGuarded() ?? false;
    }

    public function setDeclarationGuard(bool $guarded): void
    {
        $this->declarationGuard = $guarded;
    }

    public function parentRuleHasRenderedChildren(): bool
    {
        return $this->parentRuleHasRenderedChildren ?? $this->parent?->parentRuleHasRenderedChildren() ?? false;
    }

    public function setParentRuleHasRenderedChildren(bool $hasRenderedChildren): void
    {
        $this->parentRuleHasRenderedChildren = $hasRenderedChildren;
    }

    public function includeBlockWasSplit(): bool
    {
        return $this->includeBlockWasSplit ?? $this->parent?->includeBlockWasSplit() ?? false;
    }

    public function setIncludeBlockWasSplit(bool $wasSplit): void
    {
        $this->includeBlockWasSplit = $wasSplit;
    }

    public function parentSelector(): ?StringNode
    {
        return $this->parentSelector ?? $this->parent?->parentSelector();
    }

    public function setParentSelector(StringNode $selector): void
    {
        $this->parentSelector = $selector;
    }

    /** @return list<AtRuleContextEntry>|null */
    public function atRuleStack(): ?array
    {
        return $this->atRuleStack ?? $this->parent?->atRuleStack();
    }

    /** @param list<AtRuleContextEntry> $stack */
    public function setAtRuleStack(array $stack): void
    {
        $this->atRuleStack = $stack;
    }

    public function isInsideKeyframes(): bool
    {
        foreach ($this->atRuleStack() ?? [] as $entry) {
            if ($entry->name !== null && str_ends_with($entry->name, 'keyframes')) {
                return true;
            }
        }

        return false;
    }

    public function markAtRootWithoutRule(): void
    {
        $this->atRootWithoutRule = true;
    }

    public function atRootExcludesRule(): bool
    {
        return $this->atRootWithoutRule || ($this->parent?->atRootExcludesRule() ?? false);
    }

    public function atRootContext(): ?bool
    {
        return $this->atRootContext ?? $this->parent?->atRootContext();
    }

    public function setAtRootContext(bool $isAtRootContext): void
    {
        $this->atRootContext = $isAtRootContext;
    }

    public function stripsIncludedRuleParent(): bool
    {
        return $this->stripIncludedRuleParent ?? $this->parent?->stripsIncludedRuleParent() ?? false;
    }

    public function setStripIncludedRuleParent(bool $stripParent): void
    {
        $this->stripIncludedRuleParent = $stripParent;
    }

    public function isInsideAtRootWithoutRule(): bool
    {
        for ($state = $this; $state !== null; $state = $state->parent) {
            if ($state->atRootWithoutRule) {
                return true;
            }

            if ($state->parentSelector !== null) {
                return false;
            }
        }

        return false;
    }

    public function isEnclosingRuleCloserThanAtRule(): bool
    {
        $hasRule = false;

        for ($state = $this; $state !== null; $state = $state->parent) {
            $hasRule = $hasRule || $state->parentSelector !== null;

            if ($state->atRuleStack !== null) {
                return $hasRule;
            }
        }

        return false;
    }
}
