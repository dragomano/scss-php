<?php

declare(strict_types=1);

namespace Bugo\SCSS\Values;

final class LogicalOperations
{
    public static function logicalNot(SassValue $value): SassBoolean
    {
        return SassBoolean::fromBool(! Truthiness::isTruthy($value));
    }

    public static function logicalAnd(SassValue $left, SassValue $right): SassValue
    {
        return Truthiness::isTruthy($left) ? $right : $left;
    }

    public static function logicalOr(SassValue $left, SassValue $right): SassValue
    {
        return Truthiness::isTruthy($left) ? $left : $right;
    }
}
