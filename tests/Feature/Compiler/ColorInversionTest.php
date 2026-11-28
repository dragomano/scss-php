<?php

declare(strict_types=1);

use Bugo\SCSS\Compiler;
use Bugo\SCSS\Exceptions\InvalidColorChannelsException;
use Bugo\SCSS\Exceptions\MissingFunctionArgumentsException;

describe('Compiler color inversion', function () {
    it('keeps native result fields through nested operations', function () {
        /** @lang text */
        $source = <<<'SCSS'
        @use 'sass:color';
        a {
          $rgb: color.invert(#336699, 25%, $space: rgb);
          rgb: color.space($rgb) color.channel($rgb, 'red') color.channel($rgb, 'green') color.channel($rgb, 'blue');
          $hsl: color.invert(hsl(210 50% 40% / .7), 25%, $space: hwb);
          hsl: color.space($hsl) color.channel($hsl, 'hue') color.channel($hsl, 'saturation') color.channel($hsl, 'lightness');
          $lch: color.invert(lch(50% 0 30), 25%, $space: lch);
          lch: color.space($lch) color.channel($lch, 'hue') color.is-missing($lch, 'hue');
          $alpha: color.invert(rgb(10 20 30 / none), $space: rgb);
          alpha: color.channel($alpha, 'alpha') color.is-missing($alpha, 'alpha');
          $hwb: color.invert(color.hwb(300 20% 40% / none), 25%, $space: hwb);
          hwb: color.channel($hwb, 'hue') color.channel($hwb, 'whiteness') color.channel($hwb, 'blackness');
          filter: invert(25%);
        }
        SCSS;

        /** @lang text */
        $expected = <<<'CSS'
        a {
          rgb: rgb 89.25 114.75 140.25;
          hsl: hsl 165deg 44.4444444444% 45%;
          lch: lch 75deg false;
          alpha: 0 false;
          hwb: 255deg calc(infinity * 1%) calc(infinity * 1%);
          filter: invert(25%);
        }
        CSS;

        expect((new Compiler())->compileString($source))->toEqualCss($expected);
    });

    it('rejects invalid weights instead of silently clamping', function (string $weight) {
        expect(
            fn() => (new Compiler())->compileString(
                '@use "sass:color"; a {v: color.invert(red, ' . $weight . ');}',
            ),
        )
            ->toThrow(InvalidColorChannelsException::class);
    })->with(['-1%', '101%', 'calc(NaN)', 'calc(infinity)']);

    it(
        'retains the legacy acceptance of numeric units without accepting non-numbers',
        function () {
            expect(
                (new Compiler())->compileString(
                    '@use "sass:color"; a {v: color.invert(#336699, 50px);}',
                ),
            )
                ->toEqualCss("a {\n  v: rgb(50%, 50%, 50%);\n}")
                ->and(
                    fn() => (new Compiler())->compileString(
                        '@use "sass:color"; a {v: color.invert(red, none);}',
                    ),
                )
                ->toThrow(MissingFunctionArgumentsException::class);
        },
    );

    it(
        'matches Dart for converted hue boundaries and non-finite native fields',
        function (string $source, string $expected) {
            expect((new Compiler())->compileString($source))->toEqualCss($expected);
        },
    )->with([
        [
            '@use "sass:color"; @use "sass:meta"; $v: color.invert(rgb(10.123 20.456 30.789 / none), $weight: 25%, $space: hsl); a { value: color.channel($v, "red") color.channel($v, "green") color.channel($v, "blue") color.channel($v, "alpha"); }',
            'a {
  value: calc(NaN) calc(NaN) calc(NaN) 0;
}',
        ],
        [
            '@use "sass:color"; @use "sass:meta"; $v: color.invert(rgb(10.123 20.456 30.789 / none), $weight: 25%, $space: hwb); a { value: color.channel($v, "red") color.channel($v, "green") color.channel($v, "blue") color.channel($v, "alpha"); }',
            'a {
  value: calc(NaN) calc(NaN) calc(NaN) 0;
}',
        ],
        [
            '@use "sass:color"; @use "sass:meta"; $v: color.invert(color(srgb 1.2 -.1 .4 / none), $weight: 25%, $space: hsl); a { value: color.channel($v, "red") color.channel($v, "green") color.channel($v, "blue") color.channel($v, "alpha"); }',
            'a {
  value: 0 0 0 0;
}',
        ],
        [
            '@use "sass:color"; @use "sass:meta"; $v: color.invert(color(srgb 1.2 -.1 .4 / none), $weight: 25%, $space: display-p3); a { value: color.channel($v, "red") color.channel($v, "green") color.channel($v, "blue") color.channel($v, "alpha"); }',
            'a {
  value: 0 0 0 0;
}',
        ],
        [
            '@use "sass:color"; @use "sass:meta"; $v: color.invert(oklch(.6 .2 350 / none), $weight: 25%, $space: rgb); a { value: color.channel($v, "lightness") color.channel($v, "chroma") color.channel($v, "hue") color.channel($v, "alpha"); }',
            'a {
  value: 0% 0 0deg 0;
}',
        ],
        [
            '@use "sass:color"; @use "sass:meta"; $v: color.invert(oklch(.6 .2 350 / none), $weight: 25%, $space: hsl); a { value: color.channel($v, "lightness") color.channel($v, "chroma") color.channel($v, "hue") color.channel($v, "alpha"); }',
            'a {
  value: 0% 0 0deg 0;
}',
        ],
        [
            '@use "sass:color"; @use "sass:meta"; $v: color.invert(oklch(.6 .2 350 / none), $weight: 25%, $space: srgb-linear); a { value: color.channel($v, "lightness") color.channel($v, "chroma") color.channel($v, "hue") color.channel($v, "alpha"); }',
            'a {
  value: 0% 0 0deg 0;
}',
        ],
        [
            '@use "sass:color"; @use "sass:meta"; $v: color.invert(oklab(.6 .1 .2 / none), $weight: 25%, $space: oklch); a { value: color.channel($v, "lightness") color.channel($v, "a") color.channel($v, "b") color.channel($v, "alpha"); }',
            'a {
  value: calc(NaN * 1%) calc(NaN) calc(NaN) 0;
}',
        ],
        [
            '@use "sass:color"; @use "sass:meta"; $v: color.invert(color(display-p3 1 0 0), $weight: 25%, $space: oklch); a { value: color.channel($v, "red") color.channel($v, "green") color.channel($v, "blue") color.channel($v, "alpha"); }',
            'a {
  value: 0.8009191479 -0.1511804176 0.6179589654 1;
}',
        ],
        [
            '@use "sass:color"; @use "sass:meta"; $v: color.invert(color(display-p3 1 0 0), $weight: 50%, $space: oklch); a { value: color.channel($v, "red") color.channel($v, "green") color.channel($v, "blue") color.channel($v, "alpha"); }',
            'a {
  value: 0.4629433294 -0.1240030436 0.9040639837 1;
}',
        ],
        [
            '@use "sass:color"; @use "sass:meta"; $v: color.invert(color(a98-rgb .9 -.4 .2), $weight: 25%, $space: oklch); a { value: color.channel($v, "red") color.channel($v, "green") color.channel($v, "blue") color.channel($v, "alpha"); }',
            'a {
  value: 0.673515311 -0.3285203664 0.8026853829 1;
}',
        ],
        [
            '@use "sass:color"; @use "sass:meta"; $v: color.invert(hsl(210 50% 40% / .7), $weight: 25%, $space: hwb); a { value: color.channel($v, "hue") color.channel($v, "saturation") color.channel($v, "lightness") color.channel($v, "alpha"); }',
            'a {
  value: 165deg 44.4444444444% 45% 0.7;
}',
        ],
        [
            '@use "sass:color"; @use "sass:meta"; $v: color.invert(lch(50% 20 350), $weight: 25%, $space: hsl); a { value: color.channel($v, "lightness") color.channel($v, "chroma") color.channel($v, "hue") color.channel($v, "alpha"); }',
            'a {
  value: 49.6543547614% 26.7460102212 318.0741534059deg 1;
}',
        ],
    ]);
});
