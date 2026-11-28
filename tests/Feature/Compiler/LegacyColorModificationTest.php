<?php

declare(strict_types=1);

use Bugo\SCSS\Compiler;

describe('Legacy color modification results', function () {
    it('keeps hwb fields and exact alpha through repeated deprecated functions', function () {
        $source = <<<'SCSS'
        @use "sass:color";
        $base: hwb(210 20% 40% / 0.9999995);
        $shifted: adjust-hue($base, 10deg);
        $result: transparentize(lighten($shifted, 10%), 0.2);
        .result {
          value: $result;
          space: color.space($result);
          hue: color.channel($result, "hue");
          white: color.channel($result, "whiteness");
          black: color.channel($result, "blackness");
          alpha: color.channel($result, "alpha");
        }
        SCSS;

        $expected = /** @lang text */ <<<'CSS'
        .result {
          value: hsla(220, 50%, 50%, 0.7999995);
          space: hwb;
          hue: 220deg;
          white: 25%;
          black: 25%;
          alpha: 0.7999995;
        }
        CSS;

        expect((new Compiler())->compileString($source))->toEqualCss($expected);
    });

    it(
        'fills missing alpha before applying a legacy alpha alias',
        function (string $function, string $alpha) {
            $source = <<<SCSS
            @use "sass:color";
            \$result: {$function}(hwb(210 20% 40% / none), 0.2);
            .result {
              space: color.space(\$result);
              alpha: color.channel(\$result, "alpha");
              missing-alpha: color.is-missing(\$result, "alpha");
              white: color.channel(\$result, "whiteness");
            }
            SCSS;

            $expected = /** @lang text */ <<<CSS
            .result {
              space: hwb;
              alpha: {$alpha};
              missing-alpha: false;
              white: 20%;
            }
            CSS;

            expect((new Compiler())->compileString($source))->toEqualCss($expected);
        },
    )->with([
        ['opacify', '0.2'],
        ['fade-in', '0.2'],
        ['transparentize', '0'],
        ['fade-out', '0'],
    ]);
});
