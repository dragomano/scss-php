<?php

declare(strict_types=1);

namespace Bugo\SCSS\Services;

use Bugo\SCSS\Nodes\AstNode;
use Bugo\SCSS\Runtime\Environment;
use Override;

final readonly class FunctionConditionEvaluator implements FunctionConditionEvaluatorInterface
{
    public function __construct(private Condition $condition) {}

    #[Override]
    public function evaluate(
        string $condition,
        Environment $env,
        ?int $line = null,
        ?AstNode $origin = null,
    ): bool {
        return $this->condition->evaluate($condition, $env, $line, $origin);
    }
}
