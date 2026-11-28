<?php

declare(strict_types=1);

use Bugo\SCSS\Compiler;
use Bugo\SCSS\Exceptions\InvalidColorChannelsException;

describe('Compiler color modification', function () {
    it(
        'keeps implicit legacy complement conversion for achromatic colors',
        function (string $color, int $red) {
            $source = '@use "sass:color"; $v: complement(grayscale(' . $color . ')); a {v: color.channel($v, "red");}';

            expect((new Compiler())->compileString($source))->toEqualCss("a {\n  v: $red;\n}");
        },
    )->with([['gray', 128], ['white', 255], ['black', 0]]);

    it(
        'matches Dart native fields and missing values through modification',
        function (string $source, string $expected) {
            expect((new Compiler())->compileString($source))->toEqualCss($expected);
        },
    )->with([
        [
            <<<'SCSS'
            @use "sass:color";
            @use "sass:meta";
            $v: color.change(rgb(10.123 20.456 30.789 / .7), $green: none);
            a {space: color.space($v);
            red: color.channel($v,"red");
            missing-red: color.is-missing($v,"red");
            green: color.channel($v,"green");
            missing-green: color.is-missing($v,"green");
            blue: color.channel($v,"blue");
            missing-blue: color.is-missing($v,"blue");
            alpha: color.channel($v,"alpha");
            missing-alpha: color.is-missing($v,"alpha");}
            SCSS,
            <<<'CSS'
            a {
              space: rgb;
              red: 10.123;
              missing-red: false;
              green: 0;
              missing-green: true;
              blue: 30.789;
              missing-blue: false;
              alpha: 0.7;
              missing-alpha: false;
            }
            CSS,
        ],
        [
            <<<'SCSS'
            @use "sass:color";
            @use "sass:meta";
            $v: color.adjust(hsl(210 50% 40% / .2), $space: hsl);
            a {space: color.space($v);
            hue: color.channel($v,"hue");
            missing-hue: color.is-missing($v,"hue");
            saturation: color.channel($v,"saturation");
            missing-saturation: color.is-missing($v,"saturation");
            lightness: color.channel($v,"lightness");
            missing-lightness: color.is-missing($v,"lightness");
            alpha: color.channel($v,"alpha");
            missing-alpha: color.is-missing($v,"alpha");}
            SCSS,
            <<<'CSS'
            a {
              space: hsl;
              hue: 210deg;
              missing-hue: false;
              saturation: 50%;
              missing-saturation: false;
              lightness: 40%;
              missing-lightness: false;
              alpha: 0.2;
              missing-alpha: false;
            }
            CSS,
        ],
        [
            <<<'SCSS'
            @use "sass:color";
            @use "sass:meta";
            $v: color.scale(color.hwb(300 20% 40% / none));
            a {space: color.space($v);
            hue: color.channel($v,"hue");
            missing-hue: color.is-missing($v,"hue");
            whiteness: color.channel($v,"whiteness");
            missing-whiteness: color.is-missing($v,"whiteness");
            blackness: color.channel($v,"blackness");
            missing-blackness: color.is-missing($v,"blackness");
            alpha: color.channel($v,"alpha");
            missing-alpha: color.is-missing($v,"alpha");}
            SCSS,
            <<<'CSS'
            a {
              space: hwb;
              hue: 300deg;
              missing-hue: false;
              whiteness: 20%;
              missing-whiteness: false;
              blackness: 40%;
              missing-blackness: false;
              alpha: 0;
              missing-alpha: true;
            }
            CSS,
        ],
        [
            <<<'SCSS'
            @use "sass:color";
            @use "sass:meta";
            $v: color.change(lab(50% 10 -20 / none));
            a {space: color.space($v);
            lightness: color.channel($v,"lightness");
            missing-lightness: color.is-missing($v,"lightness");
            a: color.channel($v,"a");
            missing-a: color.is-missing($v,"a");
            b: color.channel($v,"b");
            missing-b: color.is-missing($v,"b");
            alpha: color.channel($v,"alpha");
            missing-alpha: color.is-missing($v,"alpha");}
            SCSS,
            <<<'CSS'
            a {
              space: lab;
              lightness: 50%;
              missing-lightness: false;
              a: 10;
              missing-a: false;
              b: -20;
              missing-b: false;
              alpha: 0;
              missing-alpha: false;
            }
            CSS,
        ],
        [
            <<<'SCSS'
            @use "sass:color";
            @use "sass:meta";
            $v: color.adjust(oklch(.6 .2 350), $space: oklch);
            a {space: color.space($v);
            lightness: color.channel($v,"lightness");
            missing-lightness: color.is-missing($v,"lightness");
            chroma: color.channel($v,"chroma");
            missing-chroma: color.is-missing($v,"chroma");
            hue: color.channel($v,"hue");
            missing-hue: color.is-missing($v,"hue");
            alpha: color.channel($v,"alpha");
            missing-alpha: color.is-missing($v,"alpha");}
            SCSS,
            <<<'CSS'
            a {
              space: oklch;
              lightness: 60%;
              missing-lightness: false;
              chroma: 0.2;
              missing-chroma: false;
              hue: 350deg;
              missing-hue: false;
              alpha: 1;
              missing-alpha: false;
            }
            CSS,
        ],
        [
            <<<'SCSS'
            @use "sass:color";
            @use "sass:meta";
            $v: color.change(oklch(none none none / none));
            a {space: color.space($v);
            lightness: color.channel($v,"lightness");
            missing-lightness: color.is-missing($v,"lightness");
            chroma: color.channel($v,"chroma");
            missing-chroma: color.is-missing($v,"chroma");
            hue: color.channel($v,"hue");
            missing-hue: color.is-missing($v,"hue");
            alpha: color.channel($v,"alpha");
            missing-alpha: color.is-missing($v,"alpha");}
            SCSS,
            <<<'CSS'
            a {
              space: oklch;
              lightness: 0%;
              missing-lightness: true;
              chroma: 0;
              missing-chroma: true;
              hue: 0deg;
              missing-hue: true;
              alpha: 0;
              missing-alpha: false;
            }
            CSS,
        ],
        [
            <<<'SCSS'
            @use "sass:color";
            @use "sass:meta";
            $v: color.scale(color(display-p3 .9 -.1 .4 / .7), $space: display-p3);
            a {space: color.space($v);
            red: color.channel($v,"red");
            missing-red: color.is-missing($v,"red");
            green: color.channel($v,"green");
            missing-green: color.is-missing($v,"green");
            blue: color.channel($v,"blue");
            missing-blue: color.is-missing($v,"blue");
            alpha: color.channel($v,"alpha");
            missing-alpha: color.is-missing($v,"alpha");}
            SCSS,
            <<<'CSS'
            a {
              space: display-p3;
              red: 0.9;
              missing-red: false;
              green: -0.1;
              missing-green: false;
              blue: 0.4;
              missing-blue: false;
              alpha: 0.7;
              missing-alpha: false;
            }
            CSS,
        ],
        [
            <<<'SCSS'
            @use "sass:color";
            @use "sass:meta";
            $v: color.change(color(srgb none none none / none));
            a {space: color.space($v);
            red: color.channel($v,"red");
            missing-red: color.is-missing($v,"red");
            green: color.channel($v,"green");
            missing-green: color.is-missing($v,"green");
            blue: color.channel($v,"blue");
            missing-blue: color.is-missing($v,"blue");
            alpha: color.channel($v,"alpha");
            missing-alpha: color.is-missing($v,"alpha");}
            SCSS,
            <<<'CSS'
            a {
              space: srgb;
              red: 0;
              missing-red: true;
              green: 0;
              missing-green: true;
              blue: 0;
              missing-blue: true;
              alpha: 0;
              missing-alpha: false;
            }
            CSS,
        ],
        [
            <<<'SCSS'
            @use "sass:color";
            @use "sass:meta";
            $v: color.adjust(rgb(none none none / none));
            a {space: color.space($v);
            red: color.channel($v,"red");
            missing-red: color.is-missing($v,"red");
            green: color.channel($v,"green");
            missing-green: color.is-missing($v,"green");
            blue: color.channel($v,"blue");
            missing-blue: color.is-missing($v,"blue");
            alpha: color.channel($v,"alpha");
            missing-alpha: color.is-missing($v,"alpha");}
            SCSS,
            <<<'CSS'
            a {
              space: rgb;
              red: 0;
              missing-red: true;
              green: 0;
              missing-green: true;
              blue: 0;
              missing-blue: true;
              alpha: 0;
              missing-alpha: true;
            }
            CSS,
        ],
    ]);

    it(
        'rejects modification of missing native components',
        function (string $mode, string $channel) {
            expect(
                fn() => (new Compiler())->compileString(
                    '@use "sass:color"; a {v: color.' . $mode . '(rgb(none 20 30 / none), $' . $channel . ': 0%, $space: rgb);}',
                ),
            )
                ->toThrow(InvalidColorChannelsException::class);
        },
    )->with(['adjust', 'scale'])->with(['red', 'alpha']);
});
