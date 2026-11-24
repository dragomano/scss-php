<?php

declare(strict_types=1);

namespace Bugo\SCSS\Nodes;

final class ContentNode extends StatementNode
{
    use HasSourcePosition;

    /** @param array<int, AstNode> $arguments */
    public function __construct(
        public array $arguments = [],
        public readonly int $line = 0,
        public readonly int $column = 0,
    ) {}
}
