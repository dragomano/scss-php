<?php

declare(strict_types=1);

namespace Bugo\SCSS\Output;

use Bugo\SCSS\Style;

final readonly class CustomOutputProfile implements OutputProfileInterface
{
    public function rulesFor(Style $style): OutputProfileRules
    {
        return $style === Style::COMPRESSED
            ? new OutputProfileRules(
                compactCssFunctions: true,
                quantizeColors: true,
                reduceDeclarations: true,
                canonicalCompressedSyntax: false,
            )
            : new OutputProfileRules();
    }

    public function cacheKey(Style $style): string
    {
        return $style === Style::COMPRESSED ? 'custom:1' : (new DefaultOutputProfile())->cacheKey(
            $style,
        );
    }
}
