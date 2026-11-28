<?php

declare(strict_types=1);

use Bugo\SCSS\Compiler;

describe('Native gamut mapping', function () {
    it(
        'matches Dart channel and missing policies for HSL and HWB mapping',
        function (string $source, string $expected) {
            expect((new Compiler())->compileString($source))->toEqualCss($expected);
        },
    )->with([
        [
            '@use "sass:color"; @use "sass:meta"; $v: color.to-gamut(hsl(300 50% 40% / none), $method: clip); a { value: meta.inspect($v); }',
            'a {
  value: hsl(300deg 50% 40% / none);
}',
        ],
        [
            '@use "sass:color"; @use "sass:meta"; $v: color.to-gamut(hsl(300 50% 40% / none), $method: local-minde); a { value: meta.inspect($v); }',
            'a {
  value: hsl(300deg 50% 40% / none);
}',
        ],
        [
            '@use "sass:color"; @use "sass:meta"; $v: color.to-gamut(hsl(300 50% 40% / none), $method: clip, $space: lab); a { value: meta.inspect($v); }',
            'a {
  value: hsl(300deg 50% 40% / none);
}',
        ],
        [
            '@use "sass:color"; @use "sass:meta"; $v: color.to-gamut(hsl(300 50% 40% / none), $method: clip, $space: lab); a { value: color.channel($v, "hue") color.channel($v, "saturation") color.channel($v, "lightness") color.channel($v, "alpha"); }',
            'a {
  value: 300deg 50% 40% 0;
}',
        ],
        [
            '@use "sass:color"; @use "sass:meta"; $v: color.to-gamut(color.hwb(300 20% 40% / none), $method: clip); a { value: color.channel($v, "hue") color.channel($v, "whiteness") color.channel($v, "blackness") color.channel($v, "alpha"); }',
            'a {
  value: 300deg 20% 40% 0;
}',
        ],
        [
            '@use "sass:color"; @use "sass:meta"; $v: color.to-gamut(color.hwb(300 20% 40% / none), $method: local-minde); a { value: color.channel($v, "hue") color.channel($v, "whiteness") color.channel($v, "blackness") color.channel($v, "alpha"); }',
            'a {
  value: 300deg 20% 40% 0;
}',
        ],
        [
            '@use "sass:color"; @use "sass:meta"; $v: color.to-gamut(color(display-p3 .9 -.2 -.1), $method: clip, $space: hsl); a { value: color.channel($v, "red") color.channel($v, "green") color.channel($v, "blue") color.channel($v, "alpha"); }',
            'a {
  value: 0.6402206657 0.1275017329 0.1160350022 1;
}',
        ],
        [
            '@use "sass:color"; @use "sass:meta"; $v: color.to-gamut(color(display-p3 .9 -.2 -.1), $method: local-minde, $space: hsl); a { value: color.channel($v, "red") color.channel($v, "green") color.channel($v, "blue") color.channel($v, "alpha"); }',
            'a {
  value: 0.7868736729 0.165999478 0.1553233755 1;
}',
        ],
        [
            '@use "sass:color"; @use "sass:meta"; $v: color.to-gamut(color(display-p3 .9 -.2 -.1), $method: clip, $space: hwb); a { value: color.channel($v, "red") color.channel($v, "green") color.channel($v, "blue") color.channel($v, "alpha"); }',
            'a {
  value: 0.9060393894 0.1972815598 0.1712574915 1;
}',
        ],
        [
            '@use "sass:color"; @use "sass:meta"; $v: color.to-gamut(color(display-p3 .9 -.2 -.1), $method: local-minde, $space: hwb); a { value: color.channel($v, "red") color.channel($v, "green") color.channel($v, "blue") color.channel($v, "alpha"); }',
            'a {
  value: 0.8448603993 0.1812215198 0.1641237435 1;
}',
        ],
        [
            '@use "sass:color"; @use "sass:meta"; $v: color.to-gamut(lab(200% 10 20 / none), $method: clip, $space: hsl); a { value: color.channel($v, "lightness") color.channel($v, "a") color.channel($v, "b") color.channel($v, "alpha"); }',
            'a {
  value: 98.7509864769% 1.0485917238 2.2653767978 0;
}',
        ],
        [
            '@use "sass:color"; @use "sass:meta"; $v: color.to-gamut(lab(200% 10 20 / none), $method: clip, $space: hwb); a { value: color.channel($v, "lightness") color.channel($v, "a") color.channel($v, "b") color.channel($v, "alpha"); }',
            'a {
  value: 94.0119101172% 5.418369425 11.1979588932 0;
}',
        ],
        [
            '@use "sass:color"; @use "sass:meta"; $v: color.to-gamut(rgb(none 20 30 / none), $method: clip, $space: hsl); a { value: color.is-missing($v, "red") color.is-missing($v, "green") color.is-missing($v, "blue") color.is-missing($v, "alpha"); }',
            'a {
  value: false false false false;
}',
        ],
        [
            '@use "sass:color"; @use "sass:meta"; $v: color.to-gamut(rgb(none 20 30 / none), $method: local-minde, $space: hsl); a { value: color.is-missing($v, "red") color.is-missing($v, "green") color.is-missing($v, "blue") color.is-missing($v, "alpha"); }',
            'a {
  value: false false false false;
}',
        ],
        [
            '@use "sass:color"; @use "sass:meta"; $v: color.to-gamut(hsl(none 50% 40%), $method: clip, $space: hwb); a { value: color.is-missing($v, "hue") color.is-missing($v, "saturation") color.is-missing($v, "lightness") color.is-missing($v, "alpha"); }',
            'a {
  value: false false false false;
}',
        ],
        [
            '@use "sass:color"; @use "sass:meta"; $v: color.to-gamut(hsl(none 50% 40%), $method: local-minde, $space: hwb); a { value: color.is-missing($v, "hue") color.is-missing($v, "saturation") color.is-missing($v, "lightness") color.is-missing($v, "alpha"); }',
            'a {
  value: false false false false;
}',
        ],
    ]);
});
