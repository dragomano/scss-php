<?php

declare(strict_types=1);

use Bugo\SCSS\Selector\SelectorTokenizer;
use Bugo\SCSS\Services\MediaQueryMerger;

describe('MediaQueryMerger', function () {
    beforeEach(function () {
        $this->merger = new MediaQueryMerger(new SelectorTokenizer());
    });

    it(
        'combines ready prelude lists with the existing string fallback rules',
        function (string $outer, string $inner, string $expected) {
            expect($this->merger->combine($outer, $inner))->toBe($expected);
        },
    )->with([
        'type and condition'                 => [
            'screen',
            '(min-width: 10px)',
            'screen and (min-width: 10px)',
        ],
        'empty outer'                        => [
            '',
            '(max-width: 600px)',
            '(max-width: 600px)',
        ],
        'empty inner'                        => ['print', '', 'print'],
        'both empty'                         => ['', '', ''],
        'empty outer preserves inner layout' => [' ', '  print  ', '  print  '],
        'empty inner preserves outer layout' => ['  screen  ', ' ', '  screen  '],
        'feature queries'                    => [
            '(min-width: 600px)',
            '(orientation: landscape)',
            '(min-width: 600px) and (orientation: landscape)',
        ],
        'empty list parts'                   => ['screen, ', ', (color)', 'screen and (color)'],
        'outer all'                          => ['all', 'screen', 'screen'],
        'inner all'                          => ['screen', 'all', 'screen'],
        'uppercase all'                      => ['ALL', 'screen', 'screen'],
        'both all'                           => ['all', 'ALL', 'ALL'],
        'cartesian product'                  => [
            'screen, print',
            '(color), (monochrome)',
            'screen and (color), screen and (monochrome), print and (color), print and (monochrome)',
        ],
        'duplicate results'                  => [
            'screen, screen',
            '(color), (color)',
            'screen and (color)',
        ],
        'comma inside condition'             => [
            'screen',
            '(content: "a,b")',
            'screen and (content: "a,b")',
        ],
        'comma inside quoted part'           => [
            '"screen,print"',
            '(color)',
            '"screen,print" and (color)',
        ],
        'raw invalid prelude'                => ['???', 'screen', '??? and screen'],
    ]);

    it(
        'returns a merged string, an empty intersection or an unrepresentable intersection',
        function (string $outer, string $inner, ?string $expected) {
            expect($this->merger->merge($outer, $inner))->toBe($expected);
        },
    )->with([
        'compatible type'                   => ['screen', '(color)', 'screen and (color)'],
        'compatible conditions'             => [
            '(color)',
            '(min-width: 10px)',
            '(color) and (min-width: 10px)',
        ],
        'different positive types'          => ['screen', 'print', ''],
        'opposite same type'                => ['not screen', 'screen', ''],
        'negated condition subset'          => [
            'not screen and (color)',
            'screen and (color) and (min-width: 10px)',
            '',
        ],
        'different negated types'           => ['not screen', 'not print', null],
        'unrepresentable negated condition' => [
            'not screen and (color)',
            'screen and (monochrome)',
            null,
        ],
        'one compatible list member'        => ['screen, print', 'screen', 'screen'],
        'ordered cartesian product'         => [
            'screen, print',
            '(color), (monochrome)',
            'screen and (color), screen and (monochrome), print and (color), print and (monochrome)',
        ],
        'outer parser fallback'             => ['???', 'screen', '??? and screen'],
        'inner parser fallback'             => ['screen', '???', 'screen and ???'],
        'empty parser fallback'             => ['', '  print  ', '  print  '],
        'list parser fallback'              => ['screen, ', ', (color)', 'screen and (color)'],
        'fallback deduplication'            => ['???, ???', 'screen, screen', '??? and screen'],
    ]);
});
