<?php

declare(strict_types=1);

namespace Bugo\SCSS\Nodes;

final class DeclarationNode extends StatementNode
{
    public function __construct(
        public string $property,
        public AstNode $value,
        public int $line = 1,
        public int $column = 1,
        public bool $important = false,
    ) {}
}
