<?php

declare(strict_types=1);

namespace Bugo\SCSS\States;

use Bugo\SCSS\Exceptions\MaxIterationsExceededException;

final class CallableDepth
{
    private const int LIMIT = 100;

    private int $depth = 0;

    /** @param '@function'|'@include' $directive */
    public function enter(string $directive): void
    {
        if ($this->depth >= self::LIMIT) {
            throw new MaxIterationsExceededException($directive);
        }

        $this->depth++;
    }

    public function leave(): void
    {
        $this->depth--;
    }

    public function depth(): int
    {
        return $this->depth;
    }
}
