<?php

declare(strict_types=1);

namespace Bugo\SCSS\Output;

use Bugo\SCSS\Style;
use Override;

final readonly class DefaultOutputProfile implements OutputProfileInterface
{
    #[Override]
    public function rulesFor(Style $style): OutputProfileRules
    {
        return new OutputProfileRules(dartSassCompatibility: $style === Style::COMPRESSED);
    }

    #[Override]
    public function cacheKey(Style $style): string
    {
        return $style === Style::COMPRESSED ? 'default:5' : 'default:2';
    }
}
