<?php

declare(strict_types=1);

namespace Bugo\SCSS\Nodes;

final class ImportNode extends StatementNode
{
    /**
     * @param array<int, string> $imports
     */
    public function __construct(public array $imports) {}
}
