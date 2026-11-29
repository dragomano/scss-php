<?php

declare(strict_types=1);

use Bugo\SCSS\Compiler;

describe('Modern color space results', function () {
    it(
        'reads missing modern constructor channels and slash alpha before any conversion',
        function (string $space) {
            $isLab     = $space    === 'lab' || $space === 'oklab';
            $isPolar   = $space    === 'lch' || $space === 'oklch';
            $function  = $isLab || $isPolar ? $space : 'color';
            $prefix    = $function === 'color' ? $space . ' ' : '';
            $channel   = $isLab ? 'a' : ($isPolar ? 'chroma' : ($space === 'xyz' || $space === 'xyz-d50' || $space === 'xyz-d65' ? 'y' : 'green'));
            $missing   = $function === 'color' ? ($space === 'xyz' || $space === 'xyz-d50' || $space === 'xyz-d65' ? 'x' : 'red') : 'lightness';
            $canonical = $space    === 'xyz-d65' ? 'xyz' : $space;

            $source = <<<SCSS
            @use "sass:color";
            \$color: {$function}({$prefix}none 10 20 / .7);
            \$missing: {$function}({$prefix}none 10 20 / none);
            .result {
              space: color.space(\$color);
              channel: color.channel(\$color, "{$channel}");
              missing: color.is-missing(\$color, "{$missing}");
              alpha: color.channel(\$color, "alpha");
              missing-alpha: color.is-missing(\$missing, "alpha");
              scaled-alpha: color.channel(color.scale(\$color, \$alpha: -50%), "alpha");
            }
            SCSS;

            $expected = /** @lang text */ <<<CSS
            .result {
              space: {$canonical};
              channel: 10;
              missing: true;
              alpha: 0.7;
              missing-alpha: true;
              scaled-alpha: 0.35;
            }
            CSS;

            expect((new Compiler())->compileString($source))->toEqualCss($expected);
        },
    )->with([
        'lab',
        'lch',
        'oklab',
        'oklch',
        'srgb',
        'srgb-linear',
        'display-p3',
        'display-p3-linear',
        'a98-rgb',
        'prophoto-rgb',
        'rec2020',
        'xyz',
        'xyz-d50',
        'xyz-d65',
    ], );

    it('normalizes constructor bounds while keeping missing channels', function () {
        $source = <<<'SCSS'
        @use "sass:color";
        $lab: lab(120% none -200);
        $oklch: oklch(1.2 -.1 450deg / none);
        .result {
          lab: $lab;
          oklch: $oklch;
          lightness: color.channel($lab, "lightness");
          missing-a: color.is-missing($lab, "a");
          chroma: color.channel($oklch, "chroma");
          hue: color.channel($oklch, "hue");
          missing-alpha: color.is-missing($oklch, "alpha");
        }
        SCSS;

        $expected = /** @lang text */ <<<'CSS'
        .result {
          lab: lab(100% none -200);
          oklch: oklch(100% 0 90deg / none);
          lightness: 100%;
          missing-a: true;
          chroma: 0;
          hue: 90deg;
          missing-alpha: true;
        }
        CSS;

        expect((new Compiler())->compileString($source))->toEqualCss($expected);
    });

    it(
        'uses numeric missing channels in color same and leaves unbounded xyz gamut unchanged',
        function () {
            $source = <<<'SCSS'
            @use "sass:color";
            .result {
              same: color.same(color(display-p3 .1 .3 none), color(display-p3 .1 .3 0));
              converted-same: color.same(color(rec2020 .5 none .2), oklab(39.853163697274695% .20545316630805804 .044516505430218456));
              xyz: color.to-gamut(color(xyz 123 -456 999999), $method: clip);
              xyz-d50: color.to-gamut(color(xyz-d50 123 -456 999999), $method: local-minde);
            }
            SCSS;

            $expected = /** @lang text */ <<<'CSS'
            .result {
              same: true;
              converted-same: true;
              xyz: color(xyz 123 -456 999999);
              xyz-d50: color(xyz-d50 123 -456 999999);
            }
            CSS;

            expect((new Compiler())->compileString($source))->toEqualCss($expected);
        },
    );

    it(
        'preserves alpha through conversion and a following operation',
        function (string $space) {
            $source = <<<SCSS
            @use "sass:color";
            \$result: color.to-space(color(srgb 0.2 0.4 0.6 / 0.9999995), {$space});
            .result {
              space: color.space(\$result);
              alpha: color.channel(\$result, "alpha");
              scaled: color.channel(color.scale(\$result, \$alpha: -50%), "alpha") * 10000000000000;
            }
            SCSS;

            $canonical = $space === 'xyz-d65' ? 'xyz' : $space;
            $expected = /** @lang text */ <<<CSS
            .result {
              space: {$canonical};
              alpha: 0.9999995;
              scaled: 4999997500000;
            }
            CSS;

            expect((new Compiler())->compileString($source))->toEqualCss($expected);
        },
    )->with([
        'lab',
        'lch',
        'oklab',
        'oklch',
        'srgb',
        'srgb-linear',
        'display-p3',
        'display-p3-linear',
        'a98-rgb',
        'prophoto-rgb',
        'rec2020',
        'xyz',
        'xyz-d50',
        'xyz-d65',
    ], );

    it('preserves native data when same-space output uses color mix', function () {
        $source = <<<'SCSS'
        @use "sass:color";
        $input: color.change(lab(50% 10 20 / 0.9999995), $lightness: 200%);
        $result: color.to-space($input, lab);
        .result {
          space: color.space($result);
          lightness: color.channel($result, "lightness");
          a: color.channel($result, "a");
          b: color.channel($result, "b");
          alpha: color.channel($result, "alpha");
        }
        SCSS;

        $expected = /** @lang text */ <<<'CSS'
        .result {
          space: lab;
          lightness: 200%;
          a: 10;
          b: 20;
          alpha: 0.9999995;
        }
        CSS;

        expect((new Compiler())->compileString($source))->toEqualCss($expected);
    });

    it('keeps converted missing polar groups distinct from numeric zero', function () {
        $source = <<<'SCSS'
        @use "sass:color";
        $result: color.to-space(lch(50% none none / none), lab);
        .result {
          space: color.space($result);
          lightness: color.channel($result, "lightness");
          missing-a: color.is-missing($result, "a");
          missing-b: color.is-missing($result, "b");
          alpha: color.channel($result, "alpha");
          missing-alpha: color.is-missing($result, "alpha");
        }
        SCSS;

        $expected = /** @lang text */ <<<'CSS'
        .result {
          space: lab;
          lightness: 50%;
          missing-a: true;
          missing-b: true;
          alpha: 0;
          missing-alpha: false;
        }
        CSS;

        expect((new Compiler())->compileString($source))->toEqualCss($expected);
    });
});
