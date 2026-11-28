<?php

declare(strict_types=1);

use Bugo\SCSS\Builtins\Color\Support\ColorChannelList;
use Bugo\SCSS\Exceptions\InvalidColorChannelsException;
use Bugo\SCSS\Nodes\ListNode;
use Bugo\SCSS\Nodes\NamedArgumentNode;
use Bugo\SCSS\Nodes\NumberNode;
use Bugo\SCSS\Nodes\StringNode;

describe('Color channel alpha syntax', function () {
    it('keeps comma-channel arithmetic outside the protected alpha boundary', function () {
        expect(ColorChannelList::preservesCallAlpha('rgb', 1))->toBeTrue()
            ->and(ColorChannelList::preservesCallAlpha('rgba', 4))->toBeFalse()
            ->and(ColorChannelList::preservesCallAlpha('hsl', 3))->toBeFalse()
            ->and(ColorChannelList::preservesCallAlpha('hsla', 1))->toBeTrue()
            ->and(ColorChannelList::preservesCallAlpha('lab', 1))->toBeTrue()
            ->and(ColorChannelList::preservesCallAlpha('custom', 1))->toBeFalse();
    });

    it('protects the final alpha separator before argument evaluation', function () {
        $lightness = new NumberNode(50, '%');

        $input = new ListNode([
            $lightness,
            new NumberNode(10),
            new NumberNode(20),
            new StringNode('/'),
            new NumberNode(0.5),
        ], 'space');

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

    it('reports an alpha separator with no following expression', function () {
        $input = new ListNode([new NumberNode(1), new StringNode('/')]);

        expect(fn() => ColorChannelList::preserveAlpha($input))->toThrow(
            InvalidColorChannelsException::class,
        );
    });

    it('leaves comma lists and non-final slash operators for ordinary evaluation', function () {
        $components = [
            new NumberNode(1),
            new StringNode('/'),
            new NumberNode(2),
            new NumberNode(3),
        ];
        $comma = new ListNode($components, 'comma');
        $space = new ListNode($components);

        expect(ColorChannelList::preserveAlpha($comma))->toBe($comma)
            ->and(ColorChannelList::preserveAlpha($space))->toBe($space);
    });
});
