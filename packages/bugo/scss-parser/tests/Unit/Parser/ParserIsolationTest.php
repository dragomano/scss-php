<?php

declare(strict_types=1);

use Bugo\SCSS\ExpressionParserInterface;
use Bugo\SCSS\Lexer\Tokenizer;
use Bugo\SCSS\Nodes\AstNode;
use Bugo\SCSS\Nodes\FunctionNode;
use Bugo\SCSS\Nodes\ListNode;
use Bugo\SCSS\Nodes\NumberNode;
use Bugo\SCSS\Nodes\StringNode;
use Bugo\SCSS\Parser;
use Bugo\SCSS\Parser\Exceptions\DirectiveOrderException;
use Bugo\SCSS\Parser\ParseOptions;
use Bugo\SCSS\Parser\ParsingSession;
use Bugo\SCSS\Parser\Syntax;

describe('Parser operation isolation', function () {
    it('returns independent expression trees across parser instances', function () {
        $first = (new Parser())->parseInlineExpression('173px');

        expect($first)->toBeInstanceOf(NumberNode::class);
        /** @var NumberNode $first */
        $first->value = 999;

        $second = (new Parser())->parseInlineExpression('173px');

        expect($second)->toBeInstanceOf(NumberNode::class);
        /** @var NumberNode $second */
        expect($second)->not->toBe($first)->and($second->value)->toBe(173);
    });

    it('returns independent nested expression nodes on repeated calls', function () {
        $parser = new Parser();
        $first  = $parser->parseInlineExpression('custom(173px)');

        expect($first)->toBeInstanceOf(FunctionNode::class);
        /** @var FunctionNode $first */
        $argument = $first->arguments[0];

        expect($argument)->toBeInstanceOf(NumberNode::class);
        /** @var NumberNode $argument */
        $argument->value = 999;

        $second = $parser->parseInlineExpression('custom(173px)');

        expect($second)->toBeInstanceOf(FunctionNode::class);
        /** @var FunctionNode $second */
        expect($second)->not->toBe($first)
            ->and($second->arguments[0])->not->toBe($argument)
            ->and($second->arguments[0]->value)->toBe(173);
    });

    it('applies source tracking to each call independently', function () {
        $parser = new Parser();
        $source = ".a { width: 1px; }\n.b { width: 2px; }";

        expect($parser->parse(
            $source,
            new ParseOptions(trackSourceLocations: false),
        )->ast->children[1]->line, )->toBe(1)
            ->and($parser->parse($source)->ast->children[1]->line)->toBe(2);
    });

    it('starts a new session after a syntax error with different options', function () {
        $parser = new Parser();

        expect(fn() => $parser->parse(
            '.a {} @use "other";',
            new ParseOptions(syntax: Syntax::CSS),
        )->ast, )
            ->toThrow(DirectiveOrderException::class);

        $ast = $parser->parse("// ignored\n.a { width: 1px; }")->ast;

        expect($ast->children)->toHaveCount(1)
            ->and($ast->children[0]->selector)->toBe('.a')
            ->and($ast->children[0]->line)->toBe(2);
    });

    it(
        'keeps CSS and SCSS modes independent in either call order',
        function (bool $firstPlainCss) {
            $parser = new Parser();
            $source = ".a { value: 1 // comment\n + 2; }";

            foreach ([$firstPlainCss, ! $firstPlainCss, $firstPlainCss] as $plainCss) {
                $value = $parser->parse(
                    $source,
                    new ParseOptions(syntax: $plainCss ? Syntax::CSS : Syntax::SCSS),
                )->ast->children[0]->children[0]->value;

                expect($value)->toBeInstanceOf(ListNode::class);
                /** @var ListNode $value */
                expect($value->items)->toHaveCount($plainCss ? 6 : 3);
            }
        },
    )->with([true, false]);

    it(
        'passes the same options to nested expressions without disturbing the outer stream',
        function () {
            $tokenizer = new Tokenizer();

            $parser = new class (new Parser(
                $tokenizer,
            )) implements ExpressionParserInterface {
                /** @var list<ParseOptions> */
                public array $receivedOptions = [];

                public function __construct(private readonly Parser $parser) {}

                public function parseInlineExpression(
                    string $expr,
                    ParseOptions $options = new ParseOptions(),
                ): AstNode {
                    $this->receivedOptions[] = $options;

                    $this->parser->parse('.nested { width: 1px; }')->ast;

                    return new StringNode($expr);
                }
            };

            $options = new ParseOptions(syntax: Syntax::CSS, trackSourceLocations: false);
            $session = new ParsingSession(
                '@for $i from 1 through 2 { .a { width: 1px; } } .b { width: 2px; }',
                $tokenizer,
                $parser,
                $options,
            );

            $ast = $session->parse();

            expect($parser->receivedOptions)->toBe([$options, $options])
                ->and($ast->children)->toHaveCount(2)
                ->and($ast->children[1]->selector)->toBe('.b');
        },
    );
});
