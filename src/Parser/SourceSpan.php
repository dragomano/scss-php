<?php

declare(strict_types=1);

namespace Bugo\SCSS\Parser;

use Bugo\SCSS\Nodes\SourcePosition;
use Closure;

use function max;
use function min;
use function strlen;
use function substr;

final readonly class SourceSpan
{
    /** @param Closure(int): SourcePosition $positionAt */
    public function __construct(
        public string $text,
        public string $file,
        private Closure $positionAt,
        public bool $reparsed = false,
    ) {}

    public function position(int $offset = 0): SourcePosition
    {
        return ($this->positionAt)(max(0, min($offset, strlen($this->text))));
    }

    public function end(): SourcePosition
    {
        return $this->position(strlen($this->text));
    }

    public function slice(int $start, ?int $length = null): self
    {
        $start = max(0, min($start, strlen($this->text)));

        return new self(
            substr($this->text, $start, $length),
            $this->file,
            fn(int $offset): SourcePosition => $this->position($start + $offset),
            $this->reparsed,
        );
    }
}
