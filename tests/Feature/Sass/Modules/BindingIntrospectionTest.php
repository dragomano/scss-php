<?php

declare(strict_types=1);

use Bugo\SCSS\Compiler;
use Bugo\SCSS\CompilerOptions;
use Bugo\SCSS\Style;
use Tests\Support\MemoryLoader;

describe('Binding introspection workflows', function () {
    it('preserves reference bindings and lexical state across introspection', function (
        string $source,
        string $expanded,
        string $compressed,
        array $files,
        Style $style,
    ) {
        $compiler = new Compiler(new CompilerOptions(style: $style), loader: new MemoryLoader(
            $files,
            '/',
        ));

        expect($compiler->compileString($source))->toEqualCss(
            $style === Style::EXPANDED ? $expanded : $compressed,
        );
    })->with([
        'locked-function-live-default' => [
            <<<'SCSS'
            @use "sass:meta"; @use "sass:map"; @use "sass:list";
            $seed: 1;
            @function saved($x: $seed) { @return $x; }
            $old: meta.get-function("saved");
            @function saved($x: $seed) { @return $x + 10; }
            $seed: 4;
            .audit { old: meta.call($old); new: meta.call(meta.get-function("saved")); }
            SCSS,
            /** @lang text */
            <<<'CSS'
            .audit {
              old: 4;
              new: 14;
            }
            CSS,
            /** @lang text */
            <<<'CSS'
            .audit{old:4;new:14}
            CSS,
            [],
        ],
        'content-exists-nested-mask' => [
            <<<'SCSS'
            @use "sass:meta"; @use "sass:map"; @use "sass:list";
            @mixin inner { inner: meta.content-exists(); }
            @mixin outer { before: meta.content-exists(); @include inner; after: meta.content-exists(); @content; }
            .audit { @include outer { caller: yes; } }
            SCSS,
            /** @lang text */
            <<<'CSS'
            .audit {
              before: true;
              inner: false;
              after: true;
              caller: yes;
            }
            CSS,
            /** @lang text */
            <<<'CSS'
            .audit{before:true;inner:false;after:true;caller:yes}
            CSS,
            [],
        ],
        'content-using-caller-scope' => [
            <<<'SCSS'
            @use "sass:meta"; @use "sass:map"; @use "sass:list";
            $value: caller;
            @mixin shell { $value: definition; @content(argument); }
            .audit { @include shell using ($parameter) { captured: $value; parameter: $parameter; } after: $value; }
            SCSS,
            /** @lang text */
            <<<'CSS'
            .audit {
              captured: caller;
              parameter: argument;
              after: caller;
            }
            CSS,
            /** @lang text */
            <<<'CSS'
            .audit{captured:caller;parameter:argument;after:caller}
            CSS,
            [],
        ],
        'builtin-function-alias-and-exports' => [
            <<<'SCSS'
            @use "sass:meta"; @use "sass:map"; @use "sass:list";
            @use "sass:math" as one; @use "sass:math" as two;
            $direct: meta.get-function("is_unitless", $module: "one");
            $export: map.get(meta.module-functions("two"), "is-unitless");
            .audit { equal: $direct == $export; result: meta.call($export, 1); exists: meta.function-exists("is_unitless", "two"); }
            SCSS,
            /** @lang text */
            <<<'CSS'
            .audit {
              equal: true;
              result: true;
              exists: true;
            }
            CSS,
            /** @lang text */
            <<<'CSS'
            .audit{equal:true;result:true;exists:true}
            CSS,
            [],
        ],
        'user-export-shared-bindings' => [
            <<<'SCSS'
            @use "sass:meta"; @use "sass:map"; @use "sass:list";
            @use "helpers" as one; @use "helpers" as two;
            $f: map.get(meta.module-functions("one"), "read");
            $m: map.get(meta.module-mixins("one"), "wrap");
            .audit { function: $f == meta.get-function("read", $module: "two"); mixin: $m == meta.get-mixin("wrap", $module: "two"); content: meta.accepts-content($m); }
            SCSS,
            /** @lang text */
            <<<'CSS'
            .audit {
              function: true;
              mixin: true;
              content: true;
            }
            CSS,
            /** @lang text */
            <<<'CSS'
            .audit{function:true;mixin:true;content:true}
            CSS,
            ['/_helpers.scss' => '$size: 1; $nothing: null; $_private: secret;
@function read($x: $size) { @return $x; }
@function _hidden() { @return secret; }
@mixin wrap { @content; }
@mixin _hidden { value: secret; }
@mixin update($next) { $size: $next !global; }
'],
        ],
        'user-export-snapshot-values' => [
            <<<'SCSS'
            @use "sass:meta"; @use "sass:map"; @use "sass:list";
            @use "helpers";
            $before: meta.module-variables("helpers");
            $saved: map.get(meta.module-functions("helpers"), "read");
            .audit { @include helpers.update(9); before: map.get($before, "size"); after: map.get(meta.module-variables("helpers"), "size"); call: meta.call($saved); }
            SCSS,
            /** @lang text */
            <<<'CSS'
            .audit {
              before: 1;
              after: 9;
              call: 9;
            }
            CSS,
            /** @lang text */
            <<<'CSS'
            .audit{before:1;after:9;call:9}
            CSS,
            ['/_helpers.scss' => '$size: 1; $nothing: null; $_private: secret;
@function read($x: $size) { @return $x; }
@function _hidden() { @return secret; }
@mixin wrap { @content; }
@mixin _hidden { value: secret; }
@mixin update($next) { $size: $next !global; }
'],
        ],
        'forward-export-binding-identity' => [
            <<<'SCSS'
            @use "sass:meta"; @use "sass:map"; @use "sass:list";
            @use "helpers"; @use "facade";
            .audit { function: meta.get-function("read", $module: "helpers") == map.get(meta.module-functions("facade"), "ui-read"); mixin: meta.get-mixin("wrap", $module: "helpers") == map.get(meta.module-mixins("facade"), "ui-wrap"); }
            SCSS,
            /** @lang text */
            <<<'CSS'
            .audit {
              function: true;
              mixin: true;
            }
            CSS,
            /** @lang text */
            <<<'CSS'
            .audit{function:true;mixin:true}
            CSS,
            ['/_helpers.scss' => '$size: 1; $nothing: null; $_private: secret;
@function read($x: $size) { @return $x; }
@function _hidden() { @return secret; }
@mixin wrap { @content; }
@mixin _hidden { value: secret; }
@mixin update($next) { $size: $next !global; }
', '/_facade.scss' => '@forward "helpers" as ui-* show ui-read, ui-wrap;'],
        ],
        'module-reference-extension' => [
            <<<'SCSS'
            @use "sass:meta"; @use "sass:map"; @use "sass:list";
            @use "helpers";
            $module: meta.get-module("helpers");
            .audit { type: meta.type-of($module); result: meta.call(meta.get-function("read", $module: $module)); }
            SCSS,
            /** @lang text */
            <<<'CSS'
            .audit {
              type: module;
              result: 1;
            }
            CSS,
            /** @lang text */
            <<<'CSS'
            .audit{type:module;result:1}
            CSS,
            ['/_helpers.scss' => '$size: 1; $nothing: null; $_private: secret;
@function read($x: $size) { @return $x; }
@function _hidden() { @return secret; }
@mixin wrap { @content; }
@mixin _hidden { value: secret; }
@mixin update($next) { $size: $next !global; }
'],
        ],
        'same-builtin-module-reference-identity' => [
            <<<'SCSS'
            @use "sass:meta"; @use "sass:map"; @use "sass:list";
            @use "sass:math" as one; @use "sass:math" as two;
            .audit { value: meta.get-module("one") == meta.get-module("two"); }
            SCSS,
            /** @lang text */
            <<<'CSS'
            .audit {
              value: true;
            }
            CSS,
            /** @lang text */
            <<<'CSS'
            .audit{value:true}
            CSS,
            [],
        ],
        'variable-exists-multiline' => [
            <<<'SCSS'
            @use "sass:meta"; @use "sass:map"; @use "sass:list";
            $global: null;
            @mixin shell {
              $local: null;
              local: meta.variable-exists("local");
              global: meta.global-variable-exists("local");
              root: meta.global-variable-exists("global");
            }
            .audit { @include shell; after: meta.variable-exists("local"); }
            SCSS,
            /** @lang text */
            <<<'CSS'
            .audit {
              local: true;
              global: false;
              root: true;
              after: false;
            }
            CSS,
            /** @lang text */
            <<<'CSS'
            .audit{local:true;global:false;root:true;after:false}
            CSS,
            [],
        ],
    ])->with([
        'expanded' => [Style::EXPANDED],
        'compressed' => [Style::COMPRESSED],
    ]);
});
