<?php

declare(strict_types=1);

namespace Bugo\SCSS\Services;

use Bugo\SCSS\Exceptions\DivisionByZeroException;
use Bugo\SCSS\Exceptions\IncompatibleUnitsException;
use Bugo\SCSS\Nodes\AstNode;
use Bugo\SCSS\Nodes\ListNode;
use Bugo\SCSS\Nodes\NumberNode;
use Bugo\SCSS\Nodes\StringNode;
use Bugo\SCSS\Runtime\Environment;
use Bugo\SCSS\Services\Evaluation\EvaluationOptions;
use Bugo\SCSS\Services\Evaluation\ValueEvaluatorInterface;

use function count;

final readonly class SlashDivisionEvaluator implements AstValueEvaluatorInterface
{
    public function __construct(
        private ValueEvaluatorInterface $evaluation,
        private ArithmeticEvaluator $arithmetic,
        private ?EvaluationOptions $options = null,
    ) {}

    public function evaluate(AstNode $node, Environment $env): AstNode
    {
        $evaluated = $this->evaluation->evaluate($node, $env, $this->options ?? EvaluationOptions::default());

        if ($evaluated instanceof ListNode
            && ($evaluated->separator === 'space' || $evaluated->separator === '/')
            && count($evaluated->items) === 3
        ) {
            [$evalFirst, $evalMid, $evalLast] = $evaluated->items;

            if ($evalFirst instanceof NumberNode
                && $evalMid instanceof StringNode
                && $evalMid->value === '/'
                && $evalLast instanceof NumberNode
            ) {
                try {
                    return $this->arithmetic->applyOperator($evalFirst, '/', $evalLast);
                } catch (DivisionByZeroException) {
                    return $this->arithmetic->applyOperator($evalFirst, '/', $evalLast, true);
                }
            }

            if ($evalFirst instanceof NumberNode
                && $evalMid instanceof StringNode
                && $evalMid->value === '%'
                && $evalLast instanceof NumberNode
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
