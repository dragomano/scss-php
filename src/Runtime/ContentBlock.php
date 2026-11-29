<?php

declare(strict_types=1);

namespace Bugo\SCSS\Runtime;

use Bugo\SCSS\Nodes\ArgumentNode;
use Bugo\SCSS\Nodes\AstNode;

final readonly class ContentBlock
{
    /**
     * @param array<int, AstNode> $body
     * @param array<int, ArgumentNode> $arguments
     */
    public function __construct(
        public bool $hasContent,
        public array $body,
        public array $arguments,
        public Scope $closureScope,
    ) {}
}
