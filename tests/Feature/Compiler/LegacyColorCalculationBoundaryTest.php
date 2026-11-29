<?php

declare(strict_types=1);

use Bugo\SCSS\Compiler;
use Bugo\SCSS\Exceptions\SassArgumentException;

describe('Legacy color calculation boundaries', function () {
    it(
        'preserves calculation channels in legacy constructors',
        function (string $name, string $calculation) {
            $expected = $name === 'rgb' ? 'rgb(10, 20, ' . $calculation . ')' : 'hwb(10 20 ' . $calculation . ')';

            expect(
                (new Compiler())->compileString(
                    '@use "sass:color"; a {value: ' . $name . '(10 20 ' . $calculation . ');}',
                ),
            )
                ->toEqualCss("a {\n  value: $expected;\n}");
        },
    )->with(['rgb', 'hwb', 'color.hwb'])->with([
        'abs(var(--x))', 'acos(var(--x))', 'asin(var(--x))', 'atan(var(--x))', 'atan2(var(--x), 1)',
        'cos(var(--x))', 'exp(var(--x))', 'hypot(var(--x), 1)', 'log(var(--x), 1)', 'mod(var(--x), 1)',
        'pow(var(--x), 1)', 'rem(var(--x), 1)', 'round(var(--x))', 'sign(var(--x))', 'sin(var(--x))',
        'sqrt(var(--x))', 'tan(var(--x))', 'calc-size(any, size)',
    ]);

    it(
        'preserves separate calculation arguments and CSS if prefixes',
        function (string $expression, string $expected) {
            expect(
                (new Compiler())->compileString(
                    '@use "sass:color"; @use "sass:string"; a {value: ' . $expression . ';}',
                ),
            )
                ->toEqualCss("a {\n  value: $expected;\n}");
        },
    )->with([
        ['rgba(10, 20, 30, round(var(--a)))', 'rgba(10, 20, 30, round(var(--a)))'],
        [
            'hsl($hue: 10, $saturation: abs(var(--s)), $lightness: 30, $alpha: .5)',
            'hsl(10, abs(var(--s)), 30, 0.5)',
        ],
        ['color.hwb(10, 20, round(var(--b)), .5)', 'hwb(10 20 round(var(--b)) / 0.5)'],
        [
            'color.hwb($hue: 10, $whiteness: 20, $blackness: 30, $alpha: round(var(--a)))',
            'hwb(10 20 30 / round(var(--a)))',
        ],
        ['rgb(red, abs(var(--a)))', 'rgb(255, 0, 0, abs(var(--a)))'],
        ['rgba($color: red, $alpha: round(var(--a)))', 'rgba(255, 0, 0, round(var(--a)))'],
        ['rgb(round(var(--r)) 20 30 / .5)', 'rgb(round(var(--r)), 20, 30, 0.5)'],
        ['hsla(10 abs(var(--s)) 30 / none)', 'hsla(10, abs(var(--s)), 30, none)'],
        ['rgb(10 20 string.unquote("if(foo)"))', 'rgb(10, 20, if(foo))'],
        ['hwb(10 20 30 / string.unquote("IF(foo)"))', 'hwb(10 20 30/IF(foo))'],
        ['lab(string.unquote("if(foo)") 10 20)', 'lab(if(foo) 10 20)'],
        [
            'color(srgb .1 .2 .3 / string.unquote("if(foo)"))',
            'color(srgb 0.1 0.2 0.3 / if(foo))',
        ],
    ]);

    it(
        'keeps the final calculation channel outside slash substitution',
        function (string $name, string $alpha) {
            expect(
                fn() => (new Compiler())->compileString(
                    'a {value: ' . $name . '(10 20 round(var(--x)) / ' . $alpha . ');}',
                ),
            )
                ->toThrow(SassArgumentException::class);
        },
    )->with(['rgb', 'rgba', 'hsl', 'hsla', 'hwb'])->with(['.5', 'none', 'var(--a)']);

    it('rejects calculations used as slash alpha', function (string $name) {
        expect(
            fn() => (new Compiler())->compileString(
                'a {value: ' . $name . '(10 20 30 / round(var(--a)));}',
            ),
        )
            ->toThrow(SassArgumentException::class);
    })->with(['rgb', 'rgba', 'hsl', 'hsla', 'hwb']);

    it('retains input type unit and global hwb guards', function (string $expression) {
        expect(
            fn() => (new Compiler())->compileString(
                '@use "sass:color"; @use "sass:string"; a {value: ' . $expression . ';}',
            ),
        )
            ->toThrow(SassArgumentException::class);
    })->with([
        'rgb(10 20 string.unquote("round(var(--x))"))',
        'rgb(10 20 string.unquote(" if(foo)"))',
        'rgb(10 20 "if(foo)")',
        'rgb(round(var(--r)) 20 30 / 1px)',
        'rgb(lab(50 10 20), round(var(--a)))',
        'hwb(10, 20, 30, round(var(--a)))',
        'color.hwb(210, 20%, var(--b), calc(1px * 1px))',
        'color.hwb($hue: 210, $whiteness: 20%, $blackness: var(--b), $alpha: calc(1px / 1s))',
    ]);
});
