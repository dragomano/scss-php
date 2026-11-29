<?php

declare(strict_types=1);

namespace Bugo\SCSS\Values;

final readonly class SassCssFunction implements SassValue
{
    /**
     * @param list<SassValue> $arguments
     */
    public function __construct(
        public string $name,
        public array $arguments = [],
        public int $parenthesized = 0,
        public bool $compressColor = false,
    ) {}
}
