<?php

declare(strict_types=1);

namespace Bugo\SCSS\Services;

use Bugo\SCSS\Nodes\AstNode;
use Bugo\SCSS\Nodes\BooleanNode;
use Bugo\SCSS\Nodes\NullNode;
use Bugo\SCSS\Values\SassBoolean;
use Bugo\SCSS\Values\SassNull;
use Bugo\SCSS\Values\Truthiness;

final class AstValueTruthiness
{
    public static function isTruthy(AstNode $value): bool
    {
        if ($value instanceof BooleanNode) {
            return Truthiness::isTruthy(SassBoolean::fromBool($value->value));
        }

        if ($value instanceof NullNode) {
            return Truthiness::isTruthy(SassNull::instance());
        }

        return true;
    }
}
