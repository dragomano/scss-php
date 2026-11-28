<?php

declare(strict_types=1);

use Bugo\SCSS\Compiler;
use Bugo\SCSS\CompilerOptions;
use Bugo\SCSS\Style;
use Tests\Support\MemoryLoader;

describe('Saved mixin content queries', function () {
    it(
        'uses the saved definition and scans its raw content bodies without execution',
        function (
            string $source,
            array $files,
            string $expanded,
            string $compressed,
            Style $style,
        ) {
            $compiler = new Compiler(new CompilerOptions(
                style: $style,
            ), loader: new MemoryLoader(
                $files,
                '/',
            ));

            expect($compiler->compileString($source))->toEqualCss(
                $style === Style::EXPANDED ? $expanded : $compressed,
            );
        },
    )->with([
        'locked-yes-to-no' => [
            <<<'SCSS'
            @use "sass:meta"; @mixin wrap { @content; } $saved: meta.get-mixin("wrap"); @mixin wrap {} .audit { saved: meta.accepts-content($saved); current: meta.accepts-content(meta.get-mixin("wrap")); @include meta.apply($saved) { content: yes; } }
            SCSS,
            [],
            /** @lang text */
            <<<'CSS'
            .audit {
              saved: true;
              current: false;
              content: yes;
            }
            CSS,
            /** @lang text */
            <<<'CSS'
            .audit{saved:true;current:false;content:yes}
            CSS,
        ],
        'locked-no-to-yes' => [
            <<<'SCSS'
            @use "sass:meta"; @mixin wrap {} $saved: meta.get-mixin("wrap"); @mixin wrap { @content; } .audit { saved: meta.accepts-content($saved); current: meta.accepts-content(meta.get-mixin("wrap")); @include meta.apply($saved); }
            SCSS,
            [],
            /** @lang text */
            <<<'CSS'
            .audit {
              saved: false;
              current: true;
            }
            CSS,
            /** @lang text */
            <<<'CSS'
            .audit{saved:false;current:true}
            CSS,
        ],
        'locked-module-export' => [
            <<<'SCSS'
            @use "sass:meta"; @use "helpers"; $saved: map-get(meta.module-mixins("helpers"), "wrap"); .audit { accepts: meta.accepts-content($saved); @include meta.apply($saved) { content: yes; } }
            SCSS,
            ['/helpers.scss' => '@mixin wrap { @content; }'],
            /** @lang text */
            <<<'CSS'
            .audit {
              accepts: true;
              content: yes;
            }
            CSS,
            /** @lang text */
            <<<'CSS'
            .audit{accepts:true;content:yes}
            CSS,
        ],
        'locked-caller-shadow' => [
            <<<'SCSS'
            @use "sass:meta"; @mixin wrap { @content; } $saved: meta.get-mixin("wrap"); @mixin wrap {} @mixin inspect-it { answer: meta.accepts-content($saved); } .audit { @include inspect-it; }
            SCSS,
            [],
            /** @lang text */
            <<<'CSS'
            .audit {
              answer: true;
            }
            CSS,
            /** @lang text */
            <<<'CSS'
            .audit{answer:true}
            CSS,
        ],
        'nested-include-content' => [
            <<<'SCSS'
            @use "sass:meta"; @mixin receiver { @content; } @mixin wrap { @include receiver { @content; } } .audit { accepts: meta.accepts-content(meta.get-mixin("wrap")); @include wrap { content: yes; } }
            SCSS,
            [],
            /** @lang text */
            <<<'CSS'
            .audit {
              accepts: true;
              content: yes;
            }
            CSS,
            /** @lang text */
            <<<'CSS'
            .audit{accepts:true;content:yes}
            CSS,
        ],
        'nested-include-using' => [
            <<<'SCSS'
            @use "sass:meta"; @mixin receiver { @content(7); } @mixin wrap { @include receiver using ($x) { @content($x); } } .audit { accepts: meta.accepts-content(meta.get-mixin("wrap")); @include wrap using ($x) { content: $x; } }
            SCSS,
            [],
            /** @lang text */
            <<<'CSS'
            .audit {
              accepts: true;
              content: 7;
            }
            CSS,
            /** @lang text */
            <<<'CSS'
            .audit{accepts:true;content:7}
            CSS,
        ],
        'nested-content-arguments-only' => [
            <<<'SCSS'
            @use "sass:meta"; @function content() { @return 1; } @mixin receiver($x) {} @mixin wrap { @include receiver(content()); } .audit { accepts: meta.accepts-content(meta.get-mixin("wrap")); }
            SCSS,
            [],
            /** @lang text */
            <<<'CSS'
            .audit {
              accepts: false;
            }
            CSS,
            /** @lang text */
            <<<'CSS'
            .audit{accepts:false}
            CSS,
        ],
        'nested-include-no-content' => [
            <<<'SCSS'
            @use "sass:meta"; @mixin receiver { @content; } @mixin wrap { @include receiver {} } .audit { accepts: meta.accepts-content(meta.get-mixin("wrap")); }
            SCSS,
            [],
            /** @lang text */
            <<<'CSS'
            .audit {
              accepts: false;
            }
            CSS,
            /** @lang text */
            <<<'CSS'
            .audit{accepts:false}
            CSS,
        ],
        'nested-dead-include' => [
            <<<'SCSS'
            @use "sass:meta"; @mixin receiver { @content; } @mixin wrap { @if false { @include receiver { @content; } } } .audit { accepts: meta.accepts-content(meta.get-mixin("wrap")); }
            SCSS,
            [],
            /** @lang text */
            <<<'CSS'
            .audit {
              accepts: true;
            }
            CSS,
            /** @lang text */
            <<<'CSS'
            .audit{accepts:true}
            CSS,
        ],
        'nested-content-fallback' => [
            <<<'SCSS'
            @use "sass:meta"; @mixin receiver {} @mixin wrap { @include receiver { @content; } } .audit { accepts: meta.accepts-content(meta.get-mixin("wrap")); }
            SCSS,
            [],
            /** @lang text */
            <<<'CSS'
            .audit {
              accepts: true;
            }
            CSS,
            /** @lang text */
            <<<'CSS'
            .audit{accepts:true}
            CSS,
        ],
        'nested-loops-include' => [
            <<<'SCSS'
            @use "sass:meta"; @mixin receiver { @content; } @mixin wrap { @each $x in () { @for $y from 1 through 0 { @include receiver { @content; } } } } .audit { accepts: meta.accepts-content(meta.get-mixin("wrap")); }
            SCSS,
            [],
            /** @lang text */
            <<<'CSS'
            .audit {
              accepts: true;
            }
            CSS,
            /** @lang text */
            <<<'CSS'
            .audit{accepts:true}
            CSS,
        ],
        'nested-dead-while' => [
            <<<'SCSS'
            @use "sass:meta"; @mixin receiver { @content; } @mixin wrap { @while false { @include receiver { @content; } } } .audit { accepts: meta.accepts-content(meta.get-mixin("wrap")); }
            SCSS,
            [],
            /** @lang text */
            <<<'CSS'
            .audit {
              accepts: true;
            }
            CSS,
            /** @lang text */
            <<<'CSS'
            .audit{accepts:true}
            CSS,
        ],
        'nested-supports-include' => [
            <<<'SCSS'
            @use "sass:meta"; @mixin receiver { @content; } @mixin wrap { @supports (display: grid) { @include receiver { @content; } } } .audit { accepts: meta.accepts-content(meta.get-mixin("wrap")); }
            SCSS,
            [],
            /** @lang text */
            <<<'CSS'
            .audit {
              accepts: true;
            }
            CSS,
            /** @lang text */
            <<<'CSS'
            .audit{accepts:true}
            CSS,
        ],
        'nested-at-root-include' => [
            <<<'SCSS'
            @use "sass:meta"; @mixin receiver { @content; } @mixin wrap { @at-root { @include receiver { @content; } } } .audit { accepts: meta.accepts-content(meta.get-mixin("wrap")); }
            SCSS,
            [],
            /** @lang text */
            <<<'CSS'
            .audit {
              accepts: true;
            }
            CSS,
            /** @lang text */
            <<<'CSS'
            .audit{accepts:true}
            CSS,
        ],
        'nested-else-include' => [
            <<<'SCSS'
            @use "sass:meta"; @mixin receiver { @content; } @mixin wrap { @if true {} @else { @include receiver { @content; } } } .audit { accepts: meta.accepts-content(meta.get-mixin("wrap")); }
            SCSS,
            [],
            /** @lang text */
            <<<'CSS'
            .audit {
              accepts: true;
            }
            CSS,
            /** @lang text */
            <<<'CSS'
            .audit{accepts:true}
            CSS,
        ],
        'nested-elseif-include' => [
            <<<'SCSS'
            @use "sass:meta"; @mixin receiver { @content; } @mixin wrap { @if false {} @else if false { @include receiver { @content; } } } .audit { accepts: meta.accepts-content(meta.get-mixin("wrap")); }
            SCSS,
            [],
            /** @lang text */
            <<<'CSS'
            .audit {
              accepts: true;
            }
            CSS,
            /** @lang text */
            <<<'CSS'
            .audit{accepts:true}
            CSS,
        ],
        'locked-content-default-no-eval' => [
            <<<'SCSS'
            @use "sass:meta"; $calls: 0; @function tick() { $calls: $calls + 1 !global; @return true; } @mixin wrap($x: tick()) { @if tick() { @content; } } .audit { accepts: meta.accepts-content(meta.get-mixin("wrap")); calls: $calls; }
            SCSS,
            [],
            /** @lang text */
            <<<'CSS'
            .audit {
              accepts: true;
              calls: 0;
            }
            CSS,
            /** @lang text */
            <<<'CSS'
            .audit{accepts:true;calls:0}
            CSS,
        ],
    ])->with([
        'expanded'   => Style::EXPANDED,
        'compressed' => Style::COMPRESSED,
    ]);
});
