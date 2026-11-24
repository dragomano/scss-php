<?php

declare(strict_types=1);

namespace Bugo\SCSS\Parser\Exceptions;

use RuntimeException;

abstract class SyntaxException extends RuntimeException
{
    public function __construct(
        string $message,
        public readonly int $sourceLine,
        public readonly int $sourceColumn,
    ) {
        parent::__construct($message);
    }
}
