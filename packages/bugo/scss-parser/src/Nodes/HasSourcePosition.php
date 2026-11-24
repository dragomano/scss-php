<?php

declare(strict_types=1);

namespace Bugo\SCSS\Nodes;

trait HasSourcePosition
{
    public function sourcePosition(): SourcePosition
    {
        return new SourcePosition($this->line, $this->column);
    }
}
