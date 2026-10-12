<?php

declare(strict_types=1);

namespace Bugo\SCSS\Runtime;

use Bugo\SCSS\Nodes\AstNode;

final readonly class VariableEntry
{
    public function __construct(public AstNode $value, public int $line = 1) {}
}
