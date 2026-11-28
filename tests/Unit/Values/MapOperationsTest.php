<?php

declare(strict_types=1);

use Bugo\SCSS\Nodes\MapNode;
use Bugo\SCSS\Nodes\MapPair;
use Bugo\SCSS\Nodes\NumberNode;
use Bugo\SCSS\Nodes\StringNode;
use Bugo\SCSS\Output\ValueSerializer;
use Bugo\SCSS\Values\SassArgumentList;
use Bugo\SCSS\Values\SassList;
use Bugo\SCSS\Values\SassMap;
use Bugo\SCSS\Values\SassNull;
use Bugo\SCSS\Values\SassNumber;
use Bugo\SCSS\Values\SassString;
use Bugo\SCSS\Values\ValueFactory;

describe('typed map and list operations', function () {
    it('distinguishes a missing key from an existing null value', function () {
        $key = new SassString('a', true);
        $map = new SassMap([['key' => $key, 'value' => SassNull::instance()]]);

        expect($map->hasKey(new SassString('a')))->toBeTrue()
            ->and($map->get(new SassString('a')))->toBe(SassNull::instance())
            ->and($map->hasKey(new SassString('missing')))->toBeFalse()
            ->and($map->get(new SassString('missing')))->toBeNull();
    });

    it(
        'keeps numeric string and unit keys distinct without css or php key coercion',
        function () {
            $map = (new SassMap([]))
                ->withValue(new SassNumber(1), new SassString('number'))
                ->withValue(new SassString('1'), new SassString('string'))
                ->withValue(new SassNumber(1, 'in'), new SassString('inches'))
                ->withValue(new SassNumber(96, 'px'), new SassString('pixels'));

            expect($map->pairs)->toHaveCount(4)
                ->and($map->get(new SassNumber(1)))->toEqual(new SassString('number'))
                ->and($map->get(new SassString('1')))->toEqual(new SassString('string'))
                ->and($map->get(new SassNumber(1, 'in')))->toEqual(new SassString('inches'))
                ->and($map->get(new SassNumber(96, 'px')))->toEqual(new SassString('pixels'));
        },
    );

    it('updates the value without changing the original key position or snapshot', function () {
        $key   = new SassString('a', true);
        $value = new SassNumber(1.123456789011, 'px');

        $map = new SassMap([
            ['key' => $key, 'value' => $value],
            ['key' => new SassString('b'), 'value' => new SassNumber(2)],
        ]);

        $updated = $map->withValue(new SassString('a'), new SassNumber(3));

        expect($updated->pairs[0]['key'])->toBe($key)
            ->and($updated->get($key))->toEqual(new SassNumber(3))
            ->and($map->get($key))->toBe($value)
            ->and($updated->keys()->items)->toEqual([$key, new SassString('b')])
            ->and($map->keys()->separator)->toBe('comma');
    });

    it('removes a key while preserving dense order and the source map', function () {
        $map = (new SassMap([]))
            ->withValue(new SassString('a'), new SassNumber(1))
            ->withValue(new SassString('b'), new SassNumber(2))
            ->withValue(new SassString('c'), new SassNumber(3));

        $removed = $map->withoutKey(new SassString('b'));

        expect($removed->pairs)->toBe([
            ['key' => $map->pairs[0]['key'], 'value' => $map->pairs[0]['value']],
            ['key' => $map->pairs[2]['key'], 'value' => $map->pairs[2]['value']],
        ])
            ->and($removed->withoutKey(new SassString('missing')))->toBe($removed)
            ->and($map->hasKey(new SassString('b')))->toBeTrue();
    });

    it('merges immutable maps with left positions and right replacement values', function () {
        $leftKey = new SassString('a', true);
        $left    = new SassMap([['key' => $leftKey, 'value' => new SassNumber(1)]]);

        $right = new SassMap([
            ['key' => new SassString('a'), 'value' => new SassNumber(2)],
            ['key' => new SassString('b'), 'value' => new SassList(
                [
                    new SassString('x'),
                ],
                'comma',
                true,
            )],
        ]);

        $merged = $left->merge($right);

        expect($merged->pairs[0]['key'])->toBe($leftKey)
            ->and($merged->values()->items)->toBe(
                [$right->pairs[0]['value'], $right->pairs[1]['value']],
            )
            ->and($merged->values()->separator)->toBe('comma')
            ->and($left->get($leftKey))->toEqual(new SassNumber(1))
            ->and($left->merge(new SassMap([])))->toBe($left)
            ->and((new ValueSerializer())->serialize($merged))->toBe('("a": 2, b: [x])');
    });

    it('compares structural list and map keys without flattening them', function () {
        $key    = new SassList(
            [new SassNumber(1), new SassString('x')],
            'comma',
            true,
        );
        $mapKey = new SassMap([['key' => new SassString('k'), 'value' => new SassNumber(1)]]);
        $map    = (new SassMap([]))->withValue($key, new SassNumber(1))->withValue(
            $mapKey,
            new SassNumber(2),
        );

        expect($map->get(new SassList([
            new SassNumber(1.0),
            new SassString('x', true),
        ], 'comma', true)), )
            ->toEqual(new SassNumber(1))
            ->and($map->get(new SassList($key->items, 'space', true)))->toBeNull()
            ->and($map->get(new SassMap([['key' => new SassString(
                'k',
                true,
            ), 'value' => new SassNumber(1.0)]])), )
            ->toEqual(new SassNumber(2));
    });

    it('works on converted map data without reevaluating or modifying the ast', function () {
        $number = new NumberNode(0.75, 'px');
        $node   = new MapNode([new MapPair(new StringNode('width'), $number)]);
        $map    = (new ValueFactory())->fromAst($node);

        expect($map)->toBeInstanceOf(SassMap::class);

        /** @var SassMap $map */
        $number->value = 9;
        $node->pairs = [];

        expect($map->get(new SassString('width')))->toEqual(new SassNumber(0.75, 'px'))
            ->and($map->withValue(
                new SassString('height'),
                SassNull::instance(),
            )->hasKey(new SassString('height')), )
            ->toBeTrue();
    });

    it('finds the first one-based list index without losing scalar types', function () {
        $list = new SassList([
            new SassString('1'),
            new SassNumber(1, 'in'),
            new SassNumber(96, 'px'),
        ]);

        expect($list->indexOf(new SassNumber(96, 'px')))->toBe(2)
            ->and($list->indexOf(new SassString('1', true)))->toBe(1)
            ->and($list->indexOf(new SassNumber(1)))->toBeNull()
            ->and(
                (new SassArgumentList([new SassString('a')]))->indexOf(new SassString('a')),
            )->toBe(
                1,
            )
            ->and((new SassList())->indexOf(SassNull::instance()))->toBeNull();
    });
});
