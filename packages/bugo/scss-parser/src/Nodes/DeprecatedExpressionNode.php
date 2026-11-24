<?php

declare(strict_types=1);

namespace Bugo\SCSS\Nodes;

final class DeprecatedExpressionNode extends AstNode
{
    use HasSourcePosition;

    public function __construct(
        public AstNode $expression,
        public string $message,
        public readonly int $line,
        public readonly int $column = 0,
        public string $code = 'strict-unary',
    ) {}
}
