<?php

declare(strict_types=1);

namespace Bugo\SCSS\Nodes;

/**
 * @psalm-import-type NodeList from AstNode
 */
final class DirectiveNode extends StatementNode
{
    use HasLayoutPosition;

    /**
     * @param NodeList $body
     */
    public function __construct(
        public readonly string $name,
        public readonly string $prelude = '',
        public readonly array $body = [],
        public readonly bool $hasBlock = false,
        public readonly int $line = 0,
        public readonly int $column = 0,
        private readonly ?SourcePosition $layoutPosition = null,
    ) {}
}
