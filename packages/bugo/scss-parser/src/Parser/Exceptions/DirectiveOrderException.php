<?php

declare(strict_types=1);

namespace Bugo\SCSS\Parser\Exceptions;

final class DirectiveOrderException extends SyntaxException
{
    public function __construct(string $directive, int $line, int $column)
    {
        parent::__construct(
            "@$directive rules must be written before any other rules.",
            $line,
            $column,
        );
    }
}
