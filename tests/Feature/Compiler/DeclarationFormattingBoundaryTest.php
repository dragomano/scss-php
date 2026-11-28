<?php

declare(strict_types=1);

use Bugo\SCSS\Compiler;
use Bugo\SCSS\CompilerOptions;
use Bugo\SCSS\Style;

describe('Declaration formatting boundary', function () {
    it(
        'keeps ready text inert while evaluating source slash expressions',
        function (string $source, Style $style, string $expectedCss) {
            $compiler = new Compiler(new CompilerOptions(style: $style));

            expect($compiler->compileString($source))->toEqualCss($expectedCss);
        },
    )->with([
        'quoted-list-literal-expanded' => [
            /** @lang text */
            <<<'SCSS'
            @use "sass:meta"; @use "sass:string"; @function text() { @return "#" + "{literal} (10px / 2)"; } a { v: text(), keep; }
            SCSS,
            Style::EXPANDED,
            /** @lang text */
            <<<'CSS'
            a {
              v: "#{literal} (10px / 2)", keep;
            }
            CSS,
        ],
        'unquoted-list-literal-expanded' => [
            /** @lang text */
            <<<'SCSS'
            @use "sass:meta"; @use "sass:string"; @function text() { @return string.unquote("#" + "{literal} (10px / 2)"); } a { v: text(), keep; }
            SCSS,
            Style::EXPANDED,
            /** @lang text */
            <<<'CSS'
            a {
              v: #{literal} (10px / 2), keep;
            }
            CSS,
        ],
        'undefined-list-marker-expanded' => [
            /** @lang text */
            <<<'SCSS'
            @use "sass:meta"; @use "sass:string"; @function text() { @return "#" + "{$missing} (10px / 2)"; } a { v: text(), keep; }
            SCSS,
            Style::EXPANDED,
            /** @lang text */
            <<<'CSS'
            a {
              v: "#{$missing} (10px / 2)", keep;
            }
            CSS,
        ],
        'arithmetic-list-marker-expanded' => [
            /** @lang text */
            <<<'SCSS'
            @use "sass:meta"; @use "sass:string"; @function text() { @return "#" + "{1 + 2} (10px / 2)"; } a { v: text(), keep; }
            SCSS,
            Style::EXPANDED,
            /** @lang text */
            <<<'CSS'
            a {
              v: "#{1 + 2} (10px / 2)", keep;
            }
            CSS,
        ],
        'ready-function-text-expanded' => [
            /** @lang text */
            <<<'SCSS'
            @use "sass:meta"; @use "sass:string"; @function text() { @return string.unquote("ab" + "s(-10 / 2)"); } a { v: text(), keep; }
            SCSS,
            Style::EXPANDED,
            /** @lang text */
            <<<'CSS'
            a {
              v: abs(-10 / 2), keep;
            }
            CSS,
        ],
        'ready-parenthesized-text-expanded' => [
            /** @lang text */
            <<<'SCSS'
            @use "sass:meta"; @use "sass:string"; @function text() { @return string.unquote("(" + "10px / 2)"); } a { v: text(), keep; }
            SCSS,
            Style::EXPANDED,
            /** @lang text */
            <<<'CSS'
            a {
              v: (10px / 2), keep;
            }
            CSS,
        ],
        'list-in-space-list-expanded' => [
            /** @lang text */
            <<<'SCSS'
            @use "sass:meta"; @use "sass:string"; @function text() { @return "#" + "{literal} (10px / 2)"; } a { v: (text(), keep) tail; }
            SCSS,
            Style::EXPANDED,
            /** @lang text */
            <<<'CSS'
            a {
              v: "#{literal} (10px / 2)", keep tail;
            }
            CSS,
        ],
        'bracketed-list-expanded' => [
            /** @lang text */
            <<<'SCSS'
            @use "sass:meta"; @use "sass:string"; @function text() { @return "#" + "{literal} (10px / 2)"; } a { v: [text(), keep]; }
            SCSS,
            Style::EXPANDED,
            /** @lang text */
            <<<'CSS'
            a {
              v: ["#{literal} (10px / 2)", keep];
            }
            CSS,
        ],
        'ready-call-side-effect-expanded' => [
            /** @lang text */
            <<<'SCSS'
            @use "sass:meta"; @use "sass:string"; $calls: 0; @function tick($v) { $calls: $calls + 1 !global; @return $v; } @function text() { @return string.unquote("tick" + "(10 / 2)"); } a { v: text(), keep; count: $calls; }
            SCSS,
            Style::EXPANDED,
            /** @lang text */
            <<<'CSS'
            a {
              v: tick(10 / 2), keep;
              count: 0;
            }
            CSS,
        ],
        'ready-marker-side-effect-expanded' => [
            /** @lang text */
            <<<'SCSS'
            @use "sass:meta"; @use "sass:string"; $calls: 0; @function tick() { $calls: $calls + 1 !global; @return $calls; } @function text() { @return "#" + "{tick()} (10 / 2)"; } a { v: text(), keep; count: $calls; }
            SCSS,
            Style::EXPANDED,
            /** @lang text */
            <<<'CSS'
            a {
              v: "#{tick()} (10 / 2)", keep;
              count: 0;
            }
            CSS,
        ],
        'fallback-side-effect-expanded' => [
            /** @lang text */
            <<<'SCSS'
            @use "sass:meta"; @use "sass:string"; $calls: 0; @function tick() { $calls: $calls + 1 !global; @return $calls; } @function text() { @return "#" + "{tick()} #" + "{$missing} (10 / 2)"; } a { v: text(), keep; count: $calls; }
            SCSS,
            Style::EXPANDED,
            /** @lang text */
            <<<'CSS'
            a {
              v: "#{tick()} #{$missing} (10 / 2)", keep;
              count: 0;
            }
            CSS,
        ],
        'raw-parenthesized-slash-expanded' => [
            /** @lang text */
            <<<'SCSS'
            @use "sass:meta"; @use "sass:string"; a { width: (10px / 2); }
            SCSS,
            Style::EXPANDED,
            /** @lang text */
            <<<'CSS'
            a {
              width: 5px;
            }
            CSS,
        ],
        'raw-variable-slash-expanded' => [
            /** @lang text */
            <<<'SCSS'
            @use "sass:meta"; @use "sass:string"; $x: 10px; a { width: $x / 2; }
            SCSS,
            Style::EXPANDED,
            /** @lang text */
            <<<'CSS'
            a {
              width: 5px;
            }
            CSS,
        ],
        'raw-literal-ratio-expanded' => [
            /** @lang text */
            <<<'SCSS'
            @use "sass:meta"; @use "sass:string"; a { width: 10px / 2; }
            SCSS,
            Style::EXPANDED,
            /** @lang text */
            <<<'CSS'
            a {
              width: 10px/2;
            }
            CSS,
        ],
        'raw-multi-slash-expanded' => [
            /** @lang text */
            <<<'SCSS'
            @use "sass:meta"; @use "sass:string"; $x: 64px; a { width: $x / 2 / 4; }
            SCSS,
            Style::EXPANDED,
            /** @lang text */
            <<<'CSS'
            a {
              width: 8px;
            }
            CSS,
        ],
        'returned-slash-expanded' => [
            /** @lang text */
            <<<'SCSS'
            @use "sass:meta"; @use "sass:string"; @function size($x) { @return $x / 2; } a { width: size(10px); }
            SCSS,
            Style::EXPANDED,
            /** @lang text */
            <<<'CSS'
            a {
              width: 5px;
            }
            CSS,
        ],
        'compact-font-expanded' => [
            /** @lang text */
            <<<'SCSS'
            @use "sass:meta"; @use "sass:string"; a { font: 16px / 2 serif; aspect-ratio: 16 / 9; }
            SCSS,
            Style::EXPANDED,
            /** @lang text */
            <<<'CSS'
            a {
              font: 16px/2 serif;
              aspect-ratio: 16/9;
            }
            CSS,
        ],
        'calculation-list-expanded' => [
            /** @lang text */
            <<<'SCSS'
            @use "sass:meta"; @use "sass:string"; a { v: calc(100% / 2), keep; }
            SCSS,
            Style::EXPANDED,
            /** @lang text */
            <<<'CSS'
            a {
              v: 50%, keep;
            }
            CSS,
        ],
        'color-list-expanded' => [
            /** @lang text */
            <<<'SCSS'
            @use "sass:meta"; @use "sass:string"; a { v: rgb(255 0 0 / 50%), keep; }
            SCSS,
            Style::EXPANDED,
            /** @lang text */
            <<<'CSS'
            a {
              v: rgba(255, 0, 0, 0.5), keep;
            }
            CSS,
        ],
        'url-list-expanded' => [
            /** @lang text */
            <<<'SCSS'
            @use "sass:meta"; @use "sass:string"; a { v: url("a/b"), keep; }
            SCSS,
            Style::EXPANDED,
            /** @lang text */
            <<<'CSS'
            a {
              v: url("a/b"), keep;
            }
            CSS,
        ],
        'raw-nested-arithmetic-expanded' => [
            /** @lang text */
            <<<'SCSS'
            @use "sass:meta"; @use "sass:string"; a { v: (10px / 2), keep; }
            SCSS,
            Style::EXPANDED,
            /** @lang text */
            <<<'CSS'
            a {
              v: 5px, keep;
            }
            CSS,
        ],
        'mixin-list-literal-expanded' => [
            /** @lang text */
            <<<'SCSS'
            @use "sass:meta"; @use "sass:string"; @function text() { @return "#" + "{literal} (10px / 2)"; } @mixin emit { v: text(), keep; } a { @include emit; }
            SCSS,
            Style::EXPANDED,
            /** @lang text */
            <<<'CSS'
            a {
              v: "#{literal} (10px / 2)", keep;
            }
            CSS,
        ],
        'nested-property-list-expanded' => [
            /** @lang text */
            <<<'SCSS'
            @use "sass:meta"; @use "sass:string"; @function text() { @return "#" + "{literal} (10px / 2)"; } a { font: { family: text(), keep; } }
            SCSS,
            Style::EXPANDED,
            /** @lang text */
            <<<'CSS'
            a {
              font-family: "#{literal} (10px / 2)", keep;
            }
            CSS,
        ],
        'flow-list-literal-expanded' => [
            /** @lang text */
            <<<'SCSS'
            @use "sass:meta"; @use "sass:string"; @function text() { @return "#" + "{literal} (10px / 2)"; } a { @if true { v: text(), keep; } }
            SCSS,
            Style::EXPANDED,
            /** @lang text */
            <<<'CSS'
            a {
              v: "#{literal} (10px / 2)", keep;
            }
            CSS,
        ],
        'compressed-ready-color-call-expanded' => [
            /** @lang text */
            <<<'SCSS'
            @use "sass:meta"; @use "sass:string"; a { v: rgba(255, 0, 0, 0.5), keep; }
            SCSS,
            Style::EXPANDED,
            /** @lang text */
            <<<'CSS'
            a {
              v: rgba(255, 0, 0, 0.5), keep;
            }
            CSS,
        ],
        'quoted-list-literal-compressed' => [
            /** @lang text */
            <<<'SCSS'
            @use "sass:meta"; @use "sass:string"; @function text() { @return "#" + "{literal} (10px / 2)"; } a { v: text(), keep; }
            SCSS,
            Style::COMPRESSED,
            /** @lang text */
            <<<'CSS'
            a{v:"#{literal} (10px / 2)",keep}
            CSS,
        ],
        'undefined-list-marker-compressed' => [
            /** @lang text */
            <<<'SCSS'
            @use "sass:meta"; @use "sass:string"; @function text() { @return "#" + "{$missing} (10px / 2)"; } a { v: text(), keep; }
            SCSS,
            Style::COMPRESSED,
            /** @lang text */
            <<<'CSS'
            a{v:"#{$missing} (10px / 2)",keep}
            CSS,
        ],
        'arithmetic-list-marker-compressed' => [
            /** @lang text */
            <<<'SCSS'
            @use "sass:meta"; @use "sass:string"; @function text() { @return "#" + "{1 + 2} (10px / 2)"; } a { v: text(), keep; }
            SCSS,
            Style::COMPRESSED,
            /** @lang text */
            <<<'CSS'
            a{v:"#{1 + 2} (10px / 2)",keep}
            CSS,
        ],
        'list-in-space-list-compressed' => [
            /** @lang text */
            <<<'SCSS'
            @use "sass:meta"; @use "sass:string"; @function text() { @return "#" + "{literal} (10px / 2)"; } a { v: (text(), keep) tail; }
            SCSS,
            Style::COMPRESSED,
            /** @lang text */
            <<<'CSS'
            a{v:"#{literal} (10px / 2)",keep tail}
            CSS,
        ],
        'bracketed-list-compressed' => [
            /** @lang text */
            <<<'SCSS'
            @use "sass:meta"; @use "sass:string"; @function text() { @return "#" + "{literal} (10px / 2)"; } a { v: [text(), keep]; }
            SCSS,
            Style::COMPRESSED,
            /** @lang text */
            <<<'CSS'
            a{v:["#{literal} (10px / 2)",keep]}
            CSS,
        ],
        'ready-marker-side-effect-compressed' => [
            /** @lang text */
            <<<'SCSS'
            @use "sass:meta"; @use "sass:string"; $calls: 0; @function tick() { $calls: $calls + 1 !global; @return $calls; } @function text() { @return "#" + "{tick()} (10 / 2)"; } a { v: text(), keep; count: $calls; }
            SCSS,
            Style::COMPRESSED,
            /** @lang text */
            <<<'CSS'
            a{v:"#{tick()} (10 / 2)",keep;count:0}
            CSS,
        ],
        'fallback-side-effect-compressed' => [
            /** @lang text */
            <<<'SCSS'
            @use "sass:meta"; @use "sass:string"; $calls: 0; @function tick() { $calls: $calls + 1 !global; @return $calls; } @function text() { @return "#" + "{tick()} #" + "{$missing} (10 / 2)"; } a { v: text(), keep; count: $calls; }
            SCSS,
            Style::COMPRESSED,
            /** @lang text */
            <<<'CSS'
            a{v:"#{tick()} #{$missing} (10 / 2)",keep;count:0}
            CSS,
        ],
        'raw-parenthesized-slash-compressed' => [
            /** @lang text */
            <<<'SCSS'
            @use "sass:meta"; @use "sass:string"; a { width: (10px / 2); }
            SCSS,
            Style::COMPRESSED,
            /** @lang text */
            <<<'CSS'
            a{width:5px}
            CSS,
        ],
        'raw-variable-slash-compressed' => [
            /** @lang text */
            <<<'SCSS'
            @use "sass:meta"; @use "sass:string"; $x: 10px; a { width: $x / 2; }
            SCSS,
            Style::COMPRESSED,
            /** @lang text */
            <<<'CSS'
            a{width:5px}
            CSS,
        ],
        'raw-literal-ratio-compressed' => [
            /** @lang text */
            <<<'SCSS'
            @use "sass:meta"; @use "sass:string"; a { width: 10px / 2; }
            SCSS,
            Style::COMPRESSED,
            /** @lang text */
            <<<'CSS'
            a{width:10px/2}
            CSS,
        ],
        'raw-multi-slash-compressed' => [
            /** @lang text */
            <<<'SCSS'
            @use "sass:meta"; @use "sass:string"; $x: 64px; a { width: $x / 2 / 4; }
            SCSS,
            Style::COMPRESSED,
            /** @lang text */
            <<<'CSS'
            a{width:8px}
            CSS,
        ],
        'returned-slash-compressed' => [
            /** @lang text */
            <<<'SCSS'
            @use "sass:meta"; @use "sass:string"; @function size($x) { @return $x / 2; } a { width: size(10px); }
            SCSS,
            Style::COMPRESSED,
            /** @lang text */
            <<<'CSS'
            a{width:5px}
            CSS,
        ],
        'compact-font-compressed' => [
            /** @lang text */
            <<<'SCSS'
            @use "sass:meta"; @use "sass:string"; a { font: 16px / 2 serif; aspect-ratio: 16 / 9; }
            SCSS,
            Style::COMPRESSED,
            /** @lang text */
            <<<'CSS'
            a{font:16px/2 serif;aspect-ratio:16/9}
            CSS,
        ],
        'calculation-list-compressed' => [
            /** @lang text */
            <<<'SCSS'
            @use "sass:meta"; @use "sass:string"; a { v: calc(100% / 2), keep; }
            SCSS,
            Style::COMPRESSED,
            /** @lang text */
            <<<'CSS'
            a{v:50%,keep}
            CSS,
        ],
        'url-list-compressed' => [
            /** @lang text */
            <<<'SCSS'
            @use "sass:meta"; @use "sass:string"; a { v: url("a/b"), keep; }
            SCSS,
            Style::COMPRESSED,
            /** @lang text */
            <<<'CSS'
            a{v:url("a/b"),keep}
            CSS,
        ],
        'raw-nested-arithmetic-compressed' => [
            /** @lang text */
            <<<'SCSS'
            @use "sass:meta"; @use "sass:string"; a { v: (10px / 2), keep; }
            SCSS,
            Style::COMPRESSED,
            /** @lang text */
            <<<'CSS'
            a{v:5px,keep}
            CSS,
        ],
        'mixin-list-literal-compressed' => [
            /** @lang text */
            <<<'SCSS'
            @use "sass:meta"; @use "sass:string"; @function text() { @return "#" + "{literal} (10px / 2)"; } @mixin emit { v: text(), keep; } a { @include emit; }
            SCSS,
            Style::COMPRESSED,
            /** @lang text */
            <<<'CSS'
            a{v:"#{literal} (10px / 2)",keep}
            CSS,
        ],
        'nested-property-list-compressed' => [
            /** @lang text */
            <<<'SCSS'
            @use "sass:meta"; @use "sass:string"; @function text() { @return "#" + "{literal} (10px / 2)"; } a { font: { family: text(), keep; } }
            SCSS,
            Style::COMPRESSED,
            /** @lang text */
            <<<'CSS'
            a{font-family:"#{literal} (10px / 2)",keep}
            CSS,
        ],
        'flow-list-literal-compressed' => [
            /** @lang text */
            <<<'SCSS'
            @use "sass:meta"; @use "sass:string"; @function text() { @return "#" + "{literal} (10px / 2)"; } a { @if true { v: text(), keep; } }
            SCSS,
            Style::COMPRESSED,
            /** @lang text */
            <<<'CSS'
            a{v:"#{literal} (10px / 2)",keep}
            CSS,
        ],
        'interpolation-literal-expanded' => [
            /** @lang text */
            <<<'SCSS'
            a { v: #{10px/2}; }
            SCSS,
            Style::EXPANDED,
            /** @lang text */
            <<<'CSS'
            a {
              v: 10px/2;
            }
            CSS,
        ],
        'interpolation-variable-expanded' => [
            /** @lang text */
            <<<'SCSS'
            $x: 960px; a { v: #{$x/2}; }
            SCSS,
            Style::EXPANDED,
            /** @lang text */
            <<<'CSS'
            a {
              v: 480px;
            }
            CSS,
        ],
        'calculation-interpolation-expanded' => [
            /** @lang text */
            <<<'SCSS'
            $x: 960px; a { v: 0 calc(100%/2 - #{$x/2}); }
            SCSS,
            Style::EXPANDED,
            /** @lang text */
            <<<'CSS'
            a {
              v: 0 calc(50% - 480px);
            }
            CSS,
        ],
        'math-div-compatible-expanded' => [
            /** @lang text */
            <<<'SCSS'
            @use "sass:math"; a { v: math.div(6in, 3px); u: math.unit(math.div(6in, 3px)); }
            SCSS,
            Style::EXPANDED,
            /** @lang text */
            <<<'CSS'
            a {
              v: 192;
              u: "";
            }
            CSS,
        ],
        'interpolation-literal-compressed' => [
            /** @lang text */
            <<<'SCSS'
            a { v: #{10px/2}; }
            SCSS,
            Style::COMPRESSED,
            /** @lang text */
            <<<'CSS'
            a{v:10px/2}
            CSS,
        ],
        'interpolation-variable-compressed' => [
            /** @lang text */
            <<<'SCSS'
            $x: 960px; a { v: #{$x/2}; }
            SCSS,
            Style::COMPRESSED,
            /** @lang text */
            <<<'CSS'
            a{v:480px}
            CSS,
        ],
        'calculation-interpolation-compressed' => [
            /** @lang text */
            <<<'SCSS'
            $x: 960px; a { v: 0 calc(100%/2 - #{$x/2}); }
            SCSS,
            Style::COMPRESSED,
            /** @lang text */
            <<<'CSS'
            a{v:0 calc(50% - 480px)}
            CSS,
        ],
        'math-div-compatible-compressed' => [
            /** @lang text */
            <<<'SCSS'
            @use "sass:math"; a { v: math.div(6in, 3px); u: math.unit(math.div(6in, 3px)); }
            SCSS,
            Style::COMPRESSED,
            /** @lang text */
            <<<'CSS'
            a{v:192;u:""}
            CSS,
        ],
    ]);
});
