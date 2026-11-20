<?php

declare(strict_types=1);

namespace Bugo\SCSS\Services\Evaluation\Strategy;

use Bugo\SCSS\Nodes\AstNode;
use Bugo\SCSS\Nodes\MapNode;
use Bugo\SCSS\Runtime\Environment;
use Bugo\SCSS\Services\Evaluation\EvaluationOptions;
use Bugo\SCSS\Services\Evaluation\EvaluationStrategyInterface;
use Bugo\SCSS\Services\Evaluation\ValueEvaluatorInterface;
use Bugo\SCSS\Values\SassList;
use Bugo\SCSS\Values\SassMap;
use Bugo\SCSS\Values\SassValue;

final readonly class MapNodeStrategy implements EvaluationStrategyInterface
{
    public function __construct(private ValueEvaluatorInterface $evaluateValue) {}

    public function supports(AstNode $node): bool
    {
        return $node instanceof MapNode;
    }

    public function evaluate(
        AstNode $node,
        Environment $env,
        EvaluationOptions $options,
    ): SassValue {
        /** @var MapNode $node */
        if ($node->isEmptyList && $node->pairs === []) {
            return new SassList();
        }

        $pairs   = [];
        $default = EvaluationOptions::default();

        foreach ($node->pairs as $pair) {
            $pairs[] = [
                'key'   => $this->evaluateValue->evaluate($pair->key, $env, $default),
                'value' => $this->evaluateValue->evaluate($pair->value, $env, $default),
            ];
        }

        return new SassMap($pairs);
    }
}
