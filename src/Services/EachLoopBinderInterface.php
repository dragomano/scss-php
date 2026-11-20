<?php

declare(strict_types=1);

namespace Bugo\SCSS\Services;

use Bugo\SCSS\Runtime\Environment;
use Bugo\SCSS\Values\SassValue;

interface EachLoopBinderInterface
{
    /**
     * @return array<int, SassValue>
     */
    public function items(SassValue $iterableValue): array;

    /**
     * @param array<int, string> $variables
     */
    public function assign(array $variables, SassValue $item, Environment $env): void;
}
