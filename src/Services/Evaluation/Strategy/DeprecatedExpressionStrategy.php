<?php

declare(strict_types=1);

namespace Bugo\SCSS\Services\Evaluation\Strategy;

use Bugo\SCSS\Nodes\AstNode;
use Bugo\SCSS\Nodes\DeprecatedExpressionNode;
use Bugo\SCSS\Runtime\Environment;
use Bugo\SCSS\Services\DiagnosticService;
use Bugo\SCSS\Services\DiagnosticType;
use Bugo\SCSS\Services\Evaluation\EvaluationOptions;
use Bugo\SCSS\Services\Evaluation\EvaluationStrategyInterface;
use Bugo\SCSS\Services\Evaluation\ValueEvaluatorInterface;
use Bugo\SCSS\Values\SassValue;

final readonly class DeprecatedExpressionStrategy implements EvaluationStrategyInterface
{
    public function __construct(
        private ValueEvaluatorInterface $evaluateValue,
        private DiagnosticService $diagnostics,
    ) {}

    public function supports(AstNode $node): bool
    {
        return $node instanceof DeprecatedExpressionNode;
    }

    public function evaluate(
        AstNode $node,
        Environment $env,
        EvaluationOptions $options,
    ): SassValue {
        /** @var DeprecatedExpressionNode $node */
        $this->diagnostics->log(
            DiagnosticType::WARNING,
            $node->message,
            $node->line,
            $node->column,
            $node,
        );

        return $this->evaluateValue->evaluate($node->expression, $env, $options);
    }
}
