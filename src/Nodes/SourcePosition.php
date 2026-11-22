<?php

declare(strict_types=1);

namespace Bugo\SCSS\Nodes;

final readonly class SourcePosition
{
    public function __construct(public int $line, public int $column) {}
}
