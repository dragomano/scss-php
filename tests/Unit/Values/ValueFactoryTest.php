<?php

declare(strict_types=1);

use Bugo\SCSS\Nodes\ArgumentListNode;
use Bugo\SCSS\Nodes\AstNode;
use Bugo\SCSS\Nodes\FunctionNode;
use Bugo\SCSS\Nodes\ListNode;
use Bugo\SCSS\Nodes\MapNode;
use Bugo\SCSS\Nodes\MapPair;
use Bugo\SCSS\Nodes\NumberNode;
use Bugo\SCSS\Nodes\ReturnNode;
use Bugo\SCSS\Nodes\RootNode;
use Bugo\SCSS\Nodes\RuleNode;
use Bugo\SCSS\Nodes\StringNode;
use Bugo\SCSS\Nodes\VariableReferenceNode;
use Bugo\SCSS\Output\ValueSerializer;
use Bugo\SCSS\Values\SassList;
use Bugo\SCSS\Values\SassMap;
use Bugo\SCSS\Values\SassNumber;
use Bugo\SCSS\Values\SassString;
use Bugo\SCSS\Values\ValueFactory;

describe('ValueFactory', function () {
    beforeEach(function () {
        $this->factory = new ValueFactory();
    });

    it('uses formatter for unsupported ast nodes', function () {
        $node = new class extends AstNode {};

        $value = $this->factory->fromAst(
            $node,
            static fn(AstNode $node): string => $node::class,
        );

        expect($value)->toBeInstanceOf(SassString::class)
            ->and((new ValueSerializer())->serialize($value))->toContain('AstNode@anonymous');
    });

    it('rejects unsupported ast nodes without a formatter and remains reusable', function () {
        $node = new class extends AstNode {};

        expect(fn() => $this->factory->fromAst($node))
            ->toThrow(
                LogicException::class,
                'Cannot construct a Sass value from ' . $node::class . '.',
            );
        expect($this->factory->fromAst(new NumberNode(0)))->toEqual(new SassNumber(0));
    });

    it(
        'rejects raw syntax at every recursive construction boundary',
        function (Closure $create, Closure $wrap) {
            $invalid = $create();
            $node    = $wrap($invalid);

            expect(fn() => $this->factory->fromAst($node))
                ->toThrow(
                    LogicException::class,
                    'Cannot construct a Sass value from ' . $invalid::class . '.',
                );
            expect($this->factory->fromAst(new StringNode('ready', true)))->toEqual(
                new SassString('ready', true),
            );
        },
    )->with([
        [fn(): AstNode => new RootNode()],
        [fn(): AstNode => new RuleNode('.rule')],
        [fn(): AstNode => new ReturnNode(new NumberNode(1))],
        [fn(): AstNode => new VariableReferenceNode('unresolved')],
    ])->with([
        [fn(AstNode $node): AstNode => $node],
        [fn(AstNode $node): AstNode => new ListNode([$node])],
        [fn(AstNode $node): AstNode => new ArgumentListNode(
            [],
            keywords: ['raw_name' => $node],
        )],
        [fn(AstNode $node): AstNode => new MapNode([
            new MapPair(new StringNode('key'), $node),
        ])],
        [fn(AstNode $node): AstNode => new MapNode([new MapPair($node, new NumberNode(1))])],
        [fn(AstNode $node): AstNode => new FunctionNode('custom', [$node])],
        [fn(AstNode $node): AstNode => new FunctionNode('calc', [
            new ListNode([new NumberNode(1), new StringNode('+'), $node]),
        ])],
    ]);

    it('preserves the explicit formatting boundary for nested unsupported syntax', function () {
        $source = new VariableReferenceNode('value');
        $node   = new ListNode([new NumberNode(2), $source], 'comma');
        $seen   = [];

        $formatted = $this->factory->fromAst(
            $node,
            function (AstNode $inner) use (&$seen): string {
                $seen[] = $inner;

                return 'formatted';
            },
        );

        expect($seen)->toBe([$source]);
        expect((new ValueSerializer())->serialize($formatted))->toBe('2, formatted');
        expect($node->items[1])->toBe($source);
    });

    it('converts map ast nodes to sass maps with recursive pair values', function () {
        $node = new MapNode([
            new MapPair(new StringNode('width'), new NumberNode(10, 'px')),
            new MapPair(new StringNode('nested'), new MapNode([
                new MapPair(new StringNode('color'), new StringNode('red')),
            ])),
        ]);

        /** @var SassMap $value */
        $value = $this->factory->fromAst($node);

        expect($value)->toBeInstanceOf(SassMap::class)
            ->and((new ValueSerializer())->serialize($value))->toBe(
                '(width: 10px, nested: (color: red))',
            );
    });

    it('preserves empty list aliases and empty maps as distinct value types', function () {
        $list = new MapNode(isEmptyList: true);
        $map  = new MapNode();

        expect($this->factory->fromAst($list))->toEqual(new SassList())
            ->and($this->factory->fromAst($map))->toEqual(new SassMap([]))
            ->and($this->factory->fromAst(new ListNode([$list, $map], 'comma')))
            ->toEqual(new SassList([new SassList(), new SassMap([])], 'comma'));
    });
});
