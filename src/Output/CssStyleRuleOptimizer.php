<?php

declare(strict_types=1);

namespace Bugo\SCSS\Output;

use Bugo\SCSS\Parser\Support\CssNamedColors;

use function array_intersect_key;
use function array_pop;
use function array_values;
use function count;
use function in_array;
use function rtrim;
use function str_contains;
use function str_ends_with;
use function str_starts_with;
use function strcspn;
use function strlen;
use function strpos;
use function strspn;
use function strtolower;
use function substr;
use function trim;

/**
 * @phpstan-type Statement array{gap: string, text: string, open: ?int}
 * @phpstan-type Declaration array{gap: string, text: string, property: string, value: string}
 * @phpstan-type StyleRule array{header: string, declarations: list<Declaration>, trailing: string, families: array<string, true>|null, mergeSafe: bool}
 * @psalm-type Statement = array{gap: string, text: string, open: ?int}
 * @psalm-type Declaration = array{gap: string, text: string, property: string, value: string}
 * @psalm-type StyleRule = array{header: string, declarations: list<Declaration>, trailing: string, families: array<string, true>|null, mergeSafe: bool}
 */
final readonly class CssStyleRuleOptimizer
{
    private const string WHITESPACE = " \t\r\n\f";

    private const array GROUPS = [
        '@media',
        '@supports',
        '@container',
        '@layer',
        '@scope',
        '@starting-style',
    ];

    private const array BASIC_COLORS = [
        'aqua', 'black', 'blue', 'fuchsia', 'gray', 'green', 'lime', 'maroon',
        'navy', 'olive', 'purple', 'red', 'silver', 'teal', 'white', 'yellow',
    ];

    private const array COLOR_PROPERTIES = [
        'color', 'background', 'background-color',
        'border-color', 'border-top-color', 'border-right-color', 'border-bottom-color', 'border-left-color',
        'border-block-color', 'border-block-start-color', 'border-block-end-color',
        'border-inline-color', 'border-inline-start-color', 'border-inline-end-color',
        'outline-color', 'text-decoration-color', 'caret-color', 'column-rule-color',
        'fill', 'stroke', 'flood-color', 'lighting-color', 'stop-color',
    ];

    public function __construct(
        private CssCompressedValueOptimizer $compressedValues = new CssCompressedValueOptimizer(),
    ) {}

    public function optimize(string $css, bool $compressValues = false): string
    {
        $split = $this->splitStatements($css);

        if ($split === null) {
            return $css;
        }

        [$statements, $trailing] = $split;

        $rules    = [];
        $previous = null;
        $earlier  = null;

        foreach ($statements as $index => &$statement) {
            if ($statement['open'] === null || $statement['open'] === 0) {
                $previous = null;
                $earlier  = null;

                continue;
            }

            $header = substr($statement['text'], 0, $statement['open']);
            $body   = substr($statement['text'], $statement['open'] + 1, -1);

            if (str_starts_with($header, '@')) {
                $name = strtolower(
                    substr($header, 0, strcspn($header, self::WHITESPACE . '(')),
                );

                if (in_array($name, self::GROUPS, true)) {
                    $statement['text'] = $header . '{' . $this->optimize(
                        $body,
                        $compressValues,
                    ) . '}';
                }

                $previous = null;
                $earlier  = null;

                continue;
            }

            $rule = $this->readStyleRule($header, $body, $compressValues);

            if ($rule === null) {
                $previous = null;
                $earlier  = null;

                continue;
            }

            $lastRule    = $previous === null ? null : $rules[$previous];
            $earlierRule = $earlier  === null ? null : $rules[$earlier];

            $target = match (true) {
                ! $rule['mergeSafe'] => null,
                ($lastRule['mergeSafe'] ?? false) && $lastRule['header'] === $header => $previous,
                ($earlierRule['mergeSafe'] ?? false) && $earlierRule['header'] === $header
                    && $this->canMoveAcross(
                        $rule['families'],
                        $lastRule['families'] ?? null,
                    ) => $earlier,
                default => null,
            };

            unset($lastRule, $earlierRule);

            if ($target !== null) {
                $this->appendRule($rules[$target], $rule);

                $statement['gap']  = '';
                $statement['text'] = '';

                continue;
            }

            $rules[$index] = $rule;
            $earlier       = $previous;
            $previous      = $index;
        }

        unset($statement);

        $result = '';

        foreach ($statements as $index => $statement) {
            $result .= $statement['gap'] . (isset($rules[$index])
                ? $this->renderRule($rules[$index])
                : $statement['text']);
        }

        $result .= $trailing;

        return strlen($result) <= strlen($css) ? $result : $css;
    }

    /**
     * @param StyleRule $target
     * @param StyleRule $rule
     * @param-out StyleRule $target
     */
    private function appendRule(array &$target, array $rule): void
    {
        foreach ($rule['declarations'] as $declaration) {
            $target['declarations'][] = $declaration;
        }

        $target['families'] = $target['families'] !== null && $rule['families'] !== null
            ? $target['families'] + $rule['families']
            : null;
    }

    /**
     * @param array<string, true>|null $moving
     * @param array<string, true>|null $stationary
     */
    private function canMoveAcross(?array $moving, ?array $stationary): bool
    {
        return $moving !== null && $stationary !== null
            && array_intersect_key($moving, $stationary) === [];
    }

    private function propertyFamily(string $property): ?string
    {
        return match (true) {
            $property === 'color' => 'color',
            $property === 'background', str_starts_with(
                $property,
                'background-',
            ) => 'background',
            $property === 'border', str_starts_with($property, 'border-') => 'border',
            default => null,
        };
    }

    /** @return StyleRule|null */
    private function readStyleRule(string $header, string $body, bool $compressValues): ?array
    {
        $split = $this->splitStatements($body);

        if ($split === null || $split[0] === []) {
            return null;
        }

        [$statements, $trailing] = $split;

        $declarations = [];
        $families     = [];
        $mergeSafe    = true;

        foreach ($statements as $statement) {
            $text = $statement['text'];

            $end = strspn(
                $text,
                'abcdefghijklmnopqrstuvwxyzABCDEFGHIJKLMNOPQRSTUVWXYZ0123456789-',
            );

            $colon = $end + strspn($text, self::WHITESPACE, $end);

            if (
                $statement['open'] !== null
                || ($text[$colon] ?? '') !== ':'
                || str_starts_with($text, '--')
                || str_contains($text, '/*')
            ) {
                return null;
            }

            $property = strtolower(substr($text, 0, $end));
            $suffix   = str_ends_with($text, ';') ? 1 : 0;
            $start    = $colon + 1 + strspn($text, self::WHITESPACE, $colon + 1);

            $value = trim(
                substr($text, $start, strlen($text) - $start - $suffix),
                self::WHITESPACE,
            );

            $shorter = $this->shorterValue($property, $value, $compressValues);

            if ($shorter !== $value) {
                $text = substr($text, 0, $start) . $shorter . substr(
                    $text,
                    $start + strlen($value),
                );
            }

            $family = $this->propertyFamily($property);

            if ($family === null) {
                $families = null;
            } elseif ($families !== null) {
                $families[$family] = true;
            }

            // Moving declarations between rules can change the meaning of revert-rule,
            // including when it comes from an escape or a substitution function.
            $mergeSafe = $mergeSafe
                && ! str_contains(strtolower($value), 'revert-rule')
                && strcspn($value, '(\\') === strlen($value);

            $declarations[] = [
                'gap'      => $statement['gap'], 'text'  => $text,
                'property' => $property,         'value' => $shorter,
            ];
        }

        return [
            'header'       => $header,
            'declarations' => $declarations,
            'trailing'     => $trailing,
            'families'     => $families,
            'mergeSafe'    => $mergeSafe,
        ];
    }

    private function shorterValue(string $property, string $value, bool $compressValues): string
    {
        $literal = $value;

        if (str_ends_with($value, '!important')) {
            $literal = rtrim(substr($value, 0, -10), self::WHITESPACE);
        }

        $short = $this->shorterColor($property, $literal, $compressValues);

        if ($compressValues) {
            $short = $this->compressedValues->shorten($property, $short);
        }

        return $short . substr($value, strlen($literal));
    }

    private function shorterColor(string $property, string $color, bool $compressValues): string
    {
        if (! in_array($property, self::COLOR_PROPERTIES, true)) {
            return $color;
        }

        $literal = CssCompressedValueOptimizer::isHexColor($color)
            ? $color
            : ($compressValues ? $this->compressedValues->rgbHex($color) : null);

        if ($literal === null) {
            return $color;
        }

        $hex      = CssCompressedValueOptimizer::shortenHexColor($literal);
        $shortest = $compressValues && strlen($hex) < strlen($color) ? $hex : $color;

        foreach (CssNamedColors::NAMED_HEX as $name => $namedHex) {
            if ($namedHex === $hex && strlen($name) < strlen($shortest)) {
                $shortest = $name;
            }
        }

        return $shortest;
    }

    /**
     * @param list<Declaration> $declarations
     * @return list<Declaration>
     */
    private function removeOverridden(array $declarations): array
    {
        $seen        = [];
        $hasBaseline = [];

        for ($i = count($declarations) - 1; $i >= 0; $i--) {
            $property = $declarations[$i]['property'];
            $value    = $declarations[$i]['value'];
            $baseline = $this->isBaselineValue($property, $value);

            if (
                isset($seen[$property][$value])
                || (
                    $baseline
                    && isset($hasBaseline[$property])
                )
            ) {
                unset($declarations[$i]);

                continue;
            }

            $seen[$property][$value] = true;

            if ($baseline) {
                $hasBaseline[$property] = true;
            }
        }

        return array_values($declarations);
    }

    private function isBaselineValue(string $property, string $value): bool
    {
        if ($property === 'border-radius') {
            $digits = strspn($value, '0123456789');

            return $value === '0'
                || ($digits > 0 && $digits <= 6 && substr($value, $digits) === 'px');
        }

        if (! in_array($property, self::COLOR_PROPERTIES, true)) {
            return false;
        }

        $length = strlen($value);
        $value  = strtolower($value);

        return in_array($value, self::BASIC_COLORS, true)
            || (($length === 4 || $length === 7) && $value[0] === '#'
                && strspn($value, '0123456789abcdef', 1) === $length - 1);
    }

    /** @param StyleRule $rule */
    private function renderRule(array $rule): string
    {
        $body = '';
        foreach ($this->removeOverridden($rule['declarations']) as $declaration) {
            if ($body !== '' && ! str_ends_with($body, ';')) {
                $body .= ';';
            }

            $body .= $declaration['gap'] . $declaration['text'];
        }

        return $rule['header'] . '{' . $body . $rule['trailing'] . '}';
    }

    /** @return array{list<Statement>, string}|null */
    private function splitStatements(string $css): ?array
    {
        $statements = [];
        $closers    = [];
        $length     = strlen($css);
        $end        = 0;

        for ($start = strspn($css, self::WHITESPACE); $start < $length; $start = $end + strspn(
            $css,
            self::WHITESPACE,
            $end,
        )) {
            $open = null;
            $i = $start;

            for (; $i < $length; $i++) {
                $i += strcspn($css, "\\\"'/()[]{};", $i);
                if ($i === $length) {
                    break;
                }

                $char = $css[$i];
                if ($char === '"' || $char === "'") {
                    $i = $this->skipString($css, $i);
                } elseif ($char === '\\') {
                    $i++;
                } elseif ($char === '/' && ($css[$i + 1] ?? '') === '*') {
                    $close = strpos($css, '*/', $i + 2);
                    if ($close === false) {
                        return null;
                    }

                    if ($i === $start) {
                        $i = $close + 1;

                        break;
                    }

                    $i = $close + 1;
                } elseif ($char === '(' || $char === '[' || $char === '{') {
                    if ($char === '{' && $closers === []) {
                        $open = $i - $start;
                    }

                    $closers[] = match ($char) {
                        '('     => ')',
                        '['     => ']',
                        default => '}',
                    };
                } elseif ($char === ')' || $char === ']' || $char === '}') {
                    if (array_pop($closers) !== $char) {
                        return null;
                    }

                    if ($char === '}' && $closers === []) {
                        break;
                    }
                } elseif ($char === ';' && $closers === []) {
                    break;
                }
            }

            if ($closers !== [] || $i > $length) {
                return null;
            }

            $next = $i < $length ? $i + 1 : $start + strlen(
                rtrim(substr($css, $start), self::WHITESPACE),
            );

            $statements[] = [
                'gap'  => substr($css, $end, $start - $end),
                'text' => substr($css, $start, $next - $start),
                'open' => $open,
            ];

            $end = $next;
        }

        return [$statements, substr($css, $end)];
    }

    private function skipString(string $css, int $start): int
    {
        $length = strlen($css);
        $quote  = $css[$start];

        for ($i = $start + 1; $i < $length; $i++) {
            $i += strcspn($css, $quote . "\\\n\r\f", $i);
            if (($css[$i] ?? '') === $quote) {
                return $i;
            }

            if (($css[$i] ?? '') !== '\\') {
                break;
            }

            $i += substr($css, $i + 1, 2) === "\r\n" ? 2 : 1;
        }

        return $length + 1;
    }
}
