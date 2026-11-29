<?php

declare(strict_types=1);

use Bugo\SCSS\Compiler;
use Bugo\SCSS\Exceptions\UnknownColorChannelException;

describe('Native color channel policies', function () {
    it('reads original channels and missing alpha through the shared operations', function () {
        $source = <<<'SCSS'
        @use "sass:color";
        .channels {
          hsl-hue: color.channel(hsl(30 0% 50%), "hue");
          hsl-saturation: color.channel(hsl(30 50% 0%), "saturation");
          hwb-hue: color.channel(hwb(30 60% 40%), "hue");
          hwb-white: color.channel(hwb(30 60% 40%), "whiteness");
          hwb-normalized: color.channel(hwb(30 70% 50%), "whiteness");
          lch-hue: color.channel(lch(50% 0 30), "hue");
          missing-alpha: color.is-missing(rgb(none 2 3 / none), "alpha");
          generic-missing: color.is-missing(color(display-p3 none 0.2 0.3), "red");
          missing-channel: color.channel(color(display-p3 none 0.2 0.3), "red");
          missing-power: color.is-powerless(hsl(none none 50%), "hue");
          oklab-power: color.is-powerless(oklab(50% 0 0), "a");
          converted-hue: color.channel(oklch(50% 0.1 none), "hue", $space: lch);
          gray-hue: color.channel(#808080, "hue", $space: oklch);
          default-alpha: color.channel(red, "alpha", $space: display-p3);
        }
        SCSS;

        $expected = /** @lang text */ <<<'CSS'
        .channels {
          hsl-hue: 30deg;
          hsl-saturation: 50%;
          hwb-hue: 30deg;
          hwb-white: 60%;
          hwb-normalized: 58.3333333333%;
          lch-hue: 30deg;
          missing-alpha: true;
          generic-missing: true;
          missing-channel: 0;
          missing-power: true;
          oklab-power: false;
          converted-hue: 0deg;
          gray-hue: 0deg;
          default-alpha: 1;
        }
        CSS;

        expect((new Compiler())->compileString($source))->toEqualCss($expected);
    });

    it('reads converted missing component groups through the conversion kernel', function () {
        $source = <<<'SCSS'
        @use "sass:color";
        .converted {
          lab-a: color.channel(lch(none 20 30), "a", $space: lab);
          lab-b: color.channel(hsl(none none 40%), "b", $space: lab);
          chroma: color.channel(lab(50 none none), "chroma", $space: lch);
          blackness: color.channel(hsl(210 none none), "blackness", $space: hwb);
          lightness: color.channel(hwb(210 none none), "lightness", $space: hsl);
          hue: color.channel(hwb(210 none none), "hue", $space: hsl);
        }
        SCSS;

        $expected = /** @lang text */ <<<'CSS'
        .converted {
          lab-a: 0;
          lab-b: 0;
          chroma: 0;
          blackness: 0%;
          lightness: 0%;
          hue: 210deg;
        }
        CSS;

        expect((new Compiler())->compileString($source))->toEqualCss($expected);
    });

    it('requires an explicit matching space for non-native channel names', function () {
        expect(
            fn() => (new Compiler())->compileString(
                '@use "sass:color"; .a { value: color.is-powerless(#808080, hue); }',
            ),
        )
            ->toThrow(UnknownColorChannelException::class);
    });
});
