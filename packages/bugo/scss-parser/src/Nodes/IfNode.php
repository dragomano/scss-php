<?php

declare(strict_types=1);

namespace Bugo\SCSS\Nodes;

/**
 * @psalm-import-type NodeList from AstNode
 */
final class IfNode extends StatementNode
{
    /**
     * @param NodeList $body
     * @param array<int, ElseIfNode> $elseIfBranches
     * @param NodeList $elseBody
     */
    public function __construct(
        public string $condition,
        public array $body,
        public array $elseIfBranches = [],
        public array $elseBody = [],
        public int $line = 1,
    ) {}
}
