<?php

declare(strict_types=1);

namespace Bugo\SCSS\Parser\Exceptions;

final class UnexpectedTokenException extends SyntaxException
{
    public function __construct(string $expected, string $actual, int $line, int $column)
    {
        parent::__construct("Expected $expected, got $actual at line $line", $line, $column);
    }
}
