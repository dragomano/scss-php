<?php

declare(strict_types=1);

namespace Bugo\SCSS\Services;

use Bugo\SCSS\Nodes\RootNode;

final readonly class ParsedStylesheet
{
    public function __construct(public RootNode $ast, public string $source) {}
}
