<?php

declare(strict_types=1);

namespace Bugo\SCSS\Values;

use Bugo\SCSS\Builtins\Color\Support\ColorChannelSchema;
use Bugo\SCSS\Nodes\AstNode;
use Bugo\SCSS\Nodes\ColorNode;
use Bugo\SCSS\Nodes\FunctionNode;
use Bugo\SCSS\Runtime\ColorFunctionValue;
use Bugo\SCSS\Runtime\ResolvedCssFunction;

final class AstColorComparator
{
    public static function equals(
        AstNode $left,
        AstNode $right,
        ?ValueFactory $factory = null,
    ): ?bool {
        $leftCandidate  = self::canBeColor($left);
        $rightCandidate = self::canBeColor($right);

        if (! $leftCandidate && ! $rightCandidate) {
            return null;
        }

        $factory  ??= new ValueFactory();
        $leftValue  = $leftCandidate ? $factory->fromAst($left) : null;
        $rightValue = $rightCandidate ? $factory->fromAst($right) : null;

        if ($leftValue instanceof SassColor) {
            return $rightValue instanceof SassColor
                && ColorComparison::equals($leftValue, $rightValue);
        }

        return $rightValue instanceof SassColor ? false : null;
    }

    private static function canBeColor(AstNode $node): bool
    {
        return $node instanceof ColorNode
            || $node instanceof ColorFunctionValue
            || (
                $node instanceof FunctionNode
                && ! $node instanceof ResolvedCssFunction
                && ColorChannelSchema::spaceForFunction($node->name) !== null
            );
    }
}
