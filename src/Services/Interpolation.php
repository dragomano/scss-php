<?php

declare(strict_types=1);

namespace Bugo\SCSS\Services;

use Bugo\SCSS\Nodes\AstNode;
use Bugo\SCSS\Nodes\ListNode;
use Bugo\SCSS\Nodes\NumberNode;
use Bugo\SCSS\Nodes\StringNode;
use Bugo\SCSS\Output\ValueSerializerInterface;
use Bugo\SCSS\Parser\SourceSpan;
use Bugo\SCSS\Parser\Support\StringEscapeDecoder;
use Bugo\SCSS\Runtime\Environment;
use Bugo\SCSS\Style;
use Bugo\SCSS\Values\SassList;
use Bugo\SCSS\Values\SassNull;
use Bugo\SCSS\Values\SassSlashOperator;
use Bugo\SCSS\Values\SassString;
use Bugo\SCSS\Values\SassValue;
use Bugo\SCSS\Values\SlashList;

use function count;
use function implode;
use function str_contains;
use function strlen;
use function strpos;
use function strspn;
use function substr;
use function trim;

final readonly class Interpolation
{
    public function __construct(
        private CompilerFrontend $parser,
        private AstValueEvaluatorInterface $valueEvaluator,
        private ValueSerializerInterface $valueSerializer,
        private SlashDivisionEvaluator $slashDivision,
        private Style $style,
        private VariableResolver $variables,
    ) {}

    public function interpolateText(
        string $text,
        Environment $env,
        ?AstNode $origin = null,
    ): string {
        if (! str_contains($text, '#{')) {
            return $text;
        }

        $resolved  = $text;
        $maxPasses = 10;
        $source    = $this->parser->sourceFor($origin, $text);

        for ($pass = 0; $pass < $maxPasses; $pass++) {
            $previous = $resolved;
            $resolved = $this->interpolate(
                $resolved,
                $env,
                false,
                $this->parser->locate($resolved, $source),
            );

            if ($resolved === $previous) {
                break;
            }
        }

        return $resolved;
    }

    public function replaceInterpolations(
        string $value,
        Environment $env,
        bool $decoded = false,
        ?AstNode $origin = null,
    ): string {
        return $this->interpolate(
            $value,
            $env,
            $decoded,
            $this->parser->sourceFor($origin, $value),
        );
    }

    private function interpolate(
        string $value,
        Environment $env,
        bool $decoded,
        ?SourceSpan $source,
    ): string {
        if (! $decoded) {
            $value = StringEscapeDecoder::protectHashes($value);
        }

        $source = $this->parser->locate($value, $source);
        $result = '';
        $length = strlen($value);
        $index  = 0;

        while ($index < $length) {
            $pos = strpos($value, '#{', $index);

            if ($pos === false) {
                $result .= substr($value, $index);

                break;
            }

            if ($pos > $index) {
                $result .= substr($value, $index, $pos - $index);
            }

            $start  = $pos + 2;
            $cursor = $start;
            $depth  = 1;

            while ($cursor < $length && $depth > 0) {
                $char = $value[$cursor];

                if ($char === '/' && ($value[$cursor + 1] ?? '') === '*') {
                    $commentEnd = strpos($value, '*/', $cursor + 2);
                    $cursor     = $commentEnd === false ? $length : $commentEnd + 2;

                    continue;
                }

                if ($char === '"' || $char === "'") {
                    $cursor = StringEscapeDecoder::skipQuotedChunk($value, $cursor);

                    continue;
                }

                if ($char === '\\' && $cursor + 1 < $length) {
                    $cursor += 2;

                    continue;
                }

                if ($char === '{') {
                    $depth++;
                } elseif ($char === '}') {
                    $depth--;
                }

                $cursor++;
            }

            if ($depth !== 0) {
                $result .= substr($value, $pos);

                break;
            }

            $expr  = trim(substr($value, $start, $cursor - $start - 1));
            $index = $cursor;

            $result .= $this->resolveInterpolationExpression(
                $expr,
                $env,
                $source?->slice($start, $cursor - $start - 1),
            );
        }

        return $result;
    }

    private function resolveInterpolationExpression(
        string $expr,
        Environment $env,
        ?SourceSpan $source,
    ): string {
        if ($expr === '') {
            return '';
        }

        $source = $this->parser->locate($expr, $source);

        if (str_contains($expr, '#{')) {
            if ($this->isInterpolatedStringTemplate($expr)) {
                return $this->interpolateQuotedTemplate($expr, $env, $source);
            }

            $expr = $this->substituteNestedInterpolationsAsLiterals($expr, $env, $source);
        }

        if ($expr[0] === '$') {
            $name = substr($expr, 1);

            if ($this->isVariableName($name)) {
                $value = $this->variables->resolve($name, $env);

                return $this->formatInterpolationValue($value);
            }
        }

        if ($this->isSingleQuotedString($expr)) {
            return StringEscapeDecoder::decodeLiteral(substr($expr, 1, -1));
        }

        $valueNode = $this->parser->parseIn($expr, $source);

        $isBareAmpersand = $valueNode instanceof StringNode
            && $valueNode->value === '&'
            && ! $valueNode->isSelectorValue;

        if (
            $valueNode instanceof StringNode
            && $valueNode->value === $expr
            && ! $isBareAmpersand
        ) {
            return $expr;
        }

        $evaluated = $this->valueEvaluator->evaluate($valueNode, $env);

        if (
            $valueNode instanceof ListNode
            && count($valueNode->items) === 3
            && SlashList::divisionLeftOperand($valueNode) !== null
            && (
                ! $valueNode->items[0] instanceof NumberNode
                || ! $valueNode->items[2] instanceof NumberNode
            )
        ) {
            $evaluated = $this->slashDivision->applySlashArithmetic($evaluated);
        }

        return $this->formatInterpolationValue($evaluated);
    }

    private function interpolateQuotedTemplate(
        string $expr,
        Environment $env,
        ?SourceSpan $source,
    ): string {
        $length      = strlen($expr);
        $result      = '';
        $staticStart = 1;
        $index       = 1;

        while ($index < $length - 1) {
            if ($expr[$index] === '\\' && $index + 1 < $length) {
                $index += 2;

                continue;
            }

            if ($expr[$index] !== '#' || ($expr[$index + 1] ?? '') !== '{') {
                $index++;

                continue;
            }

            $cursor = $index + 2;
            $depth  = 1;

            while ($cursor < $length && $depth > 0) {
                if ($expr[$cursor] === '{') {
                    $depth++;
                } elseif ($expr[$cursor] === '}') {
                    $depth--;
                }

                $cursor++;
            }

            if ($depth !== 0) {
                break;
            }

            $result .= StringEscapeDecoder::decodeLiteral(substr(
                $expr,
                $staticStart,
                $index - $staticStart,
            ), );

            $start         = $index + 2;
            $lengthOfInner = $cursor - $start - 1;

            $result .= $this->resolveInterpolationExpression(
                trim(substr($expr, $start, $lengthOfInner)),
                $env,
                $source?->slice($start, $lengthOfInner),
            );

            $index       = $cursor;
            $staticStart = $cursor;
        }

        $result .= StringEscapeDecoder::decodeLiteral(substr(
            $expr,
            $staticStart,
            $length - 1 - $staticStart,
        ), );

        return $result;
    }

    private function substituteNestedInterpolationsAsLiterals(
        string $expr,
        Environment $env,
        ?SourceSpan $source,
    ): string {
        $length = strlen($expr);
        $index  = 0;
        $result = '';
        $quote  = '';

        while ($index < $length) {
            $pos = strpos($expr, '#{', $index);

            if ($pos === false) {
                $result .= substr($expr, $index);

                break;
            }

            $result .= substr($expr, $index, $pos - $index);
            $quote   = $this->quoteStateBefore($expr, $index, $pos, $quote);

            $start  = $pos + 2;
            $cursor = $start;
            $depth  = 1;

            while ($cursor < $length && $depth > 0) {
                if ($expr[$cursor] === '{') {
                    $depth++;
                } elseif ($expr[$cursor] === '}') {
                    $depth--;
                }

                $cursor++;
            }

            if ($depth !== 0) {
                $result .= substr($expr, $pos);

                break;
            }

            $inner = trim(substr($expr, $start, $cursor - $start - 1));
            $index = $cursor;

            $resolved = $this->resolveInterpolationExpression(
                $inner,
                $env,
                $source?->slice($start, $cursor - $start - 1),
            );

            $result .= $quote !== ''
                ? $resolved
                : '"' . StringEscapeDecoder::encodeQuotedContent($resolved, '"') . '"';
        }

        return $result;
    }

    private function quoteStateBefore(
        string $expr,
        int $from,
        int $until,
        string $initial,
    ): string {
        $quote = $initial;
        $index = $from;

        while ($index < $until) {
            $char = $expr[$index];

            if ($char === '\\') {
                $index += 2;

                continue;
            }

            if ($quote === '') {
                if ($char === '"' || $char === "'") {
                    $quote = $char;
                }
            } elseif ($char === $quote) {
                $quote = '';
            }

            $index++;
        }

        return $quote;
    }

    private function isInterpolatedStringTemplate(string $expr): bool
    {
        $length = strlen($expr);
        $quote  = $expr[0];

        if (($quote !== '"' && $quote !== "'") || $expr[$length - 1] !== $quote) {
            return false;
        }

        $index = 1;

        while ($index < $length - 1) {
            $char = $expr[$index];

            if ($char === '\\') {
                $index += 2;

                continue;
            }

            if ($char === '#' && ($expr[$index + 1] ?? '') === '{') {
                $depth  = 1;
                $index += 2;

                while ($index < $length && $depth > 0) {
                    if ($expr[$index] === '{') {
                        $depth++;
                    } elseif ($expr[$index] === '}') {
                        $depth--;
                    }

                    $index++;
                }

                continue;
            }

            if ($char === $quote) {
                return false;
            }

            $index++;
        }

        return true;
    }

    private function isSingleQuotedString(string $expr): bool
    {
        $length = strlen($expr);

        if ($length < 2) {
            return false;
        }

        $quote = $expr[0];

        if ($quote !== '"' && $quote !== "'") {
            return false;
        }

        if ($expr[$length - 1] !== $quote) {
            return false;
        }

        for ($i = 1; $i < $length - 1; $i++) {
            $char = $expr[$i];

            if ($char === '\\') {
                $i++;

                continue;
            }

            if ($char === $quote) {
                return false;
            }
        }

        return true;
    }

    private function formatInterpolationValue(SassValue $value): string
    {
        if ($value instanceof SassString) {
            return $value->value;
        }

        if ($value instanceof SassList) {
            $parts = [];
            $kept  = [];

            foreach ($value->items as $item) {
                if ($item instanceof SassNull) {
                    continue;
                }

                $kept[]  = $item;
                $parts[] = $item instanceof SassString
                    ? StringEscapeDecoder::encodeUnquotedContent($item->value)
                    : $this->formatInterpolationValue($item);
            }

            $separator = match ($value->separator) {
                'comma' => ', ',
                'slash' => ' / ',
                default => ' ',
            };

            $formatted = $separator === ' '
                ? $this->joinInterpolationParts($kept, $parts)
                : implode($separator, $parts);

            if ($value->bracketed) {
                return '[' . $formatted . ']';
            }

            return $formatted;
        }

        return $value instanceof SassNull
            ? ''
            : $this->valueSerializer->serialize($value, $this->style);
    }

    /**
     * @param array<int, SassValue> $items
     * @param list<string> $parts
     */
    private function joinInterpolationParts(array $items, array $parts): string
    {
        $formatted = '';
        $previous  = null;

        foreach ($parts as $index => $part) {
            $current = $items[$index] ?? null;

            if (
                $previous !== null
                && ! $this->isPreservedSlashDivision($previous)
                && ! $this->isPreservedSlashDivision($current)
            ) {
                $formatted .= ' ';
            }

            $formatted .= $part;
            $previous   = $current;
        }

        return $formatted;
    }

    private function isPreservedSlashDivision(?SassValue $node): bool
    {
        return $node instanceof SassSlashOperator;
    }

    private function isVariableName(string $name): bool
    {
        return $name !== '' && strspn(
            $name,
            'abcdefghijklmnopqrstuvwxyzABCDEFGHIJKLMNOPQRSTUVWXYZ0123456789_-.',
        ) === strlen($name);
    }
}
