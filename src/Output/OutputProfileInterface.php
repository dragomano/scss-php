<?php

declare(strict_types=1);

namespace Bugo\SCSS\Output;

use Bugo\SCSS\Style;

interface OutputProfileInterface
{
    public function rulesFor(Style $style): OutputProfileRules;

    /** Identifies the selected rules, including the revision of any custom formatter. */
    public function cacheKey(Style $style): string;
}
