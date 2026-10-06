<?php

declare(strict_types=1);

namespace Bugo\SCSS\Nodes;

final class DebugNode extends StatementNode implements DiagnosticNode
{
    public function __construct(
        public AstNode $message,
        public int $line = 1,
        public int $column = 1,
    ) {}
}
