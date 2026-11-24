<?php

declare(strict_types=1);

namespace Bugo\SCSS\Parser\Normalizers;

use Bugo\SCSS\Parser\SassSourcePositions;
use Bugo\SCSS\Parser\Syntax;

interface SourceNormalizer
{
    public function supports(Syntax $syntax): bool;

    public function normalize(string $source, ?SassSourcePositions $positions = null): string;
}
