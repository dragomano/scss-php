<?php

declare(strict_types=1);

use Bugo\SCSS\Compiler;

describe('Computed color alpha', function () {
    it(
        'preserves legacy constructor alpha through queries and a following operation',
        function (string $constructor, string $space) {
            $source = <<<SCSS
            @use "sass:color";
            \$value: {$constructor};
            .alpha {
              space: color.space(\$value);
              alpha: color.channel(\$value, "alpha");
              delta: (1 - color.channel(\$value, "alpha")) * 10000000;
              legacy: color.alpha(\$value);
              scaled: color.channel(color.scale(\$value, \$alpha: -50%), "alpha") * 10000000000000;
            }
            SCSS;

            $expected = /** @lang text */ <<<CSS
            .alpha {
              space: {$space};
              alpha: 0.9999995;
              delta: 4.9999999996;
              legacy: 0.9999995;
              scaled: 4999997500000;
            }
            CSS;

            expect((new Compiler())->compileString($source))->toEqualCss($expected);
        },
    )->with([
        ['rgb(1, 2, 3, 0.9999995)', 'rgb'],
        ['rgba(1, 2, 3, 0.9999995)', 'rgb'],
        ['rgb(1 2 3 / 0.9999995)', 'rgb'],
        ['rgba(1 2 3 / 0.9999995)', 'rgb'],
        ['rgb($red: 1, $green: 2, $blue: 3, $alpha: 0.9999995)', 'rgb'],
        ['rgba($red: 1, $green: 2, $blue: 3, $alpha: 0.9999995)', 'rgb'],
        ['rgb(#010203, 0.9999995)', 'rgb'],
        ['rgba(#010203, 0.9999995)', 'rgb'],
        ['hsl(30, 50%, 40%, 0.9999995)', 'hsl'],
        ['hsla(30, 50%, 40%, 0.9999995)', 'hsl'],
        ['hsl(30 50% 40% / 0.9999995)', 'hsl'],
        ['hsla(30 50% 40% / 0.9999995)', 'hsl'],
        ['hsl($hue: 30, $saturation: 50%, $lightness: 40%, $alpha: 0.9999995)', 'hsl'],
        ['hsla($hue: 30, $saturation: 50%, $lightness: 40%, $alpha: 0.9999995)', 'hsl'],
    ]);

    it('keeps semantic alpha when the legacy output omits the alpha argument', function () {
        $source = <<<'SCSS'
        @use "sass:color";
        $hwb: hwb(200 10% 20% / 0.9999999);
        $rgb: color.change(rgb(1 2 3), $red: 300.5, $alpha: 0.9999999, $space: rgb);
        .alpha {
          hwb-space: color.space($hwb);
          hwb-hue: color.channel($hwb, "hue");
          hwb-delta: (1 - color.channel($hwb, "alpha")) * 10000000;
          rgb-space: color.space($rgb);
          rgb-red: color.channel($rgb, "red");
          rgb-delta: (1 - color.channel($rgb, "alpha")) * 10000000;
        }
        SCSS;

        $expected = /** @lang text */ <<<'CSS'
        .alpha {
          hwb-space: hwb;
          hwb-hue: 200deg;
          hwb-delta: 0.9999999995;
          rgb-space: rgb;
          rgb-red: 300.5;
          rgb-delta: 0.9999999995;
        }
        CSS;

        expect((new Compiler())->compileString($source))->toEqualCss($expected);
    });

    it('keeps native fields through repeated modification of collapsed results', function () {
        $source = <<<'SCSS'
        @use "sass:color";
        $hwb: color.change(hwb(0 20% 20%), $blackness: 20%);
        $rgb: color.scale(rgb(1 2 3 / 0.9999995), $alpha: 0%);
        $lab: color.change(lab(40% 10 20), $alpha: none);
        .results {
          hwb-space: color.space($hwb);
          hwb-white: color.channel($hwb, "whiteness");
          hwb-scaled-space: color.space(color.scale($hwb, $alpha: -50%));
          rgb-delta: (1 - color.channel($rgb, "alpha")) * 10000000;
          rgb-scaled: color.channel(color.scale($rgb, $alpha: -50%), "alpha") * 10000000000000;
          lab-space: color.space($lab);
          lab-missing-alpha: color.is-missing($lab, "alpha");
        }
        SCSS;

        $expected = /** @lang text */ <<<'CSS'
        .results {
          hwb-space: hwb;
          hwb-white: 20%;
          hwb-scaled-space: hwb;
          rgb-delta: 4.9999999996;
          rgb-scaled: 4999997500000;
          lab-space: lab;
          lab-missing-alpha: true;
        }
        CSS;

        expect((new Compiler())->compileString($source))->toEqualCss($expected);
    });

    it(
        'normalizes tiny alpha and nearly opaque alpha consistently with Sass construction',
        function () {
            $source = <<<'SCSS'
            @use "sass:color";
            .alpha {
              tiny: color.channel(color(srgb 0.1 0.2 0.3 / 0.000000000001), "alpha") * 10000000000000;
              boundary: color.channel(color(srgb 0.1 0.2 0.3 / 0.000000000009), "alpha") * 10000000000000;
              opaque: (1 - color.channel(hwb(200 10% 20% / 0.9999999999999), "alpha")) * 10000000000000;
            }
            SCSS;

            $expected = /** @lang text */ <<<'CSS'
            .alpha {
              tiny: 0;
              boundary: 90;
              opaque: 0;
            }
            CSS;

            expect((new Compiler())->compileString($source))->toEqualCss($expected);
        },
    );
});
