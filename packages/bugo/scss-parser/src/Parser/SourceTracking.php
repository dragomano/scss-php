<?php

declare(strict_types=1);

namespace Bugo\SCSS\Parser;

use Bugo\SCSS\Nodes\AstNode;
use Bugo\SCSS\Nodes\SourcePosition;
use Closure;

final readonly class SourceTracking
{
    /**
     * @param Closure(AstNode, SourceSpan): void $record
     * @param (Closure(int): SourcePosition)|null $positionAt
     */
    public function __construct(
        public string $file,
        public Closure $record,
        public ?Closure $positionAt = null,
    ) {}
}
