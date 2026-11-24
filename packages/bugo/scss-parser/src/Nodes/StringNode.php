<?php

declare(strict_types=1);

namespace Bugo\SCSS\Nodes;

use Stringable;

final class StringNode extends AstNode implements Stringable
{
    use HasSourcePosition;

    public function __construct(
        public string $value,
        public bool $quoted = false,
        public readonly int $line = 0,
        public readonly int $column = 0,
        public bool $isSelectorValue = false,
        public bool $isSlashOperator = false,
        public bool $isSpecialString = false,
    ) {}

    public function __toString(): string
    {
        return $this->quoted ? '"' . $this->value . '"' : $this->value;
    }
}
