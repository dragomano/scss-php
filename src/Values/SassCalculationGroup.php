<?php

declare(strict_types=1);

namespace Bugo\SCSS\Values;

final readonly class SassCalculationGroup implements SassValue
{
    public function __construct(
        public SassValue $value,
        public int $parenthesized = 1,
    ) {}
}
