<?php

declare(strict_types=1);

namespace Bugo\SCSS\Parser;

final readonly class ParseOptions
{
    public function __construct(
        public bool $plainCss = false,
        public bool $trackSourceLocations = true,
    ) {}
}
