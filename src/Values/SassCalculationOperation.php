<?php

declare(strict_types=1);

namespace Bugo\SCSS\Values;

final readonly class SassCalculationOperation implements SassValue
{
    public function __construct(
        public CalculationOperator $operator,
        public SassValue $left,
        public SassValue $right,
    ) {}
}
