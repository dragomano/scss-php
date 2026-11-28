<?php

declare(strict_types=1);

use Bugo\SCSS\Lexer\Tokenizer;
use Bugo\SCSS\Lexer\TokenType;
use Bugo\SCSS\Nodes\SourcePosition;
use Bugo\SCSS\Parser\ParseOptions;

describe('Tokenizer', function () {
    beforeEach(function () {
        $this->tokenizer = new Tokenizer();
    });

    it('tokenizes an empty string to EOF only', function () {
        $tokens = $this->tokenizer->tokenize('');

        expect($tokens)->toHaveCount(1)
            ->and($tokens[0]->type)->toBe(TokenType::EOF);
    });

    it('preserves normalized byte boundaries and layout when remapping a token', function () {
        [$string, $newline, $identifier, $eof] = $this->tokenizer->tokenize("\"\\41\"\r\nx");

        $position = new SourcePosition(4, 11);
        $remapped = $string->withSourcePosition($position);
        $movedAgain = $remapped->withSourcePosition(new SourcePosition(5, 12));

        expect($string->value)->toBe('A')
            ->and([$string->start, $string->end])->toBe([0, 5])
            ->and([$newline->start, $newline->end])->toBe([5, 6])
            ->and([$identifier->start, $identifier->end])->toBe([6, 7])
            ->and([$eof->start, $eof->end])->toBe([7, 7])
            ->and([$string->line, $string->column])->toBe([1, 1])
            ->and([$remapped->line, $remapped->column])->toBe([4, 11])
            ->and([$remapped->start, $remapped->end])->toBe([0, 5])
            ->and($remapped->withSourcePosition($position))->toBe($remapped)
            ->and($movedAgain->layoutPositionFor(5, 12))->toEqual(new SourcePosition(1, 1));
    });

    it('tokenizes identifier', function () {
        $tokens = $this->tokenizer->tokenize('foo');

        $types = array_column($tokens, 'type');
        expect($types[0])->toBe(TokenType::IDENTIFIER)
            ->and($tokens[0]->value)->toBe('foo');
    });

    it('keeps non-ASCII letters inside identifiers', function () {
        $tokens = $this->tokenizer->tokenize('aéb');

        expect($tokens[0]->type)->toBe(TokenType::IDENTIFIER)
            ->and($tokens[0]->value)->toBe('aéb');
    });

    it('keeps multi-byte sequences from different planes inside identifiers', function () {
        $tokens = $this->tokenizer->tokenize('icon-🎉-日本');

        expect($tokens[0]->type)->toBe(TokenType::IDENTIFIER)
            ->and($tokens[0]->value)->toBe('icon-🎉-日本');
    });

    it('tokenizes number with unit', function () {
        $tokens = $this->tokenizer->tokenize('42px');

        expect($tokens[0]->type)->toBe(TokenType::NUMBER)
            ->and($tokens[0]->value)->toBe('42px');
    });

    it('keeps a trailing minus separate from the number unit', function () {
        $tokens = $this->tokenizer->tokenize('12px-');

        expect(array_column($tokens, 'type'))->toBe(
            [TokenType::NUMBER, TokenType::MINUS, TokenType::EOF],
        )
            ->and($tokens[0]->value)->toBe('12px')
            ->and($tokens[1]->value)->toBe('-');
    });

    it('tokenizes float number', function () {
        $tokens = $this->tokenizer->tokenize('3.14');

        expect($tokens[0]->type)->toBe(TokenType::NUMBER)
            ->and($tokens[0]->value)->toBe('3.14');
    });

    it('tokenizes colon', function () {
        $tokens = $this->tokenizer->tokenize(':');

        expect($tokens[0]->type)->toBe(TokenType::COLON);
    });

    it('tokenizes double colon', function () {
        $tokens = $this->tokenizer->tokenize('::');

        expect($tokens[0]->type)->toBe(TokenType::DOUBLE_COLON)
            ->and($tokens[0]->value)->toBe('::');
    });

    it('tokenizes at-sign', function () {
        $tokens = $this->tokenizer->tokenize('@');

        expect($tokens[0]->type)->toBe(TokenType::AT);
    });

    it('tokenizes dollar sign', function () {
        $tokens = $this->tokenizer->tokenize('$');

        expect($tokens[0]->type)->toBe(TokenType::DOLLAR);
    });

    it('tokenizes braces', function () {
        $tokens = $this->tokenizer->tokenize('{}');

        expect($tokens[0]->type)->toBe(TokenType::LBRACE)
            ->and($tokens[1]->type)->toBe(TokenType::RBRACE);
    });

    it('tokenizes single-line comment', function () {
        $tokens = $this->tokenizer->tokenize('// this is a comment');

        $found = array_filter($tokens, fn($t) => $t->type === TokenType::COMMENT_SILENT);
        expect(count($found))->toBeGreaterThan(0);
    });

    it('tokenizes multi-line comment', function () {
        $tokens = $this->tokenizer->tokenize('/* comment */');

        $found = array_filter($tokens, fn($t) => $t->type === TokenType::COMMENT_LOUD);
        expect(count($found))->toBeGreaterThan(0);
    });

    it('tokenizes preserved comment', function () {
        $tokens = $this->tokenizer->tokenize('/*! preserved */');

        $found = array_filter($tokens, fn($t) => $t->type === TokenType::COMMENT_PRESERVED);
        expect(count($found))->toBeGreaterThan(0);
    });

    it('consumes an unterminated interpolation comment through EOF', function () {
        $tokens = $this->tokenizer->tokenize('"#{/* open');

        expect(array_column($tokens, 'type'))->toBe([TokenType::STRING, TokenType::EOF])
            ->and($tokens[0]->value)->toBe('#{/* open')
            ->and($tokens[0]->end)->toBe($tokens[1]->start);
    });

    it('tokenizes quoted string', function () {
        $tokens = $this->tokenizer->tokenize('"hello"');

        expect($tokens[0]->type)->toBe(TokenType::STRING)
            ->and($tokens[0]->value)->toBe('hello');
    });

    it('tokenizes hex color', function () {
        $tokens = $this->tokenizer->tokenize('#ff0000');

        expect($tokens[0]->type)->toBe(TokenType::HASH)
            ->and($tokens[0]->value)->toBe('ff0000');
    });

    it('tokenizes whitespace', function () {
        $tokens = $this->tokenizer->tokenize('a b');

        expect($tokens[1]->type)->toBe(TokenType::WHITESPACE);
    });

    it('tokenizes CSS variable', function () {
        $tokens = $this->tokenizer->tokenize('--my-var');

        expect($tokens[0]->type)->toBe(TokenType::CSS_VARIABLE)
            ->and($tokens[0]->value)->toBe('--my-var');
    });

    it('tokenizes comparison operators', function () {
        $eqTokens = $this->tokenizer->tokenize('==');
        expect($eqTokens[0]->type)->toBe(TokenType::EQUALS);

        $neqTokens = $this->tokenizer->tokenize('!=');
        expect($neqTokens[0]->type)->toBe(TokenType::NOT_EQUALS);

        $lteTokens = $this->tokenizer->tokenize('<=');
        expect($lteTokens[0]->type)->toBe(TokenType::LESS_THAN_EQUALS);

        $gteTokens = $this->tokenizer->tokenize('>=');
        expect($gteTokens[0]->type)->toBe(TokenType::GREATER_THAN_EQUALS);
    });

    it('records line and column positions', function () {
        $tokens = $this->tokenizer->tokenize("foo\nbar");

        // 'bar' should be on line 2
        $barToken = array_values(
            array_filter($tokens, fn($t) => $t->value === 'bar'),
        )[0] ?? null;
        expect($barToken)->not->toBeNull()
            ->and($barToken->line)->toBe(2);
    });

    it(
        'skips unknown characters and handles unclosed comments or strings with trailing escapes',
        function () {
            $unknown = $this->tokenizer->tokenize('`');
            $comment = $this->tokenizer->tokenize('/* unterminated');
            $string = $this->tokenizer->tokenize('"foo\\');

            expect($unknown)->toHaveCount(1)
                ->and($unknown[0]->type)->toBe(TokenType::EOF)
                ->and($comment[0]->type)->toBe(TokenType::COMMENT_LOUD)
                ->and($comment[0]->value)->toBe(' unterminated')
                ->and($string[0]->type)->toBe(TokenType::STRING)
                ->and($string[0]->value)->toBe('foo\\');
        },
    );

    it('handles exponent edge cases css variables and optional operators', function () {
        $exponent = $this->tokenizer->tokenize('1e');
        $cssVar = $this->tokenizer->tokenize('--gap,');
        $single = $this->tokenizer->tokenize('>');
        $double = $this->tokenizer->tokenize('>=');
        $tilde = $this->tokenizer->tokenize('~');

        expect($exponent[0]->type)->toBe(TokenType::NUMBER)
            ->and($exponent[0]->value)->toBe('1e')
            ->and($cssVar[0]->type)->toBe(TokenType::CSS_VARIABLE)
            ->and($cssVar[0]->value)->toBe('--gap')
            ->and($cssVar[1]->type)->toBe(TokenType::COMMA)
            ->and($single[0]->type)->toBe(TokenType::GREATER_THAN)
            ->and($double[0]->type)->toBe(TokenType::GREATER_THAN_EQUALS)
            ->and($tilde[0]->type)->toBe(TokenType::TILDE);
    });

    it('separates a dashed identifier from its following colon and value', function () {
        $tokens = $this->tokenizer->tokenize('--token:1px');

        expect(array_column($tokens, 'type'))->toBe([
            TokenType::CSS_VARIABLE,
            TokenType::COLON,
            TokenType::NUMBER,
            TokenType::EOF,
        ])
            ->and(array_column($tokens, 'value'))->toBe(['--token', ':', '1px', ''])
            ->and($tokens[0]->end)->toBe(7)
            ->and($tokens[1]->start)->toBe(7)
            ->and($tokens[1]->column)->toBe(8)
            ->and($tokens[2]->start)->toBe(8)
            ->and($tokens[2]->column)->toBe(9);
    });

    it('keeps an escaped colon in the dashed identifier', function () {
        $tokens = $this->tokenizer->tokenize('--token\\:name:1px');

        expect($tokens[0]->type)->toBe(TokenType::CSS_VARIABLE)
            ->and($tokens[0]->value)->toBe('--token\\:name')
            ->and($tokens[1]->type)->toBe(TokenType::COLON)
            ->and($tokens[2]->type)->toBe(TokenType::NUMBER);
    });

    it('supports tokenization without tracking positions', function () {
        $tokens = $this->tokenizer->tokenize(
            "a\nb",
            new ParseOptions(trackSourceLocations: false),
        );

        expect($tokens[0]->type)->toBe(TokenType::IDENTIFIER)
            ->and($tokens[0]->value)->toBe('a')
            ->and($tokens[2]->type)->toBe(TokenType::IDENTIFIER)
            ->and($tokens[2]->value)->toBe('b');
    });

    it(
        'normalizes invalid Unicode escapes in identifiers',
        function (string $source, string $expected) {
            $tokens = $this->tokenizer->tokenize($source);

            expect($tokens[0]->type)->toBe(TokenType::IDENTIFIER)
                ->and($tokens[0]->value)->toBe($expected);
        },
    )->with([
        'null at the start' => ['\0xyz', "\u{FFFD}xyz"],
        'null in the middle' => ['x\0y', "x\u{FFFD}y"],
        'null at the end' => ['x\0', "x\u{FFFD}"],
        'null before another escape' => ['\0\0', "\u{FFFD}\u{FFFD}"],
        'null before a digit' => ['\0000001', "\u{FFFD}1"],
        'null before interpolation' => ['\0#{x}', "\u{FFFD}"],
        'null before a non-ASCII letter' => ["\\0\u{00E9}", "\u{FFFD}\u{00E9}"],
        'first out-of-range code point' => ['\110000', "\u{FFFD}"],
        'largest hex escape' => ['\FFFFFF', "\u{FFFD}"],
        'surrogate' => ['\D800', "\u{FFFD}"],
        'largest Unicode code point' => ['\10FFFF', "\u{10FFFF}"],
        'standalone null' => ['\0', '\0 '],
        'padded standalone null' => ['\000000', '\0 '],
        'null before a delimiter' => ['\0;', '\0 '],
        'null before a literal hash' => ['\0#foo', '\0 '],
        'tab' => ['\9', '\9 '],
        'newline' => ['\a', '\a '],
    ]);

    it('tokenizes escaped identifiers and strings through the public api', function () {
        $escapedBackslashIdentifier = $this->tokenizer->tokenize('\\');
        $escapedQuestionIdentifier = $this->tokenizer->tokenize('\\?');
        $hexEscapedIdentifier = $this->tokenizer->tokenize('\\41 ');
        $accentedIdentifier = $this->tokenizer->tokenize('\\E9 ');
        $euroIdentifier = $this->tokenizer->tokenize('\\20AC ');

        expect($escapedBackslashIdentifier[0]->type)->toBe(TokenType::IDENTIFIER)
            ->and($escapedBackslashIdentifier[0]->value)->toBe('\\')
            ->and($escapedQuestionIdentifier[0]->type)->toBe(TokenType::IDENTIFIER)
            ->and($escapedQuestionIdentifier[0]->value)->toBe('\\?')
            ->and($hexEscapedIdentifier[0]->type)->toBe(TokenType::IDENTIFIER)
            ->and($hexEscapedIdentifier[0]->value)->toBe('A')
            ->and($accentedIdentifier[0]->type)->toBe(TokenType::IDENTIFIER)
            ->and($accentedIdentifier[0]->value)->toBe("\xC3\xA9")
            ->and($euroIdentifier[0]->type)->toBe(TokenType::IDENTIFIER)
            ->and($euroIdentifier[0]->value)->toBe("\xE2\x82\xAC");
    });
});

describe('Tokenizer raw interpolations and escapes', function () {
    beforeEach(function () {
        $this->tokenizer = new Tokenizer();
    });

    it('keeps a lone hash inside a raw interpolation', function () {
        $tokens = $this->tokenizer->tokenize('a: "#{a#b}";');

        expect($tokens[3]->type)->toBe(TokenType::STRING)
            ->and($tokens[3]->value)->toBe('#{a#b}');
    });

    it('tracks brace depth inside a raw interpolation', function () {
        $tokens = $this->tokenizer->tokenize('a: "#{ {} }";');

        expect($tokens[3]->type)->toBe(TokenType::STRING)
            ->and($tokens[3]->value)->toBe('#{ {} }');
    });

    it('keeps a lone hash inside a quoted chunk of a raw interpolation', function () {
        $tokens = $this->tokenizer->tokenize('a: "#{ "a#b" }";');

        expect($tokens[3]->type)->toBe(TokenType::STRING)
            ->and($tokens[3]->value)->toBe('#{ "a#b" }');
    });

    it('decodes raw utf-8 escape sequences of two and four bytes in identifiers', function () {
        $twoBytes = $this->tokenizer->tokenize('\\é');
        $fourBytes = $this->tokenizer->tokenize('\\🎉');

        expect($twoBytes[0]->type)->toBe(TokenType::IDENTIFIER)
            ->and($twoBytes[0]->value)->toBe('é')
            ->and($fourBytes[0]->type)->toBe(TokenType::IDENTIFIER)
            ->and($fourBytes[0]->value)->toBe('🎉');
    });

    it('treats a multibyte lead byte as a name start after a unit minus', function () {
        $tokens = $this->tokenizer->tokenize('5-é');

        expect($tokens[0]->type)->toBe(TokenType::NUMBER)
            ->and($tokens[0]->value)->toBe('5-')
            ->and($tokens[1]->type)->toBe(TokenType::IDENTIFIER)
            ->and($tokens[1]->value)->toBe('é');
    });

    it('treats a leading plus before digits as a unary sign', function () {
        $tokens = $this->tokenizer->tokenize('+5');

        expect($tokens[0]->type)->toBe(TokenType::NUMBER)
            ->and($tokens[0]->value)->toBe('+5');
    });

    it('accepts a single-line comment right after a leading colon', function () {
        $tokens = $this->tokenizer->tokenize("://c\n");

        expect($tokens[0]->type)->toBe(TokenType::COLON)
            ->and($tokens[1]->type)->toBe(TokenType::COMMENT_SILENT)
            ->and($tokens[1]->value)->toBe('c');
    });

    it('accepts a single-line comment after a colon following a non-word char', function () {
        $tokens = $this->tokenizer->tokenize("&://c\n");

        expect($tokens[0]->type)->toBe(TokenType::AMPERSAND)
            ->and($tokens[1]->type)->toBe(TokenType::COLON)
            ->and($tokens[2]->type)->toBe(TokenType::COMMENT_SILENT)
            ->and($tokens[2]->value)->toBe('c');
    });

    it('drops line continuations of normalized carriage returns inside strings', function () {
        $tokens = $this->tokenizer->tokenize("\"foo\\\r\nbar\"");

        expect($tokens[0]->type)->toBe(TokenType::STRING)
            ->and($tokens[0]->value)->toBe('foobar');
    });
});
