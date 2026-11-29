<?php

declare(strict_types=1);

namespace Bugo\SCSS\Services;

use Bugo\SCSS\Runtime\Environment;
use Bugo\SCSS\Values\SassList;
use Bugo\SCSS\Values\SassValue;

interface ArithmeticListEvaluatorInterface
{
    public function evaluate(
        SassList $list,
        bool $strict,
        Environment $env,
        bool $insideCalc = false,
    ): ?SassValue;
}
