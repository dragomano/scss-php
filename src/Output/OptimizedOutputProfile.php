<?php

declare(strict_types=1);

namespace Bugo\SCSS\Output;

use Bugo\SCSS\Style;
use Override;

final readonly class OptimizedOutputProfile implements OutputProfileInterface
{
    #[Override]
    public function rulesFor(Style $style): OutputProfileRules
    {
        return new OutputProfileRules(
            dartSassCompatibility: $style === Style::COMPRESSED,
            optimizeStyleRules: true,
            compressStaticValues: $style === Style::COMPRESSED,
        );
    }

    #[Override]
    public function cacheKey(Style $style): string
    {
        $revision = $style === Style::COMPRESSED ? '3' : '1';

        return 'optimized:' . $revision . ':' . (new DefaultOutputProfile())->cacheKey($style);
    }
}
