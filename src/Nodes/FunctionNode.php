<?php

declare(strict_types=1);

namespace Bugo\SCSS\Nodes;

/**
 * @psalm-import-type NodeList from AstNode
 */
class FunctionNode extends AstNode
{
    /**
     * @param NodeList $arguments
     */
    public function __construct(
        public string $name,
        public array $arguments = [],
        public int $line = 0,
        public bool $modernSyntax = false,
        public int $parenthesized = 0,
        public ?StringNode $dynamicName = null,
    ) {}

    public function withLine(int $line): static
    {
        $node       = clone $this;
        $node->line = $line;

        return $node;
    }

    /** @param NodeList $arguments */
    public function withArguments(array $arguments): static
    {
        $node            = clone $this;
        $node->arguments = $arguments;

        return $node;
    }
}
