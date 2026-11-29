<?php

declare(strict_types=1);

namespace Bugo\SCSS\States;

use Bugo\SCSS\Values\SassValue;

final class ConditionCacheState
{
    /** @var array<string, array<int, string>> */
    public array $split = [];

    /** @var array<string, array{0: string, 1: string, 2: string}|null> */
    public array $comparison = [];

    /** @var array<string, SassValue> */
    public array $literalValue = [];

    /** @var array<string, mixed> */
    public array $parsed = [];
}
