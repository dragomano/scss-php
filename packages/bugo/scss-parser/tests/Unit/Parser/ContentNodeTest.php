<?php

declare(strict_types=1);

use Bugo\SCSS\Nodes\ContentNode;
use Bugo\SCSS\Nodes\FunctionNode;
use Bugo\SCSS\Nodes\ListNode;
use Bugo\SCSS\Nodes\NamedArgumentNode;
use Bugo\SCSS\Nodes\SpreadArgumentNode;
use Bugo\SCSS\Nodes\VariableReferenceNode;
use Bugo\SCSS\Parser;
use Bugo\SCSS\Parser\Exceptions\SassSyntaxException;
use Bugo\SCSS\Parser\Exceptions\UnexpectedTokenException;
use Bugo\SCSS\Parser\ParseOptions;
use Bugo\SCSS\Parser\Syntax;

describe('Content syntax', function () {
    it('parses empty argument lists and statement terminators', function (string $source) {
        $node = (new Parser())->parse($source)->ast->children[0];

        expect($node)->toBeInstanceOf(ContentNode::class);
        /** @var ContentNode $node */
        expect($node->arguments)->toBe([])
            ->and($node->getChildren())->toBe([]);
    })->with([
        'bare'          => ['@content;'],
        'parenthesized' => ['@content();'],
        'comments'      => ['@content /* before */ () /* after */;'],
        'end of source' => ['@content'],
    ]);

    it(
        'stores raw positional, named and spread expressions with source coordinates',
        function () {
            $node = (new Parser())->parse(
                "@mixin m {\n  @content(\$size + 1, \$tone: custom(\$color), (a, b)...);\n}",
            )->ast->children[0]->body[0];

            expect($node)->toBeInstanceOf(ContentNode::class);
            /** @var ContentNode $node */
            expect($node->line)->toBe(2)
                ->and($node->column)->toBe(3)
                ->and($node->arguments)->toHaveCount(3)
                ->and($node->arguments[0])->toBeInstanceOf(ListNode::class)
                ->and($node->arguments[0]->items[0])->toBeInstanceOf(
                    VariableReferenceNode::class,
                )
                ->and($node->arguments[1])->toBeInstanceOf(NamedArgumentNode::class)
                ->and($node->arguments[1]->value)->toBeInstanceOf(FunctionNode::class)
                ->and($node->arguments[2])->toBeInstanceOf(SpreadArgumentNode::class)
                ->and($node->getChildren())->toBe([]);
        },
    );

    it('preserves separate AST instances and Sass normalization', function () {
        $parser  = new Parser();
        $source  = "@mixin m\n  @content(\$value)";
        $options = new ParseOptions(syntax: Syntax::SASS);
        $first   = $parser->parse($source, $options)->ast->children[0]->body[0];
        $second  = $parser->parse($source, $options)->ast->children[0]->body[0];

        expect($first)->toBeInstanceOf(ContentNode::class)
            ->and($second)->toBeInstanceOf(ContentNode::class);
        /** @var ContentNode $first */
        /** @var ContentNode $second */
        expect($first)->not->toBe($second)
            ->and($first->arguments[0])->not->toBe($second->arguments[0])
            ->and($first->arguments[0])->toBeInstanceOf(VariableReferenceNode::class);
    });

    it('rejects duplicate keywords in unexecuted content', function (string $source) {
        expect(fn() => (new Parser())->parse($source))->toThrow(
            SassSyntaxException::class,
            'Duplicate argument.',
        );
    })->with([
        'unused definition' => ['@mixin unused { @content($a: 1, $a: 2); }'],
        'unexecuted branch' => ['@mixin m { @if false { @content($a_b: 1, $a-b: 2); } }'],
    ]);

    it(
        'rejects a prelude or block outside the content argument list',
        function (string $source) {
            expect(fn() => (new Parser())->parse($source))->toThrow(
                UnexpectedTokenException::class,
            );
        },
    )->with([
        'bare prelude'     => ['@content unexpected;'],
        'trailing prelude' => ['@content(1) unexpected;'],
        'block'            => ['@content {}'],
    ]);
});
