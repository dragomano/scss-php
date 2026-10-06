<?php

declare(strict_types=1);

namespace Bugo\SCSS\Runtime;

use Bugo\SCSS\Nodes\AstNode;

/** @psalm-import-type NodeList from AstNode */
final class FunctionInvocation extends AstNode
{
    /** @param NodeList $arguments */
    public function __construct(
        public readonly FunctionReference $reference,
        public readonly array $arguments,
        public readonly int $line = 0,
    ) {}
}
