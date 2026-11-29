<?php

declare(strict_types=1);

use Bugo\SCSS\Nodes\ArgumentListNode;
use Bugo\SCSS\Nodes\BooleanNode;
use Bugo\SCSS\Nodes\FunctionNode;
use Bugo\SCSS\Nodes\ListNode;
use Bugo\SCSS\Nodes\NullNode;
use Bugo\SCSS\Nodes\NumberNode;
use Bugo\SCSS\Nodes\StringNode;
use Bugo\SCSS\Output\ValueSerializer;
use Bugo\SCSS\Style;
use Bugo\SCSS\Values\SassArgumentList;
use Bugo\SCSS\Values\SassBoolean;
use Bugo\SCSS\Values\SassCssFunction;
use Bugo\SCSS\Values\SassList;
use Bugo\SCSS\Values\SassNull;
use Bugo\SCSS\Values\SassNumber;
use Bugo\SCSS\Values\SassSlashOperator;
use Bugo\SCSS\Values\SassString;
use Bugo\SCSS\Values\ValueFactory;

describe('collection data', function () {
    it('preserves nested types and values independently of matching css', function () {
        $value = (new ValueFactory())->fromAst(new ListNode([
            new BooleanNode(false),
            new StringNode('false'),
            new NullNode(),
            new StringNode('null'),
            new StringNode(''),
            new ListNode(
                [new StringNode('', quoted: true)],
                'comma',
                true,
            ),
        ]));

        expect($value)->toBeInstanceOf(SassList::class);
        /** @var SassList $value */
        expect($value->items)->toHaveCount(6)
            ->and($value->items[0])->toBeInstanceOf(SassBoolean::class)
            ->and($value->items[1])->toEqual(new SassString('false'))
            ->and($value->items[2])->toBe(SassNull::instance())
            ->and($value->items[3])->toEqual(new SassString('null'))
            ->and($value->items[4])->toEqual(new SassString(''))
            ->and($value->items[5])->toEqual(new SassList(
                [new SassString('', quoted: true)],
                'comma',
                true,
            ), );

        $serializer = new ValueSerializer();
        expect($serializer->serialize($value))->toBe('false false [""]')
            ->and($value->items)->toHaveCount(6);
    });

    it(
        'preserves precision and snapshots throughout recursive conversion and output',
        function () {
            $number = new NumberNode(1.123456789011, 'px');
            $node   = new ListNode(
                [
                    $number,
                    new NumberNode(1.123456789022, 'px'),
                ],
                'slash',
                true,
            );
            $value  = (new ValueFactory())->fromAst($node);

            expect($value)->toBeInstanceOf(SassList::class);
            /** @var SassList $value */
            $number->value   = 9;
            $node->items     = [];
            $node->separator = 'comma';
            $node->bracketed = false;

            expect((new ValueSerializer())->serialize($value))->toBe(
                '[1.123456789px / 1.123456789px]',
            )
                ->and($value->items)->toEqual([
                    new SassNumber(1.123456789011, 'px'),
                    new SassNumber(1.123456789022, 'px'),
                ], )
                ->and($value->separator)->toBe('slash')
                ->and($value->bracketed)->toBeTrue();
        },
    );

    it('keeps positional and named arguments with their order and nested types', function () {
        $keyword = new NumberNode(2, 'px');

        $node = new ArgumentListNode(
            [new StringNode('x', quoted: true)],
            'comma',
            true,
            [
                'size'	=> $keyword,
                'empty'   => new ListNode(),
                'missing' => new NullNode(),
            ],
        );

        $value = (new ValueFactory())->fromAst($node);

        expect($value)->toBeInstanceOf(SassArgumentList::class);
        /** @var SassArgumentList $value */
        $keyword->value = 3;
        $node->keywords = [];
        $node->items    = [];

        expect($value->items)->toEqual([new SassString('x', quoted: true)])
            ->and($value->keywords)->toEqual([
                'size'    => new SassNumber(2, 'px'),
                'empty'   => new SassList(),
                'missing' => SassNull::instance(),
            ])
            ->and($value->separator)->toBe('comma')
            ->and($value->bracketed)->toBeTrue()
            ->and((new ValueSerializer())->serialize($value))->toBe('["x"]');
    });

    it('keeps a nested keyword-only arglist distinct from an empty ordinary list', function () {
        $value = (new ValueFactory())->fromAst(new ListNode([
            new ArgumentListNode(keywords: ['flag' => new BooleanNode(true)]),
            new ListNode(),
        ]));

        expect($value)->toBeInstanceOf(SassList::class);
        /** @var SassList $value */
        expect($value->items)->toEqual([
            new SassArgumentList(keywords: ['flag' => SassBoolean::fromBool(true)]),
            new SassList(),
        ])
            ->and((new ValueSerializer())->serialize($value))->toBe('()');
    });

    it('keeps slash operators as data until the output boundary', function () {
        $factory = new ValueFactory();

        $value = $factory->fromAst(new ListNode([
            new NumberNode(1), new StringNode('/', isSlashOperator: true), new NumberNode(2),
        ]));

        expect($value)->toBeInstanceOf(SassList::class);
        /** @var SassList $value */
        expect($value->items)->toEqual(
            [new SassNumber(1), new SassSlashOperator(), new SassNumber(2)],
        )
            ->and((new ValueSerializer())->serialize($value))->toBe('1/2')
            ->and($factory->fromAst(new StringNode('/')))->toEqual(new SassString('/'))
            ->and($factory->fromAst(new StringNode('/', quoted: true, isSlashOperator: true)))
            ->toEqual(new SassString('/', quoted: true));
    });

    it('preserves slash output policies for calculations and color calls', function () {
        $slash      = new StringNode('/', isSlashOperator: true);
        $factory    = new ValueFactory();
        $serializer = new ValueSerializer();

        expect($serializer->serialize($factory->fromAst(new FunctionNode('calc', [
            new ListNode([new NumberNode(1), $slash, new NumberNode(2)]),
        ]))))->toBe('calc(1 / 2)')
            ->and($serializer->serialize($factory->fromAst(new FunctionNode('custom', [
                new ListNode([new NumberNode(1), $slash, new NumberNode(2)]),
            ]))))->toBe('custom(1/2)')
            ->and($serializer->serialize($factory->fromAst(new FunctionNode('color', [
                new ListNode([
                    new StringNode('srgb'),
                    new NumberNode(1),
                    new NumberNode(0),
                    new NumberNode(0),
                    $slash,
                    new NumberNode(0.5),
                ]),
            ]))))->toBe('color(srgb 1 0 0 / 0.5)')
            ->and($serializer->serialize($factory->fromAst(new FunctionNode('color', [
                new ListNode([
                    new StringNode('from'),
                    new StringNode('red'),
                    new StringNode('srgb'),
                    new StringNode('r'),
                    new StringNode('g'),
                    new StringNode('b'),
                    $slash,
                    new NumberNode(50, '%'),
                ]),
            ]))))->toBe('color(from red srgb r g b/50%)');
    });

    it('applies style at serialization without changing stored scalar values', function () {
        $value = new SassList(
            [new SassNumber(0.5, 'px'), new SassCssFunction('custom', [new SassNumber(0.75)])],
            'comma',
        );

        $serializer = new ValueSerializer();

        expect($serializer->serialize($value))->toBe('0.5px, custom(0.75)')
            ->and($serializer->serialize($value, Style::COMPRESSED))->toBe('.5px, custom(.75)')
            ->and($serializer->serialize($value))->toBe('0.5px, custom(0.75)')
            ->and($value->items[0])->toEqual(new SassNumber(0.5, 'px'));
    });
});
