<?php

declare(strict_types=1);

namespace Bugo\SCSS\Utils;

use function array_merge;
use function array_values;
use function count;
use function implode;
use function in_array;
use function str_contains;
use function strlen;
use function strtolower;

final class UnitConverter
{
    private const array RELATIVE_LENGTH_UNITS = [
        'em', 'ex', 'cap', 'ch', 'ic', 'lh', 'rem', 'rex', 'rcap', 'rch', 'ric', 'rlh',
        'vw', 'vh', 'vi', 'vb', 'vmin', 'vmax',
        'svw', 'svh', 'svi', 'svb', 'svmin', 'svmax',
        'lvw', 'lvh', 'lvi', 'lvb', 'lvmin', 'lvmax',
        'dvw', 'dvh', 'dvi', 'dvb', 'dvmin', 'dvmax',
        'cqw', 'cqh', 'cqi', 'cqb', 'cqmin', 'cqmax',
    ];

    /**
     * @var array<string, array{group: string, factor: float}>
     * @pest-mutate-ignore
    */
    private const array CONVERSIONS = [
        'px'   => ['group' => 'length', 'factor' => 1.0],
        'in'   => ['group' => 'length', 'factor' => 96.0],
        'cm'   => ['group' => 'length', 'factor' => 96.0 / 2.54],
        'mm'   => ['group' => 'length', 'factor' => 96.0 / 25.4],
        'q'    => ['group' => 'length', 'factor' => 96.0 / 101.6],
        'pc'   => ['group' => 'length', 'factor' => 16.0],
        'pt'   => ['group' => 'length', 'factor' => 96.0 / 72.0],
        's'    => ['group' => 'time', 'factor' => 1.0],
        'ms'   => ['group' => 'time', 'factor' => 0.001],
        'deg'  => ['group' => 'angle', 'factor' => 1.0],
        'grad' => ['group' => 'angle', 'factor' => 0.9],
        'rad'  => ['group' => 'angle', 'factor' => 57.29577951308232],
        'turn' => ['group' => 'angle', 'factor' => 360.0],
        'Hz'   => ['group' => 'frequency', 'factor' => 1.0],
        'kHz'  => ['group' => 'frequency', 'factor' => 1000.0],
        'dpi'  => ['group' => 'resolution', 'factor' => 1.0],
        'dpcm' => ['group' => 'resolution', 'factor' => 2.54],
        'dppx' => ['group' => 'resolution', 'factor' => 96.0],
    ];

    public static function compatible(?string $left, ?string $right): bool
    {
        if ($left === null || $right === null) {
            return true;
        }

        if ($left === $right) {
            return true;
        }

        /** @var array<string, bool> $cache */
        static $cache = [];

        $key = $left . "\0" . $right;

        if (isset($cache[$key])) {
            return $cache[$key];
        }

        if (self::isCompoundUnit($left) || self::isCompoundUnit($right)) {
            return $cache[$key] = self::compoundCompatible($left, $right);
        }

        $leftInfo  = self::CONVERSIONS[$left] ?? null;
        $rightInfo = self::CONVERSIONS[$right] ?? null;

        return $cache[$key] = ($leftInfo !== null && $rightInfo !== null && $leftInfo['group'] === $rightInfo['group']);
    }

    private static function isCompoundUnit(string $unit): bool
    {
        return str_contains($unit, '/') || str_contains($unit, '*');
    }

    private static function compoundCompatible(string $left, string $right): bool
    {
        [$leftNumerator, $leftDenominator]   = self::parseParts($left);
        [$rightNumerator, $rightDenominator] = self::parseParts($right);

        return self::partsCompatible($leftNumerator, $rightNumerator)
            && self::partsCompatible($leftDenominator, $rightDenominator);
    }

    /**
     * @param array<int, string> $left
     * @param array<int, string> $right
     */
    private static function partsCompatible(array $left, array $right): bool
    {
        if (count($left) !== count($right)) {
            return false;
        }

        $matched = [];

        foreach ($left as $leftPart) {
            $found = false;

            foreach ($right as $index => $rightPart) {
                if (isset($matched[$index]) || ! self::compatible($leftPart, $rightPart)) {
                    continue;
                }

                $matched[$index] = true;
                $found           = true;

                break;
            }

            if (! $found) {
                return false;
            }
        }

        return true;
    }

    public static function isKnownUnit(?string $unit): bool
    {
        return $unit !== null && isset(self::CONVERSIONS[$unit]);
    }

    public static function potentiallyCompatible(?string $left, ?string $right): bool
    {
        if (self::compatible($left, $right)) {
            return true;
        }

        return ! self::isKnownUnit($left) && ! self::isKnownUnit($right);
    }

    public static function possiblyCompatibleInCalculation(?string $left, ?string $right): bool
    {
        $left  = $left === '' ? null : $left;
        $right = $right === '' ? null : $right;

        if ($left === null || $right === null) {
            return $left === $right;
        }

        if (self::compatible($left, $right)) {
            return true;
        }

        [$leftNumerator, $leftDenominator]   = self::parseParts($left);
        [$rightNumerator, $rightDenominator] = self::parseParts($right);

        if (
            count($leftNumerator) !== 1
            || $leftDenominator !== []
            || count($rightNumerator) !== 1
            || $rightDenominator !== []
        ) {
            return false;
        }

        $leftGroup  = self::calculationUnitGroup($left);
        $rightGroup = self::calculationUnitGroup($right);

        return $leftGroup === null || $rightGroup === null || $leftGroup === $rightGroup;
    }

    public static function convert(float $value, ?string $fromUnit, ?string $toUnit): float
    {
        if ($toUnit === null || $fromUnit === null || $fromUnit === $toUnit) {
            return $value;
        }

        if (self::isCompoundUnit($fromUnit) || self::isCompoundUnit($toUnit)) {
            return self::convertCompound($value, $fromUnit, $toUnit);
        }

        $from = self::CONVERSIONS[$fromUnit] ?? null;
        $to   = self::CONVERSIONS[$toUnit] ?? null;

        if ($from === null || $to === null || $from['group'] !== $to['group']) {
            return $value;
        }

        $baseValue = $value * (float) $from['factor'];

        return $baseValue / (float) $to['factor'];
    }

    private static function convertCompound(
        float $value,
        string $fromUnit,
        string $toUnit,
    ): float {
        [$fromNumerator, $fromDenominator] = self::parseParts($fromUnit);
        [$toNumerator, $toDenominator]     = self::parseParts($toUnit);

        $value = self::convertParts($value, $fromNumerator, $toNumerator, true);

        return self::convertParts($value, $fromDenominator, $toDenominator, false);
    }

    /**
     * @param array<int, string> $fromParts
     * @param array<int, string> $toParts
     */
    private static function convertParts(
        float $value,
        array $fromParts,
        array $toParts,
        bool $numerator,
    ): float {
        $used = [];

        foreach ($fromParts as $fromPart) {
            foreach ($toParts as $index => $toPart) {
                if (isset($used[$index]) || ! self::compatible($fromPart, $toPart)) {
                    continue;
                }

                $used[$index] = true;

                $value = self::convertKnownPart($value, $fromPart, $toPart, $numerator);

                continue 2;
            }
        }

        return $value;
    }

    private static function convertKnownPart(
        float $value,
        string $fromUnit,
        string $toUnit,
        bool $numerator,
    ): float {
        $from = self::CONVERSIONS[$fromUnit] ?? null;
        $to   = self::CONVERSIONS[$toUnit] ?? null;

        if ($from === null || $to === null || $from['group'] !== $to['group']) {
            return $value;
        }

        $ratio = (float) $from['factor'] / (float) $to['factor'];

        return $numerator ? $value * $ratio : $value / $ratio;
    }

    public static function divide(?string $left, ?string $right): ?string
    {
        [$leftNumerator, $leftDenominator]   = self::parseParts($left);
        [$rightNumerator, $rightDenominator] = self::parseParts($right);

        $numerator   = array_merge($leftNumerator, $rightDenominator);
        $denominator = array_merge($leftDenominator, $rightNumerator);

        [$numerator, $denominator] = self::cancelParts($numerator, $denominator);

        return self::buildString($numerator, $denominator);
    }

    public static function isSimpleUnit(?string $unit): bool
    {
        [$numerator, $denominator] = self::parseParts($unit);

        return count($numerator) <= 1 && $denominator === [];
    }

    /**
     * @return array{0: array<int, string>, 1: array<int, string>}
     */
    public static function parseParts(?string $unit): array
    {
        if ($unit === null || $unit === '') {
            return [[], []];
        }

        /** @var array<string, array{0: array<int, string>, 1: array<int, string>}> $cache */
        static $cache = [];

        return $cache[$unit] ??= self::parsePartsInternal($unit);
    }

    /**
     * @return array{0: ?string, 1: float}
     */
    public static function multiplyWithConversion(?string $left, ?string $right): array
    {
        return self::combineWithConversion(false, $left, $right);
    }

    /**
     * @return array{0: ?string, 1: float}
     */
    public static function divideWithConversion(?string $left, ?string $right): array
    {
        return self::combineWithConversion(true, $left, $right);
    }

    /**
     * @return array{0: array<int, string>, 1: array<int, string>}
     */
    private static function parsePartsInternal(string $unit): array
    {
        $numerator   = [];
        $denominator = [];
        $token       = '';
        $operator    = '*';
        $length      = strlen($unit);

        for ($i = 0; $i < $length; $i++) {
            $char = $unit[$i];

            if ($char === '*' || $char === '/') {
                if ($token !== '') {
                    if ($operator === '*') {
                        $numerator[] = $token;
                    } else {
                        $denominator[] = $token;
                    }

                    $token = '';
                }

                $operator = $char;

                continue;
            }

            $token .= $char;
        }

        if ($token !== '') {
            if ($operator === '*') {
                $numerator[] = $token;
            } else {
                $denominator[] = $token;
            }
        }

        return [$numerator, $denominator];
    }

    /**
     * @return array{0: ?string, 1: float}
     */
    private static function combineWithConversion(
        bool $divide,
        ?string $left,
        ?string $right,
    ): array {
        [$leftNumerator, $leftDenominator]   = self::parseParts($left);
        [$rightNumerator, $rightDenominator] = self::parseParts($right);

        if ($divide) {
            $numerator   = array_merge($leftNumerator, $rightDenominator);
            $denominator = array_merge($leftDenominator, $rightNumerator);
        } else {
            $numerator   = array_merge($leftNumerator, $rightNumerator);
            $denominator = array_merge($leftDenominator, $rightDenominator);
        }

        [$numerator, $denominator, $conversionFactor] = self::cancelPartsWithConversion(
            $numerator,
            $denominator,
        );

        return [self::buildString($numerator, $denominator), $conversionFactor];
    }

    /**
     * @param array<int, string> $numerator
     * @param array<int, string> $denominator
     * @return array{0: array<int, string>, 1: array<int, string>, 2: float}
     */
    private static function cancelPartsWithConversion(
        array $numerator,
        array $denominator,
    ): array {
        $remainingNumerator  = [];
        $conversionFactor    = 1.0;
        $usedDenominatorKeys = [];

        foreach ($numerator as $unit) {
            $cancelled = false;

            // Exact match first
            foreach ($denominator as $index => $denominatorUnit) {
                if (in_array($index, $usedDenominatorKeys, true)) {
                    continue;
                }

                if ($denominatorUnit === $unit) {
                    $usedDenominatorKeys[] = $index;

                    $cancelled = true;

                    break;
                }
            }

            // Compatible units with conversion factor
            if (! $cancelled) {
                foreach ($denominator as $index => $denominatorUnit) {
                    if (in_array($index, $usedDenominatorKeys, true)) {
                        continue;
                    }

                    if (self::compatible($unit, $denominatorUnit)) {
                        $leftInfo  = self::CONVERSIONS[$unit] ?? null;
                        $rightInfo = self::CONVERSIONS[$denominatorUnit] ?? null;

                        if ($leftInfo !== null && $rightInfo !== null) {
                            $conversionFactor *= (float) $leftInfo['factor'] / (float) $rightInfo['factor'];

                            $usedDenominatorKeys[] = $index;

                            $cancelled = true;

                            break;
                        }
                    }
                }
            }

            if (! $cancelled) {
                $remainingNumerator[] = $unit;
            }
        }

        $remainingDenominator = [];

        foreach ($denominator as $index => $unit) {
            if (! in_array($index, $usedDenominatorKeys, true)) {
                $remainingDenominator[] = $unit;
            }
        }

        return [$remainingNumerator, $remainingDenominator, $conversionFactor];
    }

    /**
     * @param array<int, string> $numerator
     * @param array<int, string> $denominator
     * @return array{0: array<int, string>, 1: array<int, string>}
     */
    private static function cancelParts(array $numerator, array $denominator): array
    {
        $remainingNumerator = [];

        foreach ($numerator as $unit) {
            $cancelled = false;

            foreach ($denominator as $index => $denominatorUnit) {
                if ($denominatorUnit === $unit) {
                    unset($denominator[$index]);
                    $cancelled = true;

                    break;
                }
            }

            if (! $cancelled) {
                $remainingNumerator[] = $unit;
            }
        }

        return [$remainingNumerator, array_values($denominator)];
    }

    /**
     * @param array<int, string> $numerator
     * @param array<int, string> $denominator
     */
    private static function buildString(array $numerator, array $denominator): ?string
    {
        if ($numerator === [] && $denominator === []) {
            return null;
        }

        $unit = '';

        if ($numerator !== []) {
            $unit = implode('*', $numerator);
        }

        foreach ($denominator as $denominatorUnit) {
            $unit .= '/' . $denominatorUnit;
        }

        return $unit;
    }

    private static function calculationUnitGroup(string $unit): ?string
    {
        $unit = strtolower($unit);

        $canonical = match ($unit) {
            'hz'    => 'Hz',
            'khz'   => 'kHz',
            default => $unit,
        };

        return self::CONVERSIONS[$canonical]['group']
            ?? (in_array($unit, self::RELATIVE_LENGTH_UNITS, true) ? 'length' : null);
    }
}
