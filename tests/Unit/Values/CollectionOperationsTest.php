<?php

declare(strict_types=1);

use Bugo\SCSS\Exceptions\BuiltinArgumentException;
use Bugo\SCSS\Exceptions\UnknownListSeparatorException;
use Bugo\SCSS\Nodes\ArgumentListNode;
use Bugo\SCSS\Nodes\MapNode;
use Bugo\SCSS\Nodes\MapPair;
use Bugo\SCSS\Nodes\NumberNode;
use Bugo\SCSS\Nodes\StringNode;
use Bugo\SCSS\Output\ValueSerializer;
use Bugo\SCSS\Values\EqualityProfile;
use Bugo\SCSS\Values\SassArgumentList;
use Bugo\SCSS\Values\SassList;
use Bugo\SCSS\Values\SassMap;
use Bugo\SCSS\Values\SassNull;
use Bugo\SCSS\Values\SassNumber;
use Bugo\SCSS\Values\SassString;
use Bugo\SCSS\Values\ValueEquality;
use Bugo\SCSS\Values\ValueFactory;

describe('ready list operations', function () {
    it(
        'treats scalars and ordered map pairs as lists without copying their values',
        function () {
            $value = new SassNumber(1.123456789011, 'px');
            $key   = new SassString('k', true);
            $map   = new SassMap([['key' => $key, 'value' => $value]]);
            $list  = SassList::fromValue($map);

            expect(SassList::fromValue($value)->nth(1))->toBe($value)
                ->and($list->separator)->toBe('comma')
                ->and($list->items[0])->toEqual(new SassList([$key, $value]))
                ->and(SassList::fromValue(new SassMap([])))->toEqual(new SassList())
                ->and(SassList::fromValue($list))->toBe($list)
                ->and(SassMap::fromValue($map))->toBe($map)
                ->and(SassMap::fromValue(new SassList([], 'slash', true)))->toEqual(
                    new SassMap([]),
                )
                ->and(fn() => SassMap::fromValue($value))->toThrow(
                    LogicException::class,
                    'Expected a Sass map or empty list.',
                );
        },
    );

    it(
        'uses positive and negative indices and preserves metadata and original items',
        function () {
            $first       = new SassString('a');
            $second      = SassNull::instance();
            $list        = new SassList(
                [$first, $second],
                'slash',
                true,
            );
            $replacement = new SassNumber(9);
            $updated     = $list->withNth(-1, $replacement);

            expect($list->nth(1))->toBe($first)
                ->and($list->nth(-1))->toBe($second)
                ->and($updated)->toEqual(new SassList([$first, $replacement], 'slash', true))
                ->and($updated->nth(1))->toBe($first)
                ->and($list->nth(2))->toBe($second);
        },
    );

    it(
        'rejects invalid indices through public operations',
        function (array $items, int $index, string $message) {
            $list = new SassList($items);

            expect(fn() => $list->nth($index))->toThrow(
                BuiltinArgumentException::class,
                'list.nth ' . $message,
            )
                ->and(fn() => $list->withNth($index, SassNull::instance()))
                ->toThrow(BuiltinArgumentException::class, 'list.set-nth ' . $message);
        },
    )->with([
        'empty'    => [[], 1, 'cannot operate on an empty list.'],
        'zero'     => [[new SassNumber(1)], 0, 'index must not be 0.'],
        'positive' => [[new SassNumber(1)], 2, "index '2' is out of range."],
        'negative' => [[new SassNumber(1)], -2, "index '-2' is out of range."],
    ]);

    it(
        'appends one value and joins list contents with explicit or automatic metadata',
        function () {
            $nested = new SassList([new SassString('b'), new SassString('c')], 'comma');
            $first  = new SassList(
                [new SassString('a')],
                'space',
                true,
            );

            expect($first->append($nested))->toEqual(new SassList(
                [$first->items[0], $nested],
                'space',
                true,
            ), )
                ->and($first->append($nested, 'slash')->separator)->toBe('slash')
                ->and((new SassList([], 'comma'))->append($nested)->separator)->toBe('comma')
                ->and((new SassList([], 'slash'))->append($nested)->separator)->toBe('slash')
                ->and($first->join($nested))->toEqual(new SassList(
                    [$first->items[0], ...$nested->items],
                    'comma',
                    true,
                ), )
                ->and($nested->join(new SassString('d'), 'space', false))->toEqual(
                    new SassList([...$nested->items, new SassString('d')]),
                )
                ->and($first->items)->toHaveCount(1)
                ->and(fn() => $first->append($nested, 'invalid'))->toThrow(
                    UnknownListSeparatorException::class,
                )
                ->and(fn() => $first->join($nested, 'invalid'))->toThrow(
                    UnknownListSeparatorException::class,
                );
        },
    );

    it('zips to the shortest list and keeps scalar and map pair identities', function () {
        $first  = new SassNumber(1);
        $second = new SassString('b');
        $zipped = SassList::zip(new SassList([$first, new SassNumber(2)]), $second);

        expect($zipped)->toEqual(new SassList([new SassList([$first, $second])], 'comma'))
            ->and($zipped->items[0])->toBeInstanceOf(SassList::class)
            ->and(SassList::zip())->toEqual(new SassList([], 'comma'))
            ->and(SassList::zip(new SassList(), new SassList([new SassNumber(1)])))->toEqual(
                new SassList([], 'comma'),
            );
    });

    it(
        'compares whole arglists by positional contents and exposes keywords separately',
        function () {
            $node = new ArgumentListNode(
                [new NumberNode(1)],
                'comma',
                false,
                keywords: [
                    'raw_name' => new NumberNode(2),
                    'nothing'  => new StringNode('null', true),
                ],
            );

            $args = (new ValueFactory())->fromAst($node);
            expect($args)->toBeInstanceOf(SassArgumentList::class);
            /** @var SassArgumentList $args */
            $other = new SassArgumentList(
                $args->items,
                keywords: ['changed' => SassNull::instance()],
            );

            foreach (EqualityProfile::cases() as $profile) {
                expect(ValueEquality::equals($args, $other, $profile))->toBeTrue()
                    ->and(ValueEquality::equals(
                        $args,
                        new SassList($args->items, 'comma'),
                        $profile,
                    ), )->toBeTrue();
            }

            expect($args->keywordMap()->keys()->items)->toEqual(
                [new SassString('raw_name'), new SassString('nothing')],
            )
                ->and($args->keywordMap()->get(new SassString('raw_name')))->toBe(
                    $args->keywords['raw_name'],
                )
                ->and((new ValueSerializer())->serialize($args->keywordMap()))->toBe(
                    '(raw_name: 2, nothing: "null")',
                )
                ->and((new SassArgumentList())->keywordMap())->toEqual(new SassMap([]))
                ->and(SassList::fromValue($args)::class)->toBe(SassList::class)
                ->and($args->append(new SassNumber(3))::class)->toBe(SassList::class)
                ->and($args->join(new SassNumber(3))::class)->toBe(SassList::class)
                ->and($args->withNth(1, new SassNumber(3))::class)->toBe(SassList::class)
                ->and($args->keywords)->toHaveCount(2)
                ->and((new SassList([$args]))->indexOf($other))->toBe(1)
                ->and(
                    (new SassMap([['key' => $args, 'value' => new SassNumber(7)]]))->get(
                        $other,
                    ),
                )->toEqual(
                    new SassNumber(7),
                );
        },
    );
});

describe('ready nested map operations', function () {
    beforeEach(function () {
        $this->leaf = new SassString('leaf', true);
        $this->number = new SassNumber(1.123456789011, 'px');
        $this->child = new SassMap([
            ['key' => $this->leaf, 'value' => $this->number],
            ['key' => new SassString('null'), 'value' => SassNull::instance()],
        ]);
        $this->root = new SassString('root', true);
        $this->map = new SassMap([
            ['key' => $this->root, 'value' => $this->child],
            ['key' => new SassString('scalar'), 'value' => new SassNumber(9)],
        ]);
    });

    it('distinguishes missing paths, scalar parents and stored null', function () {
        expect($this->map->getPath(new SassString('root'), new SassString('leaf')))->toBe(
            $this->number,
        )
            ->and($this->map->hasPath($this->root, new SassString('null')))->toBeTrue()
            ->and($this->map->getPath($this->root, new SassString('null')))->toBe(
                SassNull::instance(),
            )
            ->and($this->map->hasPath($this->root, new SassString('missing')))->toBeFalse()
            ->and($this->map->getPath(new SassString('missing'), $this->leaf))->toBeNull()
            ->and($this->map->getPath(new SassString('scalar'), $this->leaf))->toBeNull();
    });

    it(
        'sets nested values preserving original key objects and untouched branches',
        function () {
            $value   = new SassNumber(2);
            $updated = $this->map->withPathValue(
                $value,
                new SassString('root'),
                new SassString('leaf'),
            );

            expect($updated->pairs[0]['key'])->toBe($this->root)
                ->and($updated->getPath($this->root))->toBeInstanceOf(SassMap::class);
            /** @var SassMap $child */
            $child = $updated->getPath($this->root);
            expect($child->pairs[0]['key'])->toBe($this->leaf)
                ->and($child->get($this->leaf))->toBe($value)
                ->and($updated->pairs[1])->toBe($this->map->pairs[1])
                ->and($this->child->get($this->leaf))->toBe($this->number);
        },
    );

    it('creates missing parents and replaces scalar parents with maps', function () {
        $value    = new SassString('done');
        $first    = new SassString('new');
        $second   = new SassString('nested');
        $updated  = $this->map->withPathValue(
            $value,
            $first,
            $second,
            $this->leaf,
        );
        $replaced = $this->map->withPathValue(
            $value,
            new SassString('scalar'),
            $this->leaf,
        );

        expect($updated->getPath($first, $second, $this->leaf))->toBe($value)
            ->and($updated->get($this->root))->toBe($this->child)
            ->and($replaced->getPath(new SassString('scalar'), $this->leaf))->toBe($value)
            ->and($this->map->hasKey($first))->toBeFalse()
            ->and($this->map->get(new SassString('scalar')))->toEqual(new SassNumber(9));
    });

    it('uses named variadic path entries in their supplied order', function () {
        $updated = $this->map->withPathValue(
            new SassNumber(2),
            $this->root,
            leaf: $this->leaf,
        );
        $merged  = $updated->mergeAt(
            new SassMap([]),
            $this->root,
            branch: new SassString('extra'),
        );

        expect($updated->getPath($this->root, leaf: $this->leaf))->toEqual(new SassNumber(2))
            ->and($merged->getPath($this->root, branch: new SassString('extra')))->toEqual(
                new SassMap([]),
            )
            ->and($updated->withoutPath(
                $this->root,
                leaf: $this->leaf,
            )->hasPath($this->root, $this->leaf), )->toBeFalse();
    });

    it('merges only the map at a path and retains left key positions', function () {
        $right = new SassMap([
            ['key' => new SassString('leaf'), 'value' => new SassNumber(2)],
            ['key' => new SassString('extra'), 'value' => new SassNumber(3)],
        ]);

        $updated = $this->map->mergeAt($right, $this->root);

        expect($updated->getPath($this->root, $this->leaf))->toEqual(new SassNumber(2))
            ->and($updated->getPath($this->root, new SassString('null')))->toBe(
                SassNull::instance(),
            )
            ->and(
                $this->map->mergeAt($right, new SassString('scalar'))->get(
                    new SassString('scalar'),
                ),
            )->toBe(
                $right,
            )
            ->and(
                $this->map->mergeAt($right, new SassString('missing'))->get(
                    new SassString('missing'),
                ),
            )->toBeInstanceOf(
                SassMap::class,
            );
    });

    it(
        'deep merges maps and empty-list map aliases without losing unrelated values',
        function () {
            $right = new SassMap([
                ['key' => new SassString(
                    'root',
                ), 'value' => new SassMap([['key' => new SassString(
                    'leaf',
                ), 'value' => new SassNumber(
                    2,
                )]])],
                ['key' => new SassString('scalar'), 'value' => new SassMap([])],
                ['key' => new SassString('added'), 'value' => new SassList(
                    [
                        SassNull::instance(),
                    ],
                    'comma',
                    true,
                )],
            ]);

            $updated = $this->map->deepMerge($right);
            $empty   = new SassMap([['key' => $this->root, 'value' => new SassList(
                [],
                'comma',
                true,
            )]]);

            expect($updated->getPath($this->root, $this->leaf))->toEqual(new SassNumber(2))
                ->and($updated->getPath($this->root, new SassString('null')))->toBe(
                    SassNull::instance(),
                )
                ->and($updated->pairs[0]['key'])->toBe($this->root)
                ->and($updated->get(new SassString('added')))->toBe($right->pairs[2]['value'])
                ->and($this->map->deepMerge($empty)->get($this->root))->toBe($this->child)
                ->and($this->map->deepMerge(new SassMap([])))->toBe($this->map)
                ->and(
                    $this->map->deepMerge(
                        new SassMap([['key' => $this->root, 'value' => new SassString(
                            'replacement',
                        )]]),
                    )->get(
                        $this->root,
                    ),
                )
                ->toEqual(new SassString('replacement'));
        },
    );

    it(
        'removes paths without deleting ancestors and returns the original for missing or scalar branches',
        function () {
            $removed = $this->map->withoutPath($this->root, $this->leaf)->withoutPath(
                $this->root,
                new SassString('null'),
            );

            expect($removed->get($this->root))->toEqual(new SassMap([]))
                ->and($removed->pairs[1])->toBe($this->map->pairs[1])
                ->and($this->map->withoutPath($this->root)->hasKey($this->root))->toBeFalse()
                ->and($this->map->withoutPath($this->root, new SassString('missing')))->toBe(
                    $this->map,
                )
                ->and($this->map->withoutPath(new SassString('missing'), $this->leaf))->toBe(
                    $this->map,
                )
                ->and($this->map->withoutPath(new SassString('scalar'), $this->leaf))->toBe(
                    $this->map,
                )
                ->and($this->map->get($this->root))->toBe($this->child);
        },
    );

    it('operates on converted nested data independently of later ast changes', function () {
        $number = new NumberNode(0.75, 'px');
        $child  = new MapNode([new MapPair(new StringNode('leaf'), $number)]);
        $map    = (new ValueFactory())->fromAst(
            new MapNode([new MapPair(new StringNode('root'), $child)]),
        );

        expect($map)->toBeInstanceOf(SassMap::class);

        /** @var SassMap $map */
        $child->pairs  = [];
        $number->value = 9;

        expect($map->getPath(new SassString('root'), new SassString('leaf')))->toEqual(
            new SassNumber(0.75, 'px'),
        )
            ->and($map->withPathValue(
                SassNull::instance(),
                new SassString('root'),
                new SassString('new'),
            )->hasPath(new SassString('root'), new SassString('new')), )
            ->toBeTrue();
    });
});
