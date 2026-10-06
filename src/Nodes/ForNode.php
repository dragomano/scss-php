<?php

declare(strict_types=1);

namespace Bugo\SCSS\Nodes;

/**
 * @psalm-import-type NodeList from AstNode
 */
final class ForNode extends StatementNode
{
    /**
     * @param NodeList $body
     */
    public function __construct(
        public string $variable,
        public AstNode $from,
        public AstNode $to,
        public bool $inclusive,
        public array $body = [],
    ) {}
}
