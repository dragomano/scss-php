<?php

declare(strict_types=1);

namespace Bugo\SCSS\Output;

use Bugo\SCSS\Style;
use Bugo\SCSS\Utils\UnitConverter;
use Bugo\SCSS\Values\NumberComparison;
use Bugo\SCSS\Values\SassNumber;

use function abs;
use function count;
use function fdiv;
use function is_infinite;
use function is_int;
use function is_nan;
use function round;
use function rtrim;
use function str_contains;
use function str_repeat;
use function str_replace;
use function str_starts_with;
use function strlen;
use function strpos;
use function substr;
use function var_export;

use const PHP_INT_MAX;

final readonly class NumberSerializer
{
    public function __construct(private bool $inspect = false) {}

    public function serialize(SassNumber $number, Style $style = Style::EXPANDED): string
    {
        if ($this->isNonFinite($number->value)) {
            return 'calc(' . $this->formatNonFiniteExpression($number) . ')';
        }

        $formatted = $this->formatNumberValue($number->value, $style);

        if (! $this->isCompoundUnit($number->unit)) {
            return $formatted . $this->formatUnit($number->unit);
        }

        return $this->formatCompoundUnitAsCalc($formatted, $number->unit ?? '');
    }

    public function serializeCalculationOperand(
        SassNumber $number,
        Style $style = Style::EXPANDED,
        bool $canonicalArgument = false,
    ): string {
        if ($this->isNonFinite($number->value)) {
            return $this->formatNonFiniteExpression($number);
        }

        if ($canonicalArgument && $this->isCompoundUnit($number->unit)) {
            return $this->formatNumberValue(
                $number->value,
                $style,
            ) . $this->formatCompoundUnitSuffix($number->unit ?? '');
        }

        return $this->serialize($number, $style);
    }

    private function formatNumberValue(int|float $value, Style $style): string
    {
        if (is_int($value)) {
            return (string) $value;
        }

        if (abs($value) < PHP_INT_MAX) {
            $truncated = (int) $value;

            if ((float) $truncated === $value) {
                $sign = $truncated === 0 && $this->isNegativeZero($value) ? '-' : '';

                return $sign . $truncated;
            }

            if ($this->inspect && NumberComparison::isIntegerWithinPrecision($value)) {
                return (string) (int) round($value);
            }
        }

        $text = $this->removeExponent(str_replace('E', 'e', var_export($value, true)));

        if (str_contains($text, '.')) {
            $text = rtrim(rtrim($text, '0'), '.');
        }

        if (! $this->inspect && strlen($text) >= 12) {
            $text = $this->roundDecimalString($text);
        }

        return $this->compressLeadingZero($text, $style);
    }

    private function isNegativeZero(float $value): bool
    {
        return $value === 0.0 && fdiv(1.0, $value) < 0;
    }

    private function removeExponent(string $text): string
    {
        $ePos = strpos($text, 'e');

        if ($ePos === false) {
            return $text;
        }

        $negative = str_starts_with($text, '-');
        $mantissa = $negative ? substr($text, 1, $ePos - 1) : substr($text, 0, $ePos);
        $exponent = (int) substr($text, $ePos + 1);

        $dotPos = (int) strpos($mantissa, '.');
        $digits = substr($mantissa, 0, $dotPos) . substr($mantissa, $dotPos + 1);

        $decimalIndex = $dotPos + $exponent;

        if ($decimalIndex <= 0) {
            return ($negative ? '-' : '') . '0.' . str_repeat('0', -$decimalIndex) . $digits;
        }

        return ($negative ? '-' : '') . $digits . str_repeat(
            '0',
            $decimalIndex - strlen($digits),
        );
    }

    private function roundDecimalString(string $text): string
    {
        $dot = strpos($text, '.');

        if ($dot === false) {
            return $text;
        }

        $negative = str_starts_with($text, '-');
        $intPart  = $negative ? substr($text, 1, $dot - 1) : substr($text, 0, $dot);
        $fracPart = substr($text, $dot + 1);

        if (strlen($fracPart) <= 10) {
            return $text;
        }

        $significant = substr($fracPart, 0, 10);
        $carry       = ((int) $fracPart[10]) >= 5;

        if ($carry) {
            for ($i = 9; $i >= 0; $i--) {
                if ($significant[$i] !== '9') {
                    $significant[$i] = (string) ((int) $significant[$i] + 1);
                    $carry = false;

                    break;
                }

                $significant[$i] = '0';
            }

            if ($carry) {
                $intPart = (string) ((int) $intPart + 1);
            }
        }

        $significant = rtrim($significant, '0');

        if ($significant === '') {
            return $negative && $intPart === '0' ? '0' : ($negative ? '-' : '') . $intPart;
        }

        return ($negative ? '-' : '') . $intPart . '.' . $significant;
    }

    private function isNonFinite(int|float $value): bool
    {
        return ! is_int($value) && (is_nan($value) || is_infinite($value));
    }

    private function formatNonFiniteExpression(SassNumber $number): string
    {
        $keyword = is_nan($number->value)
            ? 'NaN'
            : ($number->value < 0 ? '-infinity' : 'infinity');

        if ($number->unit === null || $number->unit === '') {
            return $keyword;
        }

        [$numerator, $denominator] = UnitConverter::parseParts($number->unit);

        if ($numerator === [] && $denominator !== []) {
            return $keyword . $this->formatCompoundUnitSuffix($number->unit);
        }

        return $keyword . ' * ' . $this->formatUnitFactor($number->unit);
    }

    private function compressLeadingZero(string $number, Style $style): string
    {
        if ($style !== Style::COMPRESSED) {
            return $number;
        }

        if (str_starts_with($number, '0.') && strlen($number) > 2) {
            return substr($number, 1);
        }

        if (str_starts_with($number, '-0.') && strlen($number) > 3) {
            return '-' . substr($number, 2);
        }

        return $number;
    }

    private function formatUnit(?string $unit): string
    {
        if (
            $unit !== null
            && strlen($unit) > 1
            && (
                $unit[0] === 'e'
                || $unit[0] === 'E'
            )
            && $unit[1] >= '0'
            && $unit[1] <= '9'
        ) {
            return '\65 ' . substr($unit, 1);
        }

        return $unit ?? '';
    }

    private function isCompoundUnit(?string $unit): bool
    {
        return $unit !== null && $unit !== '' && (str_contains($unit, '*') || str_contains(
            $unit,
            '/',
        ));
    }

    private function formatCompoundUnitAsCalc(string $number, string $unit): string
    {
        return 'calc(' . $number . $this->formatCompoundUnitSuffix($unit) . ')';
    }

    private function formatUnitFactor(string $unit): string
    {
        return '1' . ($this->isCompoundUnit($unit) ? $this->formatCompoundUnitSuffix(
            $unit,
        ) : $unit);
    }

    private function formatCompoundUnitSuffix(string $unit): string
    {
        [$numerator, $denominator] = UnitConverter::parseParts($unit);

        if ($numerator === [] && $denominator === []) {
            return '';
        }

        $expression = '';

        if ($numerator !== []) {
            $expression .= $numerator[0];

            for ($i = 1; $i < count($numerator); $i++) {
                $expression .= ' * 1' . $numerator[$i];
            }
        }

        foreach ($denominator as $denominatorUnit) {
            $expression .= ' / 1' . $denominatorUnit;
        }

        return $expression;
    }
}
