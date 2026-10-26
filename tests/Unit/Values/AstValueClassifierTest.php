<?php

declare(strict_types=1);

use Bugo\SCSS\Nodes\ArgumentListNode;
use Bugo\SCSS\Nodes\AstNode;
use Bugo\SCSS\Nodes\BooleanNode;
use Bugo\SCSS\Nodes\ColorNode;
use Bugo\SCSS\Nodes\FunctionNode;
use Bugo\SCSS\Nodes\ListNode;
use Bugo\SCSS\Nodes\MapNode;
use Bugo\SCSS\Nodes\NullNode;
use Bugo\SCSS\Nodes\NumberNode;
use Bugo\SCSS\Nodes\StringNode;
use Bugo\SCSS\Runtime\MixinReference;
use Bugo\SCSS\Runtime\ModuleReference;
use Bugo\SCSS\Runtime\Scope;
use Bugo\SCSS\Values\AstValueClassifier;
use Bugo\SCSS\Values\SassValueType;

describe('AstValueClassifier', function () {
    it('classifies Sass value nodes', function () {
        expect(AstValueClassifier::fromNode(new NumberNode(1))->value)->toBe('number')
            ->and(AstValueClassifier::fromNode(new ColorNode('#abc'))->value)->toBe('color')
            ->and(AstValueClassifier::fromNode(new ArgumentListNode())->value)->toBe('arglist')
            ->and(AstValueClassifier::fromNode(new ListNode([]))->value)->toBe('list')
            ->and(AstValueClassifier::fromNode(new MapNode([]))->value)->toBe('map')
            ->and(AstValueClassifier::fromNode(new FunctionNode('calc'))->value)->toBe('calculation')
            ->and(AstValueClassifier::fromNode(new FunctionNode('fn'))->value)->toBe('function')
            ->and(AstValueClassifier::fromNode(new MixinReference('button'))->value)->toBe('mixin')
            ->and(AstValueClassifier::fromNode(new ModuleReference(builtinName: 'meta'))->value)->toBe('module')
            ->and(AstValueClassifier::fromNode(new ModuleReference(scope: new Scope()))->value)->toBe('module')
            ->and(AstValueClassifier::fromNode(new BooleanNode(true))->value)->toBe('bool')
            ->and(AstValueClassifier::fromNode(new NullNode())->value)->toBe('null')
            ->and(AstValueClassifier::fromNode(new StringNode('abc'))->value)->toBe('string');
    });

    it('falls back to string for unsupported nodes', function () {
        expect(AstValueClassifier::fromNode(new class extends AstNode {})->value)->toBe('string');
    });

    it('classifies the empty-list map marker without converting its children', function () {
        expect(AstValueClassifier::fromNode(new MapNode([], true)))->toBe(SassValueType::List)
            ->and(AstValueClassifier::fromNode(new MapNode()))->toBe(SassValueType::Map);
    });
});
