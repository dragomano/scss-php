<?php

declare(strict_types=1);

namespace Bugo\SCSS\Nodes;

final class ColorNode extends AstNode
{
    use HasSourcePosition;

    public function __construct(
        public string $value,
        public readonly int $line = 0,
        public readonly int $column = 0,
    ) {}
}
