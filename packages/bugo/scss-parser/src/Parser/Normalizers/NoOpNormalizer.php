<?php

declare(strict_types=1);

namespace Bugo\SCSS\Parser\Normalizers;

use Bugo\SCSS\Parser\SassSourcePositions;
use Bugo\SCSS\Parser\Syntax;

final readonly class NoOpNormalizer implements SourceNormalizer
{
    public function supports(Syntax $syntax): bool
    {
        return $syntax === Syntax::SCSS;
    }

    public function normalize(string $source, ?SassSourcePositions $positions = null): string
    {
        return $source;
    }
}
