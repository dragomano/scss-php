<?php

declare(strict_types=1);

namespace Bugo\SCSS\Nodes;

final class VariableDeclarationNode extends StatementNode
{
    public function __construct(
        public string $name,
        public AstNode $value,
        public bool $global = false,
        public bool $default = false,
        public int $line = 1,
    ) {}
}
