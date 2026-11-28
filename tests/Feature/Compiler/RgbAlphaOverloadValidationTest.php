<?php

declare(strict_types=1);

use Bugo\SCSS\Compiler;
use Bugo\SCSS\Exceptions\SassArgumentException;
use Bugo\SCSS\Exceptions\UnsupportedColorSpaceException;

describe('RGB color and alpha overload', function () {
    it(
        'requires a color when neither operand expands channels',
        function (string $function, string $color) {
            $compiler = new Compiler();

            expect(
                fn() => $compiler->compileString(
                    '@use "sass:string"; a {value: ' . $function . '(' . $color . ', .5);}',
                ),
            )
                ->toThrow(SassArgumentException::class)
                ->and(
                    fn() => $compiler->compileString(
                        '@use "sass:string"; a {value: ' . $function . '($color: ' . $color . ', $alpha: .5);}',
                    ),
                )
                ->toThrow(SassArgumentException::class);
        },
    )->with(['rgb', 'rgba'])->with([
        '"red"', 'string.unquote("red")', 'currentColor', 'none', 'null', 'true', '10',
        'env(x)', 'calc(var(--c))', '"var(--c)"',
        'string.unquote(" var(--c)")', 'string.unquote(" attr(x)")',
    ]);

    it(
        'rejects modern color spaces before deferring alpha',
        function (string $function, string $color, string $alpha) {
            expect(
                fn() => (new Compiler())->compileString(
                    '@use "sass:color"; a {value: ' . $function . '(' . $color . ', ' . $alpha . ');}',
                ),
            )
                ->toThrow(UnsupportedColorSpaceException::class);
        },
    )->with(['rgb', 'rgba'])->with([
        'color(srgb .1 .2 .3)', 'color(display-p3 .1 .2 .3)', 'lab(50% 10 20)',
        'oklch(.5 .1 20)', 'color.to-space(red, srgb)',
    ])->with(['.5', 'var(--a)']);

    it(
        'validates resolved alpha after resolving the legacy color',
        function (string $function, string $alpha) {
            expect(
                fn() => (new Compiler())->compileString(
                    '@use "sass:string"; a {value: ' . $function . '(red, ' . $alpha . ');}',
                ),
            )
                ->toThrow(SassArgumentException::class);
        },
    )->with(['rgb', 'rgba'])->with([
        'none', '"none"', 'null', 'true', 'red', 'foo', '()', '1px',
        'calc(1px * 1px)', 'calc(1px / 1s)',
        'string.unquote(" var(--a)")', 'string.unquote(" attr(x)")', 'string.unquote(" calc(1)")',
    ]);

    it(
        'keeps channel expansion separate from color conversion',
        function (string $expression, string $expected) {
            expect(
                (new Compiler())->compileString(
                    '@use "sass:string"; a {value: ' . $expression . ';}',
                ),
            )
                ->toEqualCss(/** @lang text */ "a {\n  value: $expected;\n}");
        },
    )->with([
        ['rgb(10, var(--a))', 'rgb(10, var(--a))'],
        ['rgb(string.unquote("var(foo)"), .5)', 'rgb(var(foo), 0.5)'],
        ['rgba(string.unquote("var( --c)"), .5)', 'rgba(var( --c), 0.5)'],
        ['rgba("red", attr(x))', 'rgba("red", attr(x))'],
        ['rgb(env(x), var(--a))', 'rgb(env(x), var(--a))'],
        ['rgb(var(--c), 1px)', 'rgb(var(--c), 1px)'],
        ['rgba(attr(x), none)', 'rgba(attr(x), none)'],
        ['rgb($color: 10, $alpha: var(--a))', 'rgb(10, var(--a))'],
        ['rgba(red, env(x))', 'rgba(255, 0, 0, env(x))'],
        ['rgb(red, calc(var(--a)))', 'rgb(255, 0, 0, calc(var(--a)))'],
    ]);

    it(
        'replaces alpha while preserving the source color and numeric result fields',
        function () {
            $source = <<<'SCSS'
            @use "sass:color";
            $source: hwb(120 0% 0% / .25);
            $result: rgba($color: $source, $alpha: 75%);
            a {
              source-alpha: color.channel($source, "alpha");
              space: color.space($result);
              green: color.channel($result, "green");
              alpha: color.channel($result, "alpha");
              result: $result;
            }
            SCSS;

            expect((new Compiler())->compileString($source))->toEqualCss(
                /** @lang text */
                <<<'CSS'
                a {
                  source-alpha: 0.25;
                  space: rgb;
                  green: 255;
                  alpha: 0.75;
                  result: rgba(0, 255, 0, 0.75);
                }
                CSS,
            );
        },
    );
});
