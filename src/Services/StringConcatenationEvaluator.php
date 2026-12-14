<?php

declare(strict_types=1);

namespace Bugo\SCSS\Services;

use Bugo\SCSS\Exceptions\DivisionByZeroException;
use Bugo\SCSS\Exceptions\IncompatibleUnitsException;
use Bugo\SCSS\Output\ValueSerializerInterface;
use Bugo\SCSS\Runtime\Environment;
use Bugo\SCSS\Services\Evaluation\EvaluationOptions;
use Bugo\SCSS\Style;
use Bugo\SCSS\Values\NumberArithmetic;
use Bugo\SCSS\Values\SassBoolean;
use Bugo\SCSS\Values\SassCalculation;
use Bugo\SCSS\Values\SassColor;
use Bugo\SCSS\Values\SassCssFunction;
use Bugo\SCSS\Values\SassList;
use Bugo\SCSS\Values\SassNull;
use Bugo\SCSS\Values\SassNumber;
use Bugo\SCSS\Values\SassSlashOperator;
use Bugo\SCSS\Values\SassString;
use Bugo\SCSS\Values\SassValue;
use Bugo\SCSS\Values\SlashList;
use Bugo\SCSS\Values\StringConcatenation;
use Closure;

use function array_key_last;
use function array_slice;
use function count;
use function ctype_alpha;
use function in_array;
use function strlen;
use function strtolower;
use function trim;

final readonly class StringConcatenationEvaluator
{
    private const array OPERATOR_WORDS = ['+', '-', '*', '/', '%', 'and', 'or', 'not'];

    /**
     * @param ValueSerializerInterface $serializer
     * @param (Closure(SassValue): bool)|null $isTruthy
     * @param Style $style
     * @param bool $dartSassCompatibility
     */
    public function __construct(
        private ValueSerializerInterface $serializer,
        private ?Closure $isTruthy = null,
        private Style $style = Style::EXPANDED,
        private bool $dartSassCompatibility = false,
    ) {}

    public function evaluate(
        SassList $list,
        ?Environment $env = null,
        ?EvaluationOptions $options = null,
    ): ?SassValue {
        if ($options !== null && $options->skipConcatenation) {
            return null;
        }

        if ($list->separator !== 'space') {
            return null;
        }

        $count = count($list->items);

        if ($count === 2
            && $list->items[0] instanceof SassString
            && in_array(
                $list->items[0]->value,
                ['-', '+', '/'],
                true,
            )
        ) {
            return new SassString($list->items[0]->value . $this->serialize($list->items[1]));
        }

        if ($count >= 3) {
            $unaryChain = $this->foldLeadingUnaryChain($list);

            if ($unaryChain !== null) {
                return $unaryChain;
            }
        }

        if ($count === 3) {
            $collapsedDimension = $this->collapseNumberWithUnitSuffix(
                $list->items[0],
                $list->items[1],
                $list->items[2],
            );

            if ($collapsedDimension !== null) {
                return $collapsedDimension;
            }
        }

        if ($count < 3) {
            return null;
        }

        $list = $this->unwrapParenthesizedOperands($list);
        $list = $this->foldIsolatedDivisions($list);

        $items   = $list->items;
        $anyFold = false;

        for ($pass = 0; $pass < 16; $pass++) {
            [$items, $foldedNot] = $this->foldNotOperators($items);
            [$items, $foldedPairs] = $this->foldBinaryPairs($items);

            if (! $foldedNot && ! $foldedPairs) {
                break;
            }

            $anyFold = true;
        }

        if (! $anyFold) {
            return null;
        }

        /** @var non-empty-list<SassValue> $items Each fold replaces operands with one value. */
        if ($this->isBareOperator($items[0]) || $this->isBareOperator(
            $items[array_key_last($items)],
        )) {
            return null;
        }

        if (count($items) === 1) {
            return $items[0];
        }

        return new SassList($items, $list->separator, $list->bracketed, $list->parenthesized);
    }

    private function foldLeadingUnaryChain(SassList $list): ?SassValue
    {
        $operators = '';

        foreach ($list->items as $index => $item) {
            if (
                $item instanceof SassString
                && ! $item->quoted
                && ! $item->isSpecialString
                && in_array(
                    $item->value,
                    ['+', '-'],
                    true,
                )
            ) {
                $operators .= $item->value;

                continue;
            }

            if ($operators === '' || ! $this->isFoldableOperand($item)) {
                return null;
            }

            $folded = new SassString($operators . $this->serialize($item));
            $tail   = array_slice($list->items, $index + 1);

            return $tail === []
                ? $folded
                : new SassList(
                    [
                        $folded,
                        ...$tail,
                    ],
                    $list->separator,
                    $list->bracketed,
                    $list->parenthesized,
                );
        }

        return null;
    }

    private function isBareOperator(SassValue $node): bool
    {
        if ($node instanceof SassSlashOperator) {
            return true;
        }

        if (! $node instanceof SassString || $node->quoted) {
            return false;
        }

        if ($node->value === '/') {
            return false;
        }

        return in_array(
            strtolower(trim($node->value)),
            self::OPERATOR_WORDS,
            true,
        );
    }

    /**
     * @param list<SassValue> $items
     * @return array{0: list<SassValue>, 1: bool}
     */
    private function foldNotOperators(array $items): array
    {
        $result  = [];
        $changed = false;
        $count   = count($items);

        for ($index = 0; $index < $count; $index++) {
            $item = $items[$index];
            $next = $items[$index + 1] ?? null;

            if ($this->isNotOperator($item) && $next !== null && $this->isFoldableOperand(
                $next,
            )) {
                if ($this->isTruthy !== null) {
                    $result[] = SassBoolean::fromBool(! ($this->isTruthy)($next));
                    $changed  = true;

                    $index++;

                    continue;
                }
            }

            $result[] = $item;
        }

        return [$result, $changed];
    }

    /**
     * @param list<SassValue> $items
     * @return array{0: list<SassValue>, 1: bool}
     */
    private function foldBinaryPairs(array $items): array
    {
        $result  = [];
        $changed = false;
        $count   = count($items);

        for ($index = 0; $index < $count; $index++) {
            $left     = $items[$index];
            $operator = $items[$index + 1] ?? null;
            $right    = $items[$index + 2] ?? null;

            if ($this->canFoldPair($left, $operator, $right)) {
                if ($operator instanceof SassString && $right instanceof SassValue) {
                    $result[] = $this->concatPair($left, $operator->value, $right);
                    $changed  = true;

                    $index += 2;

                    continue;
                }
            }

            $result[] = $left;
        }

        return [$result, $changed];
    }

    private function canFoldPair(
        ?SassValue $left,
        ?SassValue $operator,
        ?SassValue $right,
    ): bool {
        if (! $operator instanceof SassString
            || $operator->quoted
            || $operator->isSpecialString
            || ! in_array(
                $operator->value,
                ['+', '-'],
                true,
            )
        ) {
            return false;
        }

        if (
            $left === null
            || $right === null
            || ! $this->isFoldableOperand($right)
            || ! $this->isFoldableOperand($left)
        ) {
            return false;
        }

        if ($this->isCalculationFamilyOperand($left) || $this->isCalculationFamilyOperand(
            $right,
        )) {
            $other = $this->isCalculationFamilyOperand($left) ? $right : $left;

            return $other instanceof SassString;
        }

        return ! ($left instanceof SassNumber && $right instanceof SassNumber);
    }

    private function isFoldableOperand(?SassValue $node): bool
    {
        if ($node instanceof SassString) {
            if ($node->quoted) {
                return true;
            }

            if ($node->value === '/') {
                return true;
            }

            // Operator tokens never include surrounding whitespace.
            return ! in_array(
                strtolower($node->value),
                self::OPERATOR_WORDS,
                true,
            );
        }

        return $node instanceof SassNumber
            || $node instanceof SassBoolean
            || $node instanceof SassColor
            || $node instanceof SassNull
            || $node instanceof SassList
            || $node instanceof SassCssFunction
            || $node instanceof SassCalculation;
    }

    private function isCalculationFamilyOperand(SassValue $node): bool
    {
        return $node instanceof SassCalculation
            || ($node instanceof SassCssFunction && SassCalculation::isCalculationFunctionName(
                $node->name,
            ));
    }

    private function isNotOperator(?SassValue $node): bool
    {
        return $node instanceof SassString
            && ! $node->quoted
            && strtolower(trim($node->value)) === 'not';
    }

    private function concatPair(SassValue $left, string $operator, SassValue $right): SassString
    {
        $leftQuoted = match (true) {
            $left instanceof SassString => $left->quoted,
            $this->dartSassCompatibility && $left instanceof SassCssFunction => false,
            default => null,
        };

        [$value, $quoted] = StringConcatenation::combine(
            $this->formatOperand($left, $operator),
            $operator,
            $this->formatOperand($right, $operator),
            $leftQuoted,
            $right instanceof SassString ? $right->quoted : null,
        );

        return new SassString($value, $quoted);
    }

    private function formatOperand(SassValue $node, string $operator): string
    {
        if ($this->dartSassCompatibility && $node instanceof SassCssFunction) {
            return $this->serializer->serialize($node);
        }

        if ($node instanceof SassString) {
            if ($node->quoted && $operator !== '+') {
                return $this->serialize($node);
            }

            return $node->value;
        }

        return $this->serialize($node);
    }

    private function foldIsolatedDivisions(SassList $list): SassList
    {
        $items   = $list->items;
        $count   = count($items);
        $folded  = [];
        $changed = false;

        for ($i = 0; $i < $count; $i++) {
            $item     = $items[$i];
            $operator = $items[$i + 1] ?? null;
            $right    = $items[$i + 2] ?? null;
            $after    = $items[$i + 3] ?? null;

            if ($item instanceof SassNumber
                && SlashList::isDivisionOperator($operator)
                && $right instanceof SassNumber
                && $this->isConcatBoundary($i === 0 ? null : $items[$i - 1])
                && $this->isConcatBoundary($after)
            ) {
                try {
                    $folded[] = NumberArithmetic::applyOperator(
                        $item,
                        '/',
                        $right,
                        isLiteral: false,
                    );
                    $changed  = true;

                    $i += 2;

                    continue;
                } catch (DivisionByZeroException|IncompatibleUnitsException) {
                }
            }

            $folded[] = $item;
        }

        if (! $changed) {
            return $list;
        }

        return new SassList($folded, $list->separator, $list->bracketed, $list->parenthesized);
    }

    private function isConcatBoundary(?SassValue $node): bool
    {
        if ($node === null) {
            return true;
        }

        return $node instanceof SassString && ($node->value === '+' || $node->value === '-');
    }

    private function unwrapParenthesizedOperands(SassList $list): SassList
    {
        $items   = $list->items;
        $changed = false;

        foreach ($items as $index => $item) {
            if ($index % 2 === 1) {
                continue;
            }

            if (
                $item instanceof SassList
                && ($operand = $item->singleParenthesizedItem()) instanceof SassString
            ) {
                $items[$index] = $operand;
                $changed       = true;
            }
        }

        if (! $changed) {
            return $list;
        }

        return new SassList($items, $list->separator, $list->bracketed, $list->parenthesized);
    }

    private function collapseNumberWithUnitSuffix(
        SassValue $left,
        SassValue $operator,
        SassValue $right,
    ): ?SassValue {
        if (
            ! $left instanceof SassNumber
            || $left->unit !== null
            || ! $operator instanceof SassString
            || $operator->value !== '+'
            || ! $right instanceof SassString
            || $right->quoted
            || ! $this->isUnitSuffix($right->value)
        ) {
            return null;
        }

        return new SassNumber(
            $left->value,
            trim($right->value),
            $left->isLiteral,
        );
    }

    private function serialize(SassValue $value): string
    {
        return $value instanceof SassNull ? '' : $this->serializer->serialize(
            $value,
            $this->style,
        );
    }

    private function isUnitSuffix(string $value): bool
    {
        $value = trim($value);

        if ($value === '%') {
            return true;
        }

        $length = strlen($value);

        if ($length === 0) {
            return false;
        }

        for ($index = 0; $index < $length; $index++) {
            if ($value[$index] >= "\x80" || ! ctype_alpha($value[$index])) {
                return false;
            }
        }

        return true;
    }
}
