<?php

declare(strict_types=1);

use Bugo\SCSS\Compiler;

describe('Sass interpolation across compiler consumers', function () {
    it(
        'preserves interpolation in selectors, declarations, directives, imports, and comments',
        function () {
            $source = <<<'SCSS'
            $name: 'button';
            $width: 10px;
            @import url("theme-#{$name}.css") screen and (min-width: #{$width});
            /*! #{$name} */
            %base { color: red; }
            .#{$name} {
              @extend %base;
              #{"padding"}: #{$width};
              --label: #{("first", "second")};
              background: url("image-#{$name}.svg");
              content: "#{#{1}+#{2}}";
              @supports (display: #{"grid"}) { display: grid; }
              @media (min-width: #{$width}) {
                &-child { width: $width; }
              }
              @at-root .#{$name}-outside { content: "#{&}"; }
            }
            @#{"layer"} #{$name} {
              .child { color: blue; }
            }
            SCSS;

            /** @lang text */
            $expected = <<<'CSS'
            @import url("theme-button.css") screen and (min-width: 10px);
            /*! button */
            .button {
              color: red;
            }

            .button {
              padding: 10px;
              --label: first, second;
              background: url("image-button.svg");
              content: "12";
            }
            @supports (display: grid) {
              .button {
                display: grid;
              }
            }
            @media (min-width: 10px) {
              .button-child {
                width: 10px;
              }
            }
            .button-outside {
              content: ".button-outside";
            }

            @layer button {
              .child {
                color: blue;
              }
            }
            CSS;

            /** @lang text */
            $otherExpected = <<<'CSS'
            .other {
              content: "5";
            }
            CSS;

            $compiler = new Compiler();

            expect($compiler->compileString($source))->toEqualCss($expected)
                ->and($compiler->compileString('.other { content: "#{2 + 3}"; }'))->toEqualCss(
                    $otherExpected,
                )
                ->and($compiler->compileString($source))->toEqualCss($expected);
        },
    );
});
