<?php

declare(strict_types=1);

namespace Bugo\SCSS\Nodes;

final class ContentNode extends StatementNode
{
    /** @param array<int, AstNode> $arguments */
    public function __construct(
        public array $arguments = [],
        public int $line = 0,
        public int $column = 0,
    ) {}
}
