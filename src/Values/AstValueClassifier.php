<?php

declare(strict_types=1);

namespace Bugo\SCSS\Values;

use Bugo\SCSS\Nodes\ArgumentListNode;
use Bugo\SCSS\Nodes\AstNode;
use Bugo\SCSS\Nodes\BooleanNode;
use Bugo\SCSS\Nodes\ColorNode;
use Bugo\SCSS\Nodes\FunctionNode;
use Bugo\SCSS\Nodes\ListNode;
use Bugo\SCSS\Nodes\MapNode;
use Bugo\SCSS\Nodes\NullNode;
use Bugo\SCSS\Nodes\NumberNode;
use Bugo\SCSS\Runtime\FunctionReference;
use Bugo\SCSS\Runtime\MixinReference;
use Bugo\SCSS\Runtime\ModuleReference;

use function in_array;
use function strtolower;

final class AstValueClassifier
{
    private const COLOR_FUNCTION_NAMES = [
        'rgb', 'rgba', 'hsl', 'hsla', 'hwb',
        'color', 'lab', 'lch', 'oklab', 'oklch',
    ];

    public static function fromNode(AstNode $node): SassValueType
    {
        if ($node instanceof NumberNode) {
            return SassValueType::Number;
        }

        if ($node instanceof ColorNode) {
            return SassValueType::Color;
        }

        if ($node instanceof ArgumentListNode) {
            return SassValueType::ArgList;
        }

        if ($node instanceof ListNode) {
            return SassValueType::List;
        }

        if ($node instanceof MapNode) {
            return $node->isEmptyList ? SassValueType::List : SassValueType::Map;
        }

        if ($node instanceof FunctionReference) {
            return SassValueType::Function;
        }

        if ($node instanceof FunctionNode) {
            if (SassCalculation::isCalculationFunctionName($node->name)) {
                return SassValueType::Calculation;
            }

            if ($node->name === 'url') {
                return SassValueType::String;
            }

            if (in_array(strtolower($node->name), self::COLOR_FUNCTION_NAMES, true)) {
                return SassValueType::Color;
            }

            return SassValueType::Function;
        }

        if ($node instanceof MixinReference) {
            return SassValueType::Mixin;
        }

        if ($node instanceof ModuleReference) {
            return SassValueType::Module;
        }

        if ($node instanceof BooleanNode) {
            return SassValueType::Bool;
        }

        if ($node instanceof NullNode) {
            return SassValueType::Null;
        }

        return SassValueType::String;
    }
}
