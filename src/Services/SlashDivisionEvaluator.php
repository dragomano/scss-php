<?php

declare(strict_types=1);

namespace Bugo\SCSS\Services;

use Bugo\SCSS\Exceptions\IncompatibleUnitsException;
use Bugo\SCSS\Nodes\AstNode;
use Bugo\SCSS\Runtime\Environment;
use Bugo\SCSS\Services\Evaluation\EvaluationOptions;
use Bugo\SCSS\Services\Evaluation\ValueEvaluatorInterface;
use Bugo\SCSS\Values\NumberArithmetic;
use Bugo\SCSS\Values\SassList;
use Bugo\SCSS\Values\SassNumber;
use Bugo\SCSS\Values\SassString;
use Bugo\SCSS\Values\SassValue;
use Bugo\SCSS\Values\SlashList;
use Override;

use function count;

final readonly class SlashDivisionEvaluator implements AstValueEvaluatorInterface
{
    public function __construct(
        private ValueEvaluatorInterface $evaluation,
        private ?EvaluationOptions $options = null,
    ) {}

    #[Override]
    public function evaluate(AstNode $node, Environment $env): SassValue
    {
        return $this->applySlashArithmetic($this->evaluation->evaluate(
            $node,
            $env,
            $this->options ?? EvaluationOptions::default(),
        ));
    }

    public function applySlashArithmetic(SassValue $evaluated): SassValue
    {
        if (
            ! $evaluated instanceof SassList
            || (
                $evaluated->separator !== 'space'
                && $evaluated->separator !== '/'
            )
            || count($evaluated->items) !== 3
        ) {
            return $evaluated;
        }

        [$left, $middle, $right] = $evaluated->items;

        if (! $left instanceof SassNumber || ! $right instanceof SassNumber) {
            return $evaluated;
        }

        $operator = match (true) {
            SlashList::isDivisionOperator($middle) => '/',
            $middle instanceof SassString && $middle->value === '%' => '%',
            default => null,
        };

        if ($operator === null) {
            return $evaluated;
        }

        try {
            return NumberArithmetic::applyOperator(
                $left,
                $operator,
                $right,
                insideCalc: true,
                isLiteral: false,
            );
        } catch (IncompatibleUnitsException) {
            return $evaluated;
        }
    }
}
