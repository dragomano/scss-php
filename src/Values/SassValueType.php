<?php

declare(strict_types=1);

namespace Bugo\SCSS\Values;

use Bugo\SCSS\Nodes\ArgumentListNode;
use Bugo\SCSS\Nodes\BooleanNode;
use Bugo\SCSS\Nodes\ListNode;
use Bugo\SCSS\Nodes\NullNode;
use Bugo\SCSS\Nodes\NumberNode;
use Bugo\SCSS\Nodes\StringNode;
use LogicException;

enum SassValueType: string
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

    public static function diagnosticName(SassValue $value): string
    {
        return match (true) {
            $value instanceof SassBoolean      => BooleanNode::class,
            $value instanceof SassNull         => NullNode::class,
            $value instanceof SassNumber       => NumberNode::class,
            $value instanceof SassString       => StringNode::class,
            $value instanceof SassArgumentList => ArgumentListNode::class,
            $value instanceof SassList         => ListNode::class,
            default                            => $value::class,
        };
    }

    public static function fromValue(SassValue $value): self
    {
        return match (true) {
            $value instanceof SassArgumentList => self::ArgList,
            $value instanceof SassBoolean      => self::Bool,
            $value instanceof SassCalculation  => self::Calculation,
            $value instanceof SassColor        => self::Color,
            $value instanceof SassCssFunction  => $value->name === 'url' ? self::String : self::Function,
            $value instanceof SassFunctionRef  => self::Function,
            $value instanceof SassList         => self::List,
            $value instanceof SassMap          => self::Map,
            $value instanceof SassMixin        => self::Mixin,
            $value instanceof SassModule       => self::Module,
            $value instanceof SassNull         => self::Null,
            $value instanceof SassNumber       => self::Number,
            $value instanceof SassString       => self::String,
            default                            => throw new LogicException(
                'Sass value type is not prepared: ' . $value::class,
            ),
        };
    }
}
