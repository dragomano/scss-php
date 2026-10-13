<?php

declare(strict_types=1);

namespace Bugo\SCSS\Values;

use Bugo\SCSS\Nodes\AstNode;
use Bugo\SCSS\Nodes\BooleanNode;
use Bugo\SCSS\Nodes\NullNode;

final class Truthiness
{
    public static function isTruthy(AstNode $value): bool
    {
        return ! $value instanceof NullNode
            && (! $value instanceof BooleanNode || $value->value);
    }
}
