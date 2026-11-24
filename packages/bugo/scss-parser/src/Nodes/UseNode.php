<?php

declare(strict_types=1);

namespace Bugo\SCSS\Nodes;

/**
 * @psalm-import-type NodeMap from AstNode
 */
final class UseNode extends StatementNode
{
    /**
     * @param NodeMap $configuration
     */
    public function __construct(
        public string $path,
        public ?string $namespace = null,
        public array $configuration = [],
    ) {}
}
