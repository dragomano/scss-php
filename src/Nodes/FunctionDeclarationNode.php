<?php

declare(strict_types=1);

namespace Bugo\SCSS\Nodes;

/**
 * @psalm-import-type NodeList from AstNode
 */
final class FunctionDeclarationNode extends StatementNode
{
    /**
     * @param array<int, ArgumentNode> $arguments
     * @param NodeList $body
     */
    public function __construct(
        public string $name,
        public array $arguments = [],
        public array $body = [],
        public int $line = 1,
        public int $column = 1,
    ) {}
}
