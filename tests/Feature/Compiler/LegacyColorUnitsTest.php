<?php

declare(strict_types=1);

use Bugo\SCSS\Compiler;
use Bugo\SCSS\Exceptions\InvalidColorChannelsException;

describe('Legacy constructor scalar units', function () {
    it(
        'rejects incompatible units in resolved RGB and alpha arguments',
        function (string $expression, string $channel) {
            expect(
                fn() => (new Compiler())->compileString(
                    '@use "sass:color"; a { value: ' . $expression . '; }',
                ),
            )
                ->toThrow(InvalidColorChannelsException::class, '$' . $channel . ': Expected');
        },
    )->with([
        ['rgb(1px 20 30)', 'red'], ['rgb(10 1deg 30)', 'green'], ['rgb(10 20 1turn)', 'blue'],
        ['rgba(1px, 20, 30)', 'red'], ['rgba(10, 1rad, 30)', 'green'], [
            'rgba(10, 20, 1grad)',
            'blue',
        ],
        ['rgb(10 1px none)', 'green'], ['rgba(none 20 1px)', 'blue'],
        ['rgb($blue: 30, $red: 1px, $green: 20)', 'red'],
        ['rgba($color: red, $alpha: 1px)', 'alpha'], ['rgb(red, 1px)', 'alpha'],
        ['rgba(10, 20, 30, 1px)', 'alpha'], ['rgb(10 20 30 / 1deg)', 'alpha'],
        ['hsl(210, 50%, 40%, 1px)', 'alpha'], ['hsla(210 50% 40% / 1turn)', 'alpha'],
        ['hwb(210 20% 40% / 1px)', 'alpha'], ['color.hwb(210, 20%, 40%, 1deg)', 'alpha'],
        ['rgb(var(--x) 20 30 / .5px)', 'alpha'], ['hsl(210 var(--x) 40% / .5px)', 'alpha'],
    ]);

    it(
        'keeps permitted CSS expansion ahead of scalar validation',
        function (string $expression, string $expected) {
            expect(
                (new Compiler())->compileString(
                    '@use "sass:string"; a { value: ' . $expression . '; }',
                ),
            )
                ->toEqualCss(/** @lang text */ "a {\n  value: $expected;\n}");
        },
    )->with([
        ['rgb(1px, var(--x), 3)', 'rgb(1px, var(--x), 3)'],
        ['rgba(10, 20, var(--x), .5px)', 'rgba(10, 20, var(--x), 0.5px)'],
        ['rgba(var(--x), .5px)', 'rgba(var(--x), 0.5px)'],
        ['rgb(string.unquote("var(--x)"), .5px)', 'rgb(var(--x), 0.5px)'],
    ]);

    it(
        'preserves numeric channels, missing fields, legacy HSL units and constructor bounds',
        function () {
            $source = <<<'SCSS'
            @use "sass:color";
            a {
              red: color.channel(rgb(50% 20% 30%), "red");
              alpha: color.channel(rgba(red, 25%), "alpha");
              saturation: color.channel(hsl(210px, 50deg, 40rad), "saturation");
              zero: color.channel(rgb(calc(NaN) 20 30), "red");
              upper: color.channel(rgb(calc(infinity), 20, 30), "red");
              lower: color.channel(rgb(10, 20, calc(-infinity)), "blue");
              missing: color.is-missing(rgb(none 20 30 / none), "alpha");
            }
            SCSS;

            $expected = /** @lang text */ <<<'CSS'
            a {
              red: 127.5;
              alpha: 0.25;
              saturation: 50%;
              zero: 0;
              upper: 255;
              lower: 0;
              missing: true;
            }
            CSS;

            expect((new Compiler())->compileString($source))->toEqualCss($expected);
        },
    );
});
