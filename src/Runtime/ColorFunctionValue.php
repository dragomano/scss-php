<?php

declare(strict_types=1);

namespace Bugo\SCSS\Runtime;

use Bugo\SCSS\Nodes\FunctionNode;

final class ColorFunctionValue extends FunctionNode
{
    /** @param array{0: float, 1: float, 2: float}|null $originSrgbChannels */
    public function __construct(
        FunctionNode $syntax,
        public readonly string $originColorSpace,
        public readonly ?array $originSrgbChannels = null,
    ) {
        parent::__construct(
            $syntax->name,
            $syntax->arguments,
            $syntax->line,
            $syntax->modernSyntax,
            $syntax->parenthesized,
            $syntax->dynamicName,
        );
    }
}
