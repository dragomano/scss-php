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

        if ($left instanceof SassBoolean && $right instanceof SassBoolean) {
            return $left->value === $right->value;
        }

        if ($left instanceof SassNull && $right instanceof SassNull) {
            return true;
        }

        if ($left instanceof SassColor && $right instanceof SassColor) {
            return ColorComparison::equals($left, $right);
        }

        if ($left instanceof SassCalculation && $right instanceof SassCalculation) {
            return CalculationComparison::equals($left, $right);
        }

        if ($left instanceof SassNumber && $right instanceof SassNumber) {
            return NumberComparison::equals($left, $right, $profile);
        }

        if ($left instanceof SassString && $right instanceof SassString) {
            return $left->value === $right->value;
        }

        if ($left instanceof SassCssFunction || $right instanceof SassCssFunction) {
            if ($left instanceof SassCssFunction && $right instanceof SassCssFunction) {
                return $left->name === $right->name
                    && self::listsEqual(
                        new SassList($left->arguments, 'comma'),
                        new SassList($right->arguments, 'comma'),
                        $profile,
                    );
            }

            if ($profile !== EqualityProfile::Comparison) {
                if ($left instanceof SassCssFunction && $right instanceof SassString) {
                    return (new ValueSerializer())->serialize($left) === $right->value;
                }

                if ($left instanceof SassString && $right instanceof SassCssFunction) {
                    return $left->value === (new ValueSerializer())->serialize($right);
                }
            }

            return false;
        }

        if ($left instanceof SassMap && $right instanceof SassList) {
            return $left->pairs === [] && $right->isEmpty();
        }

        if ($left instanceof SassList && $right instanceof SassMap) {
            return $left->isEmpty() && $right->pairs === [];
        }

        if ($left instanceof SassList && $right instanceof SassList) {
            return self::listsEqual($left, $right, $profile);
        }

        if ($left instanceof SassMap && $right instanceof SassMap) {
            return self::mapsEqual($left, $right, $profile);
        }

        if ($left instanceof SassFunctionRef && $right instanceof SassFunctionRef) {
            if ($left->css !== $right->css) {
                return false;
            }

            if ($left->lockedDefinition !== null || $right->lockedDefinition !== null) {
                return $left->lockedDefinition !== null
                    && $left->lockedDefinition === $right->lockedDefinition;
            }

            if ($left->builtinBinding !== null || $right->builtinBinding !== null) {
                return $left->builtinBinding !== null
                    && $left->builtinBinding === $right->builtinBinding;
            }

            return $left->name === $right->name && $left->module === $right->module;
        }

        if ($left instanceof SassMixin && $right instanceof SassMixin) {
            if ($left->lockedDefinition !== null || $right->lockedDefinition !== null) {
                return $left->lockedDefinition !== null
                    && $left->lockedDefinition === $right->lockedDefinition;
            }

            if ($left->builtinBinding !== null || $right->builtinBinding !== null) {
                return $left->builtinBinding !== null
                    && $left->builtinBinding === $right->builtinBinding;
            }

            return $left->name === $right->name;
        }

        if ($left instanceof SassModule && $right instanceof SassModule) {
            if ($left->builtinName !== null || $right->builtinName !== null) {
                return $left->builtinName === $right->builtinName;
            }

            return $left->scope !== null && $left->scope === $right->scope;
        }

        return false;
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
