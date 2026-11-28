<?php

declare(strict_types=1);

use Bugo\SCSS\Services\CssPreludeWhitespace;

describe('CssPreludeWhitespace', function () {
    describe('normalize()', function () {
        it(
            'collapses single-line text and preserves multiline text byte for byte',
            function (string $input, string $expected) {
                expect(CssPreludeWhitespace::normalize($input))->toBe($expected);
            },
        )->with([
            'empty'                => ['', ''],
            'spaces only'          => [" \t ", ''],
            'single line'          => [" \tfoo   bar\t ", 'foo bar'],
            'line feed'            => [" \tfoo  \n bar  ", " \tfoo  \n bar  "],
            'carriage return'      => [" \tfoo  \r bar  ", " \tfoo  \r bar  "],
            'CRLF'                 => ["foo  \r\n bar ", "foo  \r\n bar "],
            'line feed only'       => ["\n", "\n"],
            'carriage return only' => ["\r", "\r"],
            'leading newline'      => ["\n foo  ", "\n foo  "],
            'unicode'              => ['фоо   бар', 'фоо бар'],
            'form feed'            => ["foo\fbar", "foo\fbar"],
            'vertical tab'         => ["foo\vbar", "foo\vbar"],
            'non-breaking space'   => ["foo\u{00A0}bar", "foo\u{00A0}bar"],
        ]);
    });

    describe('collapse()', function () {
        it(
            'collapses only the four supported whitespace bytes',
            function (string $input, string $expected) {
                expect(CssPreludeWhitespace::collapse($input))->toBe($expected);
            },
        )->with([
            'empty' => ['', ''],
            'whitespace only'      => [" \t\n\r ", ''],
            'ordinary text'        => ['foo bar', 'foo bar'],
            'leading and trailing' => [" \tfoo\t ", 'foo'],
            'mixed run'            => ["foo \t\r\n bar", 'foo bar'],
            'line feed'            => ["foo\nbar", 'foo bar'],
            'carriage return'      => ["foo\rbar", 'foo bar'],
            'form feed'            => ["foo\fbar", "foo\fbar"],
            'vertical tab'         => ["foo\vbar", "foo\vbar"],
            'non-breaking space'   => ["foo\u{00A0}bar", "foo\u{00A0}bar"],
            'null byte'            => ["foo\0bar", "foo\0bar"],
            'unicode'              => ['фоо   бар', 'фоо бар'],
            'comment markers'      => [' foo/**/  bar ', 'foo/**/ bar'],
        ]);
    });
});
