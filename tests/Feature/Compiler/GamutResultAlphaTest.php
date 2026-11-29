<?php

declare(strict_types=1);

use Bugo\SCSS\Compiler;

describe('Gamut mapping result alpha', function () {
    it(
        'matches missing-alpha transitions and numeric alpha controls',
        function (string $source, string $expected) {
            expect((new Compiler())->compileString($source))->toEqualCss($expected);
        },
    )->with([
        [
            '@use "sass:color"; @use "sass:meta"; a {value: color.is-missing(color.to-gamut(color(srgb 1.2 -.1 .4 / none), $method: clip), "alpha");}',
            'a {
  value: true;
}',
        ],
        [
            '@use "sass:color"; @use "sass:meta"; a {value: color.is-missing(color.to-gamut(color(srgb 1.2 -.1 .4 / none), $method: local-minde), "alpha");}',
            'a {
  value: false;
}',
        ],
        [
            '@use "sass:color"; @use "sass:meta"; a {value: color.is-missing(color.to-gamut(color(srgb 1.2 -.1 .4 / none), $space: srgb, $method: clip), "alpha");}',
            'a {
  value: true;
}',
        ],
        [
            '@use "sass:color"; @use "sass:meta"; a {value: color.is-missing(color.to-gamut(color(srgb 1.2 -.1 .4 / none), $space: srgb, $method: local-minde), "alpha");}',
            'a {
  value: false;
}',
        ],
        [
            '@use "sass:color"; @use "sass:meta"; a {value: color.is-missing(color.to-gamut(color(srgb 1.2 -.1 .4 / none), $space: rgb, $method: clip), "alpha");}',
            'a {
  value: false;
}',
        ],
        [
            '@use "sass:color"; @use "sass:meta"; a {value: color.is-missing(color.to-gamut(color(srgb 1.2 -.1 .4 / none), $space: rgb, $method: local-minde), "alpha");}',
            'a {
  value: false;
}',
        ],
        [
            '@use "sass:color"; @use "sass:meta"; a {value: color.is-missing(color.to-gamut(color(srgb 1.2 -.1 .4 / none), $space: display-p3, $method: clip), "alpha");}',
            'a {
  value: false;
}',
        ],
        [
            '@use "sass:color"; @use "sass:meta"; a {value: color.is-missing(color.to-gamut(color(srgb 1.2 -.1 .4 / none), $space: display-p3, $method: local-minde), "alpha");}',
            'a {
  value: false;
}',
        ],
        [
            '@use "sass:color"; @use "sass:meta"; a {value: color.is-missing(color.to-gamut(color(srgb 1.2 -.1 .4 / none), $space: xyz, $method: clip), "alpha");}',
            'a {
  value: true;
}',
        ],
        [
            '@use "sass:color"; @use "sass:meta"; a {value: color.is-missing(color.to-gamut(color(srgb 1.2 -.1 .4 / none), $space: xyz, $method: local-minde), "alpha");}',
            'a {
  value: true;
}',
        ],
        [
            '@use "sass:color"; @use "sass:meta"; a {value: color.is-missing(color.to-gamut(color(display-p3 1 0 0 / none), $method: clip), "alpha");}',
            'a {
  value: true;
}',
        ],
        [
            '@use "sass:color"; @use "sass:meta"; a {value: color.is-missing(color.to-gamut(color(display-p3 1 0 0 / none), $method: local-minde), "alpha");}',
            'a {
  value: true;
}',
        ],
        [
            '@use "sass:color"; @use "sass:meta"; a {value: color.is-missing(color.to-gamut(color(display-p3 1 0 0 / none), $space: srgb, $method: clip), "alpha");}',
            'a {
  value: false;
}',
        ],
        [
            '@use "sass:color"; @use "sass:meta"; a {value: color.is-missing(color.to-gamut(color(display-p3 1 0 0 / none), $space: srgb, $method: local-minde), "alpha");}',
            'a {
  value: false;
}',
        ],
        [
            '@use "sass:color"; @use "sass:meta"; a {value: color.is-missing(color.to-gamut(color(display-p3 1 0 0 / none), $space: rgb, $method: clip), "alpha");}',
            'a {
  value: false;
}',
        ],
        [
            '@use "sass:color"; @use "sass:meta"; a {value: color.is-missing(color.to-gamut(color(display-p3 1 0 0 / none), $space: rgb, $method: local-minde), "alpha");}',
            'a {
  value: false;
}',
        ],
        [
            '@use "sass:color"; @use "sass:meta"; a {value: color.is-missing(color.to-gamut(color(display-p3 1 0 0 / none), $space: display-p3, $method: clip), "alpha");}',
            'a {
  value: true;
}',
        ],
        [
            '@use "sass:color"; @use "sass:meta"; a {value: color.is-missing(color.to-gamut(color(display-p3 1 0 0 / none), $space: display-p3, $method: local-minde), "alpha");}',
            'a {
  value: true;
}',
        ],
        [
            '@use "sass:color"; @use "sass:meta"; a {value: color.is-missing(color.to-gamut(color(display-p3 1 0 0 / none), $space: xyz, $method: clip), "alpha");}',
            'a {
  value: true;
}',
        ],
        [
            '@use "sass:color"; @use "sass:meta"; a {value: color.is-missing(color.to-gamut(color(display-p3 1 0 0 / none), $space: xyz, $method: local-minde), "alpha");}',
            'a {
  value: true;
}',
        ],
        [
            '@use "sass:color"; @use "sass:meta"; a {value: color.is-missing(color.to-gamut(rgb(10 20 30 / none), $method: clip), "alpha");}',
            'a {
  value: true;
}',
        ],
        [
            '@use "sass:color"; @use "sass:meta"; a {value: color.is-missing(color.to-gamut(rgb(10 20 30 / none), $method: local-minde), "alpha");}',
            'a {
  value: true;
}',
        ],
        [
            '@use "sass:color"; @use "sass:meta"; a {value: color.is-missing(color.to-gamut(rgb(10 20 30 / none), $space: srgb, $method: clip), "alpha");}',
            'a {
  value: false;
}',
        ],
        [
            '@use "sass:color"; @use "sass:meta"; a {value: color.is-missing(color.to-gamut(rgb(10 20 30 / none), $space: srgb, $method: local-minde), "alpha");}',
            'a {
  value: false;
}',
        ],
        [
            '@use "sass:color"; @use "sass:meta"; a {value: color.is-missing(color.to-gamut(rgb(10 20 30 / none), $space: rgb, $method: clip), "alpha");}',
            'a {
  value: true;
}',
        ],
        [
            '@use "sass:color"; @use "sass:meta"; a {value: color.is-missing(color.to-gamut(rgb(10 20 30 / none), $space: rgb, $method: local-minde), "alpha");}',
            'a {
  value: true;
}',
        ],
        [
            '@use "sass:color"; @use "sass:meta"; a {value: color.is-missing(color.to-gamut(rgb(10 20 30 / none), $space: display-p3, $method: clip), "alpha");}',
            'a {
  value: false;
}',
        ],
        [
            '@use "sass:color"; @use "sass:meta"; a {value: color.is-missing(color.to-gamut(rgb(10 20 30 / none), $space: display-p3, $method: local-minde), "alpha");}',
            'a {
  value: false;
}',
        ],
        [
            '@use "sass:color"; @use "sass:meta"; a {value: color.is-missing(color.to-gamut(rgb(10 20 30 / none), $space: xyz, $method: clip), "alpha");}',
            'a {
  value: true;
}',
        ],
        [
            '@use "sass:color"; @use "sass:meta"; a {value: color.is-missing(color.to-gamut(rgb(10 20 30 / none), $space: xyz, $method: local-minde), "alpha");}',
            'a {
  value: true;
}',
        ],
        [
            '@use "sass:color"; @use "sass:meta"; a {value: color.is-missing(color.to-gamut(hsl(210 50% 40% / none), $method: clip), "alpha");}',
            'a {
  value: true;
}',
        ],
        [
            '@use "sass:color"; @use "sass:meta"; a {value: color.is-missing(color.to-gamut(hsl(210 50% 40% / none), $method: local-minde), "alpha");}',
            'a {
  value: true;
}',
        ],
        [
            '@use "sass:color"; @use "sass:meta"; a {value: color.is-missing(color.to-gamut(hsl(210 50% 40% / none), $space: srgb, $method: clip), "alpha");}',
            'a {
  value: false;
}',
        ],
        [
            '@use "sass:color"; @use "sass:meta"; a {value: color.is-missing(color.to-gamut(hsl(210 50% 40% / none), $space: srgb, $method: local-minde), "alpha");}',
            'a {
  value: false;
}',
        ],
        [
            '@use "sass:color"; @use "sass:meta"; a {value: color.is-missing(color.to-gamut(hsl(210 50% 40% / none), $space: rgb, $method: clip), "alpha");}',
            'a {
  value: false;
}',
        ],
        [
            '@use "sass:color"; @use "sass:meta"; a {value: color.is-missing(color.to-gamut(hsl(210 50% 40% / none), $space: rgb, $method: local-minde), "alpha");}',
            'a {
  value: false;
}',
        ],
        [
            '@use "sass:color"; @use "sass:meta"; a {value: color.is-missing(color.to-gamut(hsl(210 50% 40% / none), $space: display-p3, $method: clip), "alpha");}',
            'a {
  value: false;
}',
        ],
        [
            '@use "sass:color"; @use "sass:meta"; a {value: color.is-missing(color.to-gamut(hsl(210 50% 40% / none), $space: display-p3, $method: local-minde), "alpha");}',
            'a {
  value: false;
}',
        ],
        [
            '@use "sass:color"; @use "sass:meta"; a {value: color.is-missing(color.to-gamut(hsl(210 50% 40% / none), $space: xyz, $method: clip), "alpha");}',
            'a {
  value: true;
}',
        ],
        [
            '@use "sass:color"; @use "sass:meta"; a {value: color.is-missing(color.to-gamut(hsl(210 50% 40% / none), $space: xyz, $method: local-minde), "alpha");}',
            'a {
  value: true;
}',
        ],
        [
            '@use "sass:color"; @use "sass:meta"; a {value: color.is-missing(color.to-gamut(hwb(210 20% 40% / none), $method: clip), "alpha");}',
            'a {
  value: true;
}',
        ],
        [
            '@use "sass:color"; @use "sass:meta"; a {value: color.is-missing(color.to-gamut(hwb(210 20% 40% / none), $method: local-minde), "alpha");}',
            'a {
  value: true;
}',
        ],
        [
            '@use "sass:color"; @use "sass:meta"; a {value: color.is-missing(color.to-gamut(hwb(210 20% 40% / none), $space: srgb, $method: clip), "alpha");}',
            'a {
  value: false;
}',
        ],
        [
            '@use "sass:color"; @use "sass:meta"; a {value: color.is-missing(color.to-gamut(hwb(210 20% 40% / none), $space: srgb, $method: local-minde), "alpha");}',
            'a {
  value: false;
}',
        ],
        [
            '@use "sass:color"; @use "sass:meta"; a {value: color.is-missing(color.to-gamut(hwb(210 20% 40% / none), $space: rgb, $method: clip), "alpha");}',
            'a {
  value: false;
}',
        ],
        [
            '@use "sass:color"; @use "sass:meta"; a {value: color.is-missing(color.to-gamut(hwb(210 20% 40% / none), $space: rgb, $method: local-minde), "alpha");}',
            'a {
  value: false;
}',
        ],
        [
            '@use "sass:color"; @use "sass:meta"; a {value: color.is-missing(color.to-gamut(hwb(210 20% 40% / none), $space: display-p3, $method: clip), "alpha");}',
            'a {
  value: false;
}',
        ],
        [
            '@use "sass:color"; @use "sass:meta"; a {value: color.is-missing(color.to-gamut(hwb(210 20% 40% / none), $space: display-p3, $method: local-minde), "alpha");}',
            'a {
  value: false;
}',
        ],
        [
            '@use "sass:color"; @use "sass:meta"; a {value: color.is-missing(color.to-gamut(hwb(210 20% 40% / none), $space: xyz, $method: clip), "alpha");}',
            'a {
  value: true;
}',
        ],
        [
            '@use "sass:color"; @use "sass:meta"; a {value: color.is-missing(color.to-gamut(hwb(210 20% 40% / none), $space: xyz, $method: local-minde), "alpha");}',
            'a {
  value: true;
}',
        ],
        [
            '@use "sass:color"; @use "sass:meta"; a {value: color.is-missing(color.to-gamut(lab(50 100 100 / none), $method: clip), "alpha");}',
            'a {
  value: true;
}',
        ],
        [
            '@use "sass:color"; @use "sass:meta"; a {value: color.is-missing(color.to-gamut(lab(50 100 100 / none), $method: local-minde), "alpha");}',
            'a {
  value: true;
}',
        ],
        [
            '@use "sass:color"; @use "sass:meta"; a {value: color.is-missing(color.to-gamut(lab(50 100 100 / none), $space: srgb, $method: clip), "alpha");}',
            'a {
  value: false;
}',
        ],
        [
            '@use "sass:color"; @use "sass:meta"; a {value: color.is-missing(color.to-gamut(lab(50 100 100 / none), $space: srgb, $method: local-minde), "alpha");}',
            'a {
  value: false;
}',
        ],
        [
            '@use "sass:color"; @use "sass:meta"; a {value: color.is-missing(color.to-gamut(lab(50 100 100 / none), $space: rgb, $method: clip), "alpha");}',
            'a {
  value: false;
}',
        ],
        [
            '@use "sass:color"; @use "sass:meta"; a {value: color.is-missing(color.to-gamut(lab(50 100 100 / none), $space: rgb, $method: local-minde), "alpha");}',
            'a {
  value: false;
}',
        ],
        [
            '@use "sass:color"; @use "sass:meta"; a {value: color.is-missing(color.to-gamut(lab(50 100 100 / none), $space: display-p3, $method: clip), "alpha");}',
            'a {
  value: false;
}',
        ],
        [
            '@use "sass:color"; @use "sass:meta"; a {value: color.is-missing(color.to-gamut(lab(50 100 100 / none), $space: display-p3, $method: local-minde), "alpha");}',
            'a {
  value: false;
}',
        ],
        [
            '@use "sass:color"; @use "sass:meta"; a {value: color.is-missing(color.to-gamut(lab(50 100 100 / none), $space: xyz, $method: clip), "alpha");}',
            'a {
  value: true;
}',
        ],
        [
            '@use "sass:color"; @use "sass:meta"; a {value: color.is-missing(color.to-gamut(lab(50 100 100 / none), $space: xyz, $method: local-minde), "alpha");}',
            'a {
  value: true;
}',
        ],
        [
            '@use "sass:color"; @use "sass:meta"; a {value: color.is-missing(color.to-gamut(lch(50 80 30 / none), $method: clip), "alpha");}',
            'a {
  value: true;
}',
        ],
        [
            '@use "sass:color"; @use "sass:meta"; a {value: color.is-missing(color.to-gamut(lch(50 80 30 / none), $method: local-minde), "alpha");}',
            'a {
  value: true;
}',
        ],
        [
            '@use "sass:color"; @use "sass:meta"; a {value: color.is-missing(color.to-gamut(lch(50 80 30 / none), $space: srgb, $method: clip), "alpha");}',
            'a {
  value: false;
}',
        ],
        [
            '@use "sass:color"; @use "sass:meta"; a {value: color.is-missing(color.to-gamut(lch(50 80 30 / none), $space: srgb, $method: local-minde), "alpha");}',
            'a {
  value: false;
}',
        ],
        [
            '@use "sass:color"; @use "sass:meta"; a {value: color.is-missing(color.to-gamut(lch(50 80 30 / none), $space: rgb, $method: clip), "alpha");}',
            'a {
  value: false;
}',
        ],
        [
            '@use "sass:color"; @use "sass:meta"; a {value: color.is-missing(color.to-gamut(lch(50 80 30 / none), $space: rgb, $method: local-minde), "alpha");}',
            'a {
  value: false;
}',
        ],
        [
            '@use "sass:color"; @use "sass:meta"; a {value: color.is-missing(color.to-gamut(lch(50 80 30 / none), $space: display-p3, $method: clip), "alpha");}',
            'a {
  value: false;
}',
        ],
        [
            '@use "sass:color"; @use "sass:meta"; a {value: color.is-missing(color.to-gamut(lch(50 80 30 / none), $space: display-p3, $method: local-minde), "alpha");}',
            'a {
  value: false;
}',
        ],
        [
            '@use "sass:color"; @use "sass:meta"; a {value: color.is-missing(color.to-gamut(lch(50 80 30 / none), $space: xyz, $method: clip), "alpha");}',
            'a {
  value: true;
}',
        ],
        [
            '@use "sass:color"; @use "sass:meta"; a {value: color.is-missing(color.to-gamut(lch(50 80 30 / none), $space: xyz, $method: local-minde), "alpha");}',
            'a {
  value: true;
}',
        ],
        [
            '@use "sass:color"; @use "sass:meta"; a {value: color.is-missing(color.to-gamut(oklab(.5 .1 .2 / none), $method: clip), "alpha");}',
            'a {
  value: true;
}',
        ],
        [
            '@use "sass:color"; @use "sass:meta"; a {value: color.is-missing(color.to-gamut(oklab(.5 .1 .2 / none), $method: local-minde), "alpha");}',
            'a {
  value: true;
}',
        ],
        [
            '@use "sass:color"; @use "sass:meta"; a {value: color.is-missing(color.to-gamut(oklab(.5 .1 .2 / none), $space: srgb, $method: clip), "alpha");}',
            'a {
  value: false;
}',
        ],
        [
            '@use "sass:color"; @use "sass:meta"; a {value: color.is-missing(color.to-gamut(oklab(.5 .1 .2 / none), $space: srgb, $method: local-minde), "alpha");}',
            'a {
  value: false;
}',
        ],
        [
            '@use "sass:color"; @use "sass:meta"; a {value: color.is-missing(color.to-gamut(oklab(.5 .1 .2 / none), $space: rgb, $method: clip), "alpha");}',
            'a {
  value: false;
}',
        ],
        [
            '@use "sass:color"; @use "sass:meta"; a {value: color.is-missing(color.to-gamut(oklab(.5 .1 .2 / none), $space: rgb, $method: local-minde), "alpha");}',
            'a {
  value: false;
}',
        ],
        [
            '@use "sass:color"; @use "sass:meta"; a {value: color.is-missing(color.to-gamut(oklab(.5 .1 .2 / none), $space: display-p3, $method: clip), "alpha");}',
            'a {
  value: false;
}',
        ],
        [
            '@use "sass:color"; @use "sass:meta"; a {value: color.is-missing(color.to-gamut(oklab(.5 .1 .2 / none), $space: display-p3, $method: local-minde), "alpha");}',
            'a {
  value: false;
}',
        ],
        [
            '@use "sass:color"; @use "sass:meta"; a {value: color.is-missing(color.to-gamut(oklab(.5 .1 .2 / none), $space: xyz, $method: clip), "alpha");}',
            'a {
  value: true;
}',
        ],
        [
            '@use "sass:color"; @use "sass:meta"; a {value: color.is-missing(color.to-gamut(oklab(.5 .1 .2 / none), $space: xyz, $method: local-minde), "alpha");}',
            'a {
  value: true;
}',
        ],
        [
            '@use "sass:color"; @use "sass:meta"; a {value: color.is-missing(color.to-gamut(oklch(.5 .3 30 / none), $method: clip), "alpha");}',
            'a {
  value: true;
}',
        ],
        [
            '@use "sass:color"; @use "sass:meta"; a {value: color.is-missing(color.to-gamut(oklch(.5 .3 30 / none), $method: local-minde), "alpha");}',
            'a {
  value: true;
}',
        ],
        [
            '@use "sass:color"; @use "sass:meta"; a {value: color.is-missing(color.to-gamut(oklch(.5 .3 30 / none), $space: srgb, $method: clip), "alpha");}',
            'a {
  value: false;
}',
        ],
        [
            '@use "sass:color"; @use "sass:meta"; a {value: color.is-missing(color.to-gamut(oklch(.5 .3 30 / none), $space: srgb, $method: local-minde), "alpha");}',
            'a {
  value: false;
}',
        ],
        [
            '@use "sass:color"; @use "sass:meta"; a {value: color.is-missing(color.to-gamut(oklch(.5 .3 30 / none), $space: rgb, $method: clip), "alpha");}',
            'a {
  value: false;
}',
        ],
        [
            '@use "sass:color"; @use "sass:meta"; a {value: color.is-missing(color.to-gamut(oklch(.5 .3 30 / none), $space: rgb, $method: local-minde), "alpha");}',
            'a {
  value: false;
}',
        ],
        [
            '@use "sass:color"; @use "sass:meta"; a {value: color.is-missing(color.to-gamut(oklch(.5 .3 30 / none), $space: display-p3, $method: clip), "alpha");}',
            'a {
  value: false;
}',
        ],
        [
            '@use "sass:color"; @use "sass:meta"; a {value: color.is-missing(color.to-gamut(oklch(.5 .3 30 / none), $space: display-p3, $method: local-minde), "alpha");}',
            'a {
  value: false;
}',
        ],
        [
            '@use "sass:color"; @use "sass:meta"; a {value: color.is-missing(color.to-gamut(oklch(.5 .3 30 / none), $space: xyz, $method: clip), "alpha");}',
            'a {
  value: true;
}',
        ],
        [
            '@use "sass:color"; @use "sass:meta"; a {value: color.is-missing(color.to-gamut(oklch(.5 .3 30 / none), $space: xyz, $method: local-minde), "alpha");}',
            'a {
  value: true;
}',
        ],
        [
            '@use "sass:color"; @use "sass:meta"; a {value: color.is-missing(color.to-gamut(color(srgb none .2 1.2 / none), $method: clip), "alpha");}',
            'a {
  value: true;
}',
        ],
        [
            '@use "sass:color"; @use "sass:meta"; a {value: color.is-missing(color.to-gamut(color(srgb none .2 1.2 / none), $method: local-minde), "alpha");}',
            'a {
  value: false;
}',
        ],
        [
            '@use "sass:color"; @use "sass:meta"; a {value: color.is-missing(color.to-gamut(color(srgb none .2 1.2 / none), $space: srgb, $method: clip), "alpha");}',
            'a {
  value: true;
}',
        ],
        [
            '@use "sass:color"; @use "sass:meta"; a {value: color.is-missing(color.to-gamut(color(srgb none .2 1.2 / none), $space: srgb, $method: local-minde), "alpha");}',
            'a {
  value: false;
}',
        ],
        [
            '@use "sass:color"; @use "sass:meta"; a {value: color.is-missing(color.to-gamut(color(srgb none .2 1.2 / none), $space: rgb, $method: clip), "alpha");}',
            'a {
  value: false;
}',
        ],
        [
            '@use "sass:color"; @use "sass:meta"; a {value: color.is-missing(color.to-gamut(color(srgb none .2 1.2 / none), $space: rgb, $method: local-minde), "alpha");}',
            'a {
  value: false;
}',
        ],
        [
            '@use "sass:color"; @use "sass:meta"; a {value: color.is-missing(color.to-gamut(color(srgb none .2 1.2 / none), $space: display-p3, $method: clip), "alpha");}',
            'a {
  value: false;
}',
        ],
        [
            '@use "sass:color"; @use "sass:meta"; a {value: color.is-missing(color.to-gamut(color(srgb none .2 1.2 / none), $space: display-p3, $method: local-minde), "alpha");}',
            'a {
  value: false;
}',
        ],
        [
            '@use "sass:color"; @use "sass:meta"; a {value: color.is-missing(color.to-gamut(color(srgb none .2 1.2 / none), $space: xyz, $method: clip), "alpha");}',
            'a {
  value: true;
}',
        ],
        [
            '@use "sass:color"; @use "sass:meta"; a {value: color.is-missing(color.to-gamut(color(srgb none .2 1.2 / none), $space: xyz, $method: local-minde), "alpha");}',
            'a {
  value: true;
}',
        ],
        [
            '@use "sass:color"; @use "sass:meta"; a {value: color.is-missing(color.to-gamut(color(srgb 1.2 -.1 .4 / 0), $space: rgb, $method: clip), "alpha");}',
            'a {
  value: false;
}',
        ],
        [
            '@use "sass:color"; @use "sass:meta"; a {value: color.is-missing(color.to-gamut(color(srgb 1.2 -.1 .4 / .9999995), $space: rgb, $method: clip), "alpha");}',
            'a {
  value: false;
}',
        ],
        [
            '@use "sass:color"; @use "sass:meta"; a {value: color.is-missing(color.to-gamut(color(display-p3 1 0 0 / 0), $space: rgb, $method: clip), "alpha");}',
            'a {
  value: false;
}',
        ],
        [
            '@use "sass:color"; @use "sass:meta"; a {value: color.is-missing(color.to-gamut(color(display-p3 1 0 0 / .9999995), $space: rgb, $method: clip), "alpha");}',
            'a {
  value: false;
}',
        ],
        [
            '@use "sass:color"; @use "sass:meta"; a {value: color.is-missing(color.to-gamut(rgb(10 20 30 / 0), $space: rgb, $method: clip), "alpha");}',
            'a {
  value: false;
}',
        ],
        [
            '@use "sass:color"; @use "sass:meta"; a {value: color.is-missing(color.to-gamut(rgb(10 20 30 / .9999995), $space: rgb, $method: clip), "alpha");}',
            'a {
  value: false;
}',
        ],
        [
            '@use "sass:color"; @use "sass:meta"; a {value: color.is-missing(color.to-gamut(hsl(210 50% 40% / 0), $space: rgb, $method: clip), "alpha");}',
            'a {
  value: false;
}',
        ],
        [
            '@use "sass:color"; @use "sass:meta"; a {value: color.is-missing(color.to-gamut(hsl(210 50% 40% / .9999995), $space: rgb, $method: clip), "alpha");}',
            'a {
  value: false;
}',
        ],
        [
            '@use "sass:color"; @use "sass:meta"; a {value: color.is-missing(color.to-gamut(hwb(210 20% 40% / 0), $space: rgb, $method: clip), "alpha");}',
            'a {
  value: false;
}',
        ],
        [
            '@use "sass:color"; @use "sass:meta"; a {value: color.is-missing(color.to-gamut(hwb(210 20% 40% / .9999995), $space: rgb, $method: clip), "alpha");}',
            'a {
  value: false;
}',
        ],
        [
            '@use "sass:color"; @use "sass:meta"; a {value: color.is-missing(color.to-gamut(lab(50 100 100 / 0), $space: rgb, $method: clip), "alpha");}',
            'a {
  value: false;
}',
        ],
        [
            '@use "sass:color"; @use "sass:meta"; a {value: color.is-missing(color.to-gamut(lab(50 100 100 / .9999995), $space: rgb, $method: clip), "alpha");}',
            'a {
  value: false;
}',
        ],
        [
            '@use "sass:color"; @use "sass:meta"; a {value: color.is-missing(color.to-gamut(lch(50 80 30 / 0), $space: rgb, $method: clip), "alpha");}',
            'a {
  value: false;
}',
        ],
        [
            '@use "sass:color"; @use "sass:meta"; a {value: color.is-missing(color.to-gamut(lch(50 80 30 / .9999995), $space: rgb, $method: clip), "alpha");}',
            'a {
  value: false;
}',
        ],
        [
            '@use "sass:color"; @use "sass:meta"; a {value: color.is-missing(color.to-gamut(oklab(.5 .1 .2 / 0), $space: rgb, $method: clip), "alpha");}',
            'a {
  value: false;
}',
        ],
        [
            '@use "sass:color"; @use "sass:meta"; a {value: color.is-missing(color.to-gamut(oklab(.5 .1 .2 / .9999995), $space: rgb, $method: clip), "alpha");}',
            'a {
  value: false;
}',
        ],
        [
            '@use "sass:color"; @use "sass:meta"; a {value: color.is-missing(color.to-gamut(oklch(.5 .3 30 / 0), $space: rgb, $method: clip), "alpha");}',
            'a {
  value: false;
}',
        ],
        [
            '@use "sass:color"; @use "sass:meta"; a {value: color.is-missing(color.to-gamut(oklch(.5 .3 30 / .9999995), $space: rgb, $method: clip), "alpha");}',
            'a {
  value: false;
}',
        ],
        [
            '@use "sass:color"; @use "sass:meta"; a {value: color.is-missing(color.to-gamut(color(srgb none .2 1.2 / 0), $space: rgb, $method: clip), "alpha");}',
            'a {
  value: false;
}',
        ],
        [
            '@use "sass:color"; @use "sass:meta"; a {value: color.is-missing(color.to-gamut(color(srgb none .2 1.2 / .9999995), $space: rgb, $method: clip), "alpha");}',
            'a {
  value: false;
}',
        ],
        [
            '@use "sass:color"; @use "sass:meta"; a {value: meta.inspect(color.to-gamut(color(srgb 1.2 -.1 .4 / none), $method: clip));}',
            'a {
  value: color(srgb 1 0 0.4 / none);
}',
        ],
        [
            '@use "sass:color"; @use "sass:meta"; a {value: meta.inspect(color.to-gamut(color(srgb 1.2 -.1 .4 / none), $space: srgb, $method: clip));}',
            'a {
  value: color(srgb 1 0 0.4 / none);
}',
        ],
        [
            '@use "sass:color"; @use "sass:meta"; a {value: meta.inspect(color.to-gamut(rgb(10 20 30 / none), $space: srgb, $method: clip));}',
            'a {
  value: rgba(10, 20, 30, 0);
}',
        ],
        [
            '@use "sass:color"; @use "sass:meta"; a {value: meta.inspect(color.to-gamut(rgb(10 20 30 / none), $space: srgb, $method: local-minde));}',
            'a {
  value: rgba(10, 20, 30, 0);
}',
        ],
        [
            '@use "sass:color"; @use "sass:meta"; a {value: meta.inspect(color.to-gamut(rgb(10 20 30 / none), $space: display-p3, $method: clip));}',
            'a {
  value: rgba(10, 20, 30, 0);
}',
        ],
        [
            '@use "sass:color"; @use "sass:meta"; a {value: meta.inspect(color.to-gamut(rgb(10 20 30 / none), $space: display-p3, $method: local-minde));}',
            'a {
  value: rgba(10, 20, 30, 0);
}',
        ],
        [
            '@use "sass:color"; @use "sass:meta"; a {value: meta.inspect(color.to-gamut(hsl(210 50% 40% / none), $space: srgb, $method: clip));}',
            'a {
  value: hsla(210, 50%, 40%, 0);
}',
        ],
        [
            '@use "sass:color"; @use "sass:meta"; a {value: meta.inspect(color.to-gamut(hsl(210 50% 40% / none), $space: srgb, $method: local-minde));}',
            'a {
  value: hsla(210, 50%, 40%, 0);
}',
        ],
        [
            '@use "sass:color"; @use "sass:meta"; a {value: meta.inspect(color.to-gamut(hsl(210 50% 40% / none), $space: rgb, $method: clip));}',
            'a {
  value: hsla(210, 50%, 40%, 0);
}',
        ],
        [
            '@use "sass:color"; @use "sass:meta"; a {value: meta.inspect(color.to-gamut(hsl(210 50% 40% / none), $space: rgb, $method: local-minde));}',
            'a {
  value: hsla(210, 50%, 40%, 0);
}',
        ],
        [
            '@use "sass:color"; @use "sass:meta"; a {value: meta.inspect(color.to-gamut(hsl(210 50% 40% / none), $space: display-p3, $method: clip));}',
            'a {
  value: hsla(210, 50%, 40%, 0);
}',
        ],
        [
            '@use "sass:color"; @use "sass:meta"; a {value: meta.inspect(color.to-gamut(hsl(210 50% 40% / none), $space: display-p3, $method: local-minde));}',
            'a {
  value: hsla(210, 50%, 40%, 0);
}',
        ],
        [
            '@use "sass:color"; @use "sass:meta"; a {value: meta.inspect(color.to-gamut(lch(50 80 30 / none), $space: srgb, $method: clip));}',
            'a {
  value: lch(50% 80 30deg / 0);
}',
        ],
        [
            '@use "sass:color"; @use "sass:meta"; a {value: meta.inspect(color.to-gamut(lch(50 80 30 / none), $space: srgb, $method: local-minde));}',
            'a {
  value: lch(50% 80 30deg / 0);
}',
        ],
        [
            '@use "sass:color"; @use "sass:meta"; a {value: meta.inspect(color.to-gamut(lch(50 80 30 / none), $space: rgb, $method: clip));}',
            'a {
  value: lch(50% 80 30deg / 0);
}',
        ],
        [
            '@use "sass:color"; @use "sass:meta"; a {value: meta.inspect(color.to-gamut(lch(50 80 30 / none), $space: rgb, $method: local-minde));}',
            'a {
  value: lch(50% 80 30deg / 0);
}',
        ],
        [
            '@use "sass:color"; @use "sass:meta"; a {value: meta.inspect(color.to-gamut(lch(50 80 30 / none), $space: display-p3, $method: clip));}',
            'a {
  value: lch(50% 80 30deg / 0);
}',
        ],
        [
            '@use "sass:color"; @use "sass:meta"; a {value: meta.inspect(color.to-gamut(lch(50 80 30 / none), $space: display-p3, $method: local-minde));}',
            'a {
  value: lch(50% 80 30deg / 0);
}',
        ],
        [
            '@use "sass:color"; @use "sass:meta"; a {value: meta.inspect(color.to-gamut(color(srgb none .2 1.2 / none), $method: clip));}',
            'a {
  value: color(srgb none 0.2 1 / none);
}',
        ],
        [
            '@use "sass:color"; @use "sass:meta"; a {value: meta.inspect(color.to-gamut(color(srgb none .2 1.2 / none), $space: srgb, $method: clip));}',
            'a {
  value: color(srgb none 0.2 1 / none);
}',
        ],
    ]);
});
