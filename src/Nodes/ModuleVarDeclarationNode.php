<?php

declare(strict_types=1);

namespace Bugo\SCSS\Nodes;

final class ModuleVarDeclarationNode extends StatementNode
{
    public function __construct(
        public string $module,
        public string $name,
        public AstNode $value,
        public bool $default = false,
    ) {}
}
