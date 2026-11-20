<?php

declare(strict_types=1);

namespace Bugo\SCSS\Output;

use Bugo\SCSS\Style;

final readonly class DefaultOutputProfile implements OutputProfileInterface
{
    public function rulesFor(Style $style): OutputProfileRules
    {
        return new OutputProfileRules();
    }

    public function cacheKey(Style $style): string
    {
        return 'default:1';
    }
}
