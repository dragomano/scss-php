<?php

declare(strict_types=1);

namespace Bugo\SCSS\Output;

use Bugo\SCSS\Parser\Support\StringHelper;
use Bugo\SCSS\Selector\SelectorHelper;

use function array_pop;
use function count;
use function ctype_space;
use function ctype_xdigit;
use function implode;
use function in_array;
use function ltrim;
use function max;
use function preg_match;
use function str_contains;
use function str_replace;
use function str_starts_with;
use function strlen;
use function strpos;
use function strtolower;
use function substr;
use function trim;

final readonly class CompressedCssFormatter
{
    private const BOX_SHORTHAND_PROPERTIES = [
        'margin',
        'padding',
        'border-width',
        'border-style',
        'border-color',
        'border-radius',
        'inset',
        'scroll-margin',
        'scroll-padding',
    ];

    private const BOX_TWO_SIDED_PROPERTIES = [
        'margin-block',
        'margin-inline',
        'padding-block',
        'padding-inline',
        'inset-block',
        'inset-inline',
        'scroll-margin-block',
        'scroll-margin-inline',
        'scroll-padding-block',
        'scroll-padding-inline',
    ];

    private const ZERO_UNITS = [
        'cm', 'em', 'in', 'mm', 'pc', 'pt', 'px', 'rem', 'vmax', 'vmin',
    ];

    public function format(
        string $css,
        OutputProfileRules $rules = new OutputProfileRules(),
    ): string {
        $css = $this->removeRegularComments($css, $rules->canonicalCompressedSyntax);
        $css = $this->compactCss(
            $css,
            $rules->compactCssFunctions,
            $rules->canonicalCompressedSyntax,
        );

        if ($rules->reduceDeclarations) {
            $css = $this->collapseBoxShorthandDeclarations($css);
            $css = $this->stripZeroUnits($css);
            $css = $this->optimizeCompressedLiterals($css);
        }

        return trim($css);
    }

    private function removeRegularComments(string $css, bool $canonicalSyntax): string
    {
        if (! str_contains($css, '/*')) {
            return $css;
        }

        $parts   = [];
        $length  = strlen($css);
        $index   = 0;
        $lastCut = 0;
        $quote   = '';

        while ($index < $length) {
            if ($canonicalSyntax && StringHelper::consumeQuotedChar($css, $index, $quote)) {
                $index++;

                continue;
            }

            $fragmentEnd = $this->opaqueFragmentEnd($css, $index);

            if ($fragmentEnd !== false) {
                $index = $fragmentEnd + 1;

                continue;
            }

            if ($css[$index] === '/' && $index + 1 < $length && $css[$index + 1] === '*') {
                if ($index > $lastCut) {
                    $parts[] = substr($css, $lastCut, $index - $lastCut);
                }

                $end = strpos($css, '*/', $index + 2);

                if ($end === false) {
                    $lastCut = $index;

                    // @pest-mutate-ignore
                    break;
                }

                $end += 2;

                $comment = substr($css, $index, $end - $index);

                if ($this->shouldPreserveComment($comment, $canonicalSyntax)) {
                    $parts[] = $comment;
                }

                $lastCut = $end;
                $index   = $end;

                continue;
            }

            $index++;
        }

        if ($lastCut < $length) {
            $parts[] = substr($css, $lastCut);
        }

        if ($canonicalSyntax || $parts !== []) {
            return implode('', $parts);
        }

        return $css;
    }

    private function shouldPreserveComment(string $comment, bool $canonicalSyntax): bool
    {
        if (str_starts_with($comment, '/*!')) {
            return true;
        }

        if ($canonicalSyntax) {
            return false;
        }

        $inner = trim(substr($comment, 2, -2));

        return str_starts_with(ltrim($inner), '# sourceMappingURL=');
    }

    private function compactCss(
        string $css,
        bool $compactFunctions,
        bool $canonicalSyntax,
    ): string {
        $parts             = [];
        $length            = strlen($css);
        $inString          = false;
        $quote             = '';
        $escaped           = false;
        $pendingSpace      = false;
        $lastOutputChar    = '';
        $parenDepth        = 0;
        $statementStart    = 0;
        $rawStatementStart = 0;
        $query             = null;
        $queryStart        = 0;

        for ($i = 0; $i < $length; $i++) {
            $char = $css[$i];

            if ($inString) {
                $parts[]        = $char;
                $lastOutputChar = $char;

                if ($escaped) {
                    $escaped = false;
                } elseif ($char === '\\') {
                    $escaped = true;
                } elseif ($char === $quote) {
                    $inString = false;
                    $quote    = '';
                }

                continue;
            }

            if ($canonicalSyntax && $char === '/' && ($css[$i + 1] ?? '') === '*') {
                $commentEnd = strpos($css, '*/', $i + 2);

                if ($commentEnd !== false) {
                    $parts[]           = substr($css, $i, $commentEnd + 2 - $i);
                    $i                 = $commentEnd + 1;
                    $lastOutputChar    = '/';
                    $pendingSpace      = false;
                    $statementStart    = count($parts);
                    $rawStatementStart = $i + 1;

                    continue;
                }
            }

            if ($canonicalSyntax && $char === '@' && $parenDepth === 0) {
                $query = match (true) {
                    substr($css, $i, 7) === '@media ' => 'media',
                    substr($css, $i, 10) === '@supports ' => 'supports',
                    default => null,
                };

                if ($query !== null) {
                    $queryStart = $i + strlen($query) + 2;
                }
            }

            $fragmentEnd = $this->opaqueFragmentEnd($css, $i);
            if ($fragmentEnd !== false) {
                $char = $css[$i + 1];
            }

            if ($fragmentEnd === false && ctype_space($char)) {
                $pendingSpace = true;

                continue;
            }

            if ($fragmentEnd === false && $char === ';') {
                $next = $this->nextNonSpaceChar($css, $i + 1);

                if ($next === '}' || $next === ';') {
                    $pendingSpace = false;

                    continue;
                }

                $parts[]        = ';';
                $lastOutputChar = ';';
                $pendingSpace   = false;

                if ($parenDepth === 0) {
                    $statementStart    = count($parts);
                    $rawStatementStart = $i + 1;
                    $query             = null;
                }

                continue;
            }

            if ($pendingSpace) {
                $tightQuery = $query !== null && (
                    ($i === $queryStart && $char === '(')
                    || ($query === 'media' && $lastOutputChar === ')' && $this->isIdentifierStart(
                        $char,
                    ))
                );

                if (
                    ($query !== null && $lastOutputChar === ':')
                    || (! $tightQuery && $lastOutputChar !== ''
                        && ! $this->isTightPunctuation($lastOutputChar)
                        && ! $this->isTightPunctuation($char)
                        && ! $this->shouldSkipSpace(
                            $lastOutputChar,
                            $char,
                            $parenDepth,
                            $compactFunctions,
                        ))
                ) {
                    $parts[] = ' ';
                }
            }

            if ($fragmentEnd !== false) {
                $part           = substr($css, $i + 1, $fragmentEnd - $i - 1);
                $parts[]        = $part;
                $lastOutputChar = $css[$fragmentEnd - 1];
                $pendingSpace   = false;
                $i              = $fragmentEnd;

                continue;
            }

            if ($canonicalSyntax && $char === '{' && $parenDepth === 0) {
                $this->compactSelectorPrelude(
                    $parts,
                    $statementStart,
                    substr(
                        $css,
                        $rawStatementStart,
                        $i - $rawStatementStart,
                    ),
                );
            }

            $parts[]        = $char;
            $lastOutputChar = $char;
            $pendingSpace   = false;

            if ($parenDepth === 0 && ($char === '{' || $char === '}')) {
                $statementStart    = count($parts);
                $rawStatementStart = $i + 1;
                $query             = null;
            }

            if ($char === '"' || $char === "'") {
                $inString = true;
                $quote    = $char;
            }

            if ($char === '(') {
                $parenDepth++;
            } elseif ($char === ')') {
                $parenDepth = max(0, $parenDepth - 1);
            }
        }

        return $parts !== [] ? implode('', $parts) : '';
    }

    /** @param list<string> $parts */
    private function compactSelectorPrelude(array &$parts, int $offset, string $header): void
    {
        $header = trim($header);

        if ($header === '' || $header[0] === '@') {
            return;
        }

        while (count($parts) > $offset) {
            array_pop($parts);
        }

        $parts[] = SelectorHelper::compactSelector($header);
    }

    private function opaqueFragmentEnd(string $css, int $offset): int|false
    {
        return $css[$offset] === OpaqueCssFragment::START
            ? strpos($css, OpaqueCssFragment::END, $offset + 1)
            : false;
    }

    private function isTightPunctuation(string $char): bool
    {
        return in_array(
            $char,
            ['{', '}', ':', ';', ',', '/'],
            true,
        );
    }

    private function nextNonSpaceChar(string $css, int $start): string
    {
        $length = strlen($css);

        for ($i = $start; $i < $length; $i++) {
            if (! ctype_space($css[$i])) {
                return $css[$i];
            }
        }

        // @pest-mutate-ignore
        return '';
    }

    private function shouldSkipSpace(
        string $previous,
        string $next,
        int $parenDepth,
        bool $compactFunctions,
    ): bool {
        if ($compactFunctions && $previous === ')' && $this->isIdentifierStart($next)) {
            return true;
        }

        if ($parenDepth <= 0) {
            return false;
        }

        if ($next === '*' || $next === '/') {
            return true;
        }

        return ($previous === '*' || $previous === '/') && $this->isMathOperandStart($next);
    }

    private function isMathOperandStart(string $char): bool
    {
        return ($char >= '0' && $char <= '9')
            || ($char >= 'a' && $char <= 'z')
            || ($char >= 'A' && $char <= 'Z')
            || in_array(
                $char,
                ['(', '.', '%', '#', '$', '-'],
                true,
            );
    }

    private function isIdentifierStart(string $char): bool
    {
        return ($char >= 'a' && $char <= 'z')
            || ($char >= 'A' && $char <= 'Z')
            || in_array(
                $char,
                ['_', '-'],
                true,
            );
    }

    private function collapseBoxShorthandDeclarations(string $css): string
    {
        $parts            = [];
        $length           = strlen($css);
        $index            = 0;
        $inString         = false;
        $quote            = '';
        $escaped          = false;
        $atDeclarationPos = false;

        while ($index < $length) {
            $char = $css[$index];

            if ($inString) {
                $parts[] = $char;

                if ($escaped) {
                    $escaped = false;
                } elseif ($char === '\\') {
                    $escaped = true;
                } elseif ($char === $quote) {
                    $inString = false;
                    $quote    = '';
                }

                $index++;

                continue;
            }

            if ($char === '"' || $char === "'") {
                $inString = true;
                $quote    = $char;
                $parts[]  = $char;

                $index++;

                continue;
            }

            if ($char === '{' || $char === ';') {
                $atDeclarationPos = true;
                $parts[]          = $char;

                $index++;

                continue;
            }

            if (
                $atDeclarationPos
                && $this->isIdentifierChar($char)
                && ($collapsed = $this->collapseBoxShorthandAt($css, $index)) !== null
            ) {
                [$replacement, $index] = $collapsed;

                $parts[] = $replacement;

                continue;
            }

            if (! ctype_space($char)) {
                $atDeclarationPos = false;
            }

            $parts[] = $char;

            $index++;
        }

        return implode('', $parts);
    }

    /**
     * @return array{string, int}|null
     */
    private function collapseBoxShorthandAt(string $css, int $start): ?array
    {
        $length = strlen($css);
        $index  = $start;

        while ($index < $length && $this->isIdentifierChar($css[$index])) {
            $index++;
        }

        $name = substr($css, $start, $index - $start);

        if ($index >= $length || $css[$index] !== ':') {
            return null;
        }

        $lowerName  = strtolower($name);
        $isTwoSided = in_array($lowerName, self::BOX_TWO_SIDED_PROPERTIES, true);

        if (! $isTwoSided && ! in_array($lowerName, self::BOX_SHORTHAND_PROPERTIES, true)) {
            return null;
        }

        $index++;

        $components = [];
        $current    = '';
        $parenDepth = 0;
        $inString   = false;
        $quote      = '';
        $escaped    = false;

        while ($index < $length) {
            $char = $css[$index];

            if ($inString) {
                $current .= $char;

                if ($escaped) {
                    $escaped = false;
                } elseif ($char === '\\') {
                    $escaped = true;
                } elseif ($char === $quote) {
                    $inString = false;
                }

                $index++;

                continue;
            }

            if ($char === '"' || $char === "'") {
                $inString = true;
                $quote    = $char;
                $current .= $char;

                $index++;

                continue;
            }

            if ($char === '(') {
                $parenDepth++;
            } elseif ($char === ')') {
                $parenDepth = max(0, $parenDepth - 1);
            } elseif ($parenDepth === 0) {
                if (ctype_space($char)) {
                    if ($current !== '') {
                        $components[] = $current;
                        $current      = '';
                    }

                    $index++;

                    continue;
                }

                if ($char === ';' || $char === '}' || $char === '!') {
                    break;
                }
            }

            $current .= $char;

            $index++;
        }

        if ($current !== '') {
            $components[] = $current;
        }

        $collapsed = $this->collapseBoxComponents($components, $isTwoSided);

        if ($collapsed === null) {
            return null;
        }

        return [$name . ':' . implode(' ', $collapsed), $index];
    }

    /**
     * @param list<string> $components
     *
     * @return list<string>|null
     */
    private function collapseBoxComponents(array $components, bool $twoSided): ?array
    {
        if (in_array('/', $components, true)) {
            return null;
        }

        if ($twoSided) {
            if (count($components) === 2 && $components[0] === $components[1]) {
                return [$components[0]];
            }

            return null;
        }

        return match (count($components)) {
            4       => $this->collapseFourComponents($components),
            3       => $this->collapseThreeComponents($components),
            2       => $components[0] === $components[1] ? [$components[0]] : null,
            default => null,
        };
    }

    /**
     * @param list<string> $components
     *
     * @return list<string>|null
     */
    private function collapseFourComponents(array $components): ?array
    {
        if (
            $components[0] === $components[1]
            && $components[1] === $components[2]
            && $components[2] === $components[3]
        ) {
            return [$components[0]];
        }

        if ($components[0] === $components[2] && $components[1] === $components[3]) {
            return [$components[0], $components[1]];
        }

        if ($components[1] === $components[3]) {
            return [$components[0], $components[1], $components[2]];
        }

        return null;
    }

    /**
     * @param list<string> $components
     *
     * @return list<string>|null
     */
    private function collapseThreeComponents(array $components): ?array
    {
        if ($components[2] !== $components[0]) {
            return null;
        }

        if ($components[1] === $components[0]) {
            return [$components[0]];
        }

        return [$components[0], $components[1]];
    }

    private function isIdentifierChar(string $char): bool
    {
        return ($char >= 'a' && $char <= 'z')
            || ($char >= 'A' && $char <= 'Z')
            || ($char >= '0' && $char <= '9')
            || in_array(
                $char,
                ['-', '_'],
                true,
            );
    }

    private function shortenHex(string $candidate): string
    {
        $hex = '#' . strtolower($candidate);
        $len = strlen($hex);

        if ($len === 7 && $hex[1] === $hex[2] && $hex[3] === $hex[4] && $hex[5] === $hex[6]) {
            return '#' . $hex[1] . $hex[3] . $hex[5];
        }

        if (
            $len === 9
            && $hex[1] === $hex[2]
            && $hex[3] === $hex[4]
            && $hex[5] === $hex[6]
            && $hex[7] === $hex[8]
        ) {
            return '#' . $hex[1] . $hex[3] . $hex[5] . $hex[7];
        }

        return $hex;
    }

    private function stripZeroUnits(string $css): string
    {
        $parts    = [];
        $length   = strlen($css);
        $inString = false;
        $quote    = '';
        $i        = 0;

        while ($i < $length) {
            $char = $css[$i];

            if ($this->consumeQuotedChar($css, $i, $inString, $quote, $parts)) {
                continue;
            }

            if ($char === '0' && $i + 1 < $length) {
                $matched = false;

                if ($i > 0 && preg_match('/[a-zA-Z0-9_-]/', $css[$i - 1])) {
                    $parts[] = $char;

                    $i++;

                    continue;
                }

                foreach (self::ZERO_UNITS as $unit) {
                    $unitLen = strlen($unit);

                    if (substr($css, $i + 1, $unitLen) === $unit) {
                        $after = $i + 1 + $unitLen;

                        if (
                            $after >= $length
                            || ! preg_match('/[a-zA-Z0-9_-]/', $css[$after])
                        ) {
                            $parts[] = '0';
                            $i       = $after;
                            $matched = true;

                            break;
                        }
                    }
                }

                if ($matched) {
                    continue;
                }
            }

            $parts[] = $char;

            $i++;
        }

        return $parts !== [] ? implode('', $parts) : $css;
    }

    private function optimizeCompressedLiterals(string $css): string
    {
        $css = $this->shortenHexColors($css);

        return str_replace('hue-rotate(0deg)', 'hue-rotate(0)', $css);
    }

    private function shortenHexColors(string $css): string
    {
        $parts    = [];
        $length   = strlen($css);
        $inString = false;
        $quote    = '';
        $i        = 0;

        while ($i < $length) {
            $char = $css[$i];

            if ($this->consumeQuotedChar($css, $i, $inString, $quote, $parts)) {
                continue;
            }

            if ($char === '#') {
                foreach ([8, 6] as $hexLen) {
                    if ($i + $hexLen >= $length) {
                        continue;
                    }

                    $candidate = substr($css, $i + 1, $hexLen);
                    if (! ctype_xdigit($candidate)) {
                        continue;
                    }

                    $after = $i + 1 + $hexLen;

                    // @pest-mutate-ignore
                    if ($after < $length && ctype_xdigit($css[$after])) {
                        continue;
                    }

                    $parts[] = $this->shortenHex($candidate);

                    $i += 1 + $hexLen;

                    continue 2;
                }
            }

            $parts[] = $char;

            $i++;
        }

        return $parts !== [] ? implode('', $parts) : '';
    }

    /**
     * @param list<string> $parts
     */
    private function consumeQuotedChar(
        string $css,
        int &$i,
        bool &$inString,
        string &$quote,
        array &$parts,
    ): bool {
        $char = $css[$i];

        if (! $inString && ($char === '"' || $char === "'")) {
            $inString = true;
            $quote    = $char;
            $parts[]  = $char;

            $i++;

            return true;
        }

        if ($inString) {
            if ($char === $quote && ($i === 0 || $css[$i - 1] !== '\\')) {
                $inString = false;
            }

            $parts[] = $char;

            $i++;

            return true;
        }

        return false;
    }
}
