<?php

declare(strict_types=1);

namespace Bugo\SCSS\Values;

use Bugo\SCSS\Output\ValueSerializer;
use LogicException;

use function count;

final class ValueEquality
{
    public static function equals(
        SassValue $left,
        SassValue $right,
        EqualityProfile $profile,
    ): bool {
        if ($profile !== EqualityProfile::Comparison) {
            $left  = self::unwrapSingleParenthesizedList($left);
            $right = self::unwrapSingleParenthesizedList($right);
        }

        self::requireComparable($left);
        self::requireComparable($right);

        return match (true) {
            $left instanceof SassBoolean && $right instanceof SassBoolean
                => $left->value === $right->value,
            $left instanceof SassNull && $right instanceof SassNull
                => true,
            $left instanceof SassColor && $right instanceof SassColor
                => ColorComparison::equals($left, $right),
            $left instanceof SassCalculation && $right instanceof SassCalculation
                => CalculationComparison::equals($left, $right),
            $left instanceof SassNumber && $right instanceof SassNumber
                => NumberComparison::equals($left, $right, $profile),
            $left instanceof SassString && $right instanceof SassString
                => $left->value === $right->value,
            $left instanceof SassCssFunction || $right instanceof SassCssFunction
                => self::cssFunctionsEqual($left, $right, $profile),
            $left instanceof SassMap && $right instanceof SassList
                => $left->pairs === [] && $right->isEmpty(),
            $left instanceof SassList && $right instanceof SassMap
                => $left->isEmpty() && $right->pairs === [],
            $left instanceof SassList && $right instanceof SassList
                => self::listsEqual($left, $right, $profile),
            $left instanceof SassMap && $right instanceof SassMap
                => self::mapsEqual($left, $right, $profile),
            $left instanceof SassFunctionRef && $right instanceof SassFunctionRef
                => $left->css === $right->css
                    && (
                        self::compareBindings($left, $right)
                        ?? ($left->name === $right->name && $left->module === $right->module)
                    ),
            $left instanceof SassMixin && $right instanceof SassMixin
                => self::compareBindings($left, $right) ?? $left->name === $right->name,
            $left instanceof SassModule && $right instanceof SassModule
                => ($left->builtinName !== null || $right->builtinName !== null)
                    ? $left->builtinName === $right->builtinName
                    : $left->scope !== null && $left->scope === $right->scope,
            default => false,
        };
    }

    private static function cssFunctionsEqual(
        SassValue $left,
        SassValue $right,
        EqualityProfile $profile,
    ): bool {
        if ($left instanceof SassCssFunction && $right instanceof SassCssFunction) {
            return $left->name === $right->name
                && self::listsEqual(
                    new SassList($left->arguments, 'comma'),
                    new SassList($right->arguments, 'comma'),
                    $profile,
                );
        }

        if ($profile === EqualityProfile::Comparison) {
            return false;
        }

        $serializer = new ValueSerializer();

        return match (true) {
            $left instanceof SassCssFunction && $right instanceof SassString
                => $serializer->serialize($left) === $right->value,
            $left instanceof SassString && $right instanceof SassCssFunction
                => $left->value === $serializer->serialize($right),
            default => false,
        };
    }

    /**
     * Returns null when neither side has a locked definition or builtin binding,
     * so the caller falls back to comparing by name.
     */
    private static function compareBindings(
        SassFunctionRef|SassMixin $left,
        SassFunctionRef|SassMixin $right,
    ): ?bool {
        if ($left->lockedDefinition !== null || $right->lockedDefinition !== null) {
            return $left->lockedDefinition === $right->lockedDefinition;
        }

        if ($left->builtinBinding !== null || $right->builtinBinding !== null) {
            return $left->builtinBinding === $right->builtinBinding;
        }

        return null;
    }

    private static function requireComparable(SassValue $value): void
    {
        if (
            $value instanceof SassBoolean
            || $value instanceof SassNull
            || $value instanceof SassNumber
            || $value instanceof SassString
            || $value instanceof SassColor
            || $value instanceof SassCalculation
            || $value instanceof SassCssFunction
            || $value instanceof SassMap
            || $value instanceof SassList
            || $value instanceof SassFunctionRef
            || $value instanceof SassMixin
            || $value instanceof SassModule
        ) {
            return;
        }

        throw new LogicException('Unsupported Sass equality value: ' . $value::class);
    }

    private static function unwrapSingleParenthesizedList(SassValue $value): SassValue
    {
        return $value instanceof SassList
            ? ($value->singleParenthesizedItem() ?? $value)
            : $value;
    }

    private static function listsEqual(
        SassList $left,
        SassList $right,
        EqualityProfile $profile,
    ): bool {
        $count = count($left->items);

        if ($count !== count($right->items) || $left->bracketed !== $right->bracketed) {
            return false;
        }

        if (
            $left->separator !== $right->separator
            && (
                $profile === EqualityProfile::Comparison
                || $count > 1
            )
        ) {
            return false;
        }

        $elementProfile = $profile === EqualityProfile::ListIndex
            ? EqualityProfile::MapKey
            : $profile;

        foreach ($left->items as $index => $item) {
            if (! self::equals($item, $right->items[$index], $elementProfile)) {
                return false;
            }
        }

        return true;
    }

    private static function mapsEqual(
        SassMap $left,
        SassMap $right,
        EqualityProfile $profile,
    ): bool {
        if (count($left->pairs) !== count($right->pairs)) {
            return false;
        }

        if ($profile !== EqualityProfile::Comparison) {
            foreach ($left->pairs as $index => $pair) {
                if (
                    ! self::equals(
                        $pair['key'],
                        $right->pairs[$index]['key'],
                        EqualityProfile::MapKey,
                    )
                    || ! self::equals(
                        $pair['value'],
                        $right->pairs[$index]['value'],
                        EqualityProfile::MapKey,
                    )
                ) {
                    return false;
                }
            }

            return true;
        }

        $remaining = $right->pairs;

        foreach ($left->pairs as $pair) {
            $matched = false;

            foreach ($remaining as $index => $candidate) {
                if (! self::equals($pair['key'], $candidate['key'], $profile)) {
                    continue;
                }

                if (! self::equals($pair['value'], $candidate['value'], $profile)) {
                    return false;
                }

                unset($remaining[$index]);

                $matched = true;

                break;
            }

            if (! $matched) {
                return false;
            }
        }

        return true;
    }
}
