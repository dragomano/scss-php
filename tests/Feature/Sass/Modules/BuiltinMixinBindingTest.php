<?php

declare(strict_types=1);

use Bugo\SCSS\Compiler;
use Bugo\SCSS\CompilerOptions;
use Bugo\SCSS\Style;
use Tests\Support\MemoryLoader;

describe('Builtin mixin references', function () {
    it(
        'preserves intrinsic identity and executes saved references with ready arguments',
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
        'builtin-alias-get-apply' => [
            <<<'SCSS'
            @use "sass:meta"; @use "sass:map"; @use "sass:list"; @use "sass:meta" as tools; $a: tools.get-mixin("apply", $module:"tools"); .audit { accepts: tools.accepts-content($a); equal: $a == meta.get-mixin("apply", $module:"meta"); shown: meta.inspect($a); }
            SCSS,
            [],
            /** @lang text */
            <<<'CSS'
            .audit {
              accepts: true;
              equal: true;
              shown: get-mixin("apply");
            }
            CSS,
            /** @lang text */
            <<<'CSS'
            .audit{accepts:true;equal:true;shown:get-mixin("apply")}
            CSS,
        ],
        'builtin-alias-get-load' => [
            <<<'SCSS'
            @use "sass:meta"; @use "sass:map"; @use "sass:list"; @use "sass:meta" as tools; $a: tools.get-mixin("load_css", $module:"tools"); .audit { accepts: meta.accepts-content($a); equal: $a == meta.get-mixin("load-css", $module:"meta"); shown: meta.inspect($a); }
            SCSS,
            [],
            /** @lang text */
            <<<'CSS'
            .audit {
              accepts: false;
              equal: true;
              shown: get-mixin("load-css");
            }
            CSS,
            /** @lang text */
            <<<'CSS'
            .audit{accepts:false;equal:true;shown:get-mixin("load-css")}
            CSS,
        ],
        'builtin-alias-export-equality' => [
            <<<'SCSS'
            @use "sass:meta"; @use "sass:map"; @use "sass:list"; @use "sass:meta" as tools; $a: map.get(meta.module-mixins("tools"), "apply"); $b: meta.get-mixin("apply", $module:"meta"); .audit { equal: $a == $b; index: list.index(($a,), $b); value: map.get(($a: found), $b); accepts: meta.accepts-content($a); }
            SCSS,
            [],
            /** @lang text */
            <<<'CSS'
            .audit {
              equal: true;
              index: 1;
              value: found;
              accepts: true;
            }
            CSS,
            /** @lang text */
            <<<'CSS'
            .audit{equal:true;index:1;value:found;accepts:true}
            CSS,
        ],
        'builtin-apply-reference' => [
            <<<'SCSS'
            @use "sass:meta"; @use "sass:map"; @use "sass:list"; $apply: meta.get-mixin("apply", $module:"meta"); @mixin target($x) { value: $x; @content; } .audit { @include meta.apply($apply, meta.get-mixin("target"), 7) { content: yes; } }
            SCSS,
            [],
            /** @lang text */
            <<<'CSS'
            .audit {
              value: 7;
              content: yes;
            }
            CSS,
            /** @lang text */
            <<<'CSS'
            .audit{value:7;content:yes}
            CSS,
        ],
        'builtin-nested-apply-reference' => [
            <<<'SCSS'
            @use "sass:meta"; @use "sass:map"; @use "sass:list"; $apply: meta.get-mixin("apply", $module:"meta"); @mixin target($x) { value: $x; @content; } .audit { @include meta.apply($apply, $apply, meta.get-mixin("target"), 9) { content: yes; } }
            SCSS,
            [],
            /** @lang text */
            <<<'CSS'
            .audit {
              value: 9;
              content: yes;
            }
            CSS,
            /** @lang text */
            <<<'CSS'
            .audit{value:9;content:yes}
            CSS,
        ],
        'builtin-apply-alias-export' => [
            <<<'SCSS'
            @use "sass:meta"; @use "sass:map"; @use "sass:list"; @use "sass:meta" as tools; $apply: map.get(meta.module-mixins("tools"), "apply"); @mixin target { @content; } .audit { @include tools.apply($apply, meta.get-mixin("target")) { content: yes; } }
            SCSS,
            [],
            /** @lang text */
            <<<'CSS'
            .audit {
              content: yes;
            }
            CSS,
            /** @lang text */
            <<<'CSS'
            .audit{content:yes}
            CSS,
        ],
        'builtin-load-reference' => [
            <<<'SCSS'
            @use "sass:meta"; @use "sass:map"; @use "sass:list"; $load: meta.get-mixin("load-css", $module:"meta"); @include meta.apply($load, "theme");
            SCSS,
            ['/theme.scss' => '.theme { value: yes; }'],
            /** @lang text */
            <<<'CSS'
            .theme {
              value: yes;
            }
            CSS,
            /** @lang text */
            <<<'CSS'
            .theme{value:yes}
            CSS,
        ],
        'builtin-load-alias-export' => [
            <<<'SCSS'
            @use "sass:meta"; @use "sass:map"; @use "sass:list"; @use "sass:meta" as tools; $load: map.get(meta.module-mixins("tools"), "load-css"); .host { @include meta.apply($load, $url:"theme"); }
            SCSS,
            ['/theme.scss' => '.theme { value: yes; }'],
            /** @lang text */
            <<<'CSS'
            .host .theme {
              value: yes;
            }
            CSS,
            /** @lang text */
            <<<'CSS'
            .host .theme{value:yes}
            CSS,
        ],
        'builtin-load-reference-config' => [
            <<<'SCSS'
            @use "sass:meta"; @use "sass:map"; @use "sass:list"; $load: meta.get-mixin("load-css", $module:"meta"); @include meta.apply($load, "theme", $with:("value":7));
            SCSS,
            ['/theme.scss' => '$value: 1 !default; .theme { value: $value; }'],
            /** @lang text */
            <<<'CSS'
            .theme {
              value: 7;
            }
            CSS,
            /** @lang text */
            <<<'CSS'
            .theme{value:7}
            CSS,
        ],
        'builtin-load-underscore-direct' => [
            <<<'SCSS'
            @use "sass:meta"; @use "sass:map"; @use "sass:list"; @include meta.load_css("theme");
            SCSS,
            ['/theme.scss' => '.theme { value: yes; }'],
            /** @lang text */
            <<<'CSS'
            .theme {
              value: yes;
            }
            CSS,
            /** @lang text */
            <<<'CSS'
            .theme{value:yes}
            CSS,
        ],
        'builtin-ready-argument-once' => [
            <<<'SCSS'
            @use "sass:meta"; @use "sass:map"; @use "sass:list"; $calls:0; @function tick() { $calls:$calls + 1 !global; @return $calls; } $apply: meta.get-mixin("apply", $module:"meta"); @mixin target($x) { value:$x; calls:$calls; } .audit { @include meta.apply($apply, meta.get-mixin("target"), tick()); }
            SCSS,
            [],
            /** @lang text */
            <<<'CSS'
            .audit {
              value: 1;
              calls: 1;
            }
            CSS,
            /** @lang text */
            <<<'CSS'
            .audit{value:1;calls:1}
            CSS,
        ],
        'builtin-reference-kinds' => [
            <<<'SCSS'
            @use "sass:meta"; @use "sass:map"; @use "sass:list"; .audit { equal: meta.get-mixin("apply", $module:"meta") == meta.get-mixin("load-css", $module:"meta"); }
            SCSS,
            [],
            /** @lang text */
            <<<'CSS'
            .audit {
              equal: false;
            }
            CSS,
            /** @lang text */
            <<<'CSS'
            .audit{equal:false}
            CSS,
        ],
        'builtin-css-reference' => [
            <<<'SCSS'
            @use "sass:meta"; @use "sass:map"; @use "sass:list"; @use "theme"; $css: meta.get-mixin("css", $module:"meta"); @include meta.apply($css, "theme");
            SCSS,
            ['/theme.scss' => '.theme { value: yes; }'],
            /** @lang text */
            <<<'CSS'
            .theme {
              value: yes;
            }
            
            .theme {
              value: yes;
            }
            CSS,
            /** @lang text */
            <<<'CSS'
            .theme{value:yes}.theme{value:yes}
            CSS,
        ],
        'builtin-css-accepts' => [
            <<<'SCSS'
            @use "sass:meta"; @use "sass:map"; @use "sass:list"; .audit { value:meta.accepts-content(meta.get-mixin("css", $module:"meta")); }
            SCSS,
            [],
            /** @lang text */
            <<<'CSS'
            .audit {
              value: false;
            }
            CSS,
            /** @lang text */
            <<<'CSS'
            .audit{value:false}
            CSS,
        ],
        'builtin-apply-target-keyword' => [
            <<<'SCSS'
            @use "sass:meta"; $apply: meta.get-mixin("apply", $module:"meta"); @mixin target($x) { value:$x; } .audit { @include meta.apply($apply, meta.get-mixin("target"), $x:11); }
            SCSS,
            [],
            /** @lang text */
            <<<'CSS'
            .audit {
              value: 11;
            }
            CSS,
            /** @lang text */
            <<<'CSS'
            .audit{value:11}
            CSS,
        ],
    ])->with([
        'expanded'   => Style::EXPANDED,
        'compressed' => Style::COMPRESSED,
    ]);
});
