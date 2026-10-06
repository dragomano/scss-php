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

enum AstValueType: string
{
    case ArgList     = 'arglist';
    case Bool        = 'bool';
    case Calculation = 'calculation';
    case Color       = 'color';
    case Function    = 'function';
    case List        = 'list';
    case Map         = 'map';
    case Mixin       = 'mixin';
    case Module      = 'module';
    case Null        = 'null';
    case Number      = 'number';
    case String      = 'string';

    private const COLOR_FUNCTION_NAMES = [
        'rgb', 'rgba', 'hsl', 'hsla', 'hwb',
        'color', 'lab', 'lch', 'oklab', 'oklch',
    ];

    public static function fromNode(AstNode $node): self
    {
        if ($node instanceof NumberNode) {
            return self::Number;
        }

        if ($node instanceof ColorNode) {
            return self::Color;
        }

        if ($node instanceof ArgumentListNode) {
            return self::ArgList;
        }

        if ($node instanceof ListNode) {
            return self::List;
        }

        if ($node instanceof MapNode) {
            return self::Map;
        }

        if ($node instanceof FunctionReference) {
            return self::Function;
        }

        if ($node instanceof FunctionNode) {
            if (SassCalculation::isCalculationFunctionName($node->name)) {
                return self::Calculation;
            }

            if ($node->name === 'url') {
                return self::String;
            }

            if (in_array(strtolower($node->name), self::COLOR_FUNCTION_NAMES, true)) {
                return self::Color;
            }

            return self::Function;
        }

        if ($node instanceof MixinReference) {
            return self::Mixin;
        }

        if ($node instanceof ModuleReference) {
            return self::Module;
        }

        if ($node instanceof BooleanNode) {
            return self::Bool;
        }

        if ($node instanceof NullNode) {
            return self::Null;
        }

        return self::String;
    }
}
