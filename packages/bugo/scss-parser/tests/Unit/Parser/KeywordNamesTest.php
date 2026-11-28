<?php

declare(strict_types=1);

use Bugo\SCSS\Nodes\ContentNode;
use Bugo\SCSS\Nodes\FunctionNode;
use Bugo\SCSS\Nodes\IncludeNode;
use Bugo\SCSS\Nodes\MapNode;
use Bugo\SCSS\Nodes\NamedArgumentNode;
use Bugo\SCSS\Nodes\SpreadArgumentNode;
use Bugo\SCSS\Nodes\StringNode;
use Bugo\SCSS\Parser;

describe('Keyword name syntax', function () {
    it(
        'canonicalizes explicit function identifiers without changing the function name',
        function (string $source, string $name) {
            $node = (new Parser())->parseInlineExpression($source);

            expect($node)->toBeInstanceOf(FunctionNode::class);
            /** @var FunctionNode $node */
            expect($node->name)->toBe($name);
            expect($node->arguments[0])->toBeInstanceOf(NamedArgumentNode::class);
            /** @var NamedArgumentNode $argument */
            $argument = $node->arguments[0];
            expect($argument->name)->toBe('some-name');
        },
    )->with([
        ['f($some_name: 1)', 'f'],
        ['var($some_name: 1)', 'var'],
        ['#{"f"}($some_name: 1)', ''],
    ]);

    it(
        'canonicalizes include and content keyword identifiers',
        function (string $source, string $type) {
            $node = (new Parser())->parse($source)->ast->children[0];

            expect($node)->toBeInstanceOf($type);
            /** @var ContentNode|IncludeNode $node */
            expect($node->arguments[0])->toBeInstanceOf(NamedArgumentNode::class);
            /** @var NamedArgumentNode $argument */
            $argument = $node->arguments[0];
            expect($argument->name)->toBe('some-name');
        },
    )->with([
        ['@include m($some_name: 1);', IncludeNode::class],
        ['@content($some_name: 1);', ContentNode::class],
    ]);

    it('preserves literal string keys in a spread map', function () {
        $node = (new Parser())->parseInlineExpression('f(("some_name": 1)...)');

        expect($node)->toBeInstanceOf(FunctionNode::class);
        /** @var FunctionNode $node */
        expect($node->arguments[0])->toBeInstanceOf(SpreadArgumentNode::class);
        /** @var SpreadArgumentNode $spread */
        $spread = $node->arguments[0];
        expect($spread->value)->toBeInstanceOf(MapNode::class);
        /** @var MapNode $map */
        $map = $spread->value;
        expect($map->pairs[0]->key)->toBeInstanceOf(StringNode::class);
        /** @var StringNode $key */
        $key = $map->pairs[0]->key;
        expect($key->value)->toBe('some_name');
    });
});
