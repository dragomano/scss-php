<?php

declare(strict_types=1);

namespace Bugo\SCSS\Lexer;

use Bugo\SCSS\Parser\ParseOptions;
use Bugo\SCSS\Parser\Support\StringEscapeDecoder;
use Bugo\SCSS\Parser\Syntax;

use function array_map;
use function chr;
use function count;
use function ctype_alnum;
use function ctype_alpha;
use function ctype_digit;
use function ctype_space;
use function ctype_xdigit;
use function dechex;
use function hexdec;
use function in_array;
use function min;
use function ord;
use function str_replace;
use function str_split;
use function strcspn;
use function strlen;
use function strpos;
use function strrpos;
use function strspn;
use function strtolower;
use function substr;
use function substr_count;

final class Tokenizer
{
    private const IDENTIFIER_ASCII_CHARS = 'abcdefghijklmnopqrstuvwxyzABCDEFGHIJKLMNOPQRSTUVWXYZ0123456789_-';

    private string $source = '';

    private int $length = 0;

    private int $position = 0;

    private int $line = 1;

    private int $column = 1;

    private bool $trackPositions = true;

    private bool $plainCss = false;

    public static function normalizeLineEndings(string $source): string
    {
        return str_replace(
            ["\r\n", "\r"],
            "\n",
            $source,
        );
    }

    /**
     * @return array<int, Token>
     */
    public function tokenize(string $source, ParseOptions $options = new ParseOptions()): array
    {
        $this->trackPositions = $options->trackSourceLocations;
        $this->plainCss       = $options->syntax === Syntax::CSS;

        $this->source   = self::normalizeLineEndings($source);
        $this->length   = strlen($this->source);
        $this->position = 0;
        $this->line     = 1;
        $this->column   = 1;

        $tokens    = [];
        $lastToken = null;

        while ($this->position < $this->length) {
            $token = $this->nextToken($lastToken);

            if ($token !== null) {
                $tokens[]  = $token;
                $lastToken = $token;
            }
        }

        $tokens[] = new Token(TokenType::EOF, '', $this->line, $this->column, $this->position);

        $this->source = '';
        $this->length = 0;

        return $tokens;
    }

    private function nextToken(?Token $lastToken = null): ?Token
    {
        $char = $this->source[$this->position];

        if ($char <= ' ') {
            if (
                $char === ' '
                || $char === "\t"
                || $char === "\n"
                || $char === "\r"
                || $char === "\f"
                || $char === "\v"
            ) {
                return $this->tokenizeWhitespace();
            }
        }

        if ($char === '/') {
            $next = $this->peekChar();

            if (! $this->plainCss && $next === '/' && $this->isSingleLineCommentStart()) {
                return $this->tokenizeSingleLineComment();
            }

            if (! $this->plainCss && $next === '*' && $this->isMultiLineCommentStart()) {
                return $this->tokenizeMultiLineComment();
            }

            return $this->makeToken(TokenType::SLASH, '/', 1);
        }

        if ($char === ':') {
            return $this->tokenizeOptionalDoubleCharOperator(
                ':',
                TokenType::DOUBLE_COLON,
                TokenType::COLON,
            );
        }

        if ($this->isDigit($char)) {
            return $this->tokenizeNumber();
        }

        if ($char >= 'a' && $char <= 'z') {
            if ($char !== 'u') {
                return $this->tokenizeIdentifier($lastToken);
            }
        } elseif ($char >= 'A' && $char <= 'Z') {
            if ($char !== 'U') {
                return $this->tokenizeIdentifier($lastToken);
            }
        }

        $singleCharToken = $this->singleCharToken($char);

        if ($singleCharToken !== null) {
            return $singleCharToken;
        }

        if ($char === '#') {
            return $this->tokenizeHashOrColor();
        }

        if ($char === 'U' || $char === 'u') {
            if (
                $this->peekChar() === '+'
                && $this->isUnicodeRangePartChar($this->peekChar(2))
            ) {
                return $this->tokenizeUnicodeRange();
            }
        }

        if ($char === '.') {
            return $this->tokenizeNumberOrSingleChar();
        }

        if ($char === '=') {
            return $this->tokenizeOptionalDoubleCharOperator(
                '=',
                TokenType::EQUALS,
                TokenType::ASSIGN,
            );
        }

        if ($char === '!') {
            return $this->tokenizeOptionalDoubleCharOperator(
                '=',
                TokenType::NOT_EQUALS,
                TokenType::EXCLAMATION,
            );
        }

        if ($char === '<') {
            return $this->tokenizeOptionalDoubleCharOperator(
                '=',
                TokenType::LESS_THAN_EQUALS,
                TokenType::LESS_THAN,
            );
        }

        if ($char === '>') {
            return $this->tokenizeOptionalDoubleCharOperator(
                '=',
                TokenType::GREATER_THAN_EQUALS,
                TokenType::GREATER_THAN,
            );
        }

        if ($char === '+') {
            if ($this->isDigit($this->peekChar()) && $this->isUnarySignPosition()) {
                return $this->tokenizeNumber();
            }

            return $this->makeToken(TokenType::PLUS, '+', 1);
        }

        if ($char === '-') {
            $next = $this->peekChar();

            if ($next === '-') {
                return $this->tokenizeCssVariable();
            }

            $shouldTokenizeAsNumber = ($next !== '' && ($this->isDigit($next) || $next === '.'))
                && (
                    $lastToken === null
                    || $lastToken->type === TokenType::WHITESPACE
                    || $lastToken->type === TokenType::LPAREN
                    || $lastToken->type === TokenType::COMMA
                );

            if ($shouldTokenizeAsNumber) {
                return $this->tokenizeNumber();
            }

            if ($next !== '' && ($this->isAlpha($next) || $next === '_' || $next === '\\')) {
                return $this->tokenizeIdentifier($lastToken);
            }

            return $this->makeToken(TokenType::MINUS, '-', 1);
        }

        if ($char === '"' || $char === "'") {
            return $this->tokenizeString();
        }

        if (ctype_alpha($char) || $char === '_' || $char >= "\x80") {
            return $this->tokenizeIdentifier($lastToken);
        }

        if ($char === '\\') {
            return $this->tokenizeIdentifier($lastToken);
        }

        if ($char === '?') {
            return $this->makeToken(TokenType::IDENTIFIER, '?', 1);
        }

        $this->advance();

        return null;
    }

    private function tokenizeWhitespace(): Token
    {
        $line   = $this->line;
        $column = $this->column;
        $start  = $this->position;

        // strspn finds the byte length of the whitespace span in one C-level call
        $len = strspn($this->source, " \t\n\r\f\v", $this->position);

        $this->advance($len);

        return new Token(
            TokenType::WHITESPACE,
            substr(
                $this->source,
                $start,
                $len,
            ),
            $line,
            $column,
            $start,
            end: $this->position,
        );
    }

    private function tokenizeSingleLineComment(): Token
    {
        $line   = $this->line;
        $column = $this->column;
        $start  = $this->position;

        $this->advance(2); // skip //

        $end = strpos($this->source, "\n", $this->position);
        if ($end === false) {
            $end = $this->length;
        }

        $len   = $end - $this->position;
        $value = substr($this->source, $this->position, $len);

        // Single-line comment content never contains newlines
        $this->column  += $len;
        $this->position = $end;

        return new Token(
            TokenType::COMMENT_SILENT,
            $value,
            $line,
            $column,
            $start,
            end: $this->position,
        );
    }

    private function tokenizeMultiLineComment(): Token
    {
        $line   = $this->line;
        $column = $this->column;
        $start  = $this->position;

        $this->advance(2); // skip /*

        $isPreserved = false;

        if ($this->position < $this->length && $this->source[$this->position] === '!') {
            $isPreserved = true;

            $this->advance();
        }

        $end = strpos($this->source, '*/', $this->position);
        if ($end === false) {
            $value = substr($this->source, $this->position);

            $this->advance($this->length - $this->position);
        } else {
            $value = substr($this->source, $this->position, $end - $this->position);

            $this->advance($end - $this->position + 2);
        }

        $type = $isPreserved ? TokenType::COMMENT_PRESERVED : TokenType::COMMENT_LOUD;

        return new Token(
            $type,
            str_replace(
                ["\r\n", "\r", "\f"],
                "\n",
                $value,
            ),
            $line,
            $column,
            $start,
            end: $this->position,
        );
    }

    private function tokenizeHashOrColor(): Token
    {
        $line       = $this->line;
        $column     = $this->column;
        $tokenStart = $this->position;

        $this->advance(); // skip #

        $start = $this->position;

        // Try hex chars first
        while ($this->position < $this->length && $this->isHexDigit(
            $this->source[$this->position],
        )) {
            $this->position++;
        }

        if ($this->position > $start) {
            while ($this->position < $this->length) {
                $c = $this->source[$this->position];

                if ($c === '\\') {
                    $value = substr($this->source, $start, $this->position - $start);

                    $this->column += strlen($value);

                    while ($this->position < $this->length) {
                        $char = $this->source[$this->position];

                        if ($char === '\\') {
                            $value .= $this->tokenizeIdentifierEscape(false);

                            continue;
                        }

                        if (! $this->isAlnum($char) && $char !== '_' && $char !== '-') {
                            break;
                        }

                        $value .= $char;

                        $this->position++;
                        $this->column++;
                    }

                    return new Token(
                        TokenType::HASH,
                        $value,
                        $line,
                        $column,
                        $tokenStart,
                        end: $this->position,
                    );
                }

                if (! $this->isAlnum($c) && $c !== '_' && $c !== '-') {
                    break;
                }

                $this->position++;
            }
        }

        if ($this->position > $start) {
            $count = $this->position - $start;

            $this->column += $count;

            return new Token(
                TokenType::HASH,
                substr(
                    $this->source,
                    $start,
                    $count,
                ),
                $line,
                $column,
                $tokenStart,
                end: $this->position,
            );
        }

        // Fall back to alnum/underscore/hyphen (e.g. #foo, #my-id)
        while ($this->position < $this->length) {
            $c = $this->source[$this->position];

            if (! $this->isAlnum($c) && $c !== '_' && $c !== '-') {
                break;
            }

            $this->position++;
        }

        $count = $this->position - $start;

        $this->column += $count;

        return new Token(
            TokenType::HASH,
            substr(
                $this->source,
                $start,
                $count,
            ),
            $line,
            $column,
            $tokenStart,
            end: $this->position,
        );
    }

    private function tokenizeUnicodeRange(): Token
    {
        $line   = $this->line;
        $column = $this->column;
        $start  = $this->position;
        $value  = $this->source[$this->position];

        $this->advance();

        $value .= '+';

        $this->advance();

        $sawWildcard = false;

        while ($this->position < $this->length) {
            $char = $this->source[$this->position];

            if ($char === '?') {
                $sawWildcard = true;
            } elseif ($sawWildcard || ! $this->isUnicodeRangePartChar($char)) {
                break;
            }

            $value .= $char;

            $this->advance();
        }

        if (
            $sawWildcard
            && ($this->source[$this->position] ?? '') === '-'
            && $this->isDigit($this->peekChar())
        ) {
            $value .= '-';

            $this->advance();

            while ($this->position < $this->length && $this->isDigit(
                $this->source[$this->position],
            )) {
                $value .= $this->source[$this->position];

                $this->advance();
            }
        }

        if ($sawWildcard && (
            $this->isAlpha($this->source[$this->position] ?? '')
            || (($this->source[$this->position] ?? '') === '-' && $this->isAlpha(
                $this->peekChar(),
            ))
        )) {
            $value .= ' ';
        }

        return new Token(
            TokenType::IDENTIFIER,
            $value,
            $line,
            $column,
            $start,
            end: $this->position,
        );
    }

    private function tokenizeString(): Token
    {
        $line   = $this->line;
        $column = $this->column;
        $start  = $this->position;
        $quote  = $this->source[$this->position];
        $mask   = '\\' . $quote . '#';

        $this->advance();

        $rawStart = $this->position;
        $rawEnd   = null;
        $value    = '';

        while ($this->position < $this->length) {
            $safe = strcspn($this->source, $mask, $this->position);

            if ($safe > 0) {
                $value .= substr($this->source, $this->position, $safe);

                $this->advance($safe);
            }

            if ($this->position >= $this->length) {
                break;
            }

            $char = $this->source[$this->position];

            if ($char === '#') {
                if ($this->peekChar() === '{') {
                    $value .= $this->readRawInterpolation();
                } else {
                    $value .= '#';

                    $this->advance();
                }

                continue;
            }

            if ($char === '\\') {
                $escapeResult = $this->parseEscapeSequence();

                if ($escapeResult === '\\') {
                    $value .= '\\';

                    continue;
                }

                if ($escapeResult[0] === '\\') {
                    $escapedChar = $escapeResult[1];

                    // Line continuation: a backslash before a newline produces nothing
                    if ($escapedChar === "\n") {
                        continue;
                    }

                    // `\#{` protects the hash from starting an interpolation
                    $value .= $escapedChar === '#' && $this->peekChar(0) === '{'
                        ? StringEscapeDecoder::PROTECTED_HASH
                        : $escapedChar;

                    continue;
                }

                $value .= StringEscapeDecoder::hexToUtf8($escapeResult);

                continue;
            }

            if ($char === $quote) {
                $rawEnd = $this->position;

                $this->advance();

                break;
            }
        }

        $rawValue = substr($this->source, $rawStart, ($rawEnd ?? $this->length) - $rawStart);

        return new Token(
            TokenType::STRING,
            $value,
            $line,
            $column,
            $start,
            $rawValue,
            end: $this->position,
        );
    }

    private function readRawInterpolation(): string
    {
        $start = $this->position;

        $this->advance(2); // skip "#{"

        $depth = 1;

        while ($this->position < $this->length && $depth > 0) {
            $char = $this->source[$this->position];

            if ($char === '/' && $this->peekChar() === '*') {
                $commentEnd = strpos($this->source, '*/', $this->position + 2);

                $this->advance($commentEnd === false
                    ? $this->length - $this->position
                    : $commentEnd - $this->position + 2);

                continue;
            }

            if ($char === '"' || $char === "'") {
                $this->skipQuotedChunk($char);

                continue;
            }

            if ($char === '\\' && $this->position + 1 < $this->length) {
                $this->advance(2);

                continue;
            }

            if ($char === '#') {
                if ($this->peekChar() === '{') {
                    $depth++;

                    $this->advance(2);

                    continue;
                }

                $this->advance();

                continue;
            }

            if ($char === '{') {
                $depth++;
            } elseif ($char === '}') {
                $depth--;
            }

            $this->advance();
        }

        return substr($this->source, $start, $this->position - $start);
    }

    private function skipQuotedChunk(string $quote): void
    {
        $this->advance();

        while ($this->position < $this->length) {
            $char = $this->source[$this->position];

            if ($char === '\\' && $this->position + 1 < $this->length) {
                $this->advance(2);

                continue;
            }

            if ($char === '#') {
                if ($this->peekChar() === '{') {
                    $this->readRawInterpolation();

                    continue;
                }

                $this->advance();

                continue;
            }

            $isClosing = $char === $quote;

            $this->advance();

            if ($isClosing) {
                return;
            }
        }
    }

    private function tokenizeNumber(): Token
    {
        $line   = $this->line;
        $column = $this->column;
        $start  = $this->position;

        // Optional sign
        if ($this->position < $this->length) {
            $c = $this->source[$this->position];

            if ($c === '-' || $c === '+') {
                $this->position++;
            }
        }

        // Integer part
        while (
            $this->position < $this->length
            && $this->isDigit($this->source[$this->position])
        ) {
            $this->position++;
        }

        if (
            $this->position < $this->length
            && $this->source[$this->position] === '.'
            && $this->position + 1 < $this->length
            && $this->isDigit($this->source[$this->position + 1])
        ) {
            $this->position++;

            while (
                $this->position < $this->length
                && $this->isDigit($this->source[$this->position])
            ) {
                $this->position++;
            }
        }

        // Exponent
        if ($this->isExponentStart()) {
            $this->position++; // e/E

            if ($this->position < $this->length) {
                $c = $this->source[$this->position];

                if ($c === '+' || $c === '-') {
                    $this->position++;
                }
            }

            while (
                $this->position < $this->length
                && $this->isDigit($this->source[$this->position])
            ) {
                $this->position++;
            }
        }

        if ($this->position < $this->length && $this->source[$this->position] === '%') {
            $this->position++;
        } else {
            $hasUnitChars = false;

            while ($this->position < $this->length) {
                $char = $this->source[$this->position];

                if ($char === '\\') {
                    $this->position = $this->scanEscapeEnd();

                    $hasUnitChars = true;

                    continue;
                }

                if ($this->isAlnum($char) || $char === '_') {
                    $this->position++;

                    $hasUnitChars = true;

                    continue;
                }

                if ($char !== '-') {
                    break;
                }

                $next = $this->position + 1 < $this->length
                    ? $this->source[$this->position + 1]
                    : null;

                if ($next === null || $this->isDigit($next)) {
                    break;
                }

                if (
                    $next === '.'
                    && $this->position + 2 < $this->length
                    && $this->isDigit($this->source[$this->position + 2])
                ) {
                    break;
                }

                if (
                    ! $hasUnitChars
                    && (
                        $next === '-'
                        || ! $this->isNameStartCodePoint($next)
                    )
                ) {
                    break;
                }

                $this->position++;

                $hasUnitChars = true;
            }
        }

        $count = $this->position - $start;

        $this->column += $count;

        return new Token(
            TokenType::NUMBER,
            substr(
                $this->source,
                $start,
                $count,
            ),
            $line,
            $column,
            $start,
            end: $this->position,
        );
    }

    private function isExponentStart(): bool
    {
        if ($this->position >= $this->length) {
            return false;
        }

        $char = $this->source[$this->position];

        if ($char !== 'e' && $char !== 'E') {
            return false;
        }

        if ($this->position + 1 >= $this->length) {
            return false;
        }

        $next = $this->source[$this->position + 1];

        if ($this->isDigit($next)) {
            return true;
        }

        if (
            ($next === '+'
                || $next === '-')
            && $this->position + 2 < $this->length
            && $this->isDigit($this->source[$this->position + 2])
        ) {
            return true;
        }

        return false;
    }

    private function scanEscapeEnd(): int
    {
        if ($this->position + 1 >= $this->length) {
            return $this->position + 1;
        }

        $after = $this->source[$this->position + 1];

        if ($this->isHexDigit($after)) {
            $end       = $this->position + 1;
            $hexLength = 0;

            while (
                $end < $this->length
                && $hexLength < 6
                && $this->isHexDigit($this->source[$end])
            ) {
                $end++;
                $hexLength++;
            }

            if ($end < $this->length && $this->isSpace($this->source[$end])) {
                $end++;
            }

            return $end;
        }

        return $this->position + 1 + $this->utf8SequenceWidthAt($this->position + 1);
    }

    private function isNameStartCodePoint(string $char): bool
    {
        if ($char >= "\x80") {
            return true;
        }

        return ctype_alpha($char) || $char === '_' || $char === '-';
    }

    private function isDigit(string $char): bool
    {
        return $char !== '' && $char < "\x80" && ctype_digit($char);
    }

    private function isAlpha(string $char): bool
    {
        return $char !== '' && $char < "\x80" && ctype_alpha($char);
    }

    private function isAlnum(string $char): bool
    {
        return $char !== '' && $char < "\x80" && ctype_alnum($char);
    }

    private function isSpace(string $char): bool
    {
        return $char !== '' && $char < "\x80" && ctype_space($char);
    }

    private function isHexDigit(string $char): bool
    {
        return $char !== '' && $char < "\x80" && ctype_xdigit($char);
    }

    private function utf8SequenceWidthAt(int $position): int
    {
        $byte = ord($this->source[$position]);

        $width = match (true) {
            $byte >= 0xF0 => 4,
            $byte >= 0xE0 => 3,
            $byte >= 0xC2 => 2,
            default       => 1,
        };

        return min($width, $this->length - $position);
    }

    private function tokenizeIdentifier(?Token $lastToken = null): Token
    {
        $line   = $this->line;
        $column = $this->column;
        $start  = $this->position;
        $value  = '';

        while ($this->position < $this->length) {
            $scanStart = $this->position;

            while ($this->position < $this->length) {
                $this->position += strspn(
                    $this->source,
                    self::IDENTIFIER_ASCII_CHARS,
                    $this->position,
                );

                if (
                    $this->position >= $this->length
                    || $this->source[$this->position] < "\x80"
                ) {
                    break;
                }

                $this->position += $this->utf8SequenceWidth();
            }

            if ($this->position > $scanStart) {
                $count = $this->position - $scanStart;

                $this->column += $count;

                $value .= substr($this->source, $scanStart, $count);
            }

            if ($this->position >= $this->length || $this->source[$this->position] !== '\\') {
                break;
            }

            $isNameStartEscape = $value === ''
                && ($lastToken === null || $lastToken->type !== TokenType::RBRACE);

            $normalizedEscape = $this->tokenizeIdentifierEscape($isNameStartEscape);

            $value .= $normalizedEscape;
        }

        return new Token(
            TokenType::IDENTIFIER,
            $value,
            $line,
            $column,
            $start,
            end: $this->position,
        );
    }

    private function tokenizeIdentifierEscape(bool $isFirst): string
    {
        $escapeResult = $this->parseEscapeSequence();

        if ($escapeResult === '\\') {
            return '\\';
        }

        if ($this->isHexDigit($escapeResult[0] ?? '')) {
            $codePoint = (int) hexdec($escapeResult);

            if ($isFirst && $codePoint === 0) {
                $next = $this->peekChar(0);

                if (
                    ! $this->isNameStartCodePoint($next)
                    && ! $this->isDigit($next)
                    && $next !== '\\'
                    && (
                        $next !== '#'
                        || $this->peekChar() !== '{'
                    )
                ) {
                    return '\0 ';
                }
            }

            if ($isFirst && $codePoint >= 0x30 && $codePoint <= 0x39) {
                return '\\' . strtolower(dechex($codePoint)) . ' ';
            }

            if ($isFirst && $codePoint === 0x2D) {
                return '\\-';
            }

            return $this->normalizeIdentifierEscapedCodePoint($codePoint);
        }

        $codePoint = $this->decodeUtf8CodePoint(substr($escapeResult, 1));

        if ($isFirst && $codePoint === 0x2D) {
            return '\\-';
        }

        return $this->normalizeIdentifierEscapedCodePoint($codePoint);
    }

    private function utf8SequenceWidth(): int
    {
        $byte = ord($this->source[$this->position]);

        $width = match (true) {
            $byte >= 0xF0 => 4,
            $byte >= 0xE0 => 3,
            $byte >= 0xC2 => 2,
            default       => 1,
        };

        return min($width, $this->length - $this->position);
    }

    private function parseEscapeSequence(): string
    {
        $this->advance();

        if ($this->position >= $this->length) {
            return '\\';
        }

        if ($this->isHexDigit($this->source[$this->position])) {
            $hex = '';

            while (
                $this->position < $this->length
                && strlen($hex) < 6
                && $this->isHexDigit($this->source[$this->position])
            ) {
                $hex .= $this->source[$this->position];

                $this->advance();
            }

            if (
                $this->position < $this->length
                && $this->isSpace($this->source[$this->position])
            ) {
                $this->advance();
            }

            return $hex;
        }

        $width       = $this->utf8SequenceWidth();
        $escapedChar = substr($this->source, $this->position, $width);

        $this->advance($width);

        return '\\' . $escapedChar;
    }

    private function decodeUtf8CodePoint(string $value): int
    {
        $bytes = array_map(ord(...), str_split($value));

        return match (count($bytes)) {
            1       => $bytes[0],
            2       => (($bytes[0] & 0x1F) << 6) | ($bytes[1] & 0x3F),
            3       => (($bytes[0] & 0x0F) << 12) | (($bytes[1] & 0x3F) << 6) | ($bytes[2] & 0x3F),
            4       => (($bytes[0] & 0x07) << 18) | (($bytes[1] & 0x3F) << 12) | (($bytes[2] & 0x3F) << 6) | ($bytes[3] & 0x3F),
            default => 0,
        };
    }

    private function normalizeIdentifierEscapedCodePoint(int $codePoint): string
    {
        if ($codePoint === 0 || $codePoint > 0x10FFFF || $this->isIdentifierCodePoint(
            $codePoint,
        )) {
            return StringEscapeDecoder::codePointToUtf8($codePoint);
        }

        if ($this->isPrintableCodePoint($codePoint)) {
            return '\\' . StringEscapeDecoder::codePointToUtf8($codePoint);
        }

        return '\\' . strtolower(dechex($codePoint)) . ' ';
    }

    private function isIdentifierCodePoint(int $codePoint): bool
    {
        if ($codePoint >= 0 && $codePoint <= 0x7F) {
            $char = chr($codePoint);

            return ctype_alnum($char) || $char === '-' || $char === '_';
        }

        return $codePoint <= 0x10FFFF;
    }

    private function isPrintableCodePoint(int $codePoint): bool
    {
        if ($codePoint === 0x09 || $codePoint === 0x0A) {
            return false;
        }

        return $codePoint >= 0x20 && $codePoint <= 0x7E;
    }

    private function tokenizeCssVariable(): Token
    {
        $line   = $this->line;
        $column = $this->column;
        $start  = $this->position;

        while ($this->position < $this->length) {
            $char = $this->source[$this->position];

            if ($char === '\\' && in_array(
                $this->peekChar(),
                ['\\', ':'],
                true,
            )) {
                $this->position += 2;

                continue;
            }

            if (
                $char === ')'
                || $char === '('
                || $char === '['
                || $char === ']'
                || $char === ':'
                || $char === ','
                || $char === ';'
                || $char === '}'
                || $char === '{'
                || $char === '#'
                || $this->isSpace($char)
            ) {
                break;
            }

            $this->position++;
        }

        $count = $this->position - $start;

        $this->column += $count;

        return new Token(
            TokenType::CSS_VARIABLE,
            substr(
                $this->source,
                $start,
                $count,
            ),
            $line,
            $column,
            $start,
            end: $this->position,
        );
    }

    private function makeToken(TokenType $type, string $value, int $length): Token
    {
        $token = new Token(
            $type,
            $value,
            $this->line,
            $this->column,
            $this->position,
            end: $this->position + $length,
        );

        $this->advance($length);

        return $token;
    }

    private function tokenizeOptionalDoubleCharOperator(
        string $nextChar,
        TokenType $doubleType,
        TokenType $singleType,
    ): Token {
        $char = $this->source[$this->position];

        if ($this->peekChar() === $nextChar) {
            return $this->makeToken($doubleType, $char . $nextChar, 2);
        }

        return $this->makeToken($singleType, $char, 1);
    }

    private function tokenizeNumberOrSingleChar(): Token
    {
        if ($this->isDigit($this->peekChar())) {
            return $this->tokenizeNumber();
        }

        $char = $this->source[$this->position];

        return $this->makeToken(TokenType::DOT, $char, 1);
    }

    private function singleCharToken(string $char): ?Token
    {
        return match ($char) {
            '@'     => $this->makeToken(TokenType::AT, '@', 1),
            '$'     => $this->makeToken(TokenType::DOLLAR, '$', 1),
            ';'     => $this->makeToken(TokenType::SEMICOLON, ';', 1),
            ','     => $this->makeToken(TokenType::COMMA, ',', 1),
            '{'     => $this->makeToken(TokenType::LBRACE, '{', 1),
            '}'     => $this->makeToken(TokenType::RBRACE, '}', 1),
            '('     => $this->makeToken(TokenType::LPAREN, '(', 1),
            ')'     => $this->makeToken(TokenType::RPAREN, ')', 1),
            '['     => $this->makeToken(TokenType::LBRACKET, '[', 1),
            ']'     => $this->makeToken(TokenType::RBRACKET, ']', 1),
            '&'     => $this->makeToken(TokenType::AMPERSAND, '&', 1),
            '*'     => $this->makeToken(TokenType::STAR, '*', 1),
            '%'     => $this->makeToken(TokenType::PERCENT, '%', 1),
            '~'     => $this->makeToken(TokenType::TILDE, '~', 1),
            '|'     => $this->makeToken(TokenType::PIPE, '|', 1),
            '^'     => $this->makeToken(TokenType::CARET, '^', 1),
            default => null,
        };
    }

    private function peekChar(int $offset = 1): string
    {
        $position = $this->position + $offset;

        if ($position >= $this->length) {
            return '';
        }

        return $this->source[$position];
    }

    private function advance(int $count = 1): void
    {
        if (! $this->trackPositions) {
            $this->position += $count;

            return;
        }

        if ($count === 1) {
            if ($this->position < $this->length) {
                if ($this->source[$this->position] === "\n") {
                    $this->line++;
                    $this->column = 1;
                } else {
                    $this->column++;
                }

                $this->position++;
            }

            return;
        }

        $end      = min($this->position + $count, $this->length);
        $len      = $end - $this->position;
        $chunk    = substr($this->source, $this->position, $len);
        $newlines = substr_count($chunk, "\n");

        if ($newlines > 0) {
            $this->line += $newlines;

            $lastNl = strrpos($chunk, "\n");

            $this->column = $len - (int) $lastNl;
        } else {
            $this->column += $len;
        }

        $this->position = $end;
    }

    private function isUnarySignPosition(): bool
    {
        $i = $this->position - 1;

        while ($i >= 0) {
            $ch = $this->source[$i];

            if (
                $ch === ' '
                || $ch === "\t"
                || $ch === "\n"
                || $ch === "\r"
                || $ch === "\f"
                || $ch === "\v"
            ) {
                --$i;

                continue;
            }

            if (
                $this->isAlnum($ch)
                || $ch === '_'
                || $ch === ')'
                || $ch === ']'
                || $ch === '%'
                || $ch === '}'
            ) {
                return false;
            }

            return true;
        }

        return true;
    }

    private function isSingleLineCommentStart(): bool
    {
        if ($this->position === 0) {
            return true;
        }

        $prev = $this->source[$this->position - 1];

        if ($prev === '(') {
            return false;
        }

        if ($prev === '}' || $prev === '/' || $prev === '_' || $this->isAlnum($prev)) {
            return false;
        }

        if ($prev !== ':') {
            return true;
        }

        if ($this->position >= 2) {
            $beforeColon = $this->source[$this->position - 2];

            if (
                $this->isAlnum($beforeColon)
                || in_array(
                    $beforeColon,
                    ['}', '"', "'"],
                    true,
                )
            ) {
                return false;
            }
        }

        return true;
    }

    private function isMultiLineCommentStart(): bool
    {
        if ($this->position === 0) {
            return true;
        }

        $prev = $this->source[$this->position - 1];

        if ($prev === '(') {
            return false;
        }

        return true;
    }

    private function isUnicodeRangePartChar(string $char): bool
    {
        return $char === '?' || $char === '-' || $this->isHexDigit($char);
    }
}
