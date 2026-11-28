<?php

declare(strict_types=1);

namespace Bugo\SCSS\Exceptions;

use Bugo\SCSS\Parser\Exceptions\SyntaxException;

final class CompilationSyntaxException extends SassException
{
    public readonly int $sourceLine;

    public readonly int $sourceColumn;

    public function __construct(
        SyntaxException $previous,
        public readonly ?string $sourceFile = null,
    ) {
        $this->sourceLine   = $previous->sourceLine;
        $this->sourceColumn = $previous->sourceColumn;

        parent::__construct(
            $previous->getMessage(),
            0,
            $previous,
        );
    }
}
