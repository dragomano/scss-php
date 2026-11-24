<?php

declare(strict_types=1);

namespace Bugo\SCSS\Lexer;

use Bugo\SCSS\Nodes\SourcePosition;

use function strlen;

final readonly class Token
{
    public int $end;

    public function __construct(
        public TokenType $type,
        public string $value,
        public int $line,
        public int $column,
        public int $start = 0,
        public ?string $rawValue = null,
        ?int $end = null,
        private ?SourcePosition $normalizedPosition = null,
    ) {
        $this->end = $end ?? $start + strlen($rawValue ?? $value);
    }

    public function withSourcePosition(SourcePosition $source): self
    {
        if ($this->line === $source->line && $this->column === $source->column) {
            return $this;
        }

        return new self(
            $this->type,
            $this->value,
            $source->line,
            $source->column,
            $this->start,
            $this->rawValue,
            $this->end,
            $this->normalizedPosition ?? new SourcePosition($this->line, $this->column),
        );
    }

    public function layoutLine(): int
    {
        return $this->normalizedPosition->line ?? $this->line;
    }

    public function layoutColumn(): int
    {
        return $this->normalizedPosition->column ?? $this->column;
    }

    public function layoutPositionFor(int $line, int $column): ?SourcePosition
    {
        if ($this->layoutLine() === $line && $this->layoutColumn() === $column) {
            return null;
        }

        return $this->normalizedPosition ?? new SourcePosition($this->line, $this->column);
    }
}
