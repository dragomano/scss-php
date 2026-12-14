<?php

declare(strict_types=1);

namespace Bugo\SCSS\Services;

use Bugo\SCSS\Exceptions\DivisionByZeroException;
use Bugo\SCSS\Exceptions\IncompatibleUnitsException;
use Bugo\SCSS\Exceptions\UndefinedOperationException;
use Bugo\SCSS\Values\NumberArithmetic;
use Bugo\SCSS\Values\SassList;
use Bugo\SCSS\Values\SassNumber;
use Bugo\SCSS\Values\SassSlashOperator;
use Bugo\SCSS\Values\SassString;
use Bugo\SCSS\Values\SassValue;
use Closure;

use function count;
use function in_array;
use function strtolower;
use function trim;

final readonly class ArithmeticEvaluator
{
    /** @var array<string, true> */
    private const array ARITHMETIC_OPERATORS = [
        '+' => true,
        '-' => true,
        '*' => true,
        '/' => true,
        '%' => true,
    ];

    /**
     * @param Closure(array<int, SassValue>): ?string|null $onUnsupportedOperation
     */
    public function evaluate(
        SassList $node,
        bool $strict,
        ?Closure $onUnsupportedOperation = null,
        bool $insideCalc = false,
    ): ?SassValue {
        if ($node->separator !== 'space') {
            return null;
        }

        try {
            $unary = $this->collapseUnary($node->items);

            if ($unary !== null) {
                return $unary;
            }

            if (count($node->items) < 3) {
                return null;
            }

            $items         = $this->mergeUnarySigns($node->items);
            $parenthesized = $node->parenthesized > 0;

            if (count($items) % 2 !== 0) {
                try {
                    $strictResult = $this->evaluateStrictList(
                        $items,
                        $node->bracketed,
                        $insideCalc,
                        $strict,
                        $parenthesized,
                    );
                } catch (IncompatibleUnitsException $exception) {
                    if (! $insideCalc) {
                        throw $exception;
                    }

                    $strictResult = null;
                }

                if ($strictResult !== null) {
                    return $strictResult;
                }
            }

            $items = $this->evaluateSegments($items, $node->bracketed, $insideCalc);

            if ($items === null) {
                if (! $strict && $onUnsupportedOperation !== null) {
                    $unsupportedOperation = $onUnsupportedOperation($node->items);

                    if ($unsupportedOperation !== null) {
                        throw UndefinedOperationException::forExpression($unsupportedOperation);
                    }
                }

                return null;
            }

            $collapsedUnary = $this->collapseUnary($items);

            if ($collapsedUnary !== null) {
                return $collapsedUnary;
            }

            return new SassList($items, $node->separator, $node->bracketed);
        } catch (IncompatibleUnitsException|DivisionByZeroException $exception) {
            if ($strict) {
                return null;
            }

            throw $exception;
        }
    }

    /**
     * @param list<SassValue> $items
     * @return list<SassValue>
     */
    private function mergeUnarySigns(array $items): array
    {
        $merged = [];
        $count  = count($items);

        for ($i = 0; $i < $count; $i++) {
            $item     = $items[$i];
            $next     = $items[$i + 1] ?? null;
            $previous = $i > 0 ? $items[$i - 1] : null;

            $sign = $item instanceof SassString ? trim($item->value) : null;

            if (
                ($sign === '+'
                    || $sign === '-')
                && $next instanceof SassNumber
                && (
                    $i === 0
                    || isset(self::ARITHMETIC_OPERATORS[$this->operator($previous)])
                )
            ) {
                $merged[] = new SassNumber(
                    $sign === '-' ? -$next->value : $next->value,
                    $next->unit,
                    false,
                );

                $i++;

                continue;
            }

            $merged[] = $item;
        }

        return $merged;
    }

    /**
     * @param array<int, SassValue> $items
     */
    private function collapseUnary(array $items): ?SassNumber
    {
        if (
            count($items) !== 2
            || ! ($items[0] instanceof SassString)
            || ! ($items[1] instanceof SassNumber)
        ) {
            return null;
        }

        $operator = trim($items[0]->value);

        if ($operator === '+') {
            return $items[1];
        }

        if ($operator !== '-') {
            return null;
        }

        return new SassNumber(-((float) $items[1]->value), $items[1]->unit);
    }

    private function isSimpleSlashOperand(SassNumber $number): bool
    {
        return $number->isLiteral && ! $number->parenthesized;
    }

    /**
     * @param array<int, SassValue> $items
     */
    private function isSimpleSlashChain(array $items): bool
    {
        $count = count($items);

        for ($i = 0; $i < $count; $i++) {
            $item = $items[$i];

            if ($i % 2 === 0) {
                if (! $item instanceof SassNumber
                    || ! $this->isSimpleSlashOperand($item)
                    || $item->unit !== null
                ) {
                    return false;
                }
            } elseif ($this->operator($item) !== '/') {
                return false;
            }
        }

        return true;
    }

    /**
     * @param array<int, SassValue> $items
     */
    private function evaluateStrictList(
        array $items,
        bool $bracketed,
        bool $insideCalc = false,
        bool $strict = true,
        bool $parenthesized = false,
    ): ?SassValue {
        $first = $items[0] ?? null;
        $mid   = $items[1] ?? null;
        $last  = $items[2] ?? null;

        if (! $bracketed
            && ! $insideCalc
            && ! $parenthesized
            && count($items) === 3
            && $first instanceof SassNumber
            && $this->isSimpleSlashOperand($first)
            && $this->operator($mid) === '/'
            && $last instanceof SassNumber
            && $this->isSimpleSlashOperand($last)
        ) {
            return null;
        }

        if (
            ! $bracketed
            && ! $insideCalc
            && ! $parenthesized
            && $this->isSimpleSlashChain($items)
        ) {
            return null;
        }

        foreach ($items as $index => $token) {
            if ($index % 2 === 0 && ! ($token instanceof SassNumber)) {
                return null;
            }

            if (
                $index % 2 === 1
                && ! isset(self::ARITHMETIC_OPERATORS[$this->operator($token)])
            ) {
                return null;
            }
        }

        $collapsed = [];

        /** @var SassNumber $current */
        $current   = $items[0];
        $itemCount = count($items);

        for ($i = 1; $i < $itemCount; $i += 2) {
            $operator = $this->operator($items[$i]);

            /** @var SassNumber $next */
            $next = $items[$i + 1];

            if (
                ($operator === '*'
                    || $operator === '/'
                    || $operator === '%')
            ) {
                $leftOperand = $current;

                try {
                    $current = NumberArithmetic::applyOperator(
                        $current,
                        $operator,
                        $next,
                        $insideCalc,
                        isLiteral: false,
                    );
                } catch (DivisionByZeroException $divisionByZero) {
                    if ($strict) {
                        throw $divisionByZero;
                    }

                    return NumberArithmetic::applyOperator(
                        $leftOperand,
                        $operator,
                        $next,
                        insideCalc: true,
                        isLiteral: false,
                    );
                }

                continue;
            }

            $collapsed[] = $current;
            $collapsed[] = $items[$i];

            $current = $next;
        }

        $collapsed[] = $current;

        /** @var SassNumber $result */
        $result         = $collapsed[0];
        $collapsedCount = count($collapsed);

        for ($i = 1; $i < $collapsedCount; $i += 2) {
            $operator = $this->operator($collapsed[$i]);

            /** @var SassNumber $next */
            $next = $collapsed[$i + 1];

            $result = NumberArithmetic::applyOperator(
                $result,
                $operator,
                $next,
                $insideCalc,
                isLiteral: false,
            );
        }

        return $result;
    }

    /**
     * @param list<SassValue> $items
     * @return list<SassValue>|null
     */
    private function evaluateSegments(
        array $items,
        bool $bracketed,
        bool $insideCalc = false,
    ): ?array {
        $count = count($items);

        if (! $bracketed
            && ! $insideCalc
            && $count >= 3
            && $items[0] instanceof SassNumber
            && $this->isSimpleSlashOperand($items[0])
            && $this->operator($items[1]) === '/'
            && $items[2] instanceof SassNumber
            && $this->isSimpleSlashOperand($items[2])
            && ! $this->hasArithmeticContinuation($items, 3)
        ) {
            return null;
        }

        $first = $items[0] ?? null;

        if ($first instanceof SassString
            && ! $first->quoted
            && strtolower(trim($first->value)) === 'not'
        ) {
            return null;
        }

        $changed = false;
        $pass1   = $this->foldMultiplicativeSegments($items, $changed, $insideCalc);
        $result  = $this->foldAdditiveSegments($pass1, $changed);

        if (! $changed) {
            return null;
        }

        return $result;
    }

    /**
     * @param array<int, SassValue> $items
     */
    private function hasArithmeticContinuation(array $items, int $index): bool
    {
        $node = $items[$index] ?? null;

        return $node instanceof SassString
            && ! $node->quoted
            && in_array(
                trim($node->value),
                ['*', '%'],
                true,
            );
    }

    /**
     * @param list<SassValue> $items
     * @return list<SassValue>
     */
    private function foldMultiplicativeSegments(
        array $items,
        bool &$changed,
        bool $insideCalc,
    ): array {
        $result = [];
        $count  = count($items);

        for ($i = 0; $i < $count; $i++) {
            $item = $items[$i];
            $op   = $this->operator($items[$i + 1] ?? null);
            $next = $items[$i + 2] ?? null;

            if (
                ! ($item instanceof SassNumber)
                || ! in_array(
                    $op,
                    ['*', '/', '%'],
                    true,
                )
                || ! ($next instanceof SassNumber)
            ) {
                $result[] = $item;

                continue;
            }

            $value = $item;

            while (true) {
                $op       = $this->operator($items[$i + 1] ?? null);
                $nextItem = $items[$i + 2] ?? null;

                if (
                    $i + 2 >= $count
                        || ! in_array(
                            $op,
                            ['*', '/', '%'],
                            true,
                        )
                    || ! ($nextItem instanceof SassNumber)
                    || (
                        ! $insideCalc
                        && $op === '/'
                        && $this->isSimpleSlashOperand($value)
                        && $this->isSimpleSlashOperand($nextItem)
                        && ! $this->hasArithmeticContinuation($items, $i + 3)
                    )
                ) {
                    break;
                }

                $value   = NumberArithmetic::applyOperator(
                    $value,
                    $op,
                    $nextItem,
                    $insideCalc,
                    isLiteral: false,
                );
                $changed = true;

                $i += 2;
            }

            $result[] = $value;

            if ($i + 1 < $count) {
                $result[] = $items[$i + 1];

                $i++;
            }
        }

        return $result;
    }

    /**
     * @param list<SassValue> $items
     * @return list<SassValue>
     */
    private function foldAdditiveSegments(array $items, bool &$changed): array
    {
        $result = [];
        $count  = count($items);
        $i      = 0;

        while ($i < $count) {
            $next = $items[$i + 1] ?? null;

            $isChainStart = $items[$i] instanceof SassNumber
                && $next instanceof SassString
                && in_array(
                    $next->value,
                    ['+', '-'],
                    true,
                )
                && isset($items[$i + 2])
                && $items[$i + 2] instanceof SassNumber;

            if (! $isChainStart) {
                $result[] = $items[$i];

                $i++;

                continue;
            }

            $value = $items[$i];
            $j     = $i;

            while (
                $j + 2 < $count
                && ($op = $items[$j + 1] ?? null) instanceof SassString
                && in_array(
                    $op->value,
                    ['+', '-'],
                    true,
                )
                && ($nextItem = $items[$j + 2]) instanceof SassNumber
            ) {
                try {
                    $value   = NumberArithmetic::applyOperator(
                        $value,
                        $op->value,
                        $nextItem,
                        isLiteral: false,
                    );
                    $changed = true;

                    $j += 2;
                } catch (IncompatibleUnitsException) {
                    break;
                }
            }

            $result[] = $value;
            $chainOp  = $items[$j + 1] ?? null;

            $chainContinues = $j + 1 < $count
                && $chainOp instanceof SassString
                && in_array(
                    $chainOp->value,
                    ['+', '-'],
                    true,
                );

            if ($chainContinues) {
                for ($k = $j + 1; $k < $count; $k++) {
                    $result[] = $items[$k];
                }

                break;
            }

            $i = $j + 1;
        }

        return $result;
    }

    private function operator(?SassValue $value): string
    {
        return match (true) {
            $value instanceof SassSlashOperator => '/',
            $value instanceof SassString => $value->value,
            default => '',
        };
    }
}
