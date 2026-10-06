<?php

declare(strict_types=1);

namespace Bugo\SCSS\Nodes;

/**
 * @psalm-import-type NodeList from AstNode
 */
final class RuleNode extends StatementNode
{
    /**
     * @param NodeList $children
     */
    public function __construct(
        public string $selector,
        public array $children = [],
        public int $line = 1,
        public int $column = 1,
        public int $openBraceLine = 0,
    ) {}
}
