<?php

declare(strict_types=1);

namespace Bugo\SCSS\Services;

use Bugo\SCSS\Lexer\Tokenizer;
use Bugo\SCSS\Lexer\TokenType;
use Bugo\SCSS\Output\ValueInspector;
use Bugo\SCSS\Parser\ParseOptions;
use Bugo\SCSS\Parser\Support\StringEscapeDecoder;
use Bugo\SCSS\Values\SassString;

use function dechex;
use function ord;
use function rtrim;
use function str_contains;
use function strlen;
use function strpos;
use function substr;

final readonly class MetaEscapeDeprecation
{
    private Tokenizer $tokenizer;

    private ValueInspector $inspector;

    public function __construct()
    {
        $this->tokenizer = new Tokenizer();
        $this->inspector = new ValueInspector();
    }

    public function warning(SassString $value, ?string $function = null): ?string
    {
        $text      = $value->value;
        $canonical = $this->canonicalIdentifier($text);
        $subject   = $function === null ? 'Function calls' : $function . '()';

        if ($value->quoted) {
            if ($canonical !== null && ! str_contains($text, '\\')) {
                return null;
            }

            $kind = $function === null ? 'an argument name' : 'an identifier';

            return '[meta-escape] ' . $subject . ' will interpret the quoted string '
                . $this->inspector->inspect($value) . ' as the semantic value of ' . $kind
                . ' in Dart Sass 3.0.0. Use an unquoted string in canonical form.';
        }

        if ($canonical === $text) {
            return null;
        }

        if ($canonical === null) {
            return '[meta-escape] ' . $subject . ' will reject the unquoted string `'
                . $text . "` in Dart Sass 3.0.0 because it isn't a valid CSS identifier.";
        }

        return '[meta-escape] ' . $subject . ' will interpret the unquoted string `'
            . $text . '` with escapes resolved in Dart Sass 3.0.0. Use `' . $canonical
            . '` in canonical form.';
    }

    private function canonicalIdentifier(string $text): ?string
    {
        $first   = $text[0] ?? '';
        $initial = $first === '-' ? ($text[1] ?? '') : $first;

        if ($initial === '' || ($initial >= '0' && $initial <= '9')) {
            return null;
        }

        // A prefix makes the lexer read identifier characters without Sass token shortcuts.
        $source = Tokenizer::normalizeLineEndings('x' . $text);
        $tokens = $this->tokenizer->tokenize(
            $source,
            new ParseOptions(trackSourceLocations: false),
        );
        $token  = $tokens[0];

        if ($token->type !== TokenType::IDENTIFIER || $token->end !== strlen($source)) {
            return null;
        }

        // A literal newline cannot be consumed by a simple CSS escape.
        $offset = 0;
        while (($newline = strpos($source, "\n", $offset)) !== false) {
            $firstSlash = $newline;
            while ($source[$firstSlash - 1] === '\\') {
                $firstSlash--;
            }

            if (($newline - $firstSlash) % 2 === 1) {
                return null;
            }

            $offset = $newline + 1;
        }

        $canonical = substr($token->value, 1);
        if ($canonical === '-') {
            return '\\2d ';
        }

        $start = $canonical[0] === '-' ? 1 : 0;
        $char  = $canonical[$start];

        if ($char >= '0' && $char <= '9') {
            return substr($canonical, 0, $start) . '\\' . dechex(ord($char)) . ' '
                . substr($canonical, $start + 1);
        }

        $withoutTrailingSlashes = rtrim($canonical, '\\');
        if ((strlen($canonical) - strlen($withoutTrailingSlashes)) % 2 === 1) {
            return substr($canonical, 0, -1) . StringEscapeDecoder::codePointToUtf8(0xFFFD);
        }

        return $canonical;
    }
}
