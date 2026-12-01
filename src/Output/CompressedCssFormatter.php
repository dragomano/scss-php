<?php

declare(strict_types=1);

namespace Bugo\SCSS\Output;

use Bugo\SCSS\Parser\Support\StringHelper;
use Bugo\SCSS\Selector\SelectorHelper;

use function array_pop;
use function count;
use function ctype_space;
use function implode;
use function in_array;
use function max;
use function str_contains;
use function str_starts_with;
use function strlen;
use function strpos;
use function substr;
use function trim;

final readonly class CompressedCssFormatter
{
    public function format(string $css): string
    {
        return trim($this->compactCss($this->removeRegularComments($css)));
    }

    private function removeRegularComments(string $css): string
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
            if (StringHelper::consumeQuotedChar($css, $index, $quote)) {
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

                $end    += 2;
                $comment = substr($css, $index, $end - $index);

                if (str_starts_with($comment, '/*!')) {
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

        return implode('', $parts);
    }

    private function compactCss(string $css): string
    {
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

            if ($char === '/' && ($css[$i + 1] ?? '') === '*') {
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

            if ($char === '@' && $parenDepth === 0) {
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

                $queryValue = $query !== null && $lastOutputChar === ':';
                $needsSpace = ! $tightQuery
                    && $lastOutputChar !== ''
                    && ! $this->isTightPunctuation($lastOutputChar)
                    && ! $this->isTightPunctuation($char)
                    && ! $this->shouldSkipSpace($lastOutputChar, $char, $parenDepth);

                if ($queryValue || $needsSpace) {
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

            if ($char === '{' && $parenDepth === 0) {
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
    ): bool {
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
}
