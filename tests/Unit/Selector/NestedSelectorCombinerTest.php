<?php

declare(strict_types=1);

use Bugo\SCSS\Selector\NestedSelectorCombiner;
use Bugo\SCSS\Selector\SelectorTokenizer;

describe('NestedSelectorCombiner', function () {
    it('combines ready selector lists while preserving their layout', function (
        string $selector,
        string $parent,
        string $expected,
    ) {
        $combiner = new NestedSelectorCombiner(new SelectorTokenizer());

        expect($combiner->combine($selector, $parent))->toBe($expected);
    })->with([
        'empty child'                      => ['', '.button', ''],
        'empty parent'                     => ['.icon', '', '.icon'],
        'class'                            => ['.icon', '.button', '.button .icon'],
        'element'                          => ['span', '.nav', '.nav span'],
        'parent first order'               => [
            '.a, .b',
            '.x, .y',
            '.x .a, .x .b, .y .a, .y .b',
        ],
        'nested commas'                    => [
            ':is(.a, .b), [data-value="a,b"]',
            ':not(.x, .y)',
            ':not(.x, .y) :is(.a, .b), :not(.x, .y) [data-value="a,b"]',
        ],
        'child line break'                 => [".a,\n .b", '.x', ".x .a,\n.x .b"],
        'parent line break'                => [
            '.a, .b',
            ".x,\n .y",
            ".x .a, .x .b,\n.y .a,\n.y .b",
        ],
        'first line break'                 => ["\n .a", "\n .x", '.x .a'],
        'leading spaces before line break' => [".a, \n .b", '.x', '.x .a, .x .b'],
        'duplicates'                       => ['.a, .a', '.x', '.x .a, .x .a'],
        'trailing spaces'                  => [' .a  ', ' .x  ', '.x   .a  '],
        'literal parent token'             => ['&.active', '.x', '.x &.active'],
    ]);
});
