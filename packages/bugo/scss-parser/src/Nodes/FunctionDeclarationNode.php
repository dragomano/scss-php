<?php

declare(strict_types=1);

namespace Bugo\SCSS\Nodes;

/**
 * @psalm-import-type NodeList from AstNode
 */
final class FunctionDeclarationNode extends StatementNode
{
    use HasSourcePosition;

    /**
     * @param array<int, ArgumentNode> $arguments
     * @param NodeList $body
     */
    public function __construct(
        public string $name,
        public array $arguments = [],
        public array $body = [],
        public readonly int $line = 1,
        public readonly int $column = 1,
    ) {}
}
