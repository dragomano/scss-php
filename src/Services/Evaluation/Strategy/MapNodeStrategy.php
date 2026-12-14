<?php

declare(strict_types=1);

namespace Bugo\SCSS\Services\Evaluation\Strategy;

use Bugo\SCSS\Exceptions\DuplicateMapKeyException;
use Bugo\SCSS\Nodes\AstNode;
use Bugo\SCSS\Nodes\MapNode;
use Bugo\SCSS\Runtime\Environment;
use Bugo\SCSS\Services\Evaluation\EvaluationOptions;
use Bugo\SCSS\Services\Evaluation\EvaluationStrategyInterface;
use Bugo\SCSS\Services\Evaluation\ValueEvaluatorInterface;
use Bugo\SCSS\Services\ValueComparator;
use Bugo\SCSS\Services\VariableResolver;
use Bugo\SCSS\States\SourceMapState;
use Bugo\SCSS\Values\SassList;
use Bugo\SCSS\Values\SassMap;
use Bugo\SCSS\Values\SassValue;
use Closure;
use Override;

use function count;

final readonly class MapNodeStrategy implements EvaluationStrategyInterface
{
    /** @param Closure(): SourceMapState $sourceMaps */
    public function __construct(
        private ValueEvaluatorInterface $evaluateValue,
        private VariableResolver $variables,
        private Closure $sourceMaps,
        private ?ValueComparator $compareKeys = null,
    ) {}

    #[Override]
    public function supports(AstNode $node): bool
    {
        return $node instanceof MapNode;
    }

    #[Override]
    public function evaluate(
        AstNode $node,
        Environment $env,
        EvaluationOptions $options,
    ): SassValue {
        /** @var MapNode $node */
        if ($node->isEmptyList && $node->pairs === []) {
            return new SassList();
        }

        $pairs     = [];
        $positions = [];
        $default   = EvaluationOptions::default();
        $maps      = ($this->sourceMaps)();

        foreach ($node->pairs as $pair) {
            $key = $this->evaluateValue->evaluate($pair->key, $env, $default);

            if ($this->compareKeys !== null) {
                foreach ($pairs as $previous) {
                    if ($this->compareKeys->compare($previous['key'], '==', $key)) {
                        throw new DuplicateMapKeyException();
                    }
                }
            }

            $value = $this->evaluateValue->evaluate($pair->value, $env, $default);

            if ($maps->collectMappings) {
                $position = $this->variables->expressionPosition($pair->value, $env);

                if ($position !== null) {
                    $positions[count($pairs)] = $position;
                }
            }

            $pairs[] = ['key' => $key, 'value' => $value];
        }

        $map = new SassMap($pairs);

        if ($positions !== []) {
            $maps->registerMapValuePositions($map, $positions);
        }

        return $map;
    }
}
