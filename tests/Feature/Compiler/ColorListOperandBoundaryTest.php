<?php

declare(strict_types=1);

use Bugo\SCSS\Compiler;
use Bugo\SCSS\Exceptions\SassArgumentException;

describe('Color list operands and CSS omission', function () {
    it(
        'retains visible operands and literal null strings',
        function (string $expression, string $expected) {
            expect(
                (new Compiler())->compileString(
                    '@use "sass:string"; @use "sass:color"; a {value: ' . $expression . ';}',
                ),
            )
                ->toEqualCss("a {\n  value: $expected;\n}");
        },
    )->with([
        ['rgb(10 20 30 / (1 ()))', 'rgb(10, 20, 30)'],
        ['rgb(10 20 30 / (1 null))', 'rgb(10, 20, 30)'],
        ['rgb(10 20 30 / (1, ()))', 'rgb(10, 20, 30)'],
        ['rgb(10 20 30 / (null, 1))', 'rgb(10, 20, 30)'],
        ['rgb(10 20 30 / (none ()))', 'rgb(10 20 30 / none)'],
        ['rgb(10 20 30 / (calc(1px / 1s) ()))', 'rgb(10 20 30/calc(1px / 1s))'],
        ['rgb(10 20 30 / (string.unquote("") 1))', 'rgb(10, 20, 30)'],
        ['lab(50 10 30 / (1 ()))', 'lab(50% 10 30)'],
        ['lab(50 10 30 / (1 null))', 'lab(50% 10 30)'],
        ['lab(50 10 30 / (1, ()))', 'lab(50% 10 30)'],
        ['lab(50 10 30 / (null, 1))', 'lab(50% 10 30)'],
        ['lab(50 10 30 / (none ()))', 'lab(50% 10 30 / none)'],
        ['lab(50 10 30 / (calc(1px / 1s) ()))', 'lab(50 10 30/calc(1px / 1s))'],
        ['lab(50 10 30 / (string.unquote("") 1))', 'lab(50% 10 30)'],
        ['color(srgb .1 .2 30 / (1 ()))', 'color(srgb 0.1 0.2 30)'],
        ['color(srgb .1 .2 30 / (1 null))', 'color(srgb 0.1 0.2 30)'],
        ['color(srgb .1 .2 30 / (1, ()))', 'color(srgb 0.1 0.2 30)'],
        ['color(srgb .1 .2 30 / (null, 1))', 'color(srgb 0.1 0.2 30)'],
        ['color(srgb .1 .2 30 / (none ()))', 'color(srgb 0.1 0.2 30 / none)'],
        [
            'color(srgb .1 .2 30 / (calc(1px / 1s) ()))',
            'color(srgb 0.1 0.2 30 / calc(1px / 1s))',
        ],
        ['color(srgb .1 .2 30 / (string.unquote("") 1))', 'color(srgb 0.1 0.2 30)'],
        ['rgb(10 20 (var(--b) / (1 ())))', 'rgb(10, 20, var(--b), 1)'],
        ['rgb(10 20 (var(--b) / (1 null)))', 'rgb(10, 20, var(--b), 1)'],
        ['rgb(10 20 (var(--b) / (1, ())))', 'rgb(10, 20, var(--b), 1)'],
        ['rgb(10 20 (var(--b) / (null, 1)))', 'rgb(10, 20, var(--b), 1)'],
        ['custom(var(--c), null)', 'custom(var(--c), )'],
        ['custom(10, 20, var(--b) / null)', 'custom(10, 20, var(--b)/)'],
        ['custom(var(--c), (null))', 'custom(var(--c), )'],
        ['custom(10, 20, var(--b) / (null))', 'custom(10, 20, var(--b)/)'],
        ['custom(var(--c), (1 ()))', 'custom(var(--c), 1)'],
        ['custom(10, 20, var(--b) / (1 ()))', 'custom(10, 20, var(--b)/1)'],
        ['custom(var(--c), (1 null))', 'custom(var(--c), 1)'],
        ['custom(10, 20, var(--b) / (1 null))', 'custom(10, 20, var(--b)/1)'],
        ['custom(var(--c), (null ()))', 'custom(var(--c), )'],
        ['custom(10, 20, var(--b) / (null ()))', 'custom(10, 20, var(--b)/)'],
        ['custom(var(--c), (1 (2 ())))', 'custom(var(--c), 1 2)'],
        ['custom(10, 20, var(--b) / (1 (2 ())))', 'custom(10, 20, var(--b)/1 2)'],
        ['custom(var(--c), (1, ()))', 'custom(var(--c), 1)'],
        ['custom(10, 20, var(--b) / (1, ()))', 'custom(10, 20, var(--b)/1)'],
        ['custom(var(--c), (null, 1))', 'custom(var(--c), 1)'],
        ['custom(10, 20, var(--b) / (null, 1))', 'custom(10, 20, var(--b)/1)'],
        ['custom(var(--c), [()])', 'custom(var(--c), [])'],
        ['custom(10, 20, var(--b) / [()])', 'custom(10, 20, var(--b)/[])'],
        ['custom(var(--c), [null])', 'custom(var(--c), [])'],
        ['custom(10, 20, var(--b) / [null])', 'custom(10, 20, var(--b)/[])'],
        ['custom(var(--c), [1 ()])', 'custom(var(--c), [1])'],
        ['custom(10, 20, var(--b) / [1 ()])', 'custom(10, 20, var(--b)/[1])'],
        ['custom(var(--c), [null ()])', 'custom(var(--c), [])'],
        ['custom(10, 20, var(--b) / [null ()])', 'custom(10, 20, var(--b)/[])'],
        ['custom(var(--c), "null")', 'custom(var(--c), "null")'],
        ['custom(10, 20, var(--b) / "null")', 'custom(10, 20, var(--b)/"null")'],
        ['custom(var(--c), string.unquote("null"))', 'custom(var(--c), null)'],
        ['custom(10, 20, var(--b) / string.unquote("null"))', 'custom(10, 20, var(--b)/null)'],
        ['custom(var(--x) null)', 'custom(var(--x))'],
        ['custom(var(--x) / null)', 'custom(var(--x)/)'],
    ]);

    it('keeps list shape and numeric unit guards', function (string $expression) {
        expect(
            fn() => (new Compiler())->compileString(
                '@use "sass:string"; @use "sass:color"; a {value: ' . $expression . ';}',
            ),
        )
            ->toThrow(SassArgumentException::class);
    })->with([
        'rgb(10 20 30 / (1 (2 ())))',
        'rgb(10 20 30 / [1 ()])',
        'rgb(10 20 30 / (1px ()))',
        'rgb(10 20 30 / (null ()))',
        'lab(50 10 30 / (1 (2 ())))',
        'lab(50 10 30 / [1 ()])',
        'lab(50 10 30 / (1px ()))',
        'lab(50 10 30 / (null ()))',
        'color(srgb .1 .2 30 / (1 (2 ())))',
        'color(srgb .1 .2 30 / [1 ()])',
        'color(srgb .1 .2 30 / (1px ()))',
        'color(srgb .1 .2 30 / (null ()))',
        'color.hwb(210, 20%, var(--b), (1 ()))',
    ]);
});
