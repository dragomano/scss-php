<?php

declare(strict_types=1);

namespace Bugo\SCSS\Runtime;

use Bugo\SCSS\Nodes\AstNode;

final class MixinReference extends AstNode
{
    public function __construct(
        public readonly string $name,
        public readonly ?CallableDefinition $lockedDefinition = null,
    ) {}
}
