<?php

declare(strict_types=1);

namespace Bugo\SCSS\Values;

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

    public static function fromValue(SassValue $value): self
    {
        return match (true) {
            $value instanceof SassArgumentList => self::ArgList,
            $value instanceof SassBoolean      => self::Bool,
            $value instanceof SassCalculation  => self::Calculation,
            $value instanceof SassColor        => self::Color,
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
