<?php

declare(strict_types=1);

namespace Bugo\SCSS\Services;

use Bugo\SCSS\Nodes\AstNode;
use Bugo\SCSS\Nodes\FunctionNode;
use Bugo\SCSS\Nodes\ListNode;
use Bugo\SCSS\Nodes\NumberNode;
use Bugo\SCSS\Nodes\StringNode;
use Bugo\SCSS\Runtime\Environment;
use Bugo\SCSS\Utils\UnitConverter;
use Bugo\SCSS\Values\SassCalculation;

use function ceil;
use function count;
use function exp;
use function fdiv;
use function floor;
use function fmod;
use function in_array;
use function is_finite;
use function is_infinite;
use function is_nan;
use function round;
use function sqrt;
use function strtolower;
use function trim;

use const M_E;
use const M_PI;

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

        foreach ($arguments as $argument) {
            if (! ($argument instanceof NumberNode)) {
                return null;
            }
        }

        /** @var NumberNode[] $arguments */
        $first = $arguments[0];

        $comparisonUnit = null;

        foreach ($arguments as $argument) {
            if ($argument->unit !== null) {
                $comparisonUnit = $argument->unit;

                break;
            }
        }

        $extremeNode  = $first;
        $extremeValue = UnitConverter::convert((float) $first->value, $first->unit, $comparisonUnit);

        for ($i = 1; $i < count($arguments); $i++) {
            $current = $arguments[$i];

            if (! UnitConverter::potentiallyCompatible($comparisonUnit, $current->unit)) {
                return null;
            }

            $currentValue = UnitConverter::convert((float) $current->value, $current->unit, $comparisonUnit);

            if ($lowerName === 'max' && $currentValue > $extremeValue) {
                $extremeValue = $currentValue;
                $extremeNode  = $current;
            }

            if ($lowerName === 'min' && $currentValue < $extremeValue) {
                $extremeValue = $currentValue;
                $extremeNode  = $current;
            }
        }

        return new NumberNode((float) $extremeNode->value, $extremeNode->unit);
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
            && in_array(strtolower(trim($arguments[0]->value)), ['nearest', 'up', 'down', 'to-zero'], true)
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

        if (! $step instanceof NumberNode) {
            $value = (float) $number->value;
            $unit  = $number->unit;

            if (is_nan($value)) {
                return new NumberNode(fdiv(0.0, 0.0), $unit);
            }

            return new NumberNode((int) round($value), $unit);
        }

        $numberValue = (float) $number->value;
        $stepValue   = (float) $step->value;

        if ($stepValue === 0.0) {
            return new NumberNode(fdiv(0.0, 0.0), $number->unit ?? $step->unit);
        }

        if (is_infinite($numberValue) && is_infinite($stepValue)) {
            return new NumberNode(fdiv(0.0, 0.0));
        }

        if (is_infinite($stepValue)) {
            if ($numberValue === 0.0) {
                return new NumberNode($numberValue, $number->unit ?? $step->unit);
            }

            return match ($strategy) {
                'up'    => $numberValue > 0
                    ? new NumberNode(fdiv(1.0, 0.0), $number->unit)
                    : new NumberNode(self::signedZero($numberValue < 0), $number->unit),
                'down'  => $numberValue < 0
                    ? new NumberNode(fdiv(-1.0, 0.0), $number->unit)
                    : new NumberNode(0.0, $number->unit),
                default => new NumberNode(self::signedZero($numberValue < 0), $number->unit ?? $step->unit),
            };
        }

        if (is_infinite($numberValue)) {
            return new NumberNode($numberValue, $number->unit);
        }

        if (! UnitConverter::compatible($number->unit, $step->unit)) {
            return new FunctionNode(
                'round',
                $numberIndex === 1
                    ? [new StringNode($strategy), $number, $step]
                    : [$number, $step],
            );
        }

        $convertedStep  = UnitConverter::convert($stepValue, $step->unit, $number->unit);
        $scaled         = $numberValue / $convertedStep;
        $isNegativeStep = $convertedStep < 0;

        $rounded = match ($strategy) {
            'up'      => $isNegativeStep ? floor($scaled) : ceil($scaled),
            'down'    => $isNegativeStep ? ceil($scaled) : floor($scaled),
            'to-zero' => $isNegativeStep
                ? ($scaled < 0 ? floor($scaled) : ceil($scaled))
                : ($scaled < 0 ? ceil($scaled) : floor($scaled)),
            default   => round($scaled),
        };

        return new NumberNode($rounded * $convertedStep, $number->unit ?? $step->unit);
    }

    /**
     * IEEE-754 signed zero, derived at runtime: OPcache folds `$x ? -0.0 : 0.0`
     * into a lone -0.0 because the two zeros compare equal as floats.
     */
    private static function signedZero(bool $negative): float
    {
        return 0.0 * ($negative ? -1.0 : 1.0);
    }

    /**
     * @param array<int, AstNode> $arguments
     */
    private function simplifyHypot(array $arguments): ?AstNode
    {
        $resolved = [];

        foreach ($arguments as $argument) {
            if ($argument instanceof NumberNode) {
                $resolved[] = $argument;

                continue;
            }

            $constant = $this->resolveConstant($argument);

            if ($constant !== null) {
                $resolved[] = $constant;

                continue;
            }

            return null;
        }

        /** @var NumberNode[] $resolved */
        $first = $resolved[0];
        $unit  = $first->unit;

        if ($unit === '%') {
            return null;
        }

        foreach ($resolved as $number) {
            if (! UnitConverter::compatible($unit, $number->unit)) {
                return null;
            }
        }

        $sum = 0.0;

        foreach ($resolved as $number) {
            $value = UnitConverter::convert((float) $number->value, $number->unit, $unit);
            $sum  += $value * $value;
        }

        $result = sqrt($sum);

        return new NumberNode($result, $unit);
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

        $value = (float) $number->value;

        return new NumberNode(match (true) {
            is_nan($value)          => fdiv(0.0, 0.0),
            $value > 0.0            => 1.0,
            $value < 0.0            => -1.0,
            fdiv(1.0, $value) < 0.0 => self::signedZero(true),
            default                 => self::signedZero(false),
        }, $number->unit);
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

        $xUnit = $x->unit;
        $yUnit = $y->unit;

        if (($xUnit === null) !== ($yUnit === null)) {
            return null;
        }

        if (! UnitConverter::compatible($xUnit, $yUnit)) {
            return null;
        }

        $xValue = (float) $x->value;
        $yValue = UnitConverter::convert((float) $y->value, $yUnit, $xUnit);

        if ($yValue === 0.0) {
            return new NumberNode(fdiv(0.0, 0.0), $xUnit);
        }

        $result = $name === 'mod'
            ? $xValue - $yValue * floor($xValue / $yValue)
            : fmod($xValue, $yValue);

        return new NumberNode($result, $xUnit);
    }

    private function resolveConstant(AstNode $argument): ?NumberNode
    {
        if ($argument instanceof StringNode) {
            return $this->mapConstant($argument->value);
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
            return $this->mapConstant('-' . $secondItem->value);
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

    private function mapConstant(string $value): ?NumberNode
    {
        return match (strtolower(trim($value))) {
            'pi'        => new NumberNode(M_PI),
            'e'         => new NumberNode(M_E),
            'infinity'  => new NumberNode(fdiv(1.0, 0.0)),
            '-infinity' => new NumberNode(fdiv(-1.0, 0.0)),
            'nan'       => new NumberNode(fdiv(0.0, 0.0)),
            default     => null,
        };
    }
}
