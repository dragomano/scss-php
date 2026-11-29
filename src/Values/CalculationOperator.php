<?php

declare(strict_types=1);

namespace Bugo\SCSS\Values;

enum CalculationOperator: string implements SassValue
{
    case Add      = '+';
    case Subtract = '-';
    case Multiply = '*';
    case Divide   = '/';

    public function precedence(): int
    {
        return match ($this) {
            self::Add,
            self::Subtract => 1,
            self::Multiply,
            self::Divide   => 2,
        };
    }
}
