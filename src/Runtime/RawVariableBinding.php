<?php

declare(strict_types=1);

namespace Bugo\SCSS\Runtime;

use Bugo\SCSS\Nodes\AstNode;
use Bugo\SCSS\Nodes\NullNode;
use Override;

final readonly class RawVariableBinding implements VariableBindingInterface
{
    public function __construct(public AstNode $expression, private int $sourceLine = 1) {}

    #[Override]
    public function line(): int
    {
        return $this->sourceLine;
    }

    #[Override]
    public function isNull(): bool
    {
        return $this->expression instanceof NullNode;
    }
}
