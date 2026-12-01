<?php

declare(strict_types=1);

namespace Bugo\SCSS\Services;

use Bugo\SCSS\Nodes\AstNode;
use Bugo\SCSS\Runtime\Environment;
use Bugo\SCSS\Runtime\Scope;

final readonly class VariableAssignment
{
    public function __construct(
        private AstValueEvaluatorInterface $evaluation,
        private VariableResolver $variables,
    ) {}

    public function assign(
        string $name,
        AstNode $expression,
        Scope $scope,
        Environment $env,
        bool $default = false,
        int $line = 1,
    ): bool {
        if ($scope === $env->getGlobalScope()) {
            $scope = $env->getGlobalVariableScope($name);
        }

        $configured = null;

        if ($default) {
            if ($scope->hasNonNullVariable($name)) {
                return false;
            }

            $configured = $scope->getConfiguredVariableDefault($name);
        }

        $value = $configured->value ?? $this->evaluation->evaluate($expression, $env);

        $position = $configured === null
            ? $this->variables->expressionPosition($expression, $env)
            : $configured->valuePosition;

        $scope->setVariableLocal($name, $value, $default, $line, $position);

        return true;
    }
}
