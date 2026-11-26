<?php

declare(strict_types=1);

use Bugo\SCSS\Compiler;

describe('Compiler', function () {
    it('rounds legacy RGB channel accessors to the nearest integer', function () {
        $source = <<<'SCSS'
        @use 'sass:color';

        $sample: rgb(130.5, 20.4999999995, 0.5);

        .channels {
          red: red($sample);
          green: green($sample);
          blue: blue($sample);
          mixed-half: red(mix(#0d6efd, #f8f9fa, 50%));
          mixed-high: red(mix(#0d6efd, #f8f9fa, 60%));
          mixed-alpha: red(mix(rgba(0, 0, 0, .5), #fff, 50%));
          negative-half: red(color.change(#000, $red: -10.5));
          zero: blue(#000);
          module-red: color.red($sample);
          module-green: color.green($sample);
          module-blue: color.blue($sample);
          raw-channel: color.channel($sample, 'red');
          hue: hue(hsl(20.5, 50.5%, 50.5%));
        }
        SCSS;

        $expected = /** @lang text */ <<<'CSS'
        .channels {
          red: 131;
          green: 20;
          blue: 1;
          mixed-half: 131;
          mixed-high: 107;
          mixed-alpha: 191;
          negative-half: -11;
          zero: 0;
          module-red: 131;
          module-green: 20;
          module-blue: 1;
          raw-channel: 130.5;
          hue: 20.5deg;
        }
        CSS;

        expect((new Compiler())->compileString($source))->toEqualCss($expected);
    });
});
