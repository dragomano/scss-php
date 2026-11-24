<?php

declare(strict_types=1);

namespace Bugo\SCSS\Nodes;

final class ErrorNode extends StatementNode implements DiagnosticNode
{
    use HasSourcePosition;

    public function __construct(
        public AstNode $message,
        public readonly int $line = 1,
        public readonly int $column = 1,
    ) {}
}
