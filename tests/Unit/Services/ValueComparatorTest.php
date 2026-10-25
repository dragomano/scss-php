<?php

declare(strict_types=1);

use Bugo\SCSS\Exceptions\IncompatibleUnitsException;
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
use Bugo\SCSS\Output\ValueSerializer;
use Bugo\SCSS\Runtime\CallableDefinition;
use Bugo\SCSS\Runtime\Environment;
use Bugo\SCSS\Runtime\FunctionReference;
use Bugo\SCSS\Runtime\MixinReference;
use Bugo\SCSS\Runtime\ModuleReference;
use Bugo\SCSS\Runtime\Scope;
use Bugo\SCSS\Services\AstValueFormatterInterface;
use Bugo\SCSS\Services\ValueComparator;
use Bugo\SCSS\Values\ValueFactory;

describe('ValueComparator', function () {
    beforeEach(function () {
        $this->factory = new ValueFactory();

        $formatter = new class ($this->factory) implements AstValueFormatterInterface {
            public function __construct(private readonly ValueFactory $factory) {}

            public function format(AstNode $node, Environment $env): string
            {
                return (new ValueSerializer())->serialize($this->factory->fromAst($node));
            }
        };

        $this->comparator = new ValueComparator($this->factory, $formatter);
        $this->env        = new Environment();
    });

    it('compares booleans colors lists maps and function identities for equality', function () {
        $trueNode       = new BooleanNode(true);
        $falseNode      = new BooleanNode(false);
        $sharedFunction = new FunctionNode('rgb', [new NumberNode(255), new NumberNode(0), new NumberNode(0)]);

        expect($this->comparator->compare($trueNode, '==', $trueNode, $this->env))->toBeTrue()
            ->and($this->comparator->compare($trueNode, '==', $falseNode, $this->env))->toBeFalse()
            ->and($this->comparator->compare(new ColorNode('#ABC'), '==', new ColorNode('#abc'), $this->env))->toBeTrue()
            ->and($this->comparator->compare(
                new ListNode([new StringNode('a'), new NumberNode(1)], 'space'),
                '==',
                new ListNode([new StringNode('a'), new NumberNode(1)], 'space'),
                $this->env,
            ))->toBeTrue()
            ->and($this->comparator->compare(
                new ListNode([new StringNode('a')], 'space', true),
                '==',
                new ListNode([new StringNode('a')], 'space', false),
                $this->env,
            ))->toBeFalse()
            ->and($this->comparator->compare(
                new MapNode([new MapPair(new StringNode('a'), new NumberNode(1))]),
                '==',
                new MapNode([new MapPair(new StringNode('a'), new NumberNode(1))]),
                $this->env,
            ))->toBeTrue()
            ->and($this->comparator->compare(
                new MapNode([new MapPair(new StringNode('a'), new NumberNode(1))]),
                '==',
                new MapNode([new MapPair(new StringNode('a'), new NumberNode(2))]),
                $this->env,
            ))->toBeFalse()
            ->and($this->comparator->compare($sharedFunction, '==', $sharedFunction, $this->env))->toBeTrue()
            ->and($this->comparator->compare(
                new FunctionNode('rgb', [new NumberNode(255), new NumberNode(0), new NumberNode(0)]),
                '==',
                new FunctionNode('rgb', [new NumberNode(255), new NumberNode(0), new NumberNode(0)]),
                $this->env,
            ))->toBeTrue()
            ->and($this->comparator->compare(
                new FunctionNode('rgb', [new NumberNode(255), new NumberNode(0), new NumberNode(0)]),
                '==',
                new FunctionNode('rgb', [new NumberNode(0), new NumberNode(0), new NumberNode(255)]),
                $this->env,
            ))->toBeFalse();
    });

    it('compares numbers with unit guards and conversions', function () {
        expect($this->comparator->compare(new NumberNode(1, 'px'), '==', new NumberNode(1), $this->env))->toBeFalse()
            ->and($this->comparator->compare(new NumberNode(1, 'px'), '==', new NumberNode(1, 'deg'), $this->env))->toBeFalse()
            ->and($this->comparator->compare(new NumberNode(2), '>', new NumberNode(1), $this->env))->toBeTrue()
            ->and($this->comparator->compare(new NumberNode(10, 'mm'), '==', new NumberNode(1, 'cm'), $this->env))->toBeTrue()
            ->and(fn() => $this->comparator->compare(new NumberNode(1, 'px'), '>', new NumberNode(1, 'deg'), $this->env))
            ->toThrow(IncompatibleUnitsException::class);
    });

    it('compares scalar values and normalizes numeric precision', function () {
        expect($this->comparator->compare(new StringNode('b'), '>', new StringNode('a'), $this->env))->toBeTrue()
            ->and($this->comparator->compare(new StringNode('a'), '<', new StringNode('b'), $this->env))->toBeTrue()
            ->and($this->comparator->compare(new StringNode('same'), '==', new StringNode('same'), $this->env))->toBeTrue()
            ->and($this->comparator->compare(new StringNode('same'), '!=', new StringNode('same'), $this->env))->toBeFalse()
            // Numbers within 1e-11 fuzzy-equal range (differ by 4e-12 < 5e-12): equal
            ->and($this->comparator->compare(new NumberNode(1.000000000004), '==', new NumberNode(1.0), $this->env))->toBeTrue()
            // Numbers outside 1e-11 range (differ by 4e-11): not equal per spec
            ->and($this->comparator->compare(new NumberNode(1.12345678906), '==', new NumberNode(1.1234567891), $this->env))->toBeFalse();
    });

    it('returns false for list and map mismatches at each comparison guard', function () {
        expect($this->comparator->compare(
            new ListNode([new StringNode('a')], 'space'),
            '==',
            new ListNode([new StringNode('a')], 'comma'),
            $this->env,
        ))->toBeFalse()
            ->and($this->comparator->compare(
                new ListNode([new StringNode('a')], 'space'),
                '==',
                new ListNode([new StringNode('a'), new StringNode('b')], 'space'),
                $this->env,
            ))->toBeFalse()
            ->and($this->comparator->compare(
                new ListNode([new StringNode('a')], 'space'),
                '==',
                new ListNode([new StringNode('b')], 'space'),
                $this->env,
            ))->toBeFalse()
            ->and($this->comparator->compare(
                new MapNode([new MapPair(new StringNode('a'), new NumberNode(1))]),
                '==',
                new MapNode([
                    new MapPair(new StringNode('a'), new NumberNode(1)),
                    new MapPair(new StringNode('b'), new NumberNode(2)),
                ]),
                $this->env,
            ))->toBeFalse()
            ->and($this->comparator->compare(
                new MapNode([new MapPair(new StringNode('a'), new NumberNode(1))]),
                '==',
                new MapNode([new MapPair(new StringNode('b'), new NumberNode(1))]),
                $this->env,
            ))->toBeFalse();
    });

    it('handles numeric inequality branches for incompatible and compatible values', function () {
        expect($this->comparator->compare(new NumberNode(1, 'px'), '!=', new NumberNode(1, 'deg'), $this->env))->toBeTrue()
            ->and($this->comparator->compare(new NumberNode(2), '==', new NumberNode(2), $this->env))->toBeTrue()
            ->and($this->comparator->compare(new NumberNode(2), '!=', new NumberNode(2), $this->env))->toBeFalse();
    });

    it('compares css functions independently of the color comparison path', function () {
        $first = new FunctionNode('custom', [new NumberNode(1, 'px')]);

        expect($this->comparator->compare($first, '==', $first, $this->env))->toBeTrue()
            ->and($this->comparator->compare($first, '==', new FunctionNode('custom', [new NumberNode(2, 'px')]), $this->env))->toBeFalse()
            ->and($this->comparator->compare($first, '==', new FunctionNode('custom', []), $this->env))->toBeFalse()
            ->and($this->comparator->compare($first, '==', new FunctionNode('custom', [new NumberNode(1, 'px')]), $this->env))->toBeTrue();
    });

    it('falls back to raw color comparison when colors cannot be parsed', function () {
        expect($this->comparator->compare(
            new ColorNode('not-a-color'),
            '==',
            new ColorNode('not-a-color'),
            $this->env,
        ))->toBeTrue()
            ->and($this->comparator->compare(
                new ColorNode('not-a-color'),
                '==',
                new ColorNode('different'),
                $this->env,
            ))->toBeFalse();
    });

    it('returns false when function nodes have different names', function () {
        expect($this->comparator->compare(
            new FunctionNode('rgb', [new NumberNode(1)]),
            '==',
            new FunctionNode('hsl', [new NumberNode(1)]),
            $this->env,
        ))->toBeFalse();
    });

    it('detects direct none channel arguments on function nodes', function () {
        expect($this->comparator->compare(
            new FunctionNode('rgb', [new NumberNode(1), new StringNode('none'), new NumberNode(3)]),
            '==',
            new FunctionNode('rgb', [new NumberNode(1), new NumberNode(0), new NumberNode(3)]),
            $this->env,
        ))->toBeFalse();
    });

    it('treats powerless missing channels as insignificant during cross type equality', function () {
        $hueNone = new FunctionNode('hsl', [new ListNode([
            new NumberNode(120),
            new StringNode('none'),
            new NumberNode(0),
        ], 'space')]);

        $lightnessNone = new FunctionNode('hsl', [new ListNode([
            new NumberNode(120),
            new NumberNode(0),
            new StringNode('none'),
        ], 'space')]);

        $nonChannelNone = new FunctionNode('hsl', [new ListNode([
            new NumberNode(120),
            new NumberNode(0),
            new NumberNode(0),
            new StringNode('none'),
        ], 'space')]);

        expect($this->comparator->compare($hueNone, '==', new ColorNode('red'), $this->env))->toBeFalse()
            ->and($this->comparator->compare($lightnessNone, '==', new ColorNode('red'), $this->env))->toBeFalse()
            ->and($this->comparator->compare($nonChannelNone, '==', new ColorNode('red'), $this->env))->toBeFalse()
            ->and($this->comparator->compare(new FunctionNode('hwb', [new ListNode([
                new StringNode('none'),
                new NumberNode(60),
                new NumberNode(40),
            ], 'space')]), '==', new ColorNode('red'), $this->env))->toBeFalse()
            ->and($this->comparator->compare(new FunctionNode('hwb', [new ListNode([
                new StringNode('none'),
                new NumberNode(60),
                new NumberNode(40),
                new StringNode('none'),
            ], 'space')]), '==', new ColorNode('red'), $this->env))->toBeFalse();
    });

    it('handles null channel values during missing channel checks', function () {
        $hueNone = new FunctionNode('hsl', [new ListNode([
            new StringNode('none'),
            new StringNode('sat'),
            new NumberNode(50),
        ], 'comma')]);

        expect($this->comparator->compare($hueNone, '==', new ColorNode('red'), $this->env))->toBeFalse();
    });

    it('returns false when function or mixin references differ by lock state', function () {
        $definition = new CallableDefinition([], [], new Scope(), 1);

        expect($this->comparator->compare(
            new FunctionReference('a', lockedDefinition: $definition),
            '==',
            new FunctionReference('a'),
            $this->env,
        ))->toBeFalse()
            ->and($this->comparator->compare(
                new MixinReference('a', $definition),
                '==',
                new MixinReference('a'),
                $this->env,
            ))->toBeFalse();
    });

    it('compares non numeric values with inclusive operators', function () {
        expect($this->comparator->compare(new StringNode('a'), '<=', new StringNode('b'), $this->env))->toBeTrue();
    });
    it('compares ready containers without formatting and ignores map pair order', function () {
        $comparator = new ValueComparator($this->factory, new class implements AstValueFormatterInterface {
            public function format(AstNode $node, Environment $env): string
            {
                throw new LogicException('Equality must not format ready values.');
            }
        });
        $left = new MapNode([
            new MapPair(new StringNode('size'), new ListNode([new NumberNode(1, 'in'), new NullNode()], 'comma')),
            new MapPair(new StringNode('enabled'), new BooleanNode(false)),
        ]);
        $right = new MapNode([
            new MapPair(new StringNode('enabled'), new BooleanNode(false)),
            new MapPair(new StringNode('size'), new ListNode([new NumberNode(96, 'px'), new NullNode()], 'comma')),
        ]);

        expect($comparator->compare($left, '==', $right, $this->env))->toBeTrue()
            ->and($comparator->compare($left, '!=', $right, $this->env))->toBeFalse()
            ->and($comparator->compare(new StringNode(' A ', true), '==', new StringNode('a'), $this->env))->toBeFalse()
            ->and($comparator->compare(new BooleanNode(false), '==', new NullNode(), $this->env))->toBeFalse();
    });

    it('preserves reference identity independently of names and captured scopes', function () {
        $scope      = new Scope();
        $definition = new CallableDefinition([], [], $scope, 1);
        $other      = new CallableDefinition([], [], $scope, 1);

        expect($this->comparator->compare(
            new FunctionReference('original', lockedDefinition: $definition),
            '==',
            new FunctionReference('alias', capturedScope: new Scope(), lockedDefinition: $definition),
            $this->env,
        ))->toBeTrue()
            ->and($this->comparator->compare(
                new FunctionReference('same', lockedDefinition: $definition),
                '==',
                new FunctionReference('same', lockedDefinition: $other),
                $this->env,
            ))->toBeFalse()
            ->and($this->comparator->compare(new FunctionReference('f', 'one'), '==', new FunctionReference('f', 'two'), $this->env))->toBeFalse()
            ->and($this->comparator->compare(new MixinReference('a', $definition), '==', new MixinReference('b', $definition), $this->env))->toBeTrue()
            ->and($this->comparator->compare(new MixinReference('a', $definition), '==', new MixinReference('a', $other), $this->env))->toBeFalse()
            ->and($this->comparator->compare(new ModuleReference($scope), '==', new ModuleReference($scope), $this->env))->toBeTrue()
            ->and($this->comparator->compare(new ModuleReference($scope), '==', new ModuleReference(new Scope()), $this->env))->toBeFalse()
            ->and($this->comparator->compare(new ModuleReference(), '==', new ModuleReference(), $this->env))->toBeFalse()
            ->and($this->comparator->compare(new ModuleReference(builtinName: 'sass:math'), '==', new ModuleReference(builtinName: 'sass:math'), $this->env))->toBeTrue()
            ->and($this->comparator->compare(new ModuleReference($scope), '==', new ModuleReference(builtinName: 'sass:math'), $this->env))->toBeFalse();
    });

    it('passes fallback formatting the original node and environment without evaluating it', function () {
        $left  = new VariableReferenceNode('left');
        $right = new VariableReferenceNode('right');

        $formatter = new class ($left, $right, $this->env) implements AstValueFormatterInterface {
            public array $formatted = [];

            public function __construct(
                private readonly AstNode $left,
                private readonly AstNode $right,
                private readonly Environment $env,
            ) {}

            public function format(AstNode $node, Environment $env): string
            {
                expect($env)->toBe($this->env);
                $this->formatted[] = $node;

                return match ($node) {
                    $this->left => 'a',
                    $this->right => 'b',
                    default => throw new LogicException('Unexpected node.'),
                };
            }
        };

        $comparator = new ValueComparator($this->factory, $formatter);

        expect($comparator->compare($left, '<', $right, $this->env))->toBeTrue()
            ->and($formatter->formatted)->toBe([$left, $right]);
    });
});
