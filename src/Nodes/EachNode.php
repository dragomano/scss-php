<?php

declare(strict_types=1);

namespace Bugo\SCSS\Nodes;

/**
 * @psalm-import-type NodeList from AstNode
 */
final class EachNode extends StatementNode
{
    /**
     * @param array<int, string> $variables
     * @param NodeList $body
     */
    public function __construct(
        public array $variables,
        public AstNode $list,
        public array $body = [],
    ) {}
}
