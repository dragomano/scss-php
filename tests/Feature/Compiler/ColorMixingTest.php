<?php

declare(strict_types=1);

use Bugo\SCSS\Compiler;
use Bugo\SCSS\Exceptions\InvalidColorChannelsException;
use Bugo\SCSS\Exceptions\MissingFunctionArgumentsException;

describe('Compiler color mixing', function () {
    it('matches Dart native fields after mixing', function (string $source, string $expected) {
        expect((new Compiler())->compileString($source))->toEqualCss($expected);
    })->with([
        [
            <<<'SCSS'
            @use "sass:color"; @use "sass:meta"; @use "sass:map"; $v: color.mix(rgb(10.123 20.456 30.789 / .7), lab(50% 10 -20), 25%, $method: lab); $names: (rgb: ("red", "green", "blue"), hsl: ("hue", "saturation", "lightness"), hwb: ("hue", "whiteness", "blackness"), srgb: ("red", "green", "blue"), srgb-linear: ("red", "green", "blue"), display-p3: ("red", "green", "blue"), display-p3-linear: ("red", "green", "blue"), a98-rgb: ("red", "green", "blue"), prophoto-rgb: ("red", "green", "blue"), rec2020: ("red", "green", "blue"), xyz: ("x", "y", "z"), xyz-d50: ("x", "y", "z"), lab: ("lightness", "a", "b"), lch: ("lightness", "chroma", "hue"), oklab: ("lightness", "a", "b"), oklch: ("lightness", "chroma", "hue"), xyz-d65: ("x", "y", "z")); a { space: color.space($v); @each $c in map.get($names, color.space($v)) { #{$c}: color.channel($v, $c); missing-#{$c}: color.is-missing($v, $c); } alpha: color.channel($v, "alpha"); missing-alpha: color.is-missing($v,"alpha"); }
            SCSS,
            <<<'CSS'
            a {
              space: rgb;
              red: 99.9234262129;
              missing-red: false;
              green: 94.763683015;
              missing-green: false;
              blue: 127.7916896119;
              missing-blue: false;
              alpha: 0.925;
              missing-alpha: false;
            }
            CSS,
        ],
        [
            <<<'SCSS'
            @use "sass:color"; @use "sass:meta"; @use "sass:map"; $v: color.mix(hsl(210 50% 40% / .2), lch(50% 0 30), 25%, $method: oklch); $names: (rgb: ("red", "green", "blue"), hsl: ("hue", "saturation", "lightness"), hwb: ("hue", "whiteness", "blackness"), srgb: ("red", "green", "blue"), srgb-linear: ("red", "green", "blue"), display-p3: ("red", "green", "blue"), display-p3-linear: ("red", "green", "blue"), a98-rgb: ("red", "green", "blue"), prophoto-rgb: ("red", "green", "blue"), rec2020: ("red", "green", "blue"), xyz: ("x", "y", "z"), xyz-d50: ("x", "y", "z"), lab: ("lightness", "a", "b"), lch: ("lightness", "chroma", "hue"), oklab: ("lightness", "a", "b"), oklch: ("lightness", "chroma", "hue"), xyz-d65: ("x", "y", "z")); a { space: color.space($v); @each $c in map.get($names, color.space($v)) { #{$c}: color.channel($v, $c); missing-#{$c}: color.is-missing($v, $c); } alpha: color.channel($v, "alpha"); missing-alpha: color.is-missing($v,"alpha"); }
            SCSS,
            <<<'CSS'
            a {
              space: hsl;
              hue: 211.3793008084deg;
              missing-hue: false;
              saturation: 2.6307485363%;
              missing-saturation: false;
              lightness: 46.3614361558%;
              missing-lightness: false;
              alpha: 0.8;
              missing-alpha: false;
            }
            CSS,
        ],
        [
            <<<'SCSS'
            @use "sass:color"; @use "sass:meta"; @use "sass:map"; $v: color.mix(color.hwb(300 20% 40% / none), oklab(.6 .1 -.2), 25%, $method: hwb); $names: (rgb: ("red", "green", "blue"), hsl: ("hue", "saturation", "lightness"), hwb: ("hue", "whiteness", "blackness"), srgb: ("red", "green", "blue"), srgb-linear: ("red", "green", "blue"), display-p3: ("red", "green", "blue"), display-p3-linear: ("red", "green", "blue"), a98-rgb: ("red", "green", "blue"), prophoto-rgb: ("red", "green", "blue"), rec2020: ("red", "green", "blue"), xyz: ("x", "y", "z"), xyz-d50: ("x", "y", "z"), lab: ("lightness", "a", "b"), lch: ("lightness", "chroma", "hue"), oklab: ("lightness", "a", "b"), oklch: ("lightness", "chroma", "hue"), xyz-d65: ("x", "y", "z")); a { space: color.space($v); @each $c in map.get($names, color.space($v)) { #{$c}: color.channel($v, $c); missing-#{$c}: color.is-missing($v, $c); } alpha: color.channel($v, "alpha"); missing-alpha: color.is-missing($v,"alpha"); }
            SCSS,
            <<<'CSS'
            a {
              space: hwb;
              hue: 272.1549984793deg;
              missing-hue: false;
              whiteness: 30.1093318388%;
              missing-whiteness: false;
              blackness: 13.68803291%;
              missing-blackness: false;
              alpha: 1;
              missing-alpha: false;
            }
            CSS,
        ],
        [
            <<<'SCSS'
            @use "sass:color"; @use "sass:meta"; @use "sass:map"; $v: color.mix(lab(50% 10 -20), oklch(.6 .2 350), 25%, $method: rgb); $names: (rgb: ("red", "green", "blue"), hsl: ("hue", "saturation", "lightness"), hwb: ("hue", "whiteness", "blackness"), srgb: ("red", "green", "blue"), srgb-linear: ("red", "green", "blue"), display-p3: ("red", "green", "blue"), display-p3-linear: ("red", "green", "blue"), a98-rgb: ("red", "green", "blue"), prophoto-rgb: ("red", "green", "blue"), rec2020: ("red", "green", "blue"), xyz: ("x", "y", "z"), xyz-d50: ("x", "y", "z"), lab: ("lightness", "a", "b"), lch: ("lightness", "chroma", "hue"), oklab: ("lightness", "a", "b"), oklch: ("lightness", "chroma", "hue"), xyz-d65: ("x", "y", "z")); a { space: color.space($v); @each $c in map.get($names, color.space($v)) { #{$c}: color.channel($v, $c); missing-#{$c}: color.is-missing($v, $c); } alpha: color.channel($v, "alpha"); missing-alpha: color.is-missing($v,"alpha"); }
            SCSS,
            <<<'CSS'
            a {
              space: lab;
              lightness: 49.2328959158%;
              missing-lightness: false;
              a: 52.1343679148;
              missing-a: false;
              b: -16.5192250616;
              missing-b: false;
              alpha: 1;
              missing-alpha: false;
            }
            CSS,
        ],
        [
            <<<'SCSS'
            @use "sass:color"; @use "sass:meta"; @use "sass:map"; $v: color.mix(oklch(.6 .2 350), rgb(none 20 none / none), 25%, $method: oklch); $names: (rgb: ("red", "green", "blue"), hsl: ("hue", "saturation", "lightness"), hwb: ("hue", "whiteness", "blackness"), srgb: ("red", "green", "blue"), srgb-linear: ("red", "green", "blue"), display-p3: ("red", "green", "blue"), display-p3-linear: ("red", "green", "blue"), a98-rgb: ("red", "green", "blue"), prophoto-rgb: ("red", "green", "blue"), rec2020: ("red", "green", "blue"), xyz: ("x", "y", "z"), xyz-d50: ("x", "y", "z"), lab: ("lightness", "a", "b"), lch: ("lightness", "chroma", "hue"), oklab: ("lightness", "a", "b"), oklch: ("lightness", "chroma", "hue"), xyz-d65: ("x", "y", "z")); a { space: color.space($v); @each $c in map.get($names, color.space($v)) { #{$c}: color.channel($v, $c); missing-#{$c}: color.is-missing($v, $c); } alpha: color.channel($v, "alpha"); missing-alpha: color.is-missing($v,"alpha"); }
            SCSS,
            <<<'CSS'
            a {
              space: oklch;
              lightness: 27.4280777178%;
              missing-lightness: false;
              chroma: 0.0922895674;
              missing-chroma: false;
              hue: 104.3715087811deg;
              missing-hue: false;
              alpha: 1;
              missing-alpha: false;
            }
            CSS,
        ],
        [
            <<<'SCSS'
            @use "sass:color"; @use "sass:meta"; @use "sass:map"; $v: color.mix(hsl(none none 40% / none), oklch(none none none / none), 25%, $method: hsl); $names: (rgb: ("red", "green", "blue"), hsl: ("hue", "saturation", "lightness"), hwb: ("hue", "whiteness", "blackness"), srgb: ("red", "green", "blue"), srgb-linear: ("red", "green", "blue"), display-p3: ("red", "green", "blue"), display-p3-linear: ("red", "green", "blue"), a98-rgb: ("red", "green", "blue"), prophoto-rgb: ("red", "green", "blue"), rec2020: ("red", "green", "blue"), xyz: ("x", "y", "z"), xyz-d50: ("x", "y", "z"), lab: ("lightness", "a", "b"), lch: ("lightness", "chroma", "hue"), oklab: ("lightness", "a", "b"), oklch: ("lightness", "chroma", "hue"), xyz-d65: ("x", "y", "z")); a { space: color.space($v); @each $c in map.get($names, color.space($v)) { #{$c}: color.channel($v, $c); missing-#{$c}: color.is-missing($v, $c); } alpha: color.channel($v, "alpha"); missing-alpha: color.is-missing($v,"alpha"); }
            SCSS,
            <<<'CSS'
            a {
              space: hsl;
              hue: 0deg;
              missing-hue: true;
              saturation: 0%;
              missing-saturation: true;
              lightness: 40%;
              missing-lightness: false;
              alpha: 0;
              missing-alpha: true;
            }
            CSS,
        ],
        [
            <<<'SCSS'
            @use "sass:color"; @use "sass:meta"; @use "sass:map"; $v: color.mix(oklch(none none none / none), oklch(.6 calc(infinity) 30 / none), 25%, $method: oklch); $names: (rgb: ("red", "green", "blue"), hsl: ("hue", "saturation", "lightness"), hwb: ("hue", "whiteness", "blackness"), srgb: ("red", "green", "blue"), srgb-linear: ("red", "green", "blue"), display-p3: ("red", "green", "blue"), display-p3-linear: ("red", "green", "blue"), a98-rgb: ("red", "green", "blue"), prophoto-rgb: ("red", "green", "blue"), rec2020: ("red", "green", "blue"), xyz: ("x", "y", "z"), xyz-d50: ("x", "y", "z"), lab: ("lightness", "a", "b"), lch: ("lightness", "chroma", "hue"), oklab: ("lightness", "a", "b"), oklch: ("lightness", "chroma", "hue"), xyz-d65: ("x", "y", "z")); a { space: color.space($v); @each $c in map.get($names, color.space($v)) { #{$c}: color.channel($v, $c); missing-#{$c}: color.is-missing($v, $c); } alpha: color.channel($v, "alpha"); missing-alpha: color.is-missing($v,"alpha"); }
            SCSS,
            <<<'CSS'
            a {
              space: oklch;
              lightness: 60%;
              missing-lightness: false;
              chroma: calc(infinity);
              missing-chroma: false;
              hue: 30deg;
              missing-hue: false;
              alpha: 0;
              missing-alpha: true;
            }
            CSS,
        ],
        [
            <<<'SCSS'
            @use "sass:color"; @use "sass:meta"; @use "sass:map"; $v: color.mix(rgb(0 0 0 / 0), lab(calc(infinity) 10 -20 / 0), 25%, $method: rgb); $names: (rgb: ("red", "green", "blue"), hsl: ("hue", "saturation", "lightness"), hwb: ("hue", "whiteness", "blackness"), srgb: ("red", "green", "blue"), srgb-linear: ("red", "green", "blue"), display-p3: ("red", "green", "blue"), display-p3-linear: ("red", "green", "blue"), a98-rgb: ("red", "green", "blue"), prophoto-rgb: ("red", "green", "blue"), rec2020: ("red", "green", "blue"), xyz: ("x", "y", "z"), xyz-d50: ("x", "y", "z"), lab: ("lightness", "a", "b"), lch: ("lightness", "chroma", "hue"), oklab: ("lightness", "a", "b"), oklch: ("lightness", "chroma", "hue"), xyz-d65: ("x", "y", "z")); a { space: color.space($v); @each $c in map.get($names, color.space($v)) { #{$c}: color.channel($v, $c); missing-#{$c}: color.is-missing($v, $c); } alpha: color.channel($v, "alpha"); missing-alpha: color.is-missing($v,"alpha"); }
            SCSS,
            <<<'CSS'
            a {
              space: rgb;
              red: 0;
              missing-red: false;
              green: 0;
              missing-green: false;
              blue: 0;
              missing-blue: false;
              alpha: 0;
              missing-alpha: false;
            }
            CSS,
        ],
        [
            <<<'SCSS'
            @use "sass:color"; @use "sass:meta"; @use "sass:map"; $v: color.mix(oklch(.6 calc(infinity) 30 / none), hsl(210 50% 40% / .2), 25%, $method: lab); $names: (rgb: ("red", "green", "blue"), hsl: ("hue", "saturation", "lightness"), hwb: ("hue", "whiteness", "blackness"), srgb: ("red", "green", "blue"), srgb-linear: ("red", "green", "blue"), display-p3: ("red", "green", "blue"), display-p3-linear: ("red", "green", "blue"), a98-rgb: ("red", "green", "blue"), prophoto-rgb: ("red", "green", "blue"), rec2020: ("red", "green", "blue"), xyz: ("x", "y", "z"), xyz-d50: ("x", "y", "z"), lab: ("lightness", "a", "b"), lch: ("lightness", "chroma", "hue"), oklab: ("lightness", "a", "b"), oklch: ("lightness", "chroma", "hue"), xyz-d65: ("x", "y", "z")); a { space: color.space($v); @each $c in map.get($names, color.space($v)) { #{$c}: color.channel($v, $c); missing-#{$c}: color.is-missing($v, $c); } alpha: color.channel($v, "alpha"); missing-alpha: color.is-missing($v,"alpha"); }
            SCSS,
            <<<'CSS'
            a {
              space: oklch;
              lightness: 0%;
              missing-lightness: false;
              chroma: 0;
              missing-chroma: false;
              hue: 0deg;
              missing-hue: true;
              alpha: 0.2;
              missing-alpha: false;
            }
            CSS,
        ],
    ]);

    it(
        'rejects invalid interpolation methods before returning an endpoint',
        function (string $method) {
            expect(
                fn() => (new Compiler())->compileString(
                    '@use "sass:color"; a {v: color.mix(red, blue, 0%, $method: ' . $method . ');}',
                ),
            )
                ->toThrow(InvalidColorChannelsException::class);
        },
    )->with([
        '()',
        '"rgb"',
        'rgb longer hue',
        'hsl wrong hue',
        'hsl longer',
        'hsl longer hue extra',
        '[rgb]',
        '(rgb, hsl)',
        '12',
    ], );

    it(
        'rejects invalid weights for implicit and explicit methods',
        function (string $weight, string $method) {
            expect(
                fn() => (new Compiler())->compileString(
                    '@use "sass:color"; a {v: color.mix(red, blue, ' . $weight . $method . ');}',
                ),
            )
                ->toThrow(InvalidColorChannelsException::class);
        },
    )->with(['-1%', '101%', 'calc(NaN)', 'calc(infinity)'])->with(['', ', $method: rgb']);

    it('accepts numeric units and a null method using the legacy path', function () {
        expect(
            (new Compiler())->compileString(
                '@use "sass:color"; a {v: color.mix(black, white, 50px, $method: null);}',
            ),
        )
            ->toEqualCss("a {\n  v: rgb(50%, 50%, 50%);\n}");
    });

    it(
        'rejects non-color operands before an endpoint shortcut',
        function (string $first, string $second) {
            expect(
                fn() => (new Compiler())->compileString(
                    '@use "sass:color"; a {v: color.mix(' . $first . ', ' . $second . ', 0%, $method: rgb);}',
                ),
            )
                ->toThrow(MissingFunctionArgumentsException::class);
        },
    )->with([['12', 'red'], ['red', '12']]);
});
