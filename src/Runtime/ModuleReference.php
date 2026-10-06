<?php

declare(strict_types=1);

namespace Bugo\SCSS\Runtime;

use Bugo\SCSS\Nodes\AstNode;

final class ModuleReference extends AstNode
{
    public function __construct(
        public readonly ?Scope $scope = null,
        public readonly ?string $builtinName = null,
    ) {}
}
