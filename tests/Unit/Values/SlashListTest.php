<?php

declare(strict_types=1);

use Bugo\SCSS\Nodes\ListNode;
use Bugo\SCSS\Nodes\NumberNode;
use Bugo\SCSS\Nodes\StringNode;
use Bugo\SCSS\Values\SlashList;

describe('SlashList', function () {
    it('preserves the existing slash token and position rules', function (ListNode $value, bool $topLevelOnly, bool $expected) {
        $result = SlashList::containsToken($value, $topLevelOnly);

        if ($expected) {
            expect($result)->toBeTrue();
        } else {
            expect($result)->toBeFalse();
        }
    })->with([
        'comma list'                => [new ListNode([new NumberNode(1), new StringNode('/'), new NumberNode(2)], 'comma'), false, false],
        'short list'                => [new ListNode([new StringNode('/')]), false, false],
        'no slash'                  => [new ListNode([new NumberNode(1), new StringNode('+'), new NumberNode(2)]), false, false],
        'operator position'         => [new ListNode([new NumberNode(1), new StringNode('/'), new NumberNode(2)]), false, true],
        'skipped operator position' => [new ListNode([new NumberNode(1), new StringNode('/'), new NumberNode(2)]), true, false],
        'value position'            => [new ListNode([new StringNode('ratio'), new NumberNode(1), new StringNode(' / ')]), true, true],
        'nested slash'              => [new ListNode([new ListNode([new NumberNode(1), new StringNode('/'), new NumberNode(2)]), new NumberNode(3), new NumberNode(4)]), false, false],
    ]);
});
