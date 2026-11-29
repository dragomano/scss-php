<?php

declare(strict_types=1);

namespace Bugo\SCSS\Values;

final readonly class SassNumber implements SassValue
{
    public function __construct(
        public int|float $value,
        public ?string $unit = null,
        public bool $isLiteral = true,
        public int $parenthesized = 0,
    ) {}
}
