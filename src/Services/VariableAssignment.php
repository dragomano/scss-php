<?php

declare(strict_types=1);

namespace Bugo\SCSS\Services;

use Bugo\SCSS\Nodes\AstNode;
use Bugo\SCSS\Nodes\ColorNode;
use Bugo\SCSS\Nodes\StringNode;
use Bugo\SCSS\Nodes\VariableReferenceNode;
use Bugo\SCSS\Runtime\Environment;
use Bugo\SCSS\Runtime\Scope;
use Bugo\SCSS\SourceMap\SourceMapPosition;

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
        $value = null;

        if ($default) {
            if ($scope->hasNonNullVariable($name)) {
                return false;
            }

            $value = $scope->getConfiguredVariableDefault($name);
        }

        $position = null;
        if ($value === null) {
            $value = $this->evaluation->evaluate($expression, $env);

            $position = match (true) {
                ($expression instanceof StringNode || $expression instanceof ColorNode) && $expression->line > 0
                    => new SourceMapPosition($expression->line, $expression->column),
                $expression instanceof VariableReferenceNode => $this->variables->sourcePosition($expression->name, $env),
                default => null,
            };
        }

        $scope->setVariableLocal($name, $value, $default, $line, $position);

        return true;
    }
}
