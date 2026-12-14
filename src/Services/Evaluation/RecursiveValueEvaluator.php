<?php

declare(strict_types=1);

namespace Bugo\SCSS\Services\Evaluation;

use Bugo\SCSS\Nodes\AstNode;
use Bugo\SCSS\Runtime\Environment;
use Bugo\SCSS\Services\AstValueEvaluatorInterface;
use Bugo\SCSS\Values\SassValue;
use LogicException;
use Override;

final class RecursiveValueEvaluator implements AstValueEvaluatorInterface, ValueEvaluatorInterface
{
    private ?ValueEvaluatorInterface $evaluator = null;

    public function bind(ValueEvaluatorInterface $evaluator): void
    {
        if ($this->evaluator !== null) {
            throw new LogicException('Recursive value evaluator is already bound.');
        }

        $this->evaluator = $evaluator;
    }

    #[Override]
    public function evaluate(
        AstNode $node,
        Environment $env,
        ?EvaluationOptions $options = null,
    ): SassValue {
        if ($this->evaluator === null) {
            throw new LogicException(
                'Recursive value evaluator must be bound before evaluation.',
            );
        }

        return $this->evaluator->evaluate(
            $node,
            $env,
            $options ?? EvaluationOptions::default(),
        );
    }
}
