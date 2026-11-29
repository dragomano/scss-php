<?php

declare(strict_types=1);

namespace Bugo\SCSS\Values;

final readonly class SassCalculationSequence implements SassValue
{
    /**
     * @param list<SassValue> $items
     */
    public function __construct(
        public array $items = [],
        public string $separator = 'space',
        public bool $bracketed = false,
    ) {}
}
