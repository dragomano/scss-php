<?php

declare(strict_types=1);

namespace Bugo\SCSS\Selector;

use Bugo\SCSS\Nodes\AstNode;
use Bugo\SCSS\Nodes\AtRootNode;
use Bugo\SCSS\Nodes\ContentNode;
use Bugo\SCSS\Nodes\DirectiveNode;
use Bugo\SCSS\Nodes\RuleNode;
use Bugo\SCSS\Nodes\StatementNode;
use Bugo\SCSS\Nodes\SupportsNode;

use function str_contains;
use function str_ends_with;
use function strtolower;

final readonly class BubblingNodeNormalizer
{
    public function __construct(private NestedSelectorCombiner $nestedSelectors) {}

    public static function isBubbling(AstNode $node): bool
    {
        if ($node instanceof SupportsNode) {
            return true;
        }

        if ($node instanceof DirectiveNode && self::isBubblingDirective($node)) {
            return true;
        }

        if ($node instanceof RuleNode && self::isBubblingRuleNode($node)) {
            return true;
        }

        return false;
    }

    public function normalize(StatementNode $node, string $selector): StatementNode
    {
        if ($selector === '') {
            return $node;
        }

        $attachParentSelector = self::shouldAttachParentSelectorToBubbledBody($node);

        if ($node instanceof SupportsNode) {
            return new SupportsNode(
                $node->condition,
                $this->normalizeBubblingChildren($node->body, $selector),
            );
        }

        if ($node instanceof DirectiveNode && $node->hasBlock) {
            if (self::isBubblingDirective($node) && ! $attachParentSelector) {
                return $node;
            }

            return new DirectiveNode(
                $node->name,
                $node->prelude,
                $this->normalizeBubblingChildren($node->body, $selector),
                true,
            );
        }

        if ($node instanceof RuleNode && self::isBubblingRuleNode($node)) {
            return new DirectiveNode(
                'font-face',
                '',
                $node->children,
                true,
            );
        }

        return $node;
    }

    public function qualifyRule(RuleNode $child, string $selector): RuleNode
    {
        $resolvedSelector = str_contains($child->selector, '&')
            ? SelectorHelper::resolveNested($child->selector, $selector)
            : $this->nestedSelectors->combine($child->selector, $selector);

        return new RuleNode(
            $resolvedSelector,
            $child->children,
            $child->line,
            $child->column,
        );
    }

    private static function isBubblingDirective(DirectiveNode $node): bool
    {
        return $node->hasBlock;
    }

    private static function isBubblingRuleNode(RuleNode $node): bool
    {
        return $node->selector === '@font-face';
    }

    /**
     * @param array<int, AstNode> $children
     *
     * @return list<AstNode>
     */
    private function normalizeBubblingChildren(array $children, string $selector): array
    {
        $result = [];
        $group  = [];

        foreach ($children as $child) {
            if (
                $child instanceof RuleNode
                || $child instanceof ContentNode
                || $child instanceof DirectiveNode
                || $child instanceof SupportsNode
                || $child instanceof AtRootNode
            ) {
                if ($group !== []) {
                    $result[] = new RuleNode($selector, $group);

                    $group = [];
                }

                $result[] = $this->normalizeBubblingChild($child, $selector);

                continue;
            }

            $group[] = $child;
        }

        if ($group !== []) {
            $result[] = new RuleNode($selector, $group);
        }

        return $result;
    }

    private function normalizeBubblingChild(AstNode $child, string $selector): AstNode
    {
        if ($child instanceof RuleNode) {
            return $this->qualifyRule($child, $selector);
        }

        if ($child instanceof DirectiveNode || $child instanceof SupportsNode) {
            return $this->normalize($child, $selector);
        }

        return $child;
    }

    private static function shouldAttachParentSelectorToBubbledBody(AstNode $node): bool
    {
        if ($node instanceof SupportsNode) {
            return true;
        }

        if (! ($node instanceof DirectiveNode)) {
            return false;
        }

        $name = strtolower($node->name);

        return $name !== 'font-face'
            && $name !== 'keyframes'
            && ! str_ends_with($name, '-keyframes');
    }
}
