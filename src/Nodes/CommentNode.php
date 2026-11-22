<?php

declare(strict_types=1);

namespace Bugo\SCSS\Nodes;

final class CommentNode extends StatementNode
{
    use HasLayoutPosition;

    public function __construct(
        public readonly string $value,
        public readonly bool $isPreserved = false,
        public readonly int $line = 1,
        public readonly int $column = 1,
        public readonly bool $afterClosingBrace = false,
        private readonly ?SourcePosition $layoutPosition = null,
    ) {}
}
