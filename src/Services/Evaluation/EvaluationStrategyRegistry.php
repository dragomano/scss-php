<?php

declare(strict_types=1);

namespace Bugo\SCSS\Services\Evaluation;

use Bugo\SCSS\Nodes\AstNode;
use Bugo\SCSS\Runtime\Environment;
use Bugo\SCSS\Values\SassValue;
use LogicException;
use Override;

final class EvaluationStrategyRegistry implements ValueEvaluatorInterface
{
    /** @var array<class-string<AstNode>, EvaluationStrategyInterface> */
    private array $strategyByNodeClass = [];

    /** @param list<EvaluationStrategyInterface> $strategies */
    public function __construct(private readonly array $strategies) {}

    #[Override]
    public function evaluate(
        AstNode $node,
        Environment $env,
        EvaluationOptions $options,
    ): SassValue {
        $nodeClass = $node::class;
        $strategy  = $this->strategyByNodeClass[$nodeClass] ??= $this->findStrategy($node);

        return $strategy->evaluate($node, $env, $options);
    }

    private function findStrategy(AstNode $node): EvaluationStrategyInterface
    {
        foreach ($this->strategies as $strategy) {
            if ($strategy->supports($node)) {
                return $strategy;
            }
        }

        throw new LogicException('No evaluation strategy registered for ' . $node::class . '.');
    }
}
