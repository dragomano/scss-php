<?php

declare(strict_types=1);

namespace Bugo\SCSS\SourceMap;

use Bugo\SCSS\Nodes\SourcePosition;

final readonly class SourceMapOrigin
{
    public function __construct(
        public SourcePosition $position,
        public int $sourceIndex = 0,
    ) {}
}
