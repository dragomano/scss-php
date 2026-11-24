<?php

declare(strict_types=1);

namespace Bugo\SCSS\Nodes;

trait HasLayoutPosition
{
    use HasSourcePosition;

    public function layoutLine(): int
    {
        return $this->layoutPosition->line ?? $this->line;
    }

    public function layoutColumn(): int
    {
        return $this->layoutPosition->column ?? $this->column;
    }
}
