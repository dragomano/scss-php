<?php

declare(strict_types=1);

namespace Bugo\SCSS\Nodes;

final class DeclarationNode extends StatementNode
{
    use HasLayoutPosition;

    public function __construct(
        public readonly string $property,
        public readonly AstNode $value,
        public readonly int $line = 1,
        public readonly int $column = 1,
        public readonly bool $important = false,
        private readonly ?SourcePosition $layoutPosition = null,
    ) {}
}
