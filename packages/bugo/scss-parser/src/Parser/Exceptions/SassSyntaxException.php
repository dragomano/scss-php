<?php

declare(strict_types=1);

namespace Bugo\SCSS\Parser\Exceptions;

final class SassSyntaxException extends SyntaxException
{
    public static function unexpectedClosingParenthesis(int $line): self
    {
        return new self("Unexpected ')' at line $line.", $line, 1);
    }

    public static function expectedClosingParenthesis(int $line): self
    {
        return new self("Expected closing ')' for '(' opened at line $line.", $line, 1);
    }

    public static function unterminatedString(int $line): self
    {
        return new self("Unterminated string starting at line $line.", $line, 1);
    }

    public static function separatedDirectiveHeaderContinuation(
        int $line,
        string $directive,
    ): self {
        return new self(
            "Directive header continuation for '$directive' cannot be separated by an empty line after line $line.",
            $line,
            1,
        );
    }

    public static function incompleteDirectiveHeader(int $line, string $directive): self
    {
        return new self(
            "Incomplete directive header for '$directive' at line $line.",
            $line,
            1,
        );
    }
}
