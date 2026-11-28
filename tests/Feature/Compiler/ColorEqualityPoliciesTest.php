<?php

declare(strict_types=1);

use Bugo\SCSS\Compiler;

describe('native color equality policies', function () {
    it(
        'distinguishes native spaces missing channels and powerless hue while sharing map and list equality',
        function () {
            $source = <<<'SCSS'
            @use 'sass:map';
            @use 'sass:list';
            .colors {
              legacy: hsl(0 100% 50%) == red;
              modern-legacy: color(srgb 1 0 0) == red;
              missing-rgb: rgb(none 0 0) == black;
              missing-same: rgb(none 0 0) == rgb(none 0 0);
              missing-alpha: rgb(0 0 0 / none) == rgb(0 0 0 / 0);
              missing-alpha-cross: hsl(0 100% 50% / none) == rgb(255 0 0 / none);
              missing-hue-cross: hsl(none 100% 50%) == red;
              missing-hwb-hue-cross: hwb(none 0% 0%) == red;
              powerless-hsl: hsl(120 0% 50%) == hsl(0 0% 50%);
              powerless-hwb: hwb(120 60% 40%) == hwb(0 60% 40%);
              powerless-lch: lch(50% 0 120) == lch(50% 0 0);
              powerless-oklch: oklch(50% 0 120) == oklch(50% 0 0);
              modern-missing: color(srgb none 0 0) == color(srgb 0 0 0);
              hue-wrap: oklch(50% 0.1 360) == oklch(50% 0.1 0);
              fuzzy-boundary: color(srgb 0.000000000044 0 0) == color(srgb 0.000000000051 0 0);
              key-cross-space: map.has-key((hsl(0 100% 50%): found), red);
              key-string: map.has-key((rgb(255 0 0): found), 'rgb(255, 0, 0)');
              index-cross-space: list.index((hsl(0 100% 50%),), red);
            }
            SCSS;

            $expected = /** @lang text */ <<<'CSS'
            .colors {
              legacy: true;
              modern-legacy: false;
              missing-rgb: false;
              missing-same: true;
              missing-alpha: false;
              missing-alpha-cross: false;
              missing-hue-cross: true;
              missing-hwb-hue-cross: true;
              powerless-hsl: false;
              powerless-hwb: false;
              powerless-lch: false;
              powerless-oklch: false;
              modern-missing: false;
              hue-wrap: true;
              fuzzy-boundary: false;
              key-cross-space: true;
              key-string: false;
              index-cross-space: 1;
            }
            CSS;

            expect((new Compiler())->compileString($source))->toEqualCss($expected);
        },
    );
});
