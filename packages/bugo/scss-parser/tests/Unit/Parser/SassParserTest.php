<?php

declare(strict_types=1);

use Bugo\SCSS\Nodes\FunctionNode;
use Bugo\SCSS\Nodes\IncludeNode;
use Bugo\SCSS\Nodes\MixinNode;
use Bugo\SCSS\Nodes\NumberNode;
use Bugo\SCSS\Nodes\VariableReferenceNode;
use Bugo\SCSS\Parser;
use Bugo\SCSS\Parser\Exceptions\SassSyntaxException;
use Bugo\SCSS\Parser\ParsedStylesheet;
use Bugo\SCSS\Parser\ParseOptions;
use Bugo\SCSS\Parser\Syntax;

describe('Sass stylesheet parsing', function () {
    it('returns normalized source together with syntax nodes', function (string $eol) {
        $source = implode($eol, ['.café', '  width: 173px', '  content: "café"']);
        $parsed = (new Parser())->parse($source, new ParseOptions(syntax: Syntax::SASS));

        expect($parsed)->toBeInstanceOf(ParsedStylesheet::class)
            ->and($parsed->source)->toBe(
                implode($eol, ['.café {', '  width: 173px;', '  content: "café";', '}']),
            )
            ->and($parsed->ast->children[0]->selector)->toBe('.café')
            ->and($parsed->ast->children[0]->children[0]->value)->toBeInstanceOf(
                NumberNode::class,
            )
            ->and($parsed->ast->children[0]->children[0]->value->value)->toBe(173)
            ->and($parsed->ast->children[0]->children[1]->value->value)->toBe('café');
    })->with(["\n", "\r\n"]);

    it('keeps SCSS and CSS source unchanged', function (Syntax $syntax) {
        $source = ".a { width: calc(1px + 2px); }\r\n.b { height: 2px; }";
        $parsed = (new Parser())->parse($source, new ParseOptions(syntax: $syntax));

        expect($parsed->source)->toBe($source)
            ->and($parsed->ast->children[1]->line)->toBe(2);
    })->with([Syntax::SCSS, Syntax::CSS]);

    it(
        'parses shorthand callables, content and nested expressions without execution',
        function () {
            $source = <<<'SASS'
            =example($size: custom(1px))
              @content
            .a
              +example(2px)
                width: $size
              @for $i from 1 through 2
                height: $i
            SASS;

            $parsed = (new Parser())->parse($source, new ParseOptions(syntax: Syntax::SASS));
            $mixin  = $parsed->ast->children[0];
            $rule   = $parsed->ast->children[1];

            expect($mixin)->toBeInstanceOf(MixinNode::class);
            /** @var MixinNode $mixin */
            expect($mixin->arguments[0]->defaultValue)->toBeInstanceOf(FunctionNode::class)
                ->and($rule->children[0])->toBeInstanceOf(IncludeNode::class)
                ->and($rule->children[0]->contentBlock[0]->value)->toBeInstanceOf(
                    VariableReferenceNode::class,
                )
                ->and($rule->children[1]->from->value)->toBe(1)
                ->and($rule->children[1]->to->value)->toBe(2);
        },
    );

    it('keeps AST ownership and source tracking separate between Sass calls', function () {
        $parser = new Parser();
        $source = ".a\n  width: 173px\n.b\n  width: 2px";
        $first  = $parser->parse(
            $source,
            new ParseOptions(syntax: Syntax::SASS, trackSourceLocations: false),
        );
        $value  = $first->ast->children[0]->children[0]->value;

        expect($value)->toBeInstanceOf(NumberNode::class);
        /** @var NumberNode $value */
        $value->value = 999;

        $second = $parser->parse($source, new ParseOptions(syntax: Syntax::SASS));

        expect($first->ast->children[1]->line)->toBe(1)
            ->and($second->ast->children[0]->children[0]->value->value)->toBe(173)
            ->and($second->ast->children[0]->children[0]->value)->not->toBe($value)
            ->and($second->ast->children[1]->line)->toBe(3)
            ->and($second->source)->toBe($first->source);
    });

    it('parses inline expressions without applying indentation normalization', function () {
        $parser = new Parser();
        $parser->parse(".a\n  width: 1px", new ParseOptions(syntax: Syntax::SASS));
        $parser->parse('.css { width: 1px; }', new ParseOptions(syntax: Syntax::CSS));

        foreach ([new ParseOptions(), new ParseOptions(syntax: Syntax::SASS)] as $options) {
            $value = $parser->parseInlineExpression("173px // comment\n", $options);

            expect($value)->toBeInstanceOf(NumberNode::class);
            /** @var NumberNode $value */
            expect($value->value)->toBe(173)->and($value->unit)->toBe('px');
        }
    });

    it(
        'reports independent normalization errors and can parse again',
        function (string $source, string $message, int $line) {
            $parser = new Parser();

            expect(fn() => $parser->parse($source, new ParseOptions(syntax: Syntax::SASS)))
                ->toThrow(function (SassSyntaxException $error) use ($message, $line) {
                    expect($error->getMessage())->toBe($message)
                        ->and($error->sourceLine)->toBe($line)
                        ->and($error->sourceColumn)->toBe(1)
                        ->and($error->getPrevious())->toBeNull();
                });

            expect($parser->parse(
                ".ok\n  width: 2px",
                new ParseOptions(syntax: Syntax::SASS),
            )->ast->children[0]->selector, )->toBe('.ok');
        },
    )->with([
        'closing parenthesis'    => [".a\n  color: red)", "Unexpected ')' at line 2.", 2],
        'open parenthesis'       => [
            ".a\n  color: rgb(1, 2",
            "Expected closing ')' for '(' opened at line 2.",
            2,
        ],
        'string'                 => [
            ".a\n  content: \"open",
            'Unterminated string starting at line 2.',
            2,
        ],
        'incomplete directive'   => [
            "@for\n\ntext\n  color: red",
            "Incomplete directive header for '@for' at line 1.",
            1,
        ],
        'separated continuation' => [
            "@for\n\n  \$i from 1 through 3\n    color: red",
            "Directive header continuation for '@for' cannot be separated by an empty line after line 1.",
            1,
        ],
    ]);
});
