<?php

declare(strict_types=1);

namespace Bugo\SCSS\Nodes;

/**
 * @psalm-import-type NodeList from AstNode
 */
final class RuleNode extends StatementNode
{
    use HasSourcePosition;

    /**
     * @param NodeList $children
     */
    public function __construct(
        public readonly string $selector,
        public readonly array $children = [],
        public readonly int $line = 1,
        public readonly int $column = 1,
        public readonly int $openBraceLine = 0,
        private readonly ?SourcePosition $openBraceLayout = null,
    ) {}

    public function layoutOpenBraceLine(): int
    {
        return $this->openBraceLayout->line ?? ($this->openBraceLine ?: $this->line);
    }
}
