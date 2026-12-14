<?php

declare(strict_types=1);

namespace Bugo\SCSS\Runtime;

use Bugo\SCSS\SourceMap\SourceMapOrigin;
use Bugo\SCSS\Values\SassNull;
use Bugo\SCSS\Values\SassValue;
use Override;

final readonly class VariableEntry implements VariableBindingInterface
{
    public function __construct(
        public SassValue $value,
        public int $line = 1,
        public bool $isGlobalSlot = false,
        public ?SourceMapOrigin $valuePosition = null,
    ) {}

    #[Override]
    public function line(): int
    {
        return $this->line;
    }

    #[Override]
    public function isNull(): bool
    {
        return $this->value instanceof SassNull;
    }
}
