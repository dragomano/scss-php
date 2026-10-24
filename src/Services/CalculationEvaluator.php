<?php

declare(strict_types=1);

namespace Bugo\SCSS\Services;

use Bugo\SCSS\Nodes\AstNode;
use Bugo\SCSS\Nodes\FunctionNode;
use Bugo\SCSS\Nodes\ListNode;
use Bugo\SCSS\Nodes\NumberNode;
use Bugo\SCSS\Nodes\StringNode;
use Bugo\SCSS\Runtime\Environment;
use Bugo\SCSS\Values\CalculationNumberOperations;
use Bugo\SCSS\Values\SassCalculation;

use function array_unshift;
use function count;
use function exp;
use function in_array;
use function is_finite;
use function strtolower;
use function trim;

final readonly class CalculationEvaluator
{
    public function __construct(
        private ArithmeticListEvaluatorInterface $arithmeticListEvaluator,
    ) {}

    /**
     * @param array<int, AstNode> $arguments
     */
    public function simplifyFunction(string $name, array $arguments, Environment $env): ?AstNode
    {
        $lowerName = strtolower($name);

        if ($lowerName === 'calc') {
            if (count($arguments) !== 1) {
                return null;
            }

            $argument = $arguments[0];

            if ($argument instanceof NumberNode) {
                return $argument;
            }

            if ($argument instanceof FunctionNode && SassCalculation::isCalculationFunctionName($argument->name)) {
                return $argument;
            }

            $constant = $this->resolveConstant($argument);

            if ($constant instanceof NumberNode) {
                return $constant;
            }

            if ($argument instanceof ListNode) {
                $resolved = $this->resolveConstantsInList($argument);
                $resolved = $this->evaluateCalcSubLists($resolved, $env);
                $division = $this->simplifyCalcDivision($resolved);

                if ($division instanceof NumberNode) {
                    return $division;
                }

                $collapsed = $this->arithmeticListEvaluator->evaluate($resolved, true, $env, true);

                if ($collapsed instanceof NumberNode) {
                    return $collapsed;
                }

                if ($collapsed instanceof ListNode && $this->listChanged($resolved, $collapsed)) {
                    return new FunctionNode('calc', [$collapsed]);
                }

                if ($this->listChanged($argument, $resolved) && $this->onlyFiniteConstantsResolved($argument, $resolved)) {
                    return new FunctionNode('calc', [$resolved]);
                }
            }

            return null;
        }

        if ($lowerName === 'round') {
            return $this->simplifyRound($arguments);
        }

        if ($lowerName === 'sign' || $lowerName === 'exp') {
            return count($arguments) === 1
                ? ($lowerName === 'sign'
                    ? $this->simplifySign($arguments[0])
                    : $this->simplifyExp($arguments[0]))
                : null;
        }

        if ($lowerName === 'mod' || $lowerName === 'rem') {
            return count($arguments) === 2
                ? $this->simplifyModuloRemainder($lowerName, $arguments[0], $arguments[1])
                : null;
        }

        if ($lowerName === 'hypot') {
            return count($arguments) >= 2 ? $this->simplifyHypot($arguments) : null;
        }

        if (! in_array($lowerName, ['max', 'min'], true) || count($arguments) < 2) {
            return null;
        }

        $numbers = [];

        foreach ($arguments as $argument) {
            if (! $argument instanceof NumberNode) {
                return null;
            }

            $numbers[] = [$argument->value, $argument->unit];
        }

        $result = CalculationNumberOperations::extreme($numbers, $lowerName === 'max');

        return $result === null ? null : new NumberNode(...$result);
    }

    private function onlyFiniteConstantsResolved(ListNode $original, ListNode $resolved): bool
    {
        foreach ($resolved->items as $index => $item) {
            if (! $item instanceof NumberNode) {
                continue;
            }

            if (isset($original->items[$index]) && $original->items[$index] instanceof StringNode) {
                if (! is_finite($item->value)) {
                    return false;
                }
            }
        }

        return true;
    }

    /**
     * @param array<int, AstNode> $arguments
     */
    private function simplifyRound(array $arguments): ?AstNode
    {
        if ($arguments === [] || count($arguments) > 3) {
            return null;
        }

        $strategy    = 'nearest';
        $numberIndex = 0;

        if (
            count($arguments) >= 2
            && $arguments[0] instanceof StringNode
            && in_array(strtolower(trim($arguments[0]->value)), CalculationNumberOperations::ROUNDING_STRATEGIES, true)
        ) {
            $strategy    = strtolower(trim($arguments[0]->value));
            $numberIndex = 1;
            $stepIndex   = count($arguments) === 3 ? 2 : null;
        } else {
            $stepIndex = count($arguments) === 2 ? 1 : null;
        }

        if (! ($arguments[$numberIndex] instanceof NumberNode)) {
            $resolvedNumber = $this->resolveConstant($arguments[$numberIndex]);

            if ($resolvedNumber === null) {
                return null;
            }

            $number = $resolvedNumber;
        } else {
            $number = $arguments[$numberIndex];
        }

        $step   = $stepIndex !== null && isset($arguments[$stepIndex]) ? $arguments[$stepIndex] : null;

        if ($step !== null && ! ($step instanceof NumberNode)) {
            $resolvedStep = $this->resolveConstant($step);

            if ($resolvedStep !== null) {
                $step = $resolvedStep;
            } else {
                return new FunctionNode(
                    'round',
                    $numberIndex === 1
                        ? [new StringNode($strategy), $number, $step]
                        : [$number, $step],
                );
            }
        }

        $result = CalculationNumberOperations::round(
            $number->value,
            $number->unit,
            $step instanceof NumberNode ? [$step->value, $step->unit] : null,
            $strategy,
        );

        if ($result === null) {
            $deferredArguments = [$number];

            if ($step !== null) {
                $deferredArguments[] = $step;
            }

            if ($numberIndex === 1) {
                array_unshift($deferredArguments, new StringNode($strategy));
            }

            return new FunctionNode('round', $deferredArguments);
        }

        return new NumberNode(...$result);
    }

    /**
     * @param non-empty-array<int, AstNode> $arguments
     */
    private function simplifyHypot(array $arguments): ?AstNode
    {
        $numbers = [];

        foreach ($arguments as $argument) {
            $number = $this->resolveNumberArgument($argument);

            if ($number === null) {
                return null;
            }

            $numbers[] = [$number->value, $number->unit];
        }

        $result = CalculationNumberOperations::hypot($numbers);

        return $result === null ? null : new NumberNode(...$result);
    }

    private function resolveNumberArgument(AstNode $argument): ?NumberNode
    {
        if ($argument instanceof NumberNode) {
            return $argument;
        }

        return $this->resolveConstant($argument);
    }

    private function simplifySign(AstNode $argument): ?AstNode
    {
        $number = $this->resolveNumberArgument($argument);

        if (! $number instanceof NumberNode) {
            return null;
        }

        return new NumberNode(CalculationNumberOperations::sign($number->value), $number->unit);
    }

    private function simplifyExp(AstNode $argument): ?AstNode
    {
        $number = $this->resolveNumberArgument($argument);

        if (! $number instanceof NumberNode) {
            return null;
        }

        return new NumberNode(exp((float) $number->value));
    }

    private function simplifyModuloRemainder(string $name, AstNode $left, AstNode $right): ?AstNode
    {
        $x = $this->resolveNumberArgument($left);
        $y = $this->resolveNumberArgument($right);

        if (! $x instanceof NumberNode || ! $y instanceof NumberNode) {
            return null;
        }

        $result = CalculationNumberOperations::moduloRemainder($x->value, $x->unit, $y->value, $y->unit, $name === 'mod');

        return $result === null ? null : new NumberNode(...$result);
    }

    private function resolveConstant(AstNode $argument): ?NumberNode
    {
        if ($argument instanceof StringNode) {
            $value = CalculationNumberOperations::constant($argument->value);

            return $value === null ? null : new NumberNode($value);
        }

        if (! ($argument instanceof ListNode)) {
            return null;
        }

        if ($argument->separator !== 'space' || count($argument->items) !== 2) {
            return null;
        }

        $firstItem  = $argument->items[0] ?? null;
        $secondItem = $argument->items[1] ?? null;

        if (! ($firstItem instanceof StringNode) || ! ($secondItem instanceof StringNode)) {
            return null;
        }

        if (trim($firstItem->value) === '-') {
            $value = CalculationNumberOperations::constant('-' . $secondItem->value);

            return $value === null ? null : new NumberNode($value);
        }

        return null;
    }

    private function simplifyCalcDivision(ListNode $argument): ?NumberNode
    {
        if (
            $argument->separator !== 'space'
            || $argument->bracketed
            || count($argument->items) !== 3
        ) {
            return null;
        }

        $left     = $argument->items[0] ?? null;
        $operator = $argument->items[1] ?? null;
        $right    = $argument->items[2] ?? null;

        if (
            ! $left instanceof NumberNode
            || ! $right instanceof NumberNode
            || ! $operator instanceof StringNode
            || $operator->value !== '/'
        ) {
            return null;
        }

        $simplified = $this->arithmeticListEvaluator->evaluate(
            new ListNode($argument->items, 'space', true),
            true,
            new Environment(),
        );

        return $simplified instanceof NumberNode ? $simplified : null;
    }

    private function listChanged(ListNode $original, ListNode $updated): bool
    {
        if (count($original->items) !== count($updated->items)) {
            return true;
        }

        foreach ($original->items as $index => $item) {
            if ($item !== ($updated->items[$index] ?? null)) {
                return true;
            }
        }

        return false;
    }

    private function resolveConstantsInList(ListNode $list): ListNode
    {
        $items   = [];
        $changed = false;

        foreach ($list->items as $item) {
            $resolved = $this->resolveConstant($item);

            if ($resolved instanceof NumberNode) {
                $items[]  = $resolved;
                $changed  = true;
            } else {
                $items[] = $item;
            }
        }

        return $changed ? new ListNode($items, $list->separator, $list->bracketed) : $list;
    }

    private function evaluateCalcSubLists(ListNode $list, Environment $env): ListNode
    {
        $items   = [];
        $changed = false;

        foreach ($list->items as $item) {
            if ($item instanceof ListNode && $item->separator === 'space') {
                $evaluated = $this->arithmeticListEvaluator->evaluate($item, true, $env, true);

                if ($evaluated instanceof NumberNode) {
                    $items[] = $evaluated;
                    $changed = true;

                    continue;
                }
            }

            $items[] = $item;
        }

        return $changed ? new ListNode($items, $list->separator, $list->bracketed) : $list;
    }
}
