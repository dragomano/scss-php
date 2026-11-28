<?php

declare(strict_types=1);

namespace Bugo\SCSS\Values;

use function array_map;
use function strtolower;
use function strtoupper;

final readonly class SassString implements SassValue
{
    public function __construct(
        public string $value,
        public bool $quoted = false,
        public bool $isSpecialString = false,
    ) {}

    public function withQuotes(bool $quoted): self
    {
        return $quoted === $this->quoted ? $this : new self($this->value, $quoted);
    }

    public function length(): int
    {
        return StringOperations::length($this->value);
    }

    public function indexOf(self $substring): ?int
    {
        return StringOperations::index($this->value, $substring->value);
    }

    public function insert(self $insert, int $index): self
    {
        return new self(
            StringOperations::insert($this->value, $insert->value, $index),
            $this->quoted,
        );
    }

    public function slice(int $start, int $end = -1): self
    {
        return new self(StringOperations::slice($this->value, $start, $end), $this->quoted);
    }

    public function split(
        self $separator,
        ?int $limit = null,
        string $context = 'string.split',
    ): SassList {
        return new SassList(
            array_map(
                fn(string $part): self => new self($part, $this->quoted),
                StringOperations::split(
                    $this->value,
                    $separator->value,
                    $limit,
                    $context,
                ),
            ),
            'comma',
            true,
        );
    }

    public function toLowerCase(): self
    {
        return new self(strtolower($this->value), $this->quoted);
    }

    public function toUpperCase(): self
    {
        return new self(strtoupper($this->value), $this->quoted);
    }
}
