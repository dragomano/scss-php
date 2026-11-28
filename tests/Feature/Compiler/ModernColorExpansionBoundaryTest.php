<?php

declare(strict_types=1);

use Bugo\SCSS\Compiler;
use Bugo\SCSS\Exceptions\SassArgumentException;

describe('Modern color channel expansion', function () {
    it(
        'preserves whole-channel substitutions and opaque divisions',
        function (string $expression, string $expected) {
            expect(
                (new Compiler())->compileString(
                    '@use "sass:string"; a {value: ' . $expression . ';}',
                ),
            )
                ->toEqualCss("a {\n  value: $expected;\n}");
        },
    )->with([
        ['lab(var(--all) / null)', 'lab(var(--all)/)'],
        ['lab(var(--all) / .5 / null)', 'lab(var(--all)/0.5/)'],
        ['lab(attr(data-color) / null)', 'lab(attr(data-color)/)'],
        ['lab(env(--all) / null / .2)', 'lab(env(--all)//0.2)'],
        ['lab(round(var(--all)) / .5 / null)', 'lab(round(var(--all))/0.5/)'],
        [
            'lab(if(style(--x: true): 1; else: 2) / null)',
            'lab(if(style(--x: true): 1; else: 2)/)',
        ],
        ['lab("var(--all)" / .5 / null)', 'lab("var(--all)"/0.5/)'],
        ['lab(1 / .5 / null)', 'lab(1/0.5/)'],
        ['lch(var(--all) / null)', 'lch(var(--all)/)'],
        ['lch(var(--all) / .5 / null)', 'lch(var(--all)/0.5/)'],
        ['lch(attr(data-color) / null)', 'lch(attr(data-color)/)'],
        ['lch(env(--all) / null / .2)', 'lch(env(--all)//0.2)'],
        ['lch(round(var(--all)) / .5 / null)', 'lch(round(var(--all))/0.5/)'],
        [
            'lch(if(style(--x: true): 1; else: 2) / null)',
            'lch(if(style(--x: true): 1; else: 2)/)',
        ],
        ['lch("var(--all)" / .5 / null)', 'lch("var(--all)"/0.5/)'],
        ['oklab(var(--all) / null)', 'oklab(var(--all)/)'],
        ['oklab(var(--all) / .5 / null)', 'oklab(var(--all)/0.5/)'],
        ['oklab(attr(data-color) / null)', 'oklab(attr(data-color)/)'],
        ['oklab(env(--all) / null / .2)', 'oklab(env(--all)//0.2)'],
        ['oklab(round(var(--all)) / .5 / null)', 'oklab(round(var(--all))/0.5/)'],
        [
            'oklab(if(style(--x: true): 1; else: 2) / null)',
            'oklab(if(style(--x: true): 1; else: 2)/)',
        ],
        ['oklab("var(--all)" / .5 / null)', 'oklab("var(--all)"/0.5/)'],
        ['oklch(var(--all) / null)', 'oklch(var(--all)/)'],
        ['oklch(var(--all) / .5 / null)', 'oklch(var(--all)/0.5/)'],
        ['oklch(attr(data-color) / null)', 'oklch(attr(data-color)/)'],
        ['oklch(env(--all) / null / .2)', 'oklch(env(--all)//0.2)'],
        ['oklch(round(var(--all)) / .5 / null)', 'oklch(round(var(--all))/0.5/)'],
        [
            'oklch(if(style(--x: true): 1; else: 2) / null)',
            'oklch(if(style(--x: true): 1; else: 2)/)',
        ],
        ['oklch("var(--all)" / .5 / null)', 'oklch("var(--all)"/0.5/)'],
        ['color(var(--all))', 'color(var(--all))'],
        ['color(attr(data-color))', 'color(attr(data-color))'],
        ['color(if(style(--x: true): 1; else: 2))', 'color(if(style(--x: true): 1; else: 2))'],
        ['color(string.unquote("var(foo)"))', 'color(var(foo))'],
        ['color(var(--all) 10 20)', 'color(var(--all) 10 20)'],
        ['color(attr(x) 10 20)', 'color(attr(x) 10 20)'],
        [
            'color(if(style(--x: true): 1; else: 2) 10 20)',
            'color(if(style(--x: true): 1; else: 2) 10 20)',
        ],
    ]);

    it(
        'keeps channel types numeric alpha and empty operand validation',
        function (string $expression) {
            expect(
                fn() => (new Compiler())->compileString(
                    '@use "sass:string"; a {value: ' . $expression . ';}',
                ),
            )
                ->toThrow(SassArgumentException::class);
        },
    )->with([
        'lab(var(--all) / ())',
        'lab($channels: var(--all) / ())',
        'lab(var(--all) 10 null)',
        'lab($channels: var(--all) 10 null)',
        'lab(var(--all) 10 (a: b))',
        'lab($channels: var(--all) 10 (a: b))',
        'lab(var(--all) 10 20 30 / null)',
        'lab($channels: var(--all) 10 20 30 / null)',
        'lch(var(--all) / ())',
        'lch($channels: var(--all) / ())',
        'lch(var(--all) 10 null)',
        'lch($channels: var(--all) 10 null)',
        'lch(var(--all) 10 (a: b))',
        'lch($channels: var(--all) 10 (a: b))',
        'lch(var(--all) 10 20 30 / null)',
        'lch($channels: var(--all) 10 20 30 / null)',
        'oklab(var(--all) / ())',
        'oklab($channels: var(--all) / ())',
        'oklab(var(--all) 10 null)',
        'oklab($channels: var(--all) 10 null)',
        'oklab(var(--all) 10 (a: b))',
        'oklab($channels: var(--all) 10 (a: b))',
        'oklab(var(--all) 10 20 30 / null)',
        'oklab($channels: var(--all) 10 20 30 / null)',
        'oklch(var(--all) / ())',
        'oklch($channels: var(--all) / ())',
        'oklch(var(--all) 10 null)',
        'oklch($channels: var(--all) 10 null)',
        'oklch(var(--all) 10 (a: b))',
        'oklch($channels: var(--all) 10 (a: b))',
        'oklch(var(--all) 10 20 30 / null)',
        'oklch($channels: var(--all) 10 20 30 / null)',
        'color(var(--all) / ())',
        'color($description: var(--all) / ())',
        'color(var(--all) 10 null)',
        'color($description: var(--all) 10 null)',
        'color(var(--all) 10 (a: b))',
        'color($description: var(--all) 10 (a: b))',
        'color(var(--all) 10 20 30 / null)',
        'color($description: var(--all) 10 20 30 / null)',
    ]);
});
