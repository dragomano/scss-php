<?php

declare(strict_types=1);

namespace Bugo\SCSS\Output;

use Bugo\SCSS\Style;

final readonly class OutputProfiles
{
    public function __construct(
        public OutputProfileInterface $expanded = new DefaultOutputProfile(),
        public OutputProfileInterface $compressed = new DefaultOutputProfile(),
    ) {}

    public static function both(OutputProfileInterface $profile): self
    {
        return new self($profile, $profile);
    }

    public function forStyle(Style $style): OutputProfileInterface
    {
        return $style === Style::EXPANDED ? $this->expanded : $this->compressed;
    }
}
