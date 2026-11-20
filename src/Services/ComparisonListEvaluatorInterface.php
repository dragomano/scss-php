<?php

declare(strict_types=1);

namespace Bugo\SCSS\Services;

use Bugo\SCSS\Runtime\Environment;
use Bugo\SCSS\Values\SassList;
use Bugo\SCSS\Values\SassValue;

interface ComparisonListEvaluatorInterface
{
    public function evaluate(SassList $list, Environment $env): ?SassValue;
}
