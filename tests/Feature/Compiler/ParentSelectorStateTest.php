<?php

declare(strict_types=1);

use Bugo\SCSS\Compiler;
use Bugo\SCSS\CompilerOptions;
use Bugo\SCSS\Output\CustomOutputProfile;
use Bugo\SCSS\Output\OutputProfiles;
use Bugo\SCSS\Style;

describe('Parent selector execution metadata', function () {
    it('preserves selector values across lexical and directive boundaries', function (
        string $source,
        string $expanded,
        string $compressed,
        Style $style,
    ) {
        $compiler = new Compiler(new CompilerOptions(
            style: $style,
            profiles: new OutputProfiles(compressed: new CustomOutputProfile()),
        ));

        expect($compiler->compileString($source))->toEqualCss(
            $style === Style::EXPANDED ? $expanded : $compressed,
        );
    })->with([
        'function-call-selector' => [
            <<<'SCSS'
            @use "sass:meta";
            @function current() { @return &; }
            .host, .panel { result: meta.inspect(current()); }
            SCSS,
            /** @lang text */
            <<<'CSS'
            .host, .panel {
              result: .host, .panel;
            }
            CSS,
            /** @lang text */
            <<<'CSS'
            .host,.panel{result:.host,.panel}
            CSS,
        ],
        'include-and-content' => [
            <<<'SCSS'
            @use "sass:meta";
            @mixin emit { before: meta.inspect(&); @content; after: meta.inspect(&); }
            .host, .panel { @include emit { content: meta.inspect(&); } }
            SCSS,
            /** @lang text */
            <<<'CSS'
            .host, .panel {
              before: .host, .panel;
              content: .host, .panel;
              after: .host, .panel;
            }
            CSS,
            /** @lang text */
            <<<'CSS'
            .host,.panel{before:.host,.panel;content:.host,.panel;after:.host,.panel}
            CSS,
        ],
        'at-root-and-explicit-parent' => [
            <<<'SCSS'
            @use "sass:meta";
            .host { @at-root { .outside { parent: meta.inspect(&); } &.active { parent: meta.inspect(&); } } }
            SCSS,
            /** @lang text */
            <<<'CSS'
            .outside {
              parent: (.outside,);
            }
            
            .host.active {
              parent: (.host.active,);
            }
            CSS,
            /** @lang text */
            <<<'CSS'
            .outside{parent:(.outside,)}.host.active{parent:(.host.active,)}
            CSS,
        ],
        'media-content' => [
            <<<'SCSS'
            @use "sass:meta";
            @mixin frame { @media screen { @content; } }
            .host { @include frame { .child { parent: meta.inspect(&); color: red; } } }
            SCSS,
            /** @lang text */
            <<<'CSS'
            @media screen {
              .host .child {
                parent: (.host .child,);
                color: red;
              }
            }
            CSS,
            /** @lang text */
            <<<'CSS'
            @media screen{.host .child{parent:(.host .child,);color:#f00}}
            CSS,
        ],
        'supports-include' => [
            <<<'SCSS'
            @use "sass:meta";
            @mixin nested { .child { parent: meta.inspect(&); color: red; } }
            @supports (display: grid) { .host { @include nested; } }
            SCSS,
            /** @lang text */
            <<<'CSS'
            @supports (display: grid) {
              .host .child {
                parent: (.host .child,);
                color: red;
              }
            }
            CSS,
            /** @lang text */
            <<<'CSS'
            @supports (display:grid){.host .child{parent:(.host .child,);color:#f00}}
            CSS,
        ],
        'extend-prescan' => [
            <<<'SCSS'
            @use "sass:meta";
            %shared { color: red; }
            .host { .child { @extend %shared; parent: meta.inspect(&); } }
            SCSS,
            /** @lang text */
            <<<'CSS'
            .host .child {
              color: red;
            }
            
            .host .child {
              parent: (.host .child,);
            }
            CSS,
            /** @lang text */
            <<<'CSS'
            .host .child{color:#f00}.host .child{parent:(.host .child,)}
            CSS,
        ],
        'nested-property' => [
            <<<'SCSS'
            @use "sass:meta";
            .host { border: { color: red; width: 1px; } parent: meta.inspect(&); }
            SCSS,
            /** @lang text */
            <<<'CSS'
            .host {
              border-color: red;
              border-width: 1px;
              parent: (.host,);
            }
            CSS,
            /** @lang text */
            <<<'CSS'
            .host{border-color:#f00;border-width:1px;parent:(.host,)}
            CSS,
        ],
        'unicode-selector-and-user-variable' => [
            <<<'SCSS'
            @use "sass:meta";
            $__parent_selector: ".fake";
            .привет, [data-x="a,b"] { parent: meta.inspect(&); stored: $__parent_selector; }
            SCSS,
            /** @lang text */
            <<<'CSS'
            @charset "UTF-8";
            .привет, [data-x="a,b"] {
              parent: .привет, [data-x="a, b"];
              stored: ".fake";
            }
            CSS,
            /** @lang text */
            <<<'CSS'
            @charset "UTF-8";
            .привет,[data-x="a,b"]{parent:.привет,[data-x="a, b"];stored:".fake"}
            CSS,
        ],
        'root-parent-null' => [
            <<<'SCSS'
            @use "sass:meta";
            @function current() { @return &; }
            $root: current();
            .host { root: meta.type-of($root); parent: meta.inspect(current()); }
            SCSS,
            /** @lang text */
            <<<'CSS'
            .host {
              root: null;
              parent: (.host,);
            }
            CSS,
            /** @lang text */
            <<<'CSS'
            .host{root:null;parent:(.host,)}
            CSS,
        ],
        'at-root-include-content' => [
            <<<'SCSS'
            @use "sass:meta";
            @mixin emit { parent: meta.inspect(&); @content; }
            .host { @at-root (without: rule) { .outside { @include emit { content: meta.inspect(&); } } } }
            SCSS,
            /** @lang text */
            <<<'CSS'
            .outside {
              parent: (.outside,);
              content: (.outside,);
            }
            CSS,
            /** @lang text */
            <<<'CSS'
            .outside{parent:(.outside,);content:(.outside,)}
            CSS,
        ],
    ])->with([
        'expanded'   => Style::EXPANDED,
        'compressed' => Style::COMPRESSED,
    ]);
});
