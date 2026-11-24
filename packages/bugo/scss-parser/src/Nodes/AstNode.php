<?php

declare(strict_types=1);

namespace Bugo\SCSS\Nodes;

/**
 * @psalm-type NodeList = array<int, AstNode>
 * @psalm-type NodeMap  = array<string, AstNode>
 */
abstract class AstNode
{
    public function sourcePosition(): ?SourcePosition
    {
        return null;
    }
}
