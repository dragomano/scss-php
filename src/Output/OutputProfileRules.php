<?php

declare(strict_types=1);

namespace Bugo\SCSS\Output;

use Closure;

final readonly class OutputProfileRules
{
    /**
     * @param (Closure(string): string)|null $transformCss
     * @param bool $dartSassCompatibility
     * @param bool $optimizeStyleRules
     * @param bool $compressStaticValues
     */
    public function __construct(
        public ?Closure $transformCss = null,
        public bool $dartSassCompatibility = false,
        public bool $optimizeStyleRules = false,
        public bool $compressStaticValues = false,
    ) {}
}
