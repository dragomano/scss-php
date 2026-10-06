<?php

declare(strict_types=1);

namespace Bugo\SCSS\Nodes;

/**
 * @psalm-import-type NodeList from AstNode
 */
final class DirectiveNode extends StatementNode
{
    /**
     * @param NodeList $body
     */
    public function __construct(
        public string $name,
        public string $prelude = '',
        public array $body = [],
        public bool $hasBlock = false,
        public int $line = 0,
        public int $column = 0,
    ) {}
}
