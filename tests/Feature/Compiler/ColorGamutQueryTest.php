<?php

declare(strict_types=1);

use Bugo\SCSS\Compiler;
use Bugo\SCSS\Exceptions\UnsupportedColorSpaceException;

describe('Color gamut queries', function () {
    it(
        'checks constructor and computed colors in their requested gamut',
        function (string $source, string $expected) {
            expect((new Compiler())->compileString($source))->toEqualCss($expected);
        },
    )->with([
        ['@use "sass:color"; a {value: color.is-in-gamut(#369);}', 'a {
  value: true;
}'],
        [
            '@use "sass:color"; $value: #369; a {value: color.is-in-gamut($value, $space: rgb);}',
            'a {
  value: true;
}',
        ],
        ['@use "sass:color"; a {value: color.is-in-gamut(#369, $space: srgb);}', 'a {
  value: true;
}'],
        [
            '@use "sass:color"; $value: #369; a {value: color.is-in-gamut($value, $space: xyz);}',
            'a {
  value: true;
}',
        ],
        [
            '@use "sass:color"; $value: #369; a {value: color.is-in-gamut($value, $space: lch);}',
            'a {
  value: true;
}',
        ],
        ['@use "sass:color"; a {value: color.is-in-gamut(rgb(1 2 3 / .9999995));}', 'a {
  value: true;
}'],
        [
            '@use "sass:color"; $value: rgb(1 2 3 / .9999995); a {value: color.is-in-gamut($value, $space: rgb);}',
            'a {
  value: true;
}',
        ],
        [
            '@use "sass:color"; a {value: color.is-in-gamut(rgb(1 2 3 / .9999995), $space: srgb);}',
            'a {
  value: true;
}',
        ],
        [
            '@use "sass:color"; $value: rgb(1 2 3 / .9999995); a {value: color.is-in-gamut($value, $space: xyz);}',
            'a {
  value: true;
}',
        ],
        [
            '@use "sass:color"; $value: rgb(1 2 3 / .9999995); a {value: color.is-in-gamut($value, $space: lch);}',
            'a {
  value: true;
}',
        ],
        ['@use "sass:color"; a {value: color.is-in-gamut(hsl(210 50% 40%));}', 'a {
  value: true;
}'],
        [
            '@use "sass:color"; $value: hsl(210 50% 40%); a {value: color.is-in-gamut($value, $space: rgb);}',
            'a {
  value: true;
}',
        ],
        [
            '@use "sass:color"; a {value: color.is-in-gamut(hsl(210 50% 40%), $space: srgb);}',
            'a {
  value: true;
}',
        ],
        [
            '@use "sass:color"; $value: hsl(210 50% 40%); a {value: color.is-in-gamut($value, $space: xyz);}',
            'a {
  value: true;
}',
        ],
        [
            '@use "sass:color"; $value: hsl(210 50% 40%); a {value: color.is-in-gamut($value, $space: lch);}',
            'a {
  value: true;
}',
        ],
        ['@use "sass:color"; a {value: color.is-in-gamut(hwb(210 20% 40%));}', 'a {
  value: true;
}'],
        [
            '@use "sass:color"; $value: hwb(210 20% 40%); a {value: color.is-in-gamut($value, $space: rgb);}',
            'a {
  value: true;
}',
        ],
        [
            '@use "sass:color"; a {value: color.is-in-gamut(hwb(210 20% 40%), $space: srgb);}',
            'a {
  value: true;
}',
        ],
        [
            '@use "sass:color"; $value: hwb(210 20% 40%); a {value: color.is-in-gamut($value, $space: xyz);}',
            'a {
  value: true;
}',
        ],
        [
            '@use "sass:color"; $value: hwb(210 20% 40%); a {value: color.is-in-gamut($value, $space: lch);}',
            'a {
  value: true;
}',
        ],
        ['@use "sass:color"; a {value: color.is-in-gamut(hsl(none none 40%));}', 'a {
  value: true;
}'],
        [
            '@use "sass:color"; $value: hsl(none none 40%); a {value: color.is-in-gamut($value, $space: rgb);}',
            'a {
  value: true;
}',
        ],
        [
            '@use "sass:color"; a {value: color.is-in-gamut(hsl(none none 40%), $space: srgb);}',
            'a {
  value: true;
}',
        ],
        [
            '@use "sass:color"; $value: hsl(none none 40%); a {value: color.is-in-gamut($value, $space: xyz);}',
            'a {
  value: true;
}',
        ],
        [
            '@use "sass:color"; $value: hsl(none none 40%); a {value: color.is-in-gamut($value, $space: lch);}',
            'a {
  value: true;
}',
        ],
        ['@use "sass:color"; a {value: color.is-in-gamut(hwb(none none none));}', 'a {
  value: true;
}'],
        [
            '@use "sass:color"; $value: hwb(none none none); a {value: color.is-in-gamut($value, $space: rgb);}',
            'a {
  value: true;
}',
        ],
        [
            '@use "sass:color"; a {value: color.is-in-gamut(hwb(none none none), $space: srgb);}',
            'a {
  value: true;
}',
        ],
        [
            '@use "sass:color"; $value: hwb(none none none); a {value: color.is-in-gamut($value, $space: xyz);}',
            'a {
  value: true;
}',
        ],
        [
            '@use "sass:color"; $value: hwb(none none none); a {value: color.is-in-gamut($value, $space: lch);}',
            'a {
  value: true;
}',
        ],
        ['@use "sass:color"; a {value: color.is-in-gamut(color(srgb 1.2 -.1 .4));}', 'a {
  value: false;
}'],
        [
            '@use "sass:color"; $value: color(srgb 1.2 -.1 .4); a {value: color.is-in-gamut($value, $space: rgb);}',
            'a {
  value: false;
}',
        ],
        [
            '@use "sass:color"; a {value: color.is-in-gamut(color(srgb 1.2 -.1 .4), $space: srgb);}',
            'a {
  value: false;
}',
        ],
        [
            '@use "sass:color"; $value: color(srgb 1.2 -.1 .4); a {value: color.is-in-gamut($value, $space: xyz);}',
            'a {
  value: true;
}',
        ],
        [
            '@use "sass:color"; $value: color(srgb 1.2 -.1 .4); a {value: color.is-in-gamut($value, $space: lch);}',
            'a {
  value: true;
}',
        ],
        ['@use "sass:color"; a {value: color.is-in-gamut(color(srgb none .2 1.2));}', 'a {
  value: false;
}'],
        [
            '@use "sass:color"; $value: color(srgb none .2 1.2); a {value: color.is-in-gamut($value, $space: rgb);}',
            'a {
  value: false;
}',
        ],
        [
            '@use "sass:color"; a {value: color.is-in-gamut(color(srgb none .2 1.2), $space: srgb);}',
            'a {
  value: false;
}',
        ],
        [
            '@use "sass:color"; $value: color(srgb none .2 1.2); a {value: color.is-in-gamut($value, $space: xyz);}',
            'a {
  value: true;
}',
        ],
        [
            '@use "sass:color"; $value: color(srgb none .2 1.2); a {value: color.is-in-gamut($value, $space: lch);}',
            'a {
  value: true;
}',
        ],
        [
            '@use "sass:color"; a {value: color.is-in-gamut(color(srgb none none none / none));}',
            'a {
  value: true;
}',
        ],
        [
            '@use "sass:color"; $value: color(srgb none none none / none); a {value: color.is-in-gamut($value, $space: rgb);}',
            'a {
  value: true;
}',
        ],
        [
            '@use "sass:color"; a {value: color.is-in-gamut(color(srgb none none none / none), $space: srgb);}',
            'a {
  value: true;
}',
        ],
        [
            '@use "sass:color"; $value: color(srgb none none none / none); a {value: color.is-in-gamut($value, $space: xyz);}',
            'a {
  value: true;
}',
        ],
        [
            '@use "sass:color"; $value: color(srgb none none none / none); a {value: color.is-in-gamut($value, $space: lch);}',
            'a {
  value: true;
}',
        ],
        ['@use "sass:color"; a {value: color.is-in-gamut(color(srgb-linear 1.2 -.1 .4));}', 'a {
  value: false;
}'],
        [
            '@use "sass:color"; $value: color(srgb-linear 1.2 -.1 .4); a {value: color.is-in-gamut($value, $space: rgb);}',
            'a {
  value: false;
}',
        ],
        [
            '@use "sass:color"; a {value: color.is-in-gamut(color(srgb-linear 1.2 -.1 .4), $space: srgb);}',
            'a {
  value: false;
}',
        ],
        [
            '@use "sass:color"; $value: color(srgb-linear 1.2 -.1 .4); a {value: color.is-in-gamut($value, $space: xyz);}',
            'a {
  value: true;
}',
        ],
        [
            '@use "sass:color"; $value: color(srgb-linear 1.2 -.1 .4); a {value: color.is-in-gamut($value, $space: lch);}',
            'a {
  value: true;
}',
        ],
        ['@use "sass:color"; a {value: color.is-in-gamut(color(display-p3 1 0 0));}', 'a {
  value: true;
}'],
        [
            '@use "sass:color"; $value: color(display-p3 1 0 0); a {value: color.is-in-gamut($value, $space: rgb);}',
            'a {
  value: false;
}',
        ],
        [
            '@use "sass:color"; a {value: color.is-in-gamut(color(display-p3 1 0 0), $space: srgb);}',
            'a {
  value: false;
}',
        ],
        [
            '@use "sass:color"; $value: color(display-p3 1 0 0); a {value: color.is-in-gamut($value, $space: xyz);}',
            'a {
  value: true;
}',
        ],
        [
            '@use "sass:color"; $value: color(display-p3 1 0 0); a {value: color.is-in-gamut($value, $space: lch);}',
            'a {
  value: true;
}',
        ],
        [
            '@use "sass:color"; a {value: color.is-in-gamut(color(display-p3-linear 1.2 -.1 .4));}',
            'a {
  value: false;
}',
        ],
        [
            '@use "sass:color"; $value: color(display-p3-linear 1.2 -.1 .4); a {value: color.is-in-gamut($value, $space: rgb);}',
            'a {
  value: false;
}',
        ],
        [
            '@use "sass:color"; a {value: color.is-in-gamut(color(display-p3-linear 1.2 -.1 .4), $space: srgb);}',
            'a {
  value: false;
}',
        ],
        [
            '@use "sass:color"; $value: color(display-p3-linear 1.2 -.1 .4); a {value: color.is-in-gamut($value, $space: xyz);}',
            'a {
  value: true;
}',
        ],
        [
            '@use "sass:color"; $value: color(display-p3-linear 1.2 -.1 .4); a {value: color.is-in-gamut($value, $space: lch);}',
            'a {
  value: true;
}',
        ],
        ['@use "sass:color"; a {value: color.is-in-gamut(color(a98-rgb 1.2 -.1 .4));}', 'a {
  value: false;
}'],
        [
            '@use "sass:color"; $value: color(a98-rgb 1.2 -.1 .4); a {value: color.is-in-gamut($value, $space: rgb);}',
            'a {
  value: false;
}',
        ],
        [
            '@use "sass:color"; a {value: color.is-in-gamut(color(a98-rgb 1.2 -.1 .4), $space: srgb);}',
            'a {
  value: false;
}',
        ],
        [
            '@use "sass:color"; $value: color(a98-rgb 1.2 -.1 .4); a {value: color.is-in-gamut($value, $space: xyz);}',
            'a {
  value: true;
}',
        ],
        [
            '@use "sass:color"; $value: color(a98-rgb 1.2 -.1 .4); a {value: color.is-in-gamut($value, $space: lch);}',
            'a {
  value: true;
}',
        ],
        [
            '@use "sass:color"; a {value: color.is-in-gamut(color(prophoto-rgb 1.2 -.1 .4));}',
            'a {
  value: false;
}',
        ],
        [
            '@use "sass:color"; $value: color(prophoto-rgb 1.2 -.1 .4); a {value: color.is-in-gamut($value, $space: rgb);}',
            'a {
  value: false;
}',
        ],
        [
            '@use "sass:color"; a {value: color.is-in-gamut(color(prophoto-rgb 1.2 -.1 .4), $space: srgb);}',
            'a {
  value: false;
}',
        ],
        [
            '@use "sass:color"; $value: color(prophoto-rgb 1.2 -.1 .4); a {value: color.is-in-gamut($value, $space: xyz);}',
            'a {
  value: true;
}',
        ],
        [
            '@use "sass:color"; $value: color(prophoto-rgb 1.2 -.1 .4); a {value: color.is-in-gamut($value, $space: lch);}',
            'a {
  value: true;
}',
        ],
        ['@use "sass:color"; a {value: color.is-in-gamut(color(rec2020 1.2 -.1 .4));}', 'a {
  value: false;
}'],
        [
            '@use "sass:color"; $value: color(rec2020 1.2 -.1 .4); a {value: color.is-in-gamut($value, $space: rgb);}',
            'a {
  value: false;
}',
        ],
        [
            '@use "sass:color"; a {value: color.is-in-gamut(color(rec2020 1.2 -.1 .4), $space: srgb);}',
            'a {
  value: false;
}',
        ],
        [
            '@use "sass:color"; $value: color(rec2020 1.2 -.1 .4); a {value: color.is-in-gamut($value, $space: xyz);}',
            'a {
  value: true;
}',
        ],
        [
            '@use "sass:color"; $value: color(rec2020 1.2 -.1 .4); a {value: color.is-in-gamut($value, $space: lch);}',
            'a {
  value: true;
}',
        ],
        ['@use "sass:color"; a {value: color.is-in-gamut(color(xyz .1 .2 .3));}', 'a {
  value: true;
}'],
        [
            '@use "sass:color"; $value: color(xyz .1 .2 .3); a {value: color.is-in-gamut($value, $space: rgb);}',
            'a {
  value: false;
}',
        ],
        [
            '@use "sass:color"; a {value: color.is-in-gamut(color(xyz .1 .2 .3), $space: srgb);}',
            'a {
  value: false;
}',
        ],
        [
            '@use "sass:color"; $value: color(xyz .1 .2 .3); a {value: color.is-in-gamut($value, $space: xyz);}',
            'a {
  value: true;
}',
        ],
        [
            '@use "sass:color"; $value: color(xyz .1 .2 .3); a {value: color.is-in-gamut($value, $space: lch);}',
            'a {
  value: true;
}',
        ],
        ['@use "sass:color"; a {value: color.is-in-gamut(color(xyz-d50 .1 .2 .3));}', 'a {
  value: true;
}'],
        [
            '@use "sass:color"; $value: color(xyz-d50 .1 .2 .3); a {value: color.is-in-gamut($value, $space: rgb);}',
            'a {
  value: false;
}',
        ],
        [
            '@use "sass:color"; a {value: color.is-in-gamut(color(xyz-d50 .1 .2 .3), $space: srgb);}',
            'a {
  value: false;
}',
        ],
        [
            '@use "sass:color"; $value: color(xyz-d50 .1 .2 .3); a {value: color.is-in-gamut($value, $space: xyz);}',
            'a {
  value: true;
}',
        ],
        [
            '@use "sass:color"; $value: color(xyz-d50 .1 .2 .3); a {value: color.is-in-gamut($value, $space: lch);}',
            'a {
  value: true;
}',
        ],
        ['@use "sass:color"; a {value: color.is-in-gamut(lab(50 100 100));}', 'a {
  value: true;
}'],
        [
            '@use "sass:color"; $value: lab(50 100 100); a {value: color.is-in-gamut($value, $space: rgb);}',
            'a {
  value: false;
}',
        ],
        ['@use "sass:color"; a {value: color.is-in-gamut(lab(50 100 100), $space: srgb);}', 'a {
  value: false;
}'],
        [
            '@use "sass:color"; $value: lab(50 100 100); a {value: color.is-in-gamut($value, $space: xyz);}',
            'a {
  value: true;
}',
        ],
        [
            '@use "sass:color"; $value: lab(50 100 100); a {value: color.is-in-gamut($value, $space: lch);}',
            'a {
  value: true;
}',
        ],
        ['@use "sass:color"; a {value: color.is-in-gamut(lab(50 none none / none));}', 'a {
  value: true;
}'],
        [
            '@use "sass:color"; $value: lab(50 none none / none); a {value: color.is-in-gamut($value, $space: rgb);}',
            'a {
  value: true;
}',
        ],
        [
            '@use "sass:color"; a {value: color.is-in-gamut(lab(50 none none / none), $space: srgb);}',
            'a {
  value: true;
}',
        ],
        [
            '@use "sass:color"; $value: lab(50 none none / none); a {value: color.is-in-gamut($value, $space: xyz);}',
            'a {
  value: true;
}',
        ],
        [
            '@use "sass:color"; $value: lab(50 none none / none); a {value: color.is-in-gamut($value, $space: lch);}',
            'a {
  value: true;
}',
        ],
        ['@use "sass:color"; a {value: color.is-in-gamut(lch(50 80 30));}', 'a {
  value: true;
}'],
        [
            '@use "sass:color"; $value: lch(50 80 30); a {value: color.is-in-gamut($value, $space: rgb);}',
            'a {
  value: true;
}',
        ],
        ['@use "sass:color"; a {value: color.is-in-gamut(lch(50 80 30), $space: srgb);}', 'a {
  value: true;
}'],
        [
            '@use "sass:color"; $value: lch(50 80 30); a {value: color.is-in-gamut($value, $space: xyz);}',
            'a {
  value: true;
}',
        ],
        [
            '@use "sass:color"; $value: lch(50 80 30); a {value: color.is-in-gamut($value, $space: lch);}',
            'a {
  value: true;
}',
        ],
        ['@use "sass:color"; a {value: color.is-in-gamut(oklab(.5 .1 .2));}', 'a {
  value: true;
}'],
        [
            '@use "sass:color"; $value: oklab(.5 .1 .2); a {value: color.is-in-gamut($value, $space: rgb);}',
            'a {
  value: false;
}',
        ],
        ['@use "sass:color"; a {value: color.is-in-gamut(oklab(.5 .1 .2), $space: srgb);}', 'a {
  value: false;
}'],
        [
            '@use "sass:color"; $value: oklab(.5 .1 .2); a {value: color.is-in-gamut($value, $space: xyz);}',
            'a {
  value: true;
}',
        ],
        [
            '@use "sass:color"; $value: oklab(.5 .1 .2); a {value: color.is-in-gamut($value, $space: lch);}',
            'a {
  value: true;
}',
        ],
        ['@use "sass:color"; a {value: color.is-in-gamut(oklch(.5 .3 30));}', 'a {
  value: true;
}'],
        [
            '@use "sass:color"; $value: oklch(.5 .3 30); a {value: color.is-in-gamut($value, $space: rgb);}',
            'a {
  value: false;
}',
        ],
        ['@use "sass:color"; a {value: color.is-in-gamut(oklch(.5 .3 30), $space: srgb);}', 'a {
  value: false;
}'],
        [
            '@use "sass:color"; $value: oklch(.5 .3 30); a {value: color.is-in-gamut($value, $space: xyz);}',
            'a {
  value: true;
}',
        ],
        [
            '@use "sass:color"; $value: oklch(.5 .3 30); a {value: color.is-in-gamut($value, $space: lch);}',
            'a {
  value: true;
}',
        ],
        ['@use "sass:color"; a {value: color.is-in-gamut(oklch(.5 none none));}', 'a {
  value: true;
}'],
        [
            '@use "sass:color"; $value: oklch(.5 none none); a {value: color.is-in-gamut($value, $space: rgb);}',
            'a {
  value: true;
}',
        ],
        [
            '@use "sass:color"; a {value: color.is-in-gamut(oklch(.5 none none), $space: srgb);}',
            'a {
  value: true;
}',
        ],
        [
            '@use "sass:color"; $value: oklch(.5 none none); a {value: color.is-in-gamut($value, $space: xyz);}',
            'a {
  value: true;
}',
        ],
        [
            '@use "sass:color"; $value: oklch(.5 none none); a {value: color.is-in-gamut($value, $space: lch);}',
            'a {
  value: true;
}',
        ],
        ['@use "sass:color"; a {value: color.is-in-gamut(color.change(#369, $red: 300));}', 'a {
  value: false;
}'],
        [
            '@use "sass:color"; $value: color.change(#369, $red: 300); a {value: color.is-in-gamut($value, $space: rgb);}',
            'a {
  value: false;
}',
        ],
        [
            '@use "sass:color"; a {value: color.is-in-gamut(color.change(#369, $red: 300), $space: srgb);}',
            'a {
  value: false;
}',
        ],
        [
            '@use "sass:color"; $value: color.change(#369, $red: 300); a {value: color.is-in-gamut($value, $space: xyz);}',
            'a {
  value: true;
}',
        ],
        [
            '@use "sass:color"; $value: color.change(#369, $red: 300); a {value: color.is-in-gamut($value, $space: lch);}',
            'a {
  value: true;
}',
        ],
        [
            '@use "sass:color"; a {value: color.is-in-gamut(color.change(hsl(210 50% 40%), $saturation: 150%));}',
            'a {
  value: false;
}',
        ],
        [
            '@use "sass:color"; $value: color.change(hsl(210 50% 40%), $saturation: 150%); a {value: color.is-in-gamut($value, $space: rgb);}',
            'a {
  value: false;
}',
        ],
        [
            '@use "sass:color"; a {value: color.is-in-gamut(color.change(hsl(210 50% 40%), $saturation: 150%), $space: srgb);}',
            'a {
  value: false;
}',
        ],
        [
            '@use "sass:color"; $value: color.change(hsl(210 50% 40%), $saturation: 150%); a {value: color.is-in-gamut($value, $space: xyz);}',
            'a {
  value: true;
}',
        ],
        [
            '@use "sass:color"; $value: color.change(hsl(210 50% 40%), $saturation: 150%); a {value: color.is-in-gamut($value, $space: lch);}',
            'a {
  value: true;
}',
        ],
        [
            '@use "sass:color"; a {value: color.is-in-gamut(color.to-space(color(display-p3 1 0 0), rgb));}',
            'a {
  value: false;
}',
        ],
        [
            '@use "sass:color"; $value: color.to-space(color(display-p3 1 0 0), rgb); a {value: color.is-in-gamut($value, $space: rgb);}',
            'a {
  value: false;
}',
        ],
        [
            '@use "sass:color"; a {value: color.is-in-gamut(color.to-space(color(display-p3 1 0 0), rgb), $space: srgb);}',
            'a {
  value: false;
}',
        ],
        [
            '@use "sass:color"; $value: color.to-space(color(display-p3 1 0 0), rgb); a {value: color.is-in-gamut($value, $space: xyz);}',
            'a {
  value: true;
}',
        ],
        [
            '@use "sass:color"; $value: color.to-space(color(display-p3 1 0 0), rgb); a {value: color.is-in-gamut($value, $space: lch);}',
            'a {
  value: true;
}',
        ],
        [
            '@use "sass:color"; a {value: color.is-in-gamut(color.to-space(color(srgb 1.2 -.1 .4), hsl));}',
            'a {
  value: false;
}',
        ],
        [
            '@use "sass:color"; $value: color.to-space(color(srgb 1.2 -.1 .4), hsl); a {value: color.is-in-gamut($value, $space: rgb);}',
            'a {
  value: false;
}',
        ],
        [
            '@use "sass:color"; a {value: color.is-in-gamut(color.to-space(color(srgb 1.2 -.1 .4), hsl), $space: srgb);}',
            'a {
  value: false;
}',
        ],
        [
            '@use "sass:color"; $value: color.to-space(color(srgb 1.2 -.1 .4), hsl); a {value: color.is-in-gamut($value, $space: xyz);}',
            'a {
  value: true;
}',
        ],
        [
            '@use "sass:color"; $value: color.to-space(color(srgb 1.2 -.1 .4), hsl); a {value: color.is-in-gamut($value, $space: lch);}',
            'a {
  value: true;
}',
        ],
        [
            '@use "sass:color"; a {value: color.is-in-gamut(color.to-space(color(srgb 1.2 -.1 .4), lab));}',
            'a {
  value: true;
}',
        ],
        [
            '@use "sass:color"; $value: color.to-space(color(srgb 1.2 -.1 .4), lab); a {value: color.is-in-gamut($value, $space: rgb);}',
            'a {
  value: false;
}',
        ],
        [
            '@use "sass:color"; a {value: color.is-in-gamut(color.to-space(color(srgb 1.2 -.1 .4), lab), $space: srgb);}',
            'a {
  value: false;
}',
        ],
        [
            '@use "sass:color"; $value: color.to-space(color(srgb 1.2 -.1 .4), lab); a {value: color.is-in-gamut($value, $space: xyz);}',
            'a {
  value: true;
}',
        ],
        [
            '@use "sass:color"; $value: color.to-space(color(srgb 1.2 -.1 .4), lab); a {value: color.is-in-gamut($value, $space: lch);}',
            'a {
  value: true;
}',
        ],
        ['@use "sass:color"; a {value: color.is-in-gamut(rgb(none 2 3 / none));}', 'a {
  value: true;
}'],
        [
            '@use "sass:color"; $value: rgb(none 2 3 / none); a {value: color.is-in-gamut($value, $space: rgb);}',
            'a {
  value: true;
}',
        ],
        [
            '@use "sass:color"; a {value: color.is-in-gamut(rgb(none 2 3 / none), $space: srgb);}',
            'a {
  value: true;
}',
        ],
        [
            '@use "sass:color"; $value: rgb(none 2 3 / none); a {value: color.is-in-gamut($value, $space: xyz);}',
            'a {
  value: true;
}',
        ],
        [
            '@use "sass:color"; $value: rgb(none 2 3 / none); a {value: color.is-in-gamut($value, $space: lch);}',
            'a {
  value: true;
}',
        ],
        ['@use "sass:color"; a {value: color.is-in-gamut(color(srgb calc(NaN) 0 0));}', 'a {
  value: true;
}'],
        [
            '@use "sass:color"; $value: color(srgb calc(NaN) 0 0); a {value: color.is-in-gamut($value, $space: rgb);}',
            'a {
  value: true;
}',
        ],
        [
            '@use "sass:color"; a {value: color.is-in-gamut(color(srgb calc(NaN) 0 0), $space: srgb);}',
            'a {
  value: true;
}',
        ],
        [
            '@use "sass:color"; $value: color(srgb calc(NaN) 0 0); a {value: color.is-in-gamut($value, $space: xyz);}',
            'a {
  value: true;
}',
        ],
        [
            '@use "sass:color"; $value: color(srgb calc(NaN) 0 0); a {value: color.is-in-gamut($value, $space: lch);}',
            'a {
  value: true;
}',
        ],
        [
            '@use "sass:color"; a {value: color.is-in-gamut(color(srgb calc(infinity) 0 0));}',
            'a {
  value: false;
}',
        ],
        [
            '@use "sass:color"; $value: color(srgb calc(infinity) 0 0); a {value: color.is-in-gamut($value, $space: rgb);}',
            'a {
  value: false;
}',
        ],
        [
            '@use "sass:color"; a {value: color.is-in-gamut(color(srgb calc(infinity) 0 0), $space: srgb);}',
            'a {
  value: false;
}',
        ],
        [
            '@use "sass:color"; $value: color(srgb calc(infinity) 0 0); a {value: color.is-in-gamut($value, $space: xyz);}',
            'a {
  value: true;
}',
        ],
        [
            '@use "sass:color"; $value: color(srgb calc(infinity) 0 0); a {value: color.is-in-gamut($value, $space: lch);}',
            'a {
  value: true;
}',
        ],
        [
            '@use "sass:color"; a {value: color.is-in-gamut(color(srgb -.000000000001 .5 1.000000000001));}',
            'a {
  value: true;
}',
        ],
        [
            '@use "sass:color"; $value: color(srgb -.000000000001 .5 1.000000000001); a {value: color.is-in-gamut($value, $space: rgb);}',
            'a {
  value: false;
}',
        ],
        [
            '@use "sass:color"; a {value: color.is-in-gamut(color(srgb -.000000000001 .5 1.000000000001), $space: srgb);}',
            'a {
  value: true;
}',
        ],
        [
            '@use "sass:color"; $value: color(srgb -.000000000001 .5 1.000000000001); a {value: color.is-in-gamut($value, $space: xyz);}',
            'a {
  value: true;
}',
        ],
        [
            '@use "sass:color"; $value: color(srgb -.000000000001 .5 1.000000000001); a {value: color.is-in-gamut($value, $space: lch);}',
            'a {
  value: true;
}',
        ],
    ]);

    it(
        'rejects an unsupported space for an entirely missing color',
        function (string $arguments) {
            expect(
                fn() => (new Compiler())->compileString(
                    '@use "sass:color"; a {value: color.is-in-gamut(hwb(none none none), ' . $arguments . ');}',
                ),
            )
                ->toThrow(UnsupportedColorSpaceException::class);
        },
    )->with(['unknown', '$space: unknown']);
});
