<?php

declare(strict_types=1);

namespace Bugo\SCSS\Services\Evaluation\Strategy;

use Bugo\SCSS\Nodes\ArgumentListNode;
use Bugo\SCSS\Nodes\AstNode;
use Bugo\SCSS\Runtime\Environment;
use Bugo\SCSS\Services\Evaluation\EvaluationOptions;
use Bugo\SCSS\Services\Evaluation\EvaluationStrategyInterface;
use Bugo\SCSS\Services\Evaluation\ValueEvaluatorInterface;
use Bugo\SCSS\Values\SassArgumentList;
use Override;

final readonly class ArgumentListNodeStrategy implements EvaluationStrategyInterface
{
    public function __construct(private ValueEvaluatorInterface $evaluateValue) {}

    #[Override]
    public function supports(AstNode $node): bool
    {
        return $node instanceof ArgumentListNode;
    }

    #[Override]
    public function evaluate(
        AstNode $node,
        Environment $env,
        EvaluationOptions $options,
    ): SassArgumentList {
        /** @var ArgumentListNode $node */
        $default  = EvaluationOptions::default();
        $items    = [];
        $keywords = [];

        foreach ($node->items as $item) {
            $items[] = $this->evaluateValue->evaluate($item, $env, $default);
        }

        foreach ($node->keywords as $name => $item) {
            $keywords[$name] = $this->evaluateValue->evaluate($item, $env, $default);
        }

        return new SassArgumentList($items, $node->separator, $node->bracketed, $keywords);
    }
}
