<?php

declare(strict_types=1);

namespace Bugo\SCSS\Services\Evaluation\Strategy;

use Bugo\SCSS\Nodes\AstNode;
use Bugo\SCSS\Nodes\FunctionNode;
use Bugo\SCSS\Runtime\Environment;
use Bugo\SCSS\Services\Evaluation\EvaluationOptions;
use Bugo\SCSS\Services\Evaluation\EvaluationStrategyInterface;
use Bugo\SCSS\Services\FunctionCallEvaluator;
use Bugo\SCSS\Values\SassValue;
use Override;
use Throwable;

final readonly class FunctionNodeStrategy implements EvaluationStrategyInterface
{
    public function __construct(private FunctionCallEvaluator $functionCalls) {}

    #[Override]
    public function supports(AstNode $node): bool
    {
        return $node instanceof FunctionNode;
    }

    /**
     * @throws Throwable
     */
    #[Override]
    public function evaluate(
        AstNode $node,
        Environment $env,
        EvaluationOptions $options,
    ): SassValue {
        /** @var FunctionNode $node */
        return $this->functionCalls->evaluate($node, $env);
    }
}
