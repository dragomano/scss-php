<?php

declare(strict_types=1);

namespace Bugo\SCSS\Output;

use Bugo\SCSS\Parser\Support\CssNamedColors;

use function array_filter;
use function array_pop;
use function array_values;
use function count;
use function explode;
use function implode;
use function in_array;
use function intdiv;
use function is_numeric;
use function ltrim;
use function rtrim;
use function sprintf;
use function str_contains;
use function str_ends_with;
use function str_starts_with;
use function strlen;
use function strpos;
use function strrpos;
use function strspn;
use function strtolower;
use function strtr;
use function substr;
use function trim;

final readonly class CssCompressedValueOptimizer
{
    private const array FOUR_SIDED = [
        'margin', 'padding', 'border-width', 'border-style', 'border-color',
        'border-radius', 'inset', 'scroll-margin', 'scroll-padding',
    ];

    private const array TWO_SIDED = [
        'margin-block', 'margin-inline', 'padding-block', 'padding-inline',
        'inset-block', 'inset-inline', 'scroll-margin-block', 'scroll-margin-inline',
        'scroll-padding-block', 'scroll-padding-inline',
    ];

    private const array ZERO_LENGTHS = ['0px', '0em', '0ex', '0cm', '0mm', '0in', '0pc', '0pt'];

    private const array LENGTH_UNITS = [
        'px', 'em', 'ex', 'cm', 'mm', 'in', 'pc', 'pt',
        'rem', 'ch', 'vw', 'vh', 'vmin', 'vmax',
    ];

    private const array LENGTH_PROPERTIES = [
        'width', 'height', 'min-width', 'min-height', 'max-width', 'max-height',
        'top', 'right', 'bottom', 'left',
        'margin-top', 'margin-right', 'margin-bottom', 'margin-left',
        'padding-top', 'padding-right', 'padding-bottom', 'padding-left',
        'border-top-width', 'border-right-width', 'border-bottom-width', 'border-left-width',
        'border-top-left-radius', 'border-top-right-radius',
        'border-bottom-left-radius', 'border-bottom-right-radius',
        'outline-width', 'outline-offset', 'letter-spacing', 'word-spacing',
    ];

    private const array BORDER_STYLES = [
        'none', 'hidden', 'dotted', 'dashed', 'solid', 'double', 'groove', 'ridge', 'inset', 'outset',
    ];

    private const array FILTER_FUNCTIONS = [
        'blur', 'brightness', 'contrast', 'grayscale', 'hue-rotate', 'invert',
        'opacity', 'saturate', 'sepia',
    ];

    private static function boxSides(string $property): int
    {
        return match (true) {
            in_array($property, self::FOUR_SIDED, true) => 4,
            in_array($property, self::TWO_SIDED, true)  => 2,
            default => 0,
        };
    }

    /**
     * @param list<string> $components
     * @return list<string>
     */
    private static function collapseBox(array $components): array
    {
        if (count($components) === 4 && $components[3] === $components[1]) {
            array_pop($components);
        }

        if (count($components) === 3 && $components[2] === $components[0]) {
            array_pop($components);
        }

        if (count($components) === 2 && $components[1] === $components[0]) {
            array_pop($components);
        }

        return $components;
    }

    public static function isHexColor(string $value): bool
    {
        $length = strlen($value);

        return in_array($length, [4, 5, 7, 9], true)
            && $value[0] === '#'
            && strspn($value, '0123456789abcdefABCDEF', 1) === $length - 1;
    }

    public static function shortenHexColor(string $value): string
    {
        $hex    = strtolower($value);
        $length = strlen($hex);

        if ($length !== 7 && $length !== 9) {
            return $hex;
        }

        $short = '#';

        for ($i = 1; $i < $length; $i += 2) {
            if ($hex[$i] !== $hex[$i + 1]) {
                return $hex;
            }

            $short .= $hex[$i];
        }

        return $short;
    }

    public function rgbHex(string $value): ?string
    {
        $open = strpos($value, '(');

        if (
            $open === false
            || ! str_ends_with($value, ')')
            || ! in_array(strtolower(substr($value, 0, $open)), ['rgb', 'rgba'], true)
        ) {
            return null;
        }

        $body   = substr($value, $open + 1, -1);
        $legacy = str_contains($body, ',');

        if ($legacy) {
            $channels = explode(',', $body);
            $alpha    = count($channels) === 4 ? array_pop($channels) : '1';
        } else {
            [$body, $alpha] = explode('/', $body, 2) + [1 => '1'];

            $channels = array_values(array_filter(
                explode(' ', strtr($body, "\t\r\n\f", '    ')),
                static fn(string $channel): bool => $channel !== '',
            ));
        }

        if (count($channels) !== 3) {
            return null;
        }

        $percentages = str_ends_with(trim($channels[0]), '%');
        $hex         = '#';

        foreach ($channels as $channel) {
            $channel = trim($channel);
            $percent = str_ends_with($channel, '%');
            $byte    = $this->colorByte($channel, $percent);

            if ($byte === null || ($legacy && $percent !== $percentages)) {
                return null;
            }

            $hex .= sprintf('%02x', $byte);
        }

        $alpha = trim($alpha);
        $byte  = $this->colorByte($alpha, str_ends_with($alpha, '%'), alpha: true);

        return match ($byte) {
            null    => null,
            255     => $hex,
            default => $hex . sprintf('%02x', $byte),
        };
    }

    private function colorByte(string $token, bool $percent, bool $alpha = false): ?int
    {
        $number = $percent ? substr($token, 0, -1) : $token;

        if (
            strspn($number, '+.0123456789') !== strlen($number)
            || ! is_numeric($number)
            || str_ends_with($number, '.')
        ) {
            return null;
        }

        [$whole, $fraction] = explode('.', ltrim($number, '+'), 2) + [1 => ''];

        $whole    = (int) $whole;
        $fraction = rtrim($fraction, '0');

        // A finite decimal percentage is exactly an RGB byte only at multiples of 20%.
        if ($percent) {
            return $fraction === '' && $whole <= 100 && $whole % 20 === 0
                ? intdiv($whole, 20) * 51
                : null;
        }

        if (! $alpha) {
            return $fraction === '' && $whole <= 255 ? $whole : null;
        }

        // The only finite decimal alphas on the 1/255 grid are multiples of .2.
        return match ([$whole, $fraction]) {
            [0, '']  => 0,
            [0, '2'] => 51,
            [0, '4'] => 102,
            [0, '6'] => 153,
            [0, '8'] => 204,
            [1, '']  => 255,
            default  => null,
        };
    }

    public function shorten(string $property, string $value): string
    {
        if ($property === 'filter' || $property === 'backdrop-filter') {
            return $this->shortenFilterList($value);
        }

        $sides = self::boxSides($property);

        if ($sides === 0) {
            return in_array($property, self::LENGTH_PROPERTIES, true)
                ? $this->shortenZeroLength($value)
                : $value;
        }

        $components = explode(' ', $value);

        if (count($components) > $sides) {
            return $value;
        }

        // Logical shorthands use the same component grammar as their physical counterparts.
        if ($sides === 2) {
            $property = substr($property, 0, (int) strrpos($property, '-'));
        }

        foreach ($components as $index => $component) {
            $short = $this->shortenBoxComponent($property, $component);

            if ($short === null) {
                return $value;
            }

            $components[$index] = $short;
        }

        $short = implode(' ', self::collapseBox($components));

        return strlen($short) < strlen($value) ? $short : $value;
    }

    private function shortenBoxComponent(string $property, string $component): ?string
    {
        $token = strtolower($component);

        if ($property === 'border-style') {
            return in_array($token, self::BORDER_STYLES, true) ? $component : null;
        }

        if ($property === 'border-color') {
            if (self::isHexColor($component)) {
                return self::shortenHexColor($component);
            }

            return isset(CssNamedColors::NAMED_HEX[$token])
                || in_array($token, ['transparent', 'currentcolor'], true) ? $component : null;
        }

        if ($token === 'auto' && in_array(
            $property,
            ['margin', 'inset', 'scroll-padding'],
            true,
        )) {
            return $component;
        }

        if ($property === 'border-width' && in_array(
            $token,
            ['thin', 'medium', 'thick'],
            true,
        )) {
            return $component;
        }

        $end    = strspn($token, '+-.0123456789');
        $number = substr($token, 0, $end);

        if (! is_numeric($number) || str_ends_with($number, '.')
            || (str_starts_with($number, '-') && ! in_array(
                $property,
                ['margin', 'inset', 'scroll-margin'],
                true,
            ))
        ) {
            return null;
        }

        $unit  = substr($token, $end);
        $valid = match ($unit) {
            ''      => strspn($number, '+-0.') === $end,
            '%'     => $property !== 'border-width' && $property !== 'scroll-margin',
            default => in_array($unit, self::LENGTH_UNITS, true),
        };

        return $valid ? $this->shortenZeroLength($component) : null;
    }

    private function shortenZeroLength(string $value): string
    {
        // Keep units whose use can distinguish a fallback from a newer declaration.
        return in_array(strtolower($value), self::ZERO_LENGTHS, true) ? '0' : $value;
    }

    private function shortenFilterList(string $value): string
    {
        $functions = explode(' ', $value);

        foreach ($functions as $index => $function) {
            $open = strpos($function, '(');

            if ($open === false || ! str_ends_with($function, ')')) {
                return $value;
            }

            $name     = strtolower(substr($function, 0, $open));
            $argument = strtolower(substr($function, $open + 1, -1));

            // Only join plain filter function tokens. Strings, URLs and substitutions
            // can contain tokens that look like filter functions.
            if (! in_array($name, self::FILTER_FUNCTIONS, true)
                || strspn($argument, '+-.%0123456789abcdefghijklmnopqrstuvwxyz') !== strlen(
                    $argument,
                )
            ) {
                return $value;
            }

            if ($name === 'hue-rotate' && $argument === '0deg') {
                $functions[$index] = 'hue-rotate(0)';
            }
        }

        return implode('', $functions);
    }
}
