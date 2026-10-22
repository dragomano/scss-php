<?php

declare(strict_types=1);

use Bugo\SCSS\Builtins\Color\Support\ColorChannelList;
use Bugo\SCSS\Nodes\ColorNode;
use Bugo\SCSS\Nodes\FunctionNode;
use Bugo\SCSS\Nodes\ListNode;
use Bugo\SCSS\Nodes\MapNode;
use Bugo\SCSS\Nodes\NamedArgumentNode;
use Bugo\SCSS\Nodes\NullNode;
use Bugo\SCSS\Nodes\NumberNode;
use Bugo\SCSS\Nodes\StringNode;
use Bugo\SCSS\Runtime\ColorFunctionValue;
use Bugo\SCSS\Runtime\FunctionReference;

describe('ColorChannelList', function () {
    it('reports a compound alpha unit with a symbolic channel operand', function () {
        $channel  = new FunctionNode('var', [new StringNode('--channel')]);
        $alpha    = new NumberNode(0.5, 'px/em');
        $snapshot = serialize([$channel, $alpha]);

        expect(ColorChannelList::symbolicDivisionUnit($channel, $alpha))->toBe('px/em')
            ->and(serialize([$channel, $alpha]))->toBe($snapshot);
    });

    it('recognizes symbolic divisions and singleton var channel lists', function () {
        $variable = new FunctionNode('var', [new StringNode('--channel')]);
        $division = new ListNode([$variable, new StringNode('/'), new NumberNode(0.5)], 'space');
        $nested   = new ListNode([$division, new StringNode('/'), new NumberNode(0.2)], 'space');
        $snapshot = serialize($nested);

        expect(ColorChannelList::isSpecialNumberNode($nested))->toBeTrue()
            ->and(ColorChannelList::isVarNode($nested))->toBeTrue()
            ->and(ColorChannelList::isVarNode(new ListNode([$variable], 'space')))->toBeTrue()
            ->and(ColorChannelList::isVarNode(new ListNode([4 => $variable], 'space')))->toBeTrue()
            ->and(ColorChannelList::isVarNode(new ListNode([$variable], 'space', true)))->toBeFalse()
            ->and(ColorChannelList::isSpecialNumberNode(new ListNode([$variable, new NumberNode(1)], 'space')))->toBeFalse()
            ->and(serialize($nested))->toBe($snapshot);
    });

    it('keeps comma-channel arithmetic outside the protected alpha boundary', function () {
        expect(ColorChannelList::preservesCallAlpha('rgb', 1))->toBeTrue()
            ->and(ColorChannelList::preservesCallAlpha('rgba', 4))->toBeFalse()
            ->and(ColorChannelList::preservesCallAlpha('hsl', 3))->toBeFalse()
            ->and(ColorChannelList::preservesCallAlpha('hsla', 1))->toBeTrue()
            ->and(ColorChannelList::preservesCallAlpha('lab', 1))->toBeTrue()
            ->and(ColorChannelList::preservesCallAlpha('custom', 1))->toBeFalse();
    });

    it('reads the compound unit only from the final symbolic division operands', function () {
        $missing    = new StringNode('none');
        $product    = new NumberNode(1, 'px*px', false);
        $ratio      = new NumberNode(1, 'px/s', false);
        $snapshot   = serialize([$missing, $product, $ratio]);

        expect(ColorChannelList::symbolicDivisionUnit($missing, $product))->toBe('px*px')
            ->and(ColorChannelList::symbolicDivisionUnit($ratio, new NullNode()))->toBe('px/s')
            ->and(ColorChannelList::symbolicDivisionUnit($product, null))->toBeNull()
            ->and(ColorChannelList::symbolicDivisionUnit($product, new NumberNode(0.5)))->toBeNull()
            ->and(ColorChannelList::symbolicDivisionUnit($missing, new NumberNode(1, 'px')))->toBeNull()
            ->and(ColorChannelList::symbolicDivisionUnit($missing, new NumberNode(1)))->toBeNull()
            ->and(serialize([$missing, $product, $ratio]))->toBe($snapshot);
    });

    it('keeps color division and executable values outside symbolic channel expansion', function () {
        $number    = new NumberNode(1, 'px/s');
        $color     = new ColorFunctionValue(new FunctionNode('calc', []), 'lab', [50.0, 10.0, 20.0], 1.0);
        $reference = new FunctionReference('rgb');

        expect(ColorChannelList::symbolicDivisionUnit(new ColorNode('red'), $number))->toBeNull()
            ->and(ColorChannelList::symbolicDivisionUnit($color, $number))->toBeNull()
            ->and(ColorChannelList::symbolicDivisionUnit($reference, $number))->toBeNull()
            ->and(ColorChannelList::symbolicDivisionUnit($number, $reference))->toBeNull()
            ->and(ColorChannelList::symbolicDivisionUnit($number, new ColorNode('red')))->toBe('px/s')
            ->and(ColorChannelList::symbolicDivisionUnit($number, $color))->toBe('px/s');
    });

    it('keeps computed colors out of numeric and var classification regardless of presentation', function (string $name) {
        $value    = new ColorFunctionValue(new FunctionNode($name, []), 'lab', [50.0, 10.0, 20.0], 0.7);
        $snapshot = serialize($value);

        expect(ColorChannelList::isSpecialNumberNode($value))->toBeFalse()
            ->and(ColorChannelList::isSpecialChannelNode($value))->toBeFalse()
            ->and(ColorChannelList::isCssIfFunction($value))->toBeFalse()
            ->and(ColorChannelList::isVarNode($value))->toBeFalse()
            ->and(serialize($value))->toBe($snapshot);
    })->with(['calc', 'round', 'var', 'if']);

    it('distinguishes calculation channels from special slash operands', function () {
        $round = new FunctionNode('round', [new StringNode('var(--x)')]);
        $cssIf = new FunctionNode('if', [], modernSyntax: true);

        expect(ColorChannelList::isSpecialChannelNode($round))->toBeTrue()
            ->and(ColorChannelList::isSpecialNumberNode($round))->toBeFalse()
            ->and(ColorChannelList::isSpecialChannelNode($cssIf))->toBeTrue()
            ->and(ColorChannelList::isSpecialNumberNode($cssIf))->toBeTrue()
            ->and(ColorChannelList::isSpecialChannelNode(new FunctionNode('if', [])))->toBeFalse()
            ->and(ColorChannelList::isSpecialChannelNode(new StringNode('if(style(--x: y): 1; else: 2)')))->toBeTrue()
            ->and(ColorChannelList::isSpecialChannelNode(new StringNode('if(style(--x: y): 1; else: 2)', true)))->toBeFalse()
            ->and(ColorChannelList::isSpecialChannelNode(new StringNode('if(foo)')))->toBeTrue()
            ->and(ColorChannelList::isSpecialChannelNode(new StringNode('if(foo: bar')))->toBeTrue()
            ->and(ColorChannelList::isSpecialChannelNode(new StringNode('round(var(--x))')))->toBeFalse()
            ->and(ColorChannelList::isSpecialChannelNode(new FunctionNode('foo', [])))->toBeFalse()
            ->and(ColorChannelList::isMissingChannelNode(new StringNode('none')))->toBeTrue()
            ->and(ColorChannelList::isMissingChannelNode(new StringNode('none', true)))->toBeFalse();
    });

    it('recognizes literal CSS if prefixes without parsing their body', function (string $value) {
        expect(ColorChannelList::isCssIfFunction(new StringNode($value)))->toBeTrue()
            ->and(ColorChannelList::isSpecialNumberNode(new StringNode($value)))->toBeTrue()
            ->and(ColorChannelList::isCssIfFunction(new StringNode($value, true)))->toBeFalse()
            ->and(ColorChannelList::isCssIfFunction(new StringNode(' ' . $value)))->toBeFalse();
    })->with(['if(foo)', 'IF(foo)', 'if(foo; bar)', 'if(foo: bar', 'if(foo)stuff']);

    it('collapses numeric divisions while retaining input nodes and list flags', function () {
        $unchanged = new NumberNode(210);

        $input = new ListNode([
            $unchanged,
            new ListNode([new NumberNode(40, '%'), new StringNode('/'), new NumberNode(0.5)], 'space'),
        ], 'space', parenthesized: 2, isComputed: true);

        $snapshot = serialize($input);
        $result   = ColorChannelList::collapseDivision($input);

        expect($result)->toBeInstanceOf(ListNode::class);
        /** @var ListNode $result */
        expect($result->items[0])->toBe($unchanged)
            ->and($result->items[1])->toBeInstanceOf(NumberNode::class);
        /** @var NumberNode $divided */
        $divided = $result->items[1];

        expect($divided->value)->toBe(80.0)
            ->and($divided->unit)->toBe('%')
            ->and($result->parenthesized)->toBe(2)
            ->and($result->isComputed)->toBeTrue()
            ->and(serialize($input))->toBe($snapshot);
    });

    it('protects the final alpha separator before argument evaluation', function () {
        $lightness = new NumberNode(50, '%');

        $input = new ListNode([$lightness, new NumberNode(10), new NumberNode(20), new StringNode('/'), new NumberNode(0.5)], 'space');

        $snapshot = serialize($input);
        $result   = ColorChannelList::preserveAlpha(new NamedArgumentNode('channels', $input));

        expect($result)->toBeInstanceOf(NamedArgumentNode::class);

        /** @var NamedArgumentNode $result */
        expect($result->name)->toBe('channels')
            ->and($result->value)->toBeInstanceOf(ListNode::class);

        /** @var ListNode $value */
        $value = $result->value;

        expect($value->separator)->toBe('slash')
            ->and($value->items[0])->toBeInstanceOf(ListNode::class);

        /** @var ListNode $components */
        $components = $value->items[0];

        expect($components->items[0])->toBe($lightness)
            ->and($value->items[1])->toBe($input->items[4])
            ->and(serialize($input))->toBe($snapshot);
    });

    it('projects one visible CSS operand without changing list metadata or children', function () {
        $number   = new NumberNode(0.5);
        $input    = new ListNode([new NullNode(), new ListNode([new MapNode(isEmptyList: true), $number, new StringNode('')], 'comma')], parenthesized: 2, isComputed: true);
        $snapshot = serialize($input);

        expect(ColorChannelList::unwrapCssSingleton($input))->toBe($number)
            ->and(serialize($input))->toBe($snapshot);

        foreach ([new ListNode([new NullNode(), new ListNode([])]), new ListNode([$number, new NumberNode(1)]), new ListNode([$number], bracketed: true), new StringNode('null'), new StringNode('', true)] as $unchanged) {
            expect(ColorChannelList::unwrapCssSingleton($unchanged))->toBe($unchanged);
        }
    });

    it('retains list provenance for a compound numeric alpha beside a numeric channel', function () {
        $channel  = new NumberNode(30);
        $number   = new NumberNode(1, 'px/s');
        $alpha    = new ListNode([$number, new NullNode()]);
        $snapshot = serialize($alpha);

        expect(ColorChannelList::symbolicDivisionUnit($channel, $alpha))->toBe('px/s')
            ->and(ColorChannelList::symbolicDivisionUnit($channel, $number))->toBeNull()
            ->and(serialize($alpha))->toBe($snapshot);
    });

    it('recognizes whole-channel substitutions independently of constructor families', function () {
        foreach ([new FunctionNode('VAR', []), new FunctionNode('attr', []), new StringNode('VaR(foo)'), new StringNode('attr(x)')] as $node) {
            expect(ColorChannelList::canExpandChannels($node))->toBeTrue();
        }

        $color    = new ColorFunctionValue(new FunctionNode('var', []), 'lab', [50.0, 10.0, 20.0], 1.0);
        $snapshot = serialize($color);

        foreach ([$color, new NumberNode(1), new StringNode('var(--all)', true), new StringNode(' var(--all)'), new FunctionNode('env', []), new FunctionNode('round', [])] as $node) {
            expect(ColorChannelList::canExpandChannels($node))->toBeFalse();
        }

        expect(serialize($color))->toBe($snapshot);
    });

    it('unwraps only the final channel when a slash alpha exists and retains child identity', function () {
        $first    = new ListNode([new NumberNode(10), new NullNode()]);
        $number   = new NumberNode(20);
        $last     = new ListNode([new MapNode(isEmptyList: true), $number], 'comma', parenthesized: 2, isComputed: true);
        $items    = [$first, $last];
        $snapshot = serialize($items);
        $result   = ColorChannelList::unwrapSlashChannel($items, new NumberNode(0.5));

        expect($result)->toBe([$first, $number])
            ->and(ColorChannelList::unwrapSlashChannel($items, null))->toBe($items)
            ->and(ColorChannelList::unwrapSlashChannel([], new NullNode()))->toBe([])
            ->and(serialize($items))->toBe($snapshot);

        foreach ([new NumberNode(1), new ListNode([], bracketed: true), new ListNode([new NumberNode(1), new NumberNode(2)]), new ListNode([new NullNode()])] as $unchanged) {
            expect(ColorChannelList::unwrapSlashChannel([$unchanged], new NumberNode(0.5)))->toBe([$unchanged]);
        }
    });

    it('reads compound units from either explicit operand while preserving list provenance', function () {
        $product  = new NumberNode(1, 'px*px');
        $ratio    = new NumberNode(1, 'px/s');
        $left     = new ListNode([$product, new NullNode()]);
        $right    = new ListNode([$ratio, new NullNode()]);
        $unitless = new ListNode([new NumberNode(0.5), new NullNode()]);
        $snapshot = serialize([$left, $right, $unitless]);

        expect(ColorChannelList::symbolicDivisionUnit($left, $right))->toBe('px/s')
            ->and(ColorChannelList::symbolicDivisionUnit($left, new NumberNode(0.5)))->toBe('px*px')
            ->and(ColorChannelList::symbolicDivisionUnit($unitless, $product))->toBe('px*px')
            ->and(ColorChannelList::symbolicDivisionUnit($product, $unitless))->toBe('px*px')
            ->and(ColorChannelList::symbolicDivisionUnit($product, $ratio))->toBeNull()
            ->and(serialize([$left, $right, $unitless]))->toBe($snapshot);
    });
});
