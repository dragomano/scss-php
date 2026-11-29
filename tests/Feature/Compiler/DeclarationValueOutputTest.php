<?php

declare(strict_types=1);

use Bugo\SCSS\Compiler;
use Bugo\SCSS\CompilerOptions;
use Bugo\SCSS\Style;

describe('Declaration value output', function () {
    it(
        'serializes evaluated values without interpreting their text again',
        function (string $source, Style $style, string $expectedCss) {
            $compiler = new Compiler(new CompilerOptions(style: $style));

            expect($compiler->compileString($source))->toEqualCss($expectedCss);
        },
    )->with([
        'direct-return-literal-expanded' => [
            /** @lang text */
            <<<'SCSS'
            @function text() { @return "#" + "{literal}"; } a { v: text(); }
            SCSS,
            Style::EXPANDED,
            /** @lang text */
            <<<'CSS'
            a {
              v: "#{literal}";
            }
            CSS,
        ],
        'ready-variable-literal-expanded' => [
            /** @lang text */
            <<<'SCSS'
            $text: "#" + "{literal}"; a { v: $text; }
            SCSS,
            Style::EXPANDED,
            /** @lang text */
            <<<'CSS'
            a {
              v: "#{literal}";
            }
            CSS,
        ],
        'undefined-variable-marker-expanded' => [
            /** @lang text */
            <<<'SCSS'
            @function text() { @return "#" + "{$must-not-evaluate}"; } a { v: text(); }
            SCSS,
            Style::EXPANDED,
            /** @lang text */
            <<<'CSS'
            a {
              v: "#{$must-not-evaluate}";
            }
            CSS,
        ],
        'arithmetic-marker-expanded' => [
            /** @lang text */
            <<<'SCSS'
            @function text() { @return "#" + "{1 + 2}"; } a { v: text(); }
            SCSS,
            Style::EXPANDED,
            /** @lang text */
            <<<'CSS'
            a {
              v: "#{1 + 2}";
            }
            CSS,
        ],
        'reference-call-literal-expanded' => [
            /** @lang text */
            <<<'SCSS'
            @use "sass:meta"; @function text() { @return "#" + "{literal}"; } a { v: meta.call(meta.get-function("text")); }
            SCSS,
            Style::EXPANDED,
            /** @lang text */
            <<<'CSS'
            a {
              v: "#{literal}";
            }
            CSS,
        ],
        'css-reference-literal-expanded' => [
            /** @lang text */
            <<<'SCSS'
            @use "sass:meta"; @function text() { @return "#" + "{literal}"; } a { v: meta.call(meta.get-function("custom", $css: true), text()); }
            SCSS,
            Style::EXPANDED,
            /** @lang text */
            <<<'CSS'
            a {
              v: custom("#{literal}");
            }
            CSS,
        ],
        'source-interpolation-expanded' => [
            /** @lang text */
            <<<'SCSS'
            $x: blue; a { v: "#{$x}"; }
            SCSS,
            Style::EXPANDED,
            /** @lang text */
            <<<'CSS'
            a {
              v: "blue";
            }
            CSS,
        ],
        'property-name-interpolation-expanded' => [
            /** @lang text */
            <<<'SCSS'
            $name: value; @function text() { @return "#" + "{literal}"; } a { #{$name}: text(); }
            SCSS,
            Style::EXPANDED,
            /** @lang text */
            <<<'CSS'
            a {
              value: "#{literal}";
            }
            CSS,
        ],
        'custom-property-source-expanded' => [
            /** @lang text */
            <<<'SCSS'
            $x: 12px; a { --value: #{$x}; }
            SCSS,
            Style::EXPANDED,
            /** @lang text */
            <<<'CSS'
            a {
              --value: 12px;
            }
            CSS,
        ],
        'nested-child-literal-expanded' => [
            /** @lang text */
            <<<'SCSS'
            @function text() { @return "#" + "{literal}"; } a { font: { family: text(); } }
            SCSS,
            Style::EXPANDED,
            /** @lang text */
            <<<'CSS'
            a {
              font-family: "#{literal}";
            }
            CSS,
        ],
        'nested-base-literal-expanded' => [
            /** @lang text */
            <<<'SCSS'
            @function text() { @return "#" + "{literal}"; } a { font: text() { family: sans; } }
            SCSS,
            Style::EXPANDED,
            /** @lang text */
            <<<'CSS'
            a {
              font: "#{literal}";
              font-family: sans;
            }
            CSS,
        ],
        'nested-grandchild-literal-expanded' => [
            /** @lang text */
            <<<'SCSS'
            @function text() { @return "#" + "{literal}"; } a { font: { variant: { feature: text(); } } }
            SCSS,
            Style::EXPANDED,
            /** @lang text */
            <<<'CSS'
            a {
              font-variant-feature: "#{literal}";
            }
            CSS,
        ],
        'nested-important-literal-expanded' => [
            /** @lang text */
            <<<'SCSS'
            @function text() { @return "#" + "{literal}"; } a { font: { family: text() !important; } }
            SCSS,
            Style::EXPANDED,
            /** @lang text */
            <<<'CSS'
            a {
              font-family: "#{literal}" !important;
            }
            CSS,
        ],
        'nested-source-interpolation-expanded' => [
            /** @lang text */
            <<<'SCSS'
            $x: 3; a { font: { size: "#{$x + 2}px"; } }
            SCSS,
            Style::EXPANDED,
            /** @lang text */
            <<<'CSS'
            a {
              font-size: "5px";
            }
            CSS,
        ],
        'nested-property-interpolation-expanded' => [
            /** @lang text */
            <<<'SCSS'
            $name: family; @function text() { @return "#" + "{literal}"; } a { font: { #{$name}: text(); } }
            SCSS,
            Style::EXPANDED,
            /** @lang text */
            <<<'CSS'
            a {
              font-family: "#{literal}";
            }
            CSS,
        ],
        'nested-base-interpolation-expanded' => [
            /** @lang text */
            <<<'SCSS'
            $x: 3; a { font: "#{$x + 2}px" { family: sans; } }
            SCSS,
            Style::EXPANDED,
            /** @lang text */
            <<<'CSS'
            a {
              font: "5px";
              font-family: sans;
            }
            CSS,
        ],
        'media-literal-expanded' => [
            /** @lang text */
            <<<'SCSS'
            @function text() { @return "#" + "{literal}"; } @media screen { a { v: text(); } }
            SCSS,
            Style::EXPANDED,
            /** @lang text */
            <<<'CSS'
            @media screen {
              a {
                v: "#{literal}";
              }
            }
            CSS,
        ],
        'mixin-literal-expanded' => [
            /** @lang text */
            <<<'SCSS'
            @function text() { @return "#" + "{literal}"; } @mixin emit { v: text(); } a { @include emit; }
            SCSS,
            Style::EXPANDED,
            /** @lang text */
            <<<'CSS'
            a {
              v: "#{literal}";
            }
            CSS,
        ],
        'list-literal-expanded' => [
            /** @lang text */
            <<<'SCSS'
            @function text() { @return "#" + "{literal}"; } a { v: text(), keep; }
            SCSS,
            Style::EXPANDED,
            /** @lang text */
            <<<'CSS'
            a {
              v: "#{literal}", keep;
            }
            CSS,
        ],
        'direct-return-literal-compressed' => [
            /** @lang text */
            <<<'SCSS'
            @function text() { @return "#" + "{literal}"; } a { v: text(); }
            SCSS,
            Style::COMPRESSED,
            /** @lang text */
            <<<'CSS'
            a{v:"#{literal}"}
            CSS,
        ],
        'ready-variable-literal-compressed' => [
            /** @lang text */
            <<<'SCSS'
            $text: "#" + "{literal}"; a { v: $text; }
            SCSS,
            Style::COMPRESSED,
            /** @lang text */
            <<<'CSS'
            a{v:"#{literal}"}
            CSS,
        ],
        'undefined-variable-marker-compressed' => [
            /** @lang text */
            <<<'SCSS'
            @function text() { @return "#" + "{$must-not-evaluate}"; } a { v: text(); }
            SCSS,
            Style::COMPRESSED,
            /** @lang text */
            <<<'CSS'
            a{v:"#{$must-not-evaluate}"}
            CSS,
        ],
        'arithmetic-marker-compressed' => [
            /** @lang text */
            <<<'SCSS'
            @function text() { @return "#" + "{1 + 2}"; } a { v: text(); }
            SCSS,
            Style::COMPRESSED,
            /** @lang text */
            <<<'CSS'
            a{v:"#{1 + 2}"}
            CSS,
        ],
        'reference-call-literal-compressed' => [
            /** @lang text */
            <<<'SCSS'
            @use "sass:meta"; @function text() { @return "#" + "{literal}"; } a { v: meta.call(meta.get-function("text")); }
            SCSS,
            Style::COMPRESSED,
            /** @lang text */
            <<<'CSS'
            a{v:"#{literal}"}
            CSS,
        ],
        'css-reference-literal-compressed' => [
            /** @lang text */
            <<<'SCSS'
            @use "sass:meta"; @function text() { @return "#" + "{literal}"; } a { v: meta.call(meta.get-function("custom", $css: true), text()); }
            SCSS,
            Style::COMPRESSED,
            /** @lang text */
            <<<'CSS'
            a{v:custom("#{literal}")}
            CSS,
        ],
        'source-interpolation-compressed' => [
            /** @lang text */
            <<<'SCSS'
            $x: blue; a { v: "#{$x}"; }
            SCSS,
            Style::COMPRESSED,
            /** @lang text */
            <<<'CSS'
            a{v:"blue"}
            CSS,
        ],
        'property-name-interpolation-compressed' => [
            /** @lang text */
            <<<'SCSS'
            $name: value; @function text() { @return "#" + "{literal}"; } a { #{$name}: text(); }
            SCSS,
            Style::COMPRESSED,
            /** @lang text */
            <<<'CSS'
            a{value:"#{literal}"}
            CSS,
        ],
        'nested-child-literal-compressed' => [
            /** @lang text */
            <<<'SCSS'
            @function text() { @return "#" + "{literal}"; } a { font: { family: text(); } }
            SCSS,
            Style::COMPRESSED,
            /** @lang text */
            <<<'CSS'
            a{font-family:"#{literal}"}
            CSS,
        ],
        'nested-base-literal-compressed' => [
            /** @lang text */
            <<<'SCSS'
            @function text() { @return "#" + "{literal}"; } a { font: text() { family: sans; } }
            SCSS,
            Style::COMPRESSED,
            /** @lang text */
            <<<'CSS'
            a{font:"#{literal}";font-family:sans}
            CSS,
        ],
        'nested-grandchild-literal-compressed' => [
            /** @lang text */
            <<<'SCSS'
            @function text() { @return "#" + "{literal}"; } a { font: { variant: { feature: text(); } } }
            SCSS,
            Style::COMPRESSED,
            /** @lang text */
            <<<'CSS'
            a{font-variant-feature:"#{literal}"}
            CSS,
        ],
        'nested-important-literal-compressed' => [
            /** @lang text */
            <<<'SCSS'
            @function text() { @return "#" + "{literal}"; } a { font: { family: text() !important; } }
            SCSS,
            Style::COMPRESSED,
            /** @lang text */
            <<<'CSS'
            a{font-family:"#{literal}" !important}
            CSS,
        ],
        'nested-source-interpolation-compressed' => [
            /** @lang text */
            <<<'SCSS'
            $x: 3; a { font: { size: "#{$x + 2}px"; } }
            SCSS,
            Style::COMPRESSED,
            /** @lang text */
            <<<'CSS'
            a{font-size:"5px"}
            CSS,
        ],
        'nested-property-interpolation-compressed' => [
            /** @lang text */
            <<<'SCSS'
            $name: family; @function text() { @return "#" + "{literal}"; } a { font: { #{$name}: text(); } }
            SCSS,
            Style::COMPRESSED,
            /** @lang text */
            <<<'CSS'
            a{font-family:"#{literal}"}
            CSS,
        ],
        'nested-base-interpolation-compressed' => [
            /** @lang text */
            <<<'SCSS'
            $x: 3; a { font: "#{$x + 2}px" { family: sans; } }
            SCSS,
            Style::COMPRESSED,
            /** @lang text */
            <<<'CSS'
            a{font:"5px";font-family:sans}
            CSS,
        ],
        'media-literal-compressed' => [
            /** @lang text */
            <<<'SCSS'
            @function text() { @return "#" + "{literal}"; } @media screen { a { v: text(); } }
            SCSS,
            Style::COMPRESSED,
            /** @lang text */
            <<<'CSS'
            @media screen{a{v:"#{literal}"}}
            CSS,
        ],
        'mixin-literal-compressed' => [
            /** @lang text */
            <<<'SCSS'
            @function text() { @return "#" + "{literal}"; } @mixin emit { v: text(); } a { @include emit; }
            SCSS,
            Style::COMPRESSED,
            /** @lang text */
            <<<'CSS'
            a{v:"#{literal}"}
            CSS,
        ],
        'list-literal-compressed' => [
            /** @lang text */
            <<<'SCSS'
            @function text() { @return "#" + "{literal}"; } a { v: text(), keep; }
            SCSS,
            Style::COMPRESSED,
            /** @lang text */
            <<<'CSS'
            a{v:"#{literal}",keep}
            CSS,
        ],
    ]);
});
