<?php

declare(strict_types=1);

namespace Bugo\SCSS\Nodes;

/**
 * @psalm-import-type NodeList from AstNode
 */
final class AtRootNode extends StatementNode
{
    /**
     * @param NodeList $body
     * @param array<int, string> $queryRules
     */
    public function __construct(
        public array $body = [],
        public ?string $queryMode = null,
        public array $queryRules = [],
    ) {}
}
