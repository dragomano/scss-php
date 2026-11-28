<?php

declare(strict_types=1);

namespace Bugo\SCSS\Lexer;

use Bugo\SCSS\Nodes\AstNode;
use Bugo\SCSS\Parser\Exceptions\SassSyntaxException;
use Bugo\SCSS\Parser\Exceptions\UnexpectedTokenException;
use Bugo\SCSS\Parser\SourceSpan;
use Closure;

use function count;
use function in_array;
use function min;

final class TokenStream
{
    private int $position = 0;

    private readonly int $length;

    /**
     * @param array<int, Token> $tokens
     * @param (Closure(AstNode, SourceSpan): void)|null $recordSource
     */
    public function __construct(
        private array $tokens,
        public readonly string $source = '',
        private readonly ?SourceSpan $origin = null,
        private readonly ?Closure $recordSource = null,
    ) {
        $this->length = count($this->tokens);

        $this->tokens[$this->length] = $this->tokens[$this->length - 1];
    }

    public function getSource(): string
    {
        return $this->source;
    }

    public function isReparsing(): bool
    {
        return $this->origin->reparsed ?? false;
    }

    public function span(int $start, int $end): ?SourceSpan
    {
        return $this->origin?->slice($start, $end - $start);
    }

    /**
     * @template T of AstNode
     * @param T $node
     * @return T
     */
    public function record(AstNode $node, int $start, ?int $end = null): AstNode
    {
        $fragment = $this->span($start, $end ?? $this->current()->start);

        if ($fragment !== null && $this->recordSource !== null) {
            ($this->recordSource)($node, $fragment);
        }

        return $node;
    }

    public function current(): Token
    {
        return $this->tokens[$this->position];
    }

    public function peek(int $ahead = 1): Token
    {
        $pos = $this->position + $ahead;

        return $this->tokens[min($pos, $this->length)];
    }

    public function is(TokenType $type): bool
    {
        return $this->tokens[$this->position]->type === $type;
    }

    public function match(TokenType ...$types): bool
    {
        $currentType = $this->tokens[$this->position]->type;

        return in_array($currentType, $types, true);
    }

    public function consume(TokenType $type): ?Token
    {
        $result = $this->fetchAndAdvance($type);

        return $result === false ? null : $result;
    }

    public function expect(TokenType $type): Token
    {
        $result = $this->fetchAndAdvance($type);

        if ($result === false) {
            $token = $this->tokens[$this->position];

            throw new UnexpectedTokenException(
                $type->value,
                $token->type->value,
                $token->line,
                $token->column,
            );
        }

        return $result;
    }

    public function advance(int $count = 1): void
    {
        $this->position += $count;

        if ($this->position > $this->length) {
            $this->position = $this->length;
        }
    }

    public function skipWhitespace(): void
    {
        $position = $this->position;

        while ($position < $this->length) {
            $tokenType = $this->tokens[$position]->type;

            if (
                $tokenType !== TokenType::WHITESPACE
                && $tokenType !== TokenType::COMMENT_SILENT
            ) {
                break;
            }

            $position++;
        }

        $this->position = $position;
    }

    public function skipWhitespaceAndComments(): void
    {
        $position = $this->position;

        while ($position < $this->length) {
            $tokenType = $this->tokens[$position]->type;

            if (
                ! in_array(
                    $tokenType,
                    [
                        TokenType::WHITESPACE,
                        TokenType::COMMENT_SILENT,
                        TokenType::COMMENT_LOUD,
                        TokenType::COMMENT_PRESERVED,
                    ],
                    true,
                )
            ) {
                break;
            }

            $position++;
        }

        $this->position = $position;
    }

    public function isEof(): bool
    {
        return $this->position >= $this->length - 1;
    }

    public function getPosition(): int
    {
        return $this->position;
    }

    public function setPosition(int $position): void
    {
        $this->position = $position;
    }

    public function requireProgress(int $start, string $context): void
    {
        if ($this->position <= $start) {
            $token = $this->current();

            throw new SassSyntaxException(
                "Unable to parse $context.",
                $token->line,
                $token->column,
            );
        }
    }

    private function fetchAndAdvance(TokenType $type): Token|false
    {
        $token = $this->tokens[$this->position];

        if ($token->type !== $type) {
            return false;
        }

        if ($this->position < $this->length) {
            $this->position++;
        }

        return $token;
    }
}
