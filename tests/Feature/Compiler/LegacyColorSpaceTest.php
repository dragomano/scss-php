<?php

declare(strict_types=1);

use Bugo\SCSS\Compiler;

describe('Legacy color space results', function () {
    it(
        'keeps the requested space and exact alpha through a following operation',
        function (string $space, string $channel, string $value) {
            $source = <<<SCSS
            @use "sass:color";
            \$value: color.to-space(color(srgb 0.2 0.4 0.6 / 0.9999995), {$space});
            .result {
              space: color.space(\$value);
              channel: color.channel(\$value, "{$channel}");
              delta: (1 - color.channel(\$value, "alpha")) * 10000000;
              scaled-space: color.space(color.scale(\$value, \$alpha: -50%));
              scaled-alpha: color.channel(color.scale(\$value, \$alpha: -50%), "alpha") * 10000000000000;
            }
            SCSS;

            $expected = /** @lang text */ <<<CSS
            .result {
              space: {$space};
              channel: {$value};
              delta: 4.9999999996;
              scaled-space: {$space};
              scaled-alpha: 4999997500000;
            }
            CSS;

            expect((new Compiler())->compileString($source))->toEqualCss($expected);
        },
    )->with([
        ['rgb', 'red', '51'],
        ['hsl', 'saturation', '50%'],
        ['hwb', 'whiteness', '20%'],
    ]);

    it('keeps black and white hwb results as hwb values', function () {
        $source = <<<'SCSS'
        @use "sass:color";
        $black: color.to-space(black, hwb);
        $white: color.to-space(white, hwb);
        .result {
          black-space: color.space($black);
          blackness: color.channel($black, "blackness");
          white-space: color.space($white);
          whiteness: color.channel($white, "whiteness");
          missing-hue: color.is-missing($black, "hue");
        }
        SCSS;

        $expected = /** @lang text */ <<<'CSS'
        .result {
          black-space: hwb;
          blackness: 100%;
          white-space: hwb;
          whiteness: 100%;
          missing-hue: false;
        }
        CSS;

        expect((new Compiler())->compileString($source))->toEqualCss($expected);
    });
});
