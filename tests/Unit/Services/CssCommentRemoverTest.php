<?php

declare(strict_types=1);

use Bugo\SCSS\Services\CssCommentRemover;

describe('CssCommentRemover', function () {
    describe('stripAll()', function () {
        it(
            'removes block comments and trims the resulting text',
            function (string $input, string $expected) {
                expect(CssCommentRemover::stripAll($input))->toBe($expected);
            },
        )->with([
            'empty'              => ['', ''],
            'whitespace'         => [" \n\t ", ''],
            'ordinary text'      => ['  screen  ', 'screen'],
            'body comment'       => ['a { /* x */ color: red; }', 'a {  color: red; }'],
            'adjacent fragments' => ['foo/**/bar', 'foobar'],
            'comment only'       => ['/* a */ /* b */', ''],
            'unterminated'       => ['a /* unterminated', 'a'],
            'silent marker'      => ['x//y', 'x//y'],
            'unicode'            => ['фоо/* x */бар', 'фообар'],
        ]);
    });

    describe('stripLeading()', function () {
        it(
            'removes only the leading comment run and preserves the remaining layout',
            function (string $input, string $expected) {
                expect(CssCommentRemover::stripLeading($input))->toBe($expected);
            },
        )->with([
            'empty'                 => ['', ''],
            'leading whitespace'    => ['  value  ', 'value  '],
            'comment run'           => [
                " \n/* a */\t/* b */ x /* tail */ \n",
                "x /* tail */ \n",
            ],
            'internal comment'      => ['value /* middle */ tail', 'value /* middle */ tail'],
            'comment only'          => ['/* a */ /**/ ', ''],
            'unterminated leading'  => ['/* no close', ''],
            'unterminated internal' => ['value /* no close', 'value /* no close'],
        ]);
    });

    describe('stripExceptTrailing()', function () {
        it(
            'keeps the final complete comment only when preceded by a value',
            function (string $input, string $expected) {
                expect(CssCommentRemover::stripExceptTrailing($input))->toBe($expected);
            },
        )->with([
            'empty'                               => ['', ''],
            'ordinary text'                       => [' value ', 'value'],
            'head and tail'                       => ['/* a */ b /* c */', ' b /* c */'],
            'trailing whitespace'                 => [
                "value /* tail */ \n",
                'value /* tail */',
            ],
            'final comment in run'                => [
                '/* lead */ value /* first */ /* last */',
                ' value  /* last */',
            ],
            'comment only'                        => ['/* head */ /* tail */', ''],
            'overlapping delimiter after comment' => ['/* a */ /*/', ''],
            'overlapping delimiter after value'   => ['x/*/', 'x'],
            'unterminated trailing'               => ['value /* no close', 'value'],
        ]);
    });

    describe('stripPrelude()', function () {
        it(
            'joins value fragments and retains the full trailing comment run',
            function (string $input, string $expected) {
                expect(CssCommentRemover::stripPrelude($input))->toBe($expected);
            },
        )->with([
            'empty'                => ['', ''],
            'whitespace'           => [" \n\t ", ''],
            'ordinary text'        => ['  screen  ', 'screen'],
            'head and middle'      => [
                '/* lead */ screen /* middle */ and (width: 1px)',
                'screen and (width: 1px)',
            ],
            'adjacent fragments'   => ['foo/**/bar', 'foo bar'],
            'trailing comment run' => [
                'screen /* first */ /* last */',
                'screen /* first */ /* last */',
            ],
            'comments only'        => ['/* first */ /**/ ', ''],
            'unterminated head'    => ['/* no close', ''],
            'unterminated tail'    => ['screen /* no close', 'screen /* no close'],
            'escape terminator'    => ['\\31 ', '\\31 '],
            'escaped whitespace'   => ['foo\\ ', 'foo\\ '],
            'unicode fragments'    => [
                '/* lead */ фоо /* middle */ бар /* tail */',
                'фоо бар /* tail */',
            ],
        ]);
    });
});
