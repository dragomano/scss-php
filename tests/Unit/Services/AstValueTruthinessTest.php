<?php

declare(strict_types=1);

use Bugo\SCSS\Nodes\ArgumentListNode;
use Bugo\SCSS\Nodes\AstNode;
use Bugo\SCSS\Nodes\BooleanNode;
use Bugo\SCSS\Nodes\ColorNode;
use Bugo\SCSS\Nodes\FunctionNode;
use Bugo\SCSS\Nodes\ListNode;
use Bugo\SCSS\Nodes\MapNode;
use Bugo\SCSS\Nodes\MapPair;
use Bugo\SCSS\Nodes\NullNode;
use Bugo\SCSS\Nodes\NumberNode;
use Bugo\SCSS\Nodes\StringNode;
use Bugo\SCSS\Nodes\VariableReferenceNode;
use Bugo\SCSS\Services\AstValueTruthiness;

describe('AST truthiness boundary', function () {
    it('treats only false and null as false', function (AstNode $value, bool $expected) {
        expect(AstValueTruthiness::isTruthy($value))->toBe($expected);
    })->with([
        'false'                  => [new BooleanNode(false), false],
        'null'                   => [new NullNode(), false],
        'true'                   => [new BooleanNode(true), true],
        'zero'                   => [new NumberNode(0), true],
        'negative number'        => [new NumberNode(-1), true],
        'empty unquoted string'  => [new StringNode(''), true],
        'empty quoted string'    => [new StringNode('', true), true],
        'string false'           => [new StringNode('false'), true],
        'string null'            => [new StringNode('null', true), true],
        'color'                  => [new ColorNode('#000000'), true],
        'empty list'             => [new ListNode(), true],
        'list of false values'   => [new ListNode([new BooleanNode(false), new NullNode()]), true],
        'empty argument list'    => [new ArgumentListNode(), true],
        'empty map'              => [new MapNode(), true],
        'map containing false'   => [new MapNode([new MapPair(new StringNode('key'), new BooleanNode(false))]), true],
        'calculation'            => [new FunctionNode('calc', [new NumberNode(0)]), true],
        'unresolved syntax'      => [new VariableReferenceNode('name'), true],
        'unresolved call syntax' => [new FunctionNode('unresolved', [new VariableReferenceNode('missing')]), true],
        'nested unresolved call' => [new ListNode([new FunctionNode('unresolved', [new VariableReferenceNode('missing')])]), true],
    ]);
});
