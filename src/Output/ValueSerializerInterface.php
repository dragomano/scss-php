<?php

declare(strict_types=1);

namespace Bugo\SCSS\Output;

use Bugo\SCSS\Style;
use Bugo\SCSS\Values\SassNumber;
use Bugo\SCSS\Values\SassValue;

interface ValueSerializerInterface
{
    public function serialize(SassValue $value, Style $style = Style::EXPANDED): string;

    public function serializeCalculationOperand(
        SassNumber $number,
        Style $style = Style::EXPANDED,
        bool $canonicalArgument = false,
    ): string;
}
