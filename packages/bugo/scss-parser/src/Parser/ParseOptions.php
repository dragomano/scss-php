<?php

declare(strict_types=1);

namespace Bugo\SCSS\Parser;

final readonly class ParseOptions
{
    public function __construct(
        public Syntax $syntax = Syntax::SCSS,
        public bool $trackSourceLocations = true,
        public ?SourceTracking $sourceTracking = null,
    ) {}
}
