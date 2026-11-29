<?php

declare(strict_types=1);

use Bugo\SCSS\Nodes\ListNode;
use Bugo\SCSS\Nodes\NumberNode;
use Bugo\SCSS\Nodes\StringNode;
use Bugo\SCSS\Values\SlashList;

describe('SlashList', function () {
    it(
        'preserves the existing slash token and position rules',
        function (ListNode $value, bool $topLevelOnly, bool $expected) {
            $result = SlashList::containsToken($value, $topLevelOnly);

            if ($expected) {
                expect($result)->toBeTrue();
            } else {
                expect($result)->toBeFalse();
            }
        },
    )->with([
        'comma list'                => [
            new ListNode([new NumberNode(1), new StringNode('/'), new NumberNode(2)], 'comma'),
            false,
            false,
        ],
        'short list'                => [new ListNode([new StringNode('/')]), false, false],
        'no slash'                  => [
            new ListNode([new NumberNode(1), new StringNode('+'), new NumberNode(2)]),
            false,
            false,
        ],
        'operator position'         => [
            new ListNode([new NumberNode(1), new StringNode('/'), new NumberNode(2)]),
            false,
            true,
        ],
        'skipped operator position' => [
            new ListNode([new NumberNode(1), new StringNode('/'), new NumberNode(2)]),
            true,
            false,
        ],
        'value position'            => [
            new ListNode([new StringNode('ratio'), new NumberNode(1), new StringNode(' / ')]),
            true,
            true,
        ],
        'nested slash'              => [
            new ListNode([
                new ListNode([new NumberNode(1), new StringNode('/'), new NumberNode(2)]),
                new NumberNode(3),
                new NumberNode(4),
            ]),
            false,
            false,
        ],
    ]);

    it('reads a division operand without modifying its expression', function () {
        $operand  = new StringNode('var(--channel)');
        $input    = new ListNode([
            $operand,
            new StringNode('/'),
            new NumberNode(0.5),
            new StringNode('/'),
            new NumberNode(0.2),
        ], 'space');
        $snapshot = serialize($input);

        expect(SlashList::divisionLeftOperand($input))->toBe($operand)
            ->and(serialize($input))->toBe($snapshot);
    });

    it('keeps non-division lists outside symbolic number detection', function () {
        $number = new NumberNode(1);

        foreach ([
            $number,
            new ListNode([], 'space'),
            new ListNode([$number, new StringNode('/')], 'space'),
            new ListNode(
                [$number, new StringNode('/'), $number],
                'space',
                true,
            ),
            new ListNode([$number, new StringNode('/'), $number], 'comma'),
            new ListNode([$number, new StringNode('/', true), $number], 'space'),
            new ListNode([$number, new StringNode('+'), $number], 'space'),
            new ListNode([$number, $number, $number], 'space'),
        ] as $input) {
            expect(SlashList::divisionLeftOperand($input))->toBeNull();
        }
    });
});
