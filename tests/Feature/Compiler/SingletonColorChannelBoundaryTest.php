<?php

declare(strict_types=1);

use Bugo\SCSS\Compiler;
use Bugo\SCSS\Exceptions\SassArgumentException;

describe('Singleton color channels before slash', function () {
    it(
        'accepts visible singleton operands at the slash boundary',
        function (string $source, string $expected) {
            expect((new Compiler())->compileString($source))->toEqualCss(
                "a {\n  value: $expected;\n}",
            );
        },
    )->with([
        [
            '@use "sass:string"; @use "sass:color"; a {value: rgb((1 ()) / var(--x));}',
            'rgb(1/var(--x))',
        ],
        [
            '@use "sass:string"; @use "sass:color"; $v: (1 ()); a {value: rgb($v / var(--x));}',
            'rgb(1/var(--x))',
        ],
        [
            '@use "sass:string"; @use "sass:color"; a {value: rgb((1 null) / var(--x));}',
            'rgb(1/var(--x))',
        ],
        [
            '@use "sass:string"; @use "sass:color"; $v: (1 null); a {value: rgb($v / var(--x));}',
            'rgb(1/var(--x))',
        ],
        [
            '@use "sass:string"; @use "sass:color"; a {value: rgb((1, ()) / var(--x));}',
            'rgb(1/var(--x))',
        ],
        [
            '@use "sass:string"; @use "sass:color"; $v: (1, ()); a {value: rgb($v / var(--x));}',
            'rgb(1/var(--x))',
        ],
        [
            '@use "sass:string"; @use "sass:color"; a {value: rgb((null, 1) / var(--x));}',
            'rgb(1/var(--x))',
        ],
        [
            '@use "sass:string"; @use "sass:color"; $v: (null, 1); a {value: rgb($v / var(--x));}',
            'rgb(1/var(--x))',
        ],
        [
            '@use "sass:string"; @use "sass:color"; a {value: rgb(((1 ())) / var(--x));}',
            'rgb(1/var(--x))',
        ],
        [
            '@use "sass:string"; @use "sass:color"; $v: ((1 ())); a {value: rgb($v / var(--x));}',
            'rgb(1/var(--x))',
        ],
        [
            '@use "sass:string"; @use "sass:color"; a {value: hsl((1 ()) / var(--x));}',
            'hsl(1/var(--x))',
        ],
        [
            '@use "sass:string"; @use "sass:color"; $v: (1 ()); a {value: hsl($v / var(--x));}',
            'hsl(1/var(--x))',
        ],
        [
            '@use "sass:string"; @use "sass:color"; a {value: hsl((1 null) / var(--x));}',
            'hsl(1/var(--x))',
        ],
        [
            '@use "sass:string"; @use "sass:color"; $v: (1 null); a {value: hsl($v / var(--x));}',
            'hsl(1/var(--x))',
        ],
        [
            '@use "sass:string"; @use "sass:color"; a {value: hsl((1, ()) / var(--x));}',
            'hsl(1/var(--x))',
        ],
        [
            '@use "sass:string"; @use "sass:color"; $v: (1, ()); a {value: hsl($v / var(--x));}',
            'hsl(1/var(--x))',
        ],
        [
            '@use "sass:string"; @use "sass:color"; a {value: hsl((null, 1) / var(--x));}',
            'hsl(1/var(--x))',
        ],
        [
            '@use "sass:string"; @use "sass:color"; $v: (null, 1); a {value: hsl($v / var(--x));}',
            'hsl(1/var(--x))',
        ],
        [
            '@use "sass:string"; @use "sass:color"; a {value: hsl(((1 ())) / var(--x));}',
            'hsl(1/var(--x))',
        ],
        [
            '@use "sass:string"; @use "sass:color"; $v: ((1 ())); a {value: hsl($v / var(--x));}',
            'hsl(1/var(--x))',
        ],
        [
            '@use "sass:string"; @use "sass:color"; a {value: hwb((1 ()) / var(--x));}',
            'hwb(1/var(--x))',
        ],
        [
            '@use "sass:string"; @use "sass:color"; $v: (1 ()); a {value: hwb($v / var(--x));}',
            'hwb(1/var(--x))',
        ],
        [
            '@use "sass:string"; @use "sass:color"; a {value: hwb((1 null) / var(--x));}',
            'hwb(1/var(--x))',
        ],
        [
            '@use "sass:string"; @use "sass:color"; $v: (1 null); a {value: hwb($v / var(--x));}',
            'hwb(1/var(--x))',
        ],
        [
            '@use "sass:string"; @use "sass:color"; a {value: hwb((1, ()) / var(--x));}',
            'hwb(1/var(--x))',
        ],
        [
            '@use "sass:string"; @use "sass:color"; $v: (1, ()); a {value: hwb($v / var(--x));}',
            'hwb(1/var(--x))',
        ],
        [
            '@use "sass:string"; @use "sass:color"; a {value: hwb((null, 1) / var(--x));}',
            'hwb(1/var(--x))',
        ],
        [
            '@use "sass:string"; @use "sass:color"; $v: (null, 1); a {value: hwb($v / var(--x));}',
            'hwb(1/var(--x))',
        ],
        [
            '@use "sass:string"; @use "sass:color"; a {value: hwb(((1 ())) / var(--x));}',
            'hwb(1/var(--x))',
        ],
        [
            '@use "sass:string"; @use "sass:color"; $v: ((1 ())); a {value: hwb($v / var(--x));}',
            'hwb(1/var(--x))',
        ],
        [
            '@use "sass:string"; @use "sass:color"; a {value: lab((1 ()) / var(--x));}',
            'lab(1/var(--x))',
        ],
        [
            '@use "sass:string"; @use "sass:color"; $v: (1 ()); a {value: lab($v / var(--x));}',
            'lab(1/var(--x))',
        ],
        [
            '@use "sass:string"; @use "sass:color"; a {value: lab((1 null) / var(--x));}',
            'lab(1/var(--x))',
        ],
        [
            '@use "sass:string"; @use "sass:color"; $v: (1 null); a {value: lab($v / var(--x));}',
            'lab(1/var(--x))',
        ],
        [
            '@use "sass:string"; @use "sass:color"; a {value: lab((1, ()) / var(--x));}',
            'lab(1/var(--x))',
        ],
        [
            '@use "sass:string"; @use "sass:color"; $v: (1, ()); a {value: lab($v / var(--x));}',
            'lab(1/var(--x))',
        ],
        [
            '@use "sass:string"; @use "sass:color"; a {value: lab((null, 1) / var(--x));}',
            'lab(1/var(--x))',
        ],
        [
            '@use "sass:string"; @use "sass:color"; $v: (null, 1); a {value: lab($v / var(--x));}',
            'lab(1/var(--x))',
        ],
        [
            '@use "sass:string"; @use "sass:color"; a {value: lab(((1 ())) / var(--x));}',
            'lab(1/var(--x))',
        ],
        [
            '@use "sass:string"; @use "sass:color"; $v: ((1 ())); a {value: lab($v / var(--x));}',
            'lab(1/var(--x))',
        ],
        [
            '@use "sass:string"; @use "sass:color"; a {value: lch((1 ()) / var(--x));}',
            'lch(1/var(--x))',
        ],
        [
            '@use "sass:string"; @use "sass:color"; $v: (1 ()); a {value: lch($v / var(--x));}',
            'lch(1/var(--x))',
        ],
        [
            '@use "sass:string"; @use "sass:color"; a {value: lch((1 null) / var(--x));}',
            'lch(1/var(--x))',
        ],
        [
            '@use "sass:string"; @use "sass:color"; $v: (1 null); a {value: lch($v / var(--x));}',
            'lch(1/var(--x))',
        ],
        [
            '@use "sass:string"; @use "sass:color"; a {value: lch((1, ()) / var(--x));}',
            'lch(1/var(--x))',
        ],
        [
            '@use "sass:string"; @use "sass:color"; $v: (1, ()); a {value: lch($v / var(--x));}',
            'lch(1/var(--x))',
        ],
        [
            '@use "sass:string"; @use "sass:color"; a {value: lch((null, 1) / var(--x));}',
            'lch(1/var(--x))',
        ],
        [
            '@use "sass:string"; @use "sass:color"; $v: (null, 1); a {value: lch($v / var(--x));}',
            'lch(1/var(--x))',
        ],
        [
            '@use "sass:string"; @use "sass:color"; a {value: lch(((1 ())) / var(--x));}',
            'lch(1/var(--x))',
        ],
        [
            '@use "sass:string"; @use "sass:color"; $v: ((1 ())); a {value: lch($v / var(--x));}',
            'lch(1/var(--x))',
        ],
        [
            '@use "sass:string"; @use "sass:color"; a {value: oklab((1 ()) / var(--x));}',
            'oklab(1/var(--x))',
        ],
        [
            '@use "sass:string"; @use "sass:color"; $v: (1 ()); a {value: oklab($v / var(--x));}',
            'oklab(1/var(--x))',
        ],
        [
            '@use "sass:string"; @use "sass:color"; a {value: oklab((1 null) / var(--x));}',
            'oklab(1/var(--x))',
        ],
        [
            '@use "sass:string"; @use "sass:color"; $v: (1 null); a {value: oklab($v / var(--x));}',
            'oklab(1/var(--x))',
        ],
        [
            '@use "sass:string"; @use "sass:color"; a {value: oklab((1, ()) / var(--x));}',
            'oklab(1/var(--x))',
        ],
        [
            '@use "sass:string"; @use "sass:color"; $v: (1, ()); a {value: oklab($v / var(--x));}',
            'oklab(1/var(--x))',
        ],
        [
            '@use "sass:string"; @use "sass:color"; a {value: oklab((null, 1) / var(--x));}',
            'oklab(1/var(--x))',
        ],
        [
            '@use "sass:string"; @use "sass:color"; $v: (null, 1); a {value: oklab($v / var(--x));}',
            'oklab(1/var(--x))',
        ],
        [
            '@use "sass:string"; @use "sass:color"; a {value: oklab(((1 ())) / var(--x));}',
            'oklab(1/var(--x))',
        ],
        [
            '@use "sass:string"; @use "sass:color"; $v: ((1 ())); a {value: oklab($v / var(--x));}',
            'oklab(1/var(--x))',
        ],
        [
            '@use "sass:string"; @use "sass:color"; a {value: oklch((1 ()) / var(--x));}',
            'oklch(1/var(--x))',
        ],
        [
            '@use "sass:string"; @use "sass:color"; $v: (1 ()); a {value: oklch($v / var(--x));}',
            'oklch(1/var(--x))',
        ],
        [
            '@use "sass:string"; @use "sass:color"; a {value: oklch((1 null) / var(--x));}',
            'oklch(1/var(--x))',
        ],
        [
            '@use "sass:string"; @use "sass:color"; $v: (1 null); a {value: oklch($v / var(--x));}',
            'oklch(1/var(--x))',
        ],
        [
            '@use "sass:string"; @use "sass:color"; a {value: oklch((1, ()) / var(--x));}',
            'oklch(1/var(--x))',
        ],
        [
            '@use "sass:string"; @use "sass:color"; $v: (1, ()); a {value: oklch($v / var(--x));}',
            'oklch(1/var(--x))',
        ],
        [
            '@use "sass:string"; @use "sass:color"; a {value: oklch((null, 1) / var(--x));}',
            'oklch(1/var(--x))',
        ],
        [
            '@use "sass:string"; @use "sass:color"; $v: (null, 1); a {value: oklch($v / var(--x));}',
            'oklch(1/var(--x))',
        ],
        [
            '@use "sass:string"; @use "sass:color"; a {value: oklch(((1 ())) / var(--x));}',
            'oklch(1/var(--x))',
        ],
        [
            '@use "sass:string"; @use "sass:color"; $v: ((1 ())); a {value: oklch($v / var(--x));}',
            'oklch(1/var(--x))',
        ],
        [
            '@use "sass:string"; @use "sass:color"; a {value: color(srgb .1 .2 (1 ()) / .5);}',
            'color(srgb 0.1 0.2 1 / 0.5)',
        ],
        [
            '@use "sass:string"; @use "sass:color"; a {value: color(srgb .1 .2 (1 null) / .5);}',
            'color(srgb 0.1 0.2 1 / 0.5)',
        ],
        [
            '@use "sass:string"; @use "sass:color"; a {value: color(srgb .1 .2 (1, ()) / .5);}',
            'color(srgb 0.1 0.2 1 / 0.5)',
        ],
        [
            '@use "sass:string"; @use "sass:color"; a {value: color(srgb .1 .2 (null, 1) / .5);}',
            'color(srgb 0.1 0.2 1 / 0.5)',
        ],
        [
            '@use "sass:string"; @use "sass:color"; a {value: color(srgb .1 .2 ((1 ())) / .5);}',
            'color(srgb 0.1 0.2 1 / 0.5)',
        ],
        [
            '@use "sass:string"; @use "sass:color"; a {value: color(srgb .1 .2 (none ()) / .5);}',
            'color(srgb 0.1 0.2 none / 0.5)',
        ],
        ['a {value: color(srgb 10 20 1 / .5);}', 'color(srgb 10 20 1 / 0.5)'],
    ]);

    it('keeps ordinary channel positions and missing alpha strict', function (string $source) {
        expect(fn() => (new Compiler())->compileString($source))->toThrow(
            SassArgumentException::class,
        );
    })->with([
        '@use "sass:string"; @use "sass:color"; a {value: rgb((1 ()) 20 30 / .5);}',
        '@use "sass:string"; @use "sass:color"; a {value: rgb((1 ()) 20 30);}',
        '@use "sass:string"; @use "sass:color"; a {value: rgb(10 (1 ()) 30 / .5);}',
        '@use "sass:string"; @use "sass:color"; a {value: rgb(10 (1 ()) 30);}',
        '@use "sass:string"; @use "sass:color"; a {value: rgb(10 20 (1 ()));}',
        '@use "sass:string"; @use "sass:color"; a {value: rgb((none ()) 20 30 / .5);}',
        '@use "sass:string"; @use "sass:color"; a {value: hsl((1 ()) 20% 30% / .5);}',
        '@use "sass:string"; @use "sass:color"; a {value: hsl((1 ()) 20% 30%);}',
        '@use "sass:string"; @use "sass:color"; a {value: hsl(210 (1 ()) 30% / .5);}',
        '@use "sass:string"; @use "sass:color"; a {value: hsl(210 (1 ()) 30%);}',
        '@use "sass:string"; @use "sass:color"; a {value: hsl(210 20% (1 ()));}',
        '@use "sass:string"; @use "sass:color"; a {value: hsl((none ()) 20% 30% / .5);}',
        '@use "sass:string"; @use "sass:color"; a {value: hwb((1 ()) 20% 30% / .5);}',
        '@use "sass:string"; @use "sass:color"; a {value: hwb((1 ()) 20% 30%);}',
        '@use "sass:string"; @use "sass:color"; a {value: hwb(210 (1 ()) 30% / .5);}',
        '@use "sass:string"; @use "sass:color"; a {value: hwb(210 (1 ()) 30%);}',
        '@use "sass:string"; @use "sass:color"; a {value: hwb(210 20% (1 ()) / .5);}',
        '@use "sass:string"; @use "sass:color"; a {value: hwb(210 20% (1 ()));}',
        '@use "sass:string"; @use "sass:color"; a {value: lab((1 ()) 10 20 / .5);}',
        '@use "sass:string"; @use "sass:color"; a {value: lab((1 ()) 10 20);}',
        '@use "sass:string"; @use "sass:color"; a {value: lab(50% (1 ()) 20 / .5);}',
        '@use "sass:string"; @use "sass:color"; a {value: lab(50% (1 ()) 20);}',
        '@use "sass:string"; @use "sass:color"; a {value: lab(50% 10 (1 ()));}',
        '@use "sass:string"; @use "sass:color"; a {value: lab((none ()) 10 20 / .5);}',
        '@use "sass:string"; @use "sass:color"; a {value: lch((1 ()) 10 20 / .5);}',
        '@use "sass:string"; @use "sass:color"; a {value: lch((1 ()) 10 20);}',
        '@use "sass:string"; @use "sass:color"; a {value: lch(50% (1 ()) 20 / .5);}',
        '@use "sass:string"; @use "sass:color"; a {value: lch(50% (1 ()) 20);}',
        '@use "sass:string"; @use "sass:color"; a {value: lch(50% 10 (1 ()));}',
        '@use "sass:string"; @use "sass:color"; a {value: lch((none ()) 10 20 / .5);}',
        '@use "sass:string"; @use "sass:color"; a {value: oklab((1 ()) .1 .2 / .5);}',
        '@use "sass:string"; @use "sass:color"; a {value: oklab((1 ()) .1 .2);}',
        '@use "sass:string"; @use "sass:color"; a {value: oklab(.5 (1 ()) .2 / .5);}',
        '@use "sass:string"; @use "sass:color"; a {value: oklab(.5 (1 ()) .2);}',
        '@use "sass:string"; @use "sass:color"; a {value: oklab(.5 .1 (1 ()));}',
        '@use "sass:string"; @use "sass:color"; a {value: oklab((none ()) .1 .2 / .5);}',
        '@use "sass:string"; @use "sass:color"; a {value: oklch((1 ()) .1 20 / .5);}',
        '@use "sass:string"; @use "sass:color"; a {value: oklch((1 ()) .1 20);}',
        '@use "sass:string"; @use "sass:color"; a {value: oklch(.5 (1 ()) 20 / .5);}',
        '@use "sass:string"; @use "sass:color"; a {value: oklch(.5 (1 ()) 20);}',
        '@use "sass:string"; @use "sass:color"; a {value: oklch(.5 .1 (1 ()));}',
        '@use "sass:string"; @use "sass:color"; a {value: oklch((none ()) .1 20 / .5);}',
        '@use "sass:string"; @use "sass:color"; a {value: color(srgb (1 ()) .2 .3 / .5);}',
        '@use "sass:string"; @use "sass:color"; a {value: color(srgb (1 ()) .2 .3);}',
        '@use "sass:string"; @use "sass:color"; a {value: color(srgb .1 (1 ()) .3 / .5);}',
        '@use "sass:string"; @use "sass:color"; a {value: color(srgb .1 (1 ()) .3);}',
        '@use "sass:string"; @use "sass:color"; a {value: color(srgb .1 .2 (1 ()));}',
        '@use "sass:string"; @use "sass:color"; a {value: color(srgb (none ()) .2 .3 / .5);}',
    ]);
});
