<?php

declare(strict_types=1);

namespace Bugo\SCSS\Output;

use Closure;

final readonly class OutputProfileRules
{
    /** @param (Closure(string): string)|null $transformCss */
    public function __construct(
        public bool $compactCssFunctions = false,
        public bool $quantizeColors = false,
        public bool $reduceDeclarations = false,
        public ?Closure $transformCss = null,
        public bool $canonicalCompressedSyntax = true,
        public bool $dartSassCompatibility = false,
    ) {}
}
