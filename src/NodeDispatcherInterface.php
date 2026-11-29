<?php

declare(strict_types=1);

namespace Bugo\SCSS;

use Bugo\SCSS\Nodes\AstNode;
use Bugo\SCSS\Runtime\Environment;
use Bugo\SCSS\Runtime\TraversalContext;

interface NodeDispatcherInterface
{
    public function compile(AstNode $node, Environment $env, int $indent = 0): string;

    public function compileWithContext(AstNode $node, TraversalContext $ctx): string;
}
