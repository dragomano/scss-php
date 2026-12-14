<?php

declare(strict_types=1);

namespace Bugo\SCSS\Services\Evaluation\Strategy;

use Bugo\SCSS\Nodes\AstNode;
use Bugo\SCSS\Nodes\VariableReferenceNode;
use Bugo\SCSS\Runtime\Environment;
use Bugo\SCSS\Services\Evaluation\EvaluationOptions;
use Bugo\SCSS\Services\Evaluation\EvaluationStrategyInterface;
use Bugo\SCSS\Services\VariableResolver;
use Bugo\SCSS\Values\SassValue;
use Override;

final readonly class VariableReferenceStrategy implements EvaluationStrategyInterface
{
    public function __construct(private VariableResolver $variables) {}

    #[Override]
    public function supports(AstNode $node): bool
    {
        return $node instanceof VariableReferenceNode;
    }

    #[Override]
    public function evaluate(
        AstNode $node,
        Environment $env,
        EvaluationOptions $options,
    ): SassValue {
        /** @var VariableReferenceNode $node */
        return $this->variables->resolve($node->name, $env, $options);
    }
}
