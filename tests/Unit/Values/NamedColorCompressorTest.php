<?php

declare(strict_types=1);

use Bugo\SCSS\Nodes\ArgumentListNode;
use Bugo\SCSS\Nodes\AstNode;
use Bugo\SCSS\Nodes\ColorNode;
use Bugo\SCSS\Nodes\FunctionNode;
use Bugo\SCSS\Nodes\ListNode;
use Bugo\SCSS\Nodes\MapNode;
use Bugo\SCSS\Nodes\MapPair;
use Bugo\SCSS\Nodes\NamedArgumentNode;
use Bugo\SCSS\Nodes\NumberNode;
use Bugo\SCSS\Nodes\StringNode;
use Bugo\SCSS\Values\NamedColorCompressor;

describe('NamedColorCompressor', function () {
    it('compresses only unquoted named colors', function (AstNode $value, AstNode $expected) {
        expect((new NamedColorCompressor())->compress($value))->toEqual($expected);
    })->with([
        'named color node' => [new ColorNode('RED'), new ColorNode('#f00')],
        'hex color node'   => [new ColorNode('#123456'), new ColorNode('#123456')],
        'unquoted name'    => [new StringNode('Blue'), new ColorNode('#00f')],
        'quoted name'      => [new StringNode('red', true), new StringNode('red', true)],
        'interpolation'    => [new StringNode('red#{1}'), new StringNode('red#{1}')],
        'unknown name'     => [new StringNode('unknown'), new StringNode('unknown')],
        'empty string'     => [new StringNode(''), new StringNode('')],
        'number'           => [new NumberNode(3), new NumberNode(3)],
    ]);

    it('compresses named colors recursively for output', function () {
        $value = new FunctionNode('rgb', [
            new ListNode([
                new StringNode('red'),
                new ArgumentListNode(
                    [new StringNode('blue', true)],
                    'comma',
                    false,
                    ['tone' => new StringNode('green')],
                ),
            ], 'comma'),
            new MapNode([
                new MapPair(
                    new StringNode('primary'),
                    new NamedArgumentNode('accent', new StringNode('navy')),
                ),
            ]),
        ]);

        $compressed = (new NamedColorCompressor())->compress($value);

        expect($compressed)->toBeInstanceOf(FunctionNode::class);

        /** @var FunctionNode $compressed */
        $arguments = $compressed->arguments;

        expect($arguments[0])->toBeInstanceOf(ListNode::class)
            ->and($arguments[1])->toBeInstanceOf(MapNode::class);

        /** @var ListNode $list */
        $list = $arguments[0];

        expect($list->items[0])->toBeInstanceOf(ColorNode::class)
            ->and($list->items[1])->toBeInstanceOf(ArgumentListNode::class);

        /** @var ColorNode $firstListItem */
        $firstListItem = $list->items[0];

        expect($firstListItem->value)->toBe('#f00');

        /** @var ArgumentListNode $argumentList */
        $argumentList = $list->items[1];

        expect($argumentList->items[0])->toBeInstanceOf(StringNode::class)
            ->and($argumentList->keywords['tone'])->toBeInstanceOf(ColorNode::class);

        /** @var StringNode $quotedItem */
        $quotedItem = $argumentList->items[0];

        expect($quotedItem->value)->toBe('blue');

        /** @var ColorNode $keywordTone */
        $keywordTone = $argumentList->keywords['tone'];

        expect($keywordTone->value)->toBe('#008000');

        /** @var MapNode $map */
        $map = $arguments[1];

        expect($map->pairs[0]->value)->toBeInstanceOf(NamedArgumentNode::class);

        /** @var NamedArgumentNode $named */
        $named = $map->pairs[0]->value;

        expect($named->value)->toBeInstanceOf(ColorNode::class);

        /** @var ColorNode $namedValue */
        $namedValue = $named->value;

        expect($namedValue->value)->toBe('#000080');
    });
});
