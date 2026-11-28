<?php

declare(strict_types=1);

namespace Bugo\SCSS;

use Bugo\SCSS\Nodes\AstNode;
use Bugo\SCSS\Runtime\Environment;
use Bugo\SCSS\Runtime\TraversalContext;
use LogicException;

final class CompilerDispatcher implements NodeDispatcherInterface
{
    private ?CompilerVisitor $visitor = null;

    public function setVisitor(CompilerVisitor $visitor): void
    {
        $this->visitor = $visitor;
    }

    public function compile(AstNode $node, Environment $env, int $indent = 0): string
    {
        return $this->compileWithContext($node, new TraversalContext($env, $indent));
    }

    public function compileWithContext(AstNode $node, TraversalContext $ctx): string
    {
        return $this->visitor()->compile($node, $ctx);
    }

    private function visitor(): CompilerVisitor
    {
        return $this->visitor ?? throw new LogicException(
            'Compiler visitor is not initialized.',
        );
    }
}
