<?php

declare(strict_types=1);

namespace Bugo\SCSS\Nodes;

/**
 * @psalm-import-type NodeList from AstNode
 */
final class RootNode extends StatementNode
{
    /**
     * @param NodeList $children
     */
    public function __construct(public array $children = []) {}
}
