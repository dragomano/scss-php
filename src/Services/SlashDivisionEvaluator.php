<?php

declare(strict_types=1);

namespace Bugo\SCSS\Services;

use Bugo\SCSS\Exceptions\DivisionByZeroException;
use Bugo\SCSS\Exceptions\IncompatibleUnitsException;
use Bugo\SCSS\Nodes\AstNode;
use Bugo\SCSS\Runtime\Environment;
use Bugo\SCSS\Services\Evaluation\EvaluationOptions;
use Bugo\SCSS\Services\Evaluation\ValueEvaluatorInterface;
use Bugo\SCSS\Values\SassList;
use Bugo\SCSS\Values\SassNumber;
use Bugo\SCSS\Values\SassSlashOperator;
use Bugo\SCSS\Values\SassString;
use Bugo\SCSS\Values\SassValue;

use function count;

final readonly class SlashDivisionEvaluator implements AstValueEvaluatorInterface
{
    public function __construct(
        private ValueEvaluatorInterface $evaluation,
        private ArithmeticEvaluator $arithmetic,
        private ?EvaluationOptions $options = null,
    ) {}

    public function evaluate(AstNode $node, Environment $env): SassValue
    {
        return $this->applySlashArithmetic(
            $this->evaluation->evaluate($node, $env, $this->options ?? EvaluationOptions::default()),
        );
    }

    public function applySlashArithmetic(SassValue $evaluated): SassValue
    {
        if ($evaluated instanceof SassList
            && ($evaluated->separator === 'space' || $evaluated->separator === '/')
            && count($evaluated->items) === 3
        ) {
            [$evalFirst, $evalMid, $evalLast] = $evaluated->items;

            if ($evalFirst instanceof SassNumber
                && ($evalMid instanceof SassSlashOperator
                    || ($evalMid instanceof SassString && $evalMid->value === '/'))
                && $evalLast instanceof SassNumber
            ) {
                try {
                    return $this->arithmetic->applyOperator($evalFirst, '/', $evalLast);
                } catch (DivisionByZeroException) {
                    return $this->arithmetic->applyOperator($evalFirst, '/', $evalLast, true);
                }
            }

            if ($evalFirst instanceof SassNumber
                && $evalMid instanceof SassString
                && $evalMid->value === '%'
                && $evalLast instanceof SassNumber
            ) {
                try {
                    return $this->arithmetic->applyOperator($evalFirst, '%', $evalLast);
                } catch (DivisionByZeroException) {
                    return $this->arithmetic->applyOperator($evalFirst, '%', $evalLast, true);
                } catch (IncompatibleUnitsException) {
                    return $evaluated;
                }
            }
        }

        return $evaluated;
    }
}
