<?php

declare(strict_types=1);

use Bugo\SCSS\Lexer\Token;
use Bugo\SCSS\Lexer\TokenStream;
use Bugo\SCSS\Lexer\TokenType;
use Bugo\SCSS\Nodes\AstNode;
use Bugo\SCSS\Nodes\DeclarationNode;
use Bugo\SCSS\Nodes\FunctionNode;
use Bugo\SCSS\Nodes\ListNode;
use Bugo\SCSS\Nodes\NumberNode;
use Bugo\SCSS\Nodes\RuleNode;
use Bugo\SCSS\Nodes\StringNode;
use Bugo\SCSS\Nodes\VariableReferenceNode;
use Bugo\SCSS\Parser;
use Bugo\SCSS\Parser\Exceptions\SassSyntaxException;
use Bugo\SCSS\Parser\FunctionCallParser;
use Bugo\SCSS\Parser\FunctionCallParsingContextInterface;
use Bugo\SCSS\Parser\InlineValueParserInterface;
use Bugo\SCSS\Parser\SourceSpan;
use Bugo\SCSS\Parser\TokenStreamHelper;

function functionCallToken(
    TokenType $type,
    string $value = '',
    int $line = 1,
    int $column = 1,
): Token {
    return new Token($type, $value, $line, $column);
}

function createFunctionCallParser(array $tokens, array $overrides = []): array
{
    $stream = new TokenStream($tokens, $overrides['source'] ?? '');

    $parseInlineValue = $overrides['parseInlineValue'] ?? static fn(string $expression): AstNode => new StringNode(
        $expression,
    );

    $parseSingleValue = $overrides['parseSingleValue'] ?? function () use ($stream): ?AstNode {
        $token = $stream->current();

        if ($token->type === TokenType::IDENTIFIER) {
            $stream->advance();

            return new StringNode($token->value, false, $token->line, $token->column);
        }

        if ($token->type === TokenType::STRING) {
            $stream->advance();

            return new StringNode($token->value, true, $token->line, $token->column);
        }

        if ($token->type === TokenType::NUMBER) {
            $stream->advance();

            $value = str_contains(
                $token->value,
                '.',
            ) ? (float) $token->value : (int) $token->value;

            return new NumberNode($value);
        }

        if ($token->type === TokenType::DOLLAR) {
            $stream->advance();

            if (! $stream->is(TokenType::IDENTIFIER)) {
                return null;
            }

            $name = $stream->current()->value;
            $stream->advance();

            return new VariableReferenceNode($name);
        }

        return null;
    };

    $parseValueUntil = $overrides['parseValueUntil'] ?? function (array $stopTypes) use (
        $stream
    ): ?AstNode {
        $buffer = '';

        while (! $stream->isEof()) {
            $token = $stream->current();

            if (in_array($token->type, $stopTypes, true)) {
                break;
            }

            $buffer .= $token->type === TokenType::WHITESPACE
                ? ' '
                : TokenStreamHelper::tokenToRawString($token->type, $token->value);

            $stream->advance();
        }

        $buffer = trim($buffer);

        return $buffer === '' ? null : new StringNode($buffer);
    };

    $parseVariableReference = $overrides['parseVariableReference'] ?? function () use (
        $stream
    ): VariableReferenceNode {
        $stream->consume(TokenType::DOLLAR);

        $name = TokenStreamHelper::consumeIdentifier($stream);

        return new VariableReferenceNode($name);
    };

    $parseCommaSeparatedValue = $overrides['parseCommaSeparatedValue'] ?? function () use (
        $stream
    ): ?AstNode {
        $buffer = '';

        while (! $stream->isEof()) {
            $token = $stream->current();

            if (in_array(
                $token->type,
                [TokenType::COMMA, TokenType::RPAREN],
                true,
            )) {
                break;
            }

            $buffer .= $token->type === TokenType::WHITESPACE
                ? ' '
                : TokenStreamHelper::tokenToRawString($token->type, $token->value);

            $stream->advance();
        }

        $buffer = trim($buffer);

        if ($buffer === '') {
            return null;
        }

        if (is_numeric($buffer)) {
            return new NumberNode(str_contains($buffer, '.') ? (float) $buffer : (int) $buffer);
        }

        return new StringNode($buffer);
    };

    $inlineValueParser = new class ($parseInlineValue) implements InlineValueParserInterface {
        public function __construct(private readonly Closure $parseInlineValue) {}

        public function parseInlineValue(
            string $expression,
            ?SourceSpan $source = null,
        ): AstNode {
            return ($this->parseInlineValue)($expression);
        }
    };

    $parsingContext = new class (
        $parseSingleValue,
        $parseValueUntil,
        $parseVariableReference,
        $parseCommaSeparatedValue,
    ) implements FunctionCallParsingContextInterface {
        public function __construct(
            private readonly Closure $parseSingleValue,
            private readonly Closure $parseValueUntil,
            private readonly Closure $parseVariableReference,
            private readonly Closure $parseCommaSeparatedValue,
        ) {}

        public function parseSingleValue(): ?AstNode
        {
            return ($this->parseSingleValue)();
        }

        public function parseValueUntil(array $stopTokens): ?AstNode
        {
            return ($this->parseValueUntil)($stopTokens);
        }

        public function parseVariableReference(): VariableReferenceNode
        {
            return ($this->parseVariableReference)();
        }

        public function parseCommaSeparatedValue(): ?AstNode
        {
            return ($this->parseCommaSeparatedValue)();
        }
    };

    return [new FunctionCallParser($stream, $inlineValueParser, $parsingContext), $stream];
}

describe('FunctionCallParser', function () {
    it('parses module variables from qualified identifiers', function () {
        [$parser] = createFunctionCallParser([
            functionCallToken(TokenType::IDENTIFIER, 'theme.$color'),
            functionCallToken(TokenType::EOF),
        ]);

        $node = $parser->parseIdentifierOrFunction();

        expect($node)->toBeInstanceOf(VariableReferenceNode::class)
            ->and($node->name)->toBe('theme.color');
    });

    it('parses nested url contents and reparses non-plain urls', function () {
        [$parser] = createFunctionCallParser([
            functionCallToken(TokenType::LPAREN, '('),
            functionCallToken(TokenType::LPAREN, '('),
            functionCallToken(TokenType::IDENTIFIER, 'asset'),
            functionCallToken(TokenType::RPAREN, ')'),
            functionCallToken(TokenType::HASH, 'hash'),
            functionCallToken(TokenType::RPAREN, ')'),
            functionCallToken(TokenType::EOF),
        ]);

        $node = $parser->parseUrlFunctionFromName();

        expect($node)->toBeInstanceOf(FunctionNode::class)
            ->and($node->name)->toBe('url')
            ->and($node->arguments)->toHaveCount(1)
            ->and($node->arguments[0])->toBeInstanceOf(StringNode::class)
            ->and($node->arguments[0]->value)->toBe('(asset)#hash');
    });

    it('falls back to plain function arguments for non-variable colon syntax', function () {
        [$parser] = createFunctionCallParser([
            functionCallToken(TokenType::LPAREN, '('),
            functionCallToken(TokenType::IDENTIFIER, 'width'),
            functionCallToken(TokenType::COLON, ':'),
            functionCallToken(TokenType::WHITESPACE, ' '),
            functionCallToken(TokenType::IDENTIFIER, 'large'),
            functionCallToken(TokenType::RPAREN, ')'),
            functionCallToken(TokenType::EOF),
        ]);

        $node = $parser->parseFunctionFromName('scale');

        expect($node)->toBeInstanceOf(FunctionNode::class)
            ->and($node->arguments)->toHaveCount(1)
            ->and($node->arguments[0])->toBeInstanceOf(StringNode::class)
            ->and($node->arguments[0]->value)->toBe('width: large');
    });

    it('escapes backslashes when quoting strings for reparsing', function () {
        [$parser] = createFunctionCallParser([
            functionCallToken(TokenType::LPAREN, '('),
            functionCallToken(TokenType::STRING, 'a\\b'),
            functionCallToken(TokenType::RPAREN, ')'),
            functionCallToken(TokenType::EOF),
        ]);

        $node = $parser->parseUrlFunctionFromName();

        expect($node)->toBeInstanceOf(FunctionNode::class)
            ->and($node->arguments)->toHaveCount(1)
            ->and($node->arguments[0])->toBeInstanceOf(StringNode::class)
            ->and($node->arguments[0]->value)->toBe('"a\\\\b"');
    });

    it('restores stream position when inline if condition is missing', function () {
        [$parser, $stream] = createFunctionCallParser([
            functionCallToken(TokenType::LPAREN, '('),
            functionCallToken(TokenType::RPAREN, ')'),
            functionCallToken(TokenType::EOF),
        ], [
            'parseValueUntil' => static fn(array $stopTypes): ?AstNode => null,
        ]);

        $result = $parser->parseFunctionFromName('if');

        expect($result)->toBeInstanceOf(FunctionNode::class)
            ->and($result->arguments)->toBe([])
            ->and($stream->current()->type)->toBe(TokenType::EOF);
    });

    it('rejects empty and interpolation-only unquoted urls', function () {
        [$parser] = createFunctionCallParser([
            functionCallToken(TokenType::LPAREN, '('),
            functionCallToken(TokenType::RPAREN, ')'),
            functionCallToken(TokenType::EOF),
        ]);

        $emptyUrl = $parser->parseUrlFunctionFromName();

        [$parserWithInterpolation] = createFunctionCallParser([
            functionCallToken(TokenType::LPAREN, '('),
            functionCallToken(TokenType::HASH),
            functionCallToken(TokenType::LBRACE, '{'),
            functionCallToken(TokenType::IDENTIFIER, 'asset'),
            functionCallToken(TokenType::RBRACE, '}'),
            functionCallToken(TokenType::RPAREN, ')'),
            functionCallToken(TokenType::EOF),
        ]);

        $interpolatedUrl = $parserWithInterpolation->parseUrlFunctionFromName();

        expect($emptyUrl)->toBeInstanceOf(FunctionNode::class)
            ->and($emptyUrl->arguments)->toBe([])
            ->and($interpolatedUrl)->toBeInstanceOf(FunctionNode::class)
            ->and($interpolatedUrl->arguments)->toHaveCount(1)
            ->and($interpolatedUrl->arguments[0])->toBeInstanceOf(StringNode::class)
            ->and($interpolatedUrl->arguments[0]->value)->toBe('#{asset}');
    });

    it(
        'keeps dynamic right-hand sides of name=value arguments for runtime evaluation',
        function () {
            $stream = null;

            [$parser, $stream] = createFunctionCallParser([
                functionCallToken(TokenType::LPAREN, '('),
                functionCallToken(TokenType::IDENTIFIER, 'left'),
                functionCallToken(TokenType::ASSIGN, '='),
                functionCallToken(TokenType::IDENTIFIER, 'right'),
                functionCallToken(TokenType::RPAREN, ')'),
                functionCallToken(TokenType::EOF),
            ], [
                'parseSingleValue' => function () use (&$stream): ?AstNode {
                    $stream?->advance();

                    return new ListNode([
                        new VariableReferenceNode('theme.color'),
                        new StringNode('solid'),
                    ]);
                },
                'parseCommaSeparatedValue' => function () use (&$stream): ?AstNode {
                    $stream?->advance();

                    return new VariableReferenceNode('fallback');
                },
            ]);

            $node = $parser->parseFunctionFromName('legacy');

            expect($node)->toBeInstanceOf(FunctionNode::class)
                ->and($node->arguments)->toHaveCount(1)
                ->and($node->arguments[0])->toBeInstanceOf(ListNode::class)
                ->and($node->arguments[0]->items)->toHaveCount(3)
                ->and($node->arguments[0]->items[0])->toBeInstanceOf(StringNode::class)
                ->and($node->arguments[0]->items[0]->value)->toBe('$theme.color solid=')
                ->and($node->arguments[0]->items[2])->toBeInstanceOf(
                    VariableReferenceNode::class,
                );
        },
    );

    it('returns an empty string for unsupported node types', function () {
        $stream = null;

        [$parser, $stream] = createFunctionCallParser([
            functionCallToken(TokenType::LPAREN, '('),
            functionCallToken(TokenType::IDENTIFIER, 'left'),
            functionCallToken(TokenType::ASSIGN, '='),
            functionCallToken(TokenType::IDENTIFIER, 'right'),
            functionCallToken(TokenType::RPAREN, ')'),
            functionCallToken(TokenType::EOF),
        ], [
            'parseSingleValue' => function () use (&$stream): ?AstNode {
                $stream?->advance();

                return new class extends AstNode {};
            },
            'parseCommaSeparatedValue' => function () use (&$stream): ?AstNode {
                $stream?->advance();

                return new StringNode('fallback');
            },
        ]);

        $node = $parser->parseFunctionFromName('legacy');

        expect($node)->toBeInstanceOf(FunctionNode::class)
            ->and($node->arguments)->toHaveCount(1)
            ->and($node->arguments[0])->toBeInstanceOf(StringNode::class)
            ->and($node->arguments[0]->value)->toBe('=fallback');
    });

    it(
        'stops immediately if argument lookahead succeeds but the argument parser makes no progress',
        function () {
            $attempts = 0;
            [$parser, $stream] = createFunctionCallParser([
                functionCallToken(TokenType::LPAREN, '('),
                functionCallToken(TokenType::IDENTIFIER, 'stuck'),
                functionCallToken(TokenType::EOF),
            ], [
                'parseSingleValue' => static fn(): AstNode => new StringNode('stuck'),
                'parseCommaSeparatedValue' => static function () use (&$attempts): ?AstNode {
                    $attempts++;

                    return null;
                },
            ]);

            $node = $parser->parseFunctionFromName('loop');

            expect($attempts)->toBe(1);

            expect($node)->toBeInstanceOf(FunctionNode::class)
                ->and($node->arguments)->toBe([])
                ->and($stream->current()->type)->toBe(TokenType::IDENTIFIER);
        },
    );

    it(
        'stops parsing function arguments when no parser can consume the current token',
        function () {
            [$parser, $stream] = createFunctionCallParser([
                functionCallToken(TokenType::LPAREN, '('),
                functionCallToken(TokenType::AT, '@'),
                functionCallToken(TokenType::EOF),
            ], [
                'parseCommaSeparatedValue' => static fn(): ?AstNode => null,
            ]);

            $node = $parser->parseFunctionFromName('broken');

            expect($node)->toBeInstanceOf(FunctionNode::class)
                ->and($node->arguments)->toBe([])
                ->and($stream->current()->type)->toBe(TokenType::AT);
        },
    );
});

describe('FunctionCallParser edge cases', function () {
    it('consumes all var arguments, including an empty trailing fallback', function () {
        $tokens = [functionCallToken(TokenType::LPAREN, '(')];

        foreach (range(1, 101) as $ignored) {
            $tokens[] = functionCallToken(TokenType::IDENTIFIER, 'x');
            $tokens[] = functionCallToken(TokenType::COMMA, ',');
        }

        $tokens[] = functionCallToken(TokenType::RPAREN, ')');
        $tokens[] = functionCallToken(TokenType::EOF);

        [$parser, $stream] = createFunctionCallParser($tokens);

        $node = $parser->parseVarFunction('var');

        expect($node)->toBeInstanceOf(FunctionNode::class)
            ->and($node->name)->toBe('var')
            ->and($node->arguments)->toHaveCount(102)
            ->and($node->arguments[100]->value)->toBe('x')
            ->and($node->arguments[101]->value)->toBe('')
            ->and($stream->isEof())->toBeTrue();
    });

    it(
        'rejects a successful argument parse that leaves the token cursor in place',
        function (string $name) {
            [$parser, $stream] = createFunctionCallParser([
                functionCallToken(TokenType::LPAREN, '('),
                functionCallToken(
                    TokenType::IDENTIFIER,
                    'stuck',
                    4,
                    7,
                ),
                functionCallToken(TokenType::RPAREN, ')'),
                functionCallToken(TokenType::EOF),
            ], [
                'parseCommaSeparatedValue' => static fn(): AstNode => new StringNode('stuck'),
            ]);

            try {
                $name === 'var' ? $parser->parseVarFunction() : $parser->parseFunctionFromName(
                    $name,
                );
                test()->fail('Expected a syntax error for a non-advancing argument parser.');
            } catch (SassSyntaxException $exception) {
                expect($exception->getMessage())->toContain('argument')
                    ->and($exception->sourceLine)->toBe(4)
                    ->and($exception->sourceColumn)->toBe(7)
                    ->and($stream->current()->value)->toBe('stuck');
            }
        },
    )->with(['var', 'sample']);

    it(
        'retries the whole var argument when the variable reference ends before the probed colon',
        function () {
            $stream = null;
            [$parser, $stream] = createFunctionCallParser([
                functionCallToken(TokenType::LPAREN, '('),
                functionCallToken(TokenType::DOLLAR, '$'),
                functionCallToken(TokenType::IDENTIFIER, 'value'),
                functionCallToken(TokenType::WHITESPACE, ' '),
                functionCallToken(TokenType::IDENTIFIER, 'suffix'),
                functionCallToken(TokenType::COLON, ':'),
                functionCallToken(TokenType::WHITESPACE, ' '),
                functionCallToken(TokenType::NUMBER, '1'),
                functionCallToken(TokenType::RPAREN, ')'),
                functionCallToken(TokenType::EOF),
            ], [
                'parseSingleValue' => function () use (&$stream): AstNode {
                    $stream?->advance(4);

                    return new StringNode('$value suffix');
                },
            ]);

            $node = $parser->parseVarFunction();

            expect($node->arguments)->toEqual([new StringNode('$value suffix: 1')])
                ->and($stream->isEof())->toBeTrue();
        },
    );

    it(
        'stops reading var arguments when a parsed value cannot be consumed as an argument',
        function () {
            [$parser, $stream] = createFunctionCallParser([
                functionCallToken(TokenType::LPAREN, '('),
                functionCallToken(TokenType::IDENTIFIER, 'a'),
                functionCallToken(TokenType::COMMA, ','),
                functionCallToken(TokenType::RPAREN, ')'),
                functionCallToken(TokenType::EOF),
            ], [
                'parseCommaSeparatedValue' => static fn(): ?AstNode => null,
            ]);

            $node = $parser->parseVarFunction('var');

            expect($node)->toBeInstanceOf(FunctionNode::class)
                ->and($node->arguments)->toBe([])
                ->and($stream->current()->type)->toBe(TokenType::IDENTIFIER);
        },
    );

    it('collects var arguments when single value parsing yields nothing', function () {
        [$parser] = createFunctionCallParser([
            functionCallToken(TokenType::LPAREN, '('),
            functionCallToken(TokenType::IDENTIFIER, 'a'),
            functionCallToken(TokenType::COMMA, ','),
            functionCallToken(TokenType::IDENTIFIER, 'b'),
            functionCallToken(TokenType::RPAREN, ')'),
            functionCallToken(TokenType::EOF),
        ], [
            'parseSingleValue' => static fn(): ?AstNode => null,
        ]);

        $node = $parser->parseVarFunction('var');

        expect($node)->toBeInstanceOf(FunctionNode::class)
            ->and($node->arguments)->toHaveCount(2)
            ->and($node->arguments[0]->value)->toBe('a')
            ->and($node->arguments[1]->value)->toBe('b');
    });

    it('stops reading var arguments when both value parsers fail', function () {
        [$parser, $stream] = createFunctionCallParser([
            functionCallToken(TokenType::LPAREN, '('),
            functionCallToken(TokenType::AT, '@'),
            functionCallToken(TokenType::EOF),
        ], [
            'parseCommaSeparatedValue' => static fn(): ?AstNode => null,
        ]);

        $node = $parser->parseVarFunction('var');

        expect($node)->toBeInstanceOf(FunctionNode::class)
            ->and($node->arguments)->toBe([])
            ->and($stream->current()->type)->toBe(TokenType::AT);
    });

    it('re-parses vendor url functions with quoted arguments as plain calls', function () {
        [$parser] = createFunctionCallParser([
            functionCallToken(TokenType::LPAREN, '('),
            functionCallToken(TokenType::STRING, 'foo'),
            functionCallToken(TokenType::RPAREN, ')'),
            functionCallToken(TokenType::EOF),
        ]);

        $node = $parser->parseUrlFunctionFromName('-webkit-url');

        expect($node)->toBeInstanceOf(FunctionNode::class)
            ->and($node->name)->toBe('-webkit-url')
            ->and($node->arguments)->toHaveCount(1)
            ->and($node->arguments[0]->value)->toBe('foo');
    });

    it(
        'returns an empty raw argument for unclosed css functions without a closing parenthesis',
        function () {
            [$parser] = createFunctionCallParser([
                functionCallToken(TokenType::LPAREN, '('),
                functionCallToken(TokenType::IDENTIFIER, 'x'),
                functionCallToken(TokenType::EOF),
            ], [
                'source' => 'css(x',
            ]);

            $node = $parser->parseFunctionFromName('css');

            expect($node)->toBeInstanceOf(FunctionNode::class)
                ->and($node->name)->toBe('css')
                ->and($node->arguments)->toHaveCount(1)
                ->and($node->arguments[0])->toBeInstanceOf(StringNode::class)
                ->and($node->arguments[0]->value)->toBe('');
        },
    );

    it('returns an empty url node for unclosed urls at eof', function () {
        [$parser] = createFunctionCallParser([
            functionCallToken(TokenType::LPAREN, '('),
            functionCallToken(TokenType::IDENTIFIER, 'x'),
            functionCallToken(TokenType::EOF),
        ]);

        $node = $parser->parseUrlFunctionFromName();

        expect($node)->toBeInstanceOf(FunctionNode::class)
            ->and($node->name)->toBe('url')
            ->and($node->arguments)->toBe([]);
    });

    it('keeps unquoted string arguments that end with a bare dollar sign', function () {
        $stream = null;

        [$parser, $stream] = createFunctionCallParser([
            functionCallToken(TokenType::LPAREN, '('),
            functionCallToken(TokenType::IDENTIFIER, 'a'),
            functionCallToken(TokenType::RPAREN, ')'),
            functionCallToken(TokenType::EOF),
        ], [
            'parseCommaSeparatedValue' => function () use (&$stream): AstNode {
                $stream?->advance();

                return new StringNode('x$');
            },
        ]);

        $node = $parser->parseVarFunction('var');

        expect($node)->toBeInstanceOf(FunctionNode::class)
            ->and($node->arguments)->toHaveCount(1)
            ->and($node->arguments[0])->toBeInstanceOf(StringNode::class)
            ->and($node->arguments[0]->value)->toBe('x$');
    });

    it('replaces dollar-prefixed var name arguments with variable references', function () {
        $stream = null;

        [$parser, $stream] = createFunctionCallParser([
            functionCallToken(TokenType::LPAREN, '('),
            functionCallToken(TokenType::IDENTIFIER, 'a'),
            functionCallToken(TokenType::RPAREN, ')'),
            functionCallToken(TokenType::EOF),
        ], [
            'parseCommaSeparatedValue' => function () use (&$stream): AstNode {
                $stream?->advance();

                return new StringNode('$color');
            },
        ]);

        $node = $parser->parseVarFunction('var');

        expect($node)->toBeInstanceOf(FunctionNode::class)
            ->and($node->arguments)->toHaveCount(1)
            ->and($node->arguments[0])->toBeInstanceOf(VariableReferenceNode::class)
            ->and($node->arguments[0]->name)->toBe('color');
    });

    it('skips inline if clauses whose value is missing', function () {
        [$parser] = createFunctionCallParser([
            functionCallToken(TokenType::LPAREN, '('),
            functionCallToken(TokenType::IDENTIFIER, 'true'),
            functionCallToken(TokenType::COLON, ':'),
            functionCallToken(TokenType::RPAREN, ')'),
            functionCallToken(TokenType::EOF),
        ]);

        $node = $parser->parseFunctionFromName('if');

        expect($node)->toBeInstanceOf(FunctionNode::class)
            ->and($node->name)->toBe('if')
            ->and($node->modernSyntax)->toBeTrue()
            ->and($node->arguments)->toBe([]);
    });

    it('consumes the dangling semicolon before closing an inline if call', function () {
        $ast  = (new Parser())->parse('.a { color: if(b: 1; c;) }')->ast;
        $rule = $ast->children[0];

        /** @var RuleNode $rule */
        $decl = $rule->children[0];

        /** @var DeclarationNode $decl */
        $value = $decl->value;

        expect($value)->toBeInstanceOf(FunctionNode::class)
            ->and($value->name)->toBe('if')
            ->and($value->modernSyntax)->toBeTrue()
            ->and($value->arguments)->toHaveCount(2);
    });

    it(
        'preserves condition function arguments with nested colons in modern if',
        function (string $name, array $arguments) {
            $condition = $name . '(' . implode(', ', $arguments) . ')';
            $ast       = (new Parser())->parse(
                '.a { color: if(' . $condition . ': red; else: blue); margin: 0; }',
            )->ast;

            /** @var RuleNode $rule */
            $rule = $ast->children[0];

            /** @var DeclarationNode $declaration */
            $declaration = $rule->children[0];

            /** @var FunctionNode $value */
            $value = $declaration->value;
            expect($value)->toBeInstanceOf(FunctionNode::class)
                ->and($value->name)->toBe('if')
                ->and($value->modernSyntax)->toBeTrue()
                ->and($value->arguments)->toHaveCount(4)
                ->and($rule->children)->toHaveCount(2);

            /** @var DeclarationNode $nextDeclaration */
            $nextDeclaration = $rule->children[1];
            expect($nextDeclaration->property)->toBe('margin');

            /** @var FunctionNode $test */
            $test = $value->arguments[0];
            expect($test)->toBeInstanceOf(FunctionNode::class)
                ->and($test->name)->toBe($name)
                ->and($test->arguments)->toHaveCount(count($arguments));

            foreach ($test->arguments as $index => $argument) {
                /** @var StringNode $argument */
                expect($argument)->toBeInstanceOf(StringNode::class)
                    ->and($argument->value)->toBe($arguments[$index]);
            }
        },
    )->with([
        'media feature' => ['media', ['min-width: 100px']],
        'style declarations' => ['style', ['display: flex; display: grid']],
        'nested delimiters' => ['unknown', ['a: f((x[1, 2]))', 'b: #{lookup((x: 1, y: 2))}']],
    ]);
});
