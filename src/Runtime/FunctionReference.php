<?php

declare(strict_types=1);

namespace Bugo\SCSS\Runtime;

use Bugo\SCSS\Nodes\AstNode;

final class FunctionReference extends AstNode
{
    public function __construct(
        public readonly string $name,
        public readonly ?string $module = null,
        public readonly ?Scope $capturedScope = null,
        public readonly ?CallableDefinition $lockedDefinition = null,
        public readonly bool $css = false,
        public readonly ?BuiltinFunctionBinding $builtinBinding = null,
    ) {}
}
