<?php

declare(strict_types=1);

use Bugo\SCSS\Compiler;
use Bugo\SCSS\CompilerOptions;
use Bugo\SCSS\Style;

describe('Named arguments inside CSS calls', function () {
    it(
        'evaluates nested Sass calls before emitting their CSS result',
        function (string $source, array $css, Style $style) {
            $compiler = new Compiler(new CompilerOptions(style: $style));

            expect($compiler->compileString($source))->toEqualCss($css[$style->name]);
        },
    )->with([
        'module function' => [
            '@use "sass:math"; a { x: custom(math.round($number: 1.2)); }',
            [
                'EXPANDED' => <<<'CSS'
                a {
                  x: custom(1);
                }
                CSS,
                'COMPRESSED' => 'a{x:custom(1)}',
            ],
        ],
        'arithmetic operand' => [
            '@use "sass:math"; a { x: custom(math.round($number: 1.2) + 1); }',
            [
                'EXPANDED' => <<<'CSS'
                a {
                  x: custom(2);
                }
                CSS,
                'COMPRESSED' => 'a{x:custom(2)}',
            ],
        ],
        'user function evaluated once' => [
            <<<'SCSS'
            $runs: 0;
            @function f($number) {
                $runs: $runs + 1 !global;
                @return $number * 2;
            }
            a { x: custom(f($number: 3)); runs: $runs; }
            SCSS,
            [
                'EXPANDED' => <<<'CSS'
                a {
                  x: custom(6);
                  runs: 1;
                }
                CSS,
                'COMPRESSED' => 'a{x:custom(6);runs:1}',
            ],
        ],
        'map function' => [
            '@use "sass:map"; a { x: custom(map.get($map: (key: 4px), $key: key)); }',
            [
                'EXPANDED' => <<<'CSS'
                a {
                  x: custom(4px);
                }
                CSS,
                'COMPRESSED' => 'a{x:custom(4px)}',
            ],
        ],
    ])->with([Style::EXPANDED, Style::COMPRESSED]);
});
