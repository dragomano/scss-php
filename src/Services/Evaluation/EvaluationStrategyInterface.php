<?php

declare(strict_types=1);

namespace Bugo\SCSS\Services\Evaluation;

use Bugo\SCSS\Nodes\AstNode;
use Bugo\SCSS\Runtime\Environment;
use Bugo\SCSS\Values\SassValue;

interface EvaluationStrategyInterface
{
    /** The result must be the same for every instance of a concrete node class. */
    public function supports(AstNode $node): bool;

    public function evaluate(
        AstNode $node,
        Environment $env,
        EvaluationOptions $options,
    ): SassValue;
}
