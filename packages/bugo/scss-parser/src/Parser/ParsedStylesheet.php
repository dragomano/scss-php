<?php

declare(strict_types=1);

namespace Bugo\SCSS\Parser;

use Bugo\SCSS\Nodes\RootNode;

final readonly class ParsedStylesheet
{
    public function __construct(
        public RootNode $ast,
        public string $source,
        public ?string $originalSource = null,
    ) {}
}
