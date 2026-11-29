<?php

declare(strict_types=1);

use Bugo\SCSS\Compiler;
use Tests\Support\MemoryLoader;

describe('Sass reference identity', function () {
    it('finds function and mixin references in maps and lists', function () {
        $source = <<<'SCSS'
        @use "sass:meta";
        @use "sass:map";
        @use "sass:list";
        @function callback() { @return 1; }
        @mixin button() { color: red; }
        $function: meta.get-function("callback");
        $mixin: meta.get-mixin("button");
        $functions: ($function: function-value);
        $mixins: ($mixin: mixin-value);
        .references {
          function-key: map.has-key($functions, meta.get-function("callback"));
          function-value: map.get($functions, $function);
          function-index: list.index(($function,), meta.get-function("callback"));
          mixin-key: map.has-key($mixins, meta.get-mixin("button"));
          mixin-value: map.get($mixins, $mixin);
          mixin-index: list.index(($mixin,), meta.get-mixin("button"));
          nested-key: map.has-key((nested: $functions), nested, $function);
          removed-count: list.length(map.keys(map.remove($functions, $function)));
          updated: map.get(map.merge($functions, ($function: updated)), $function);
          updated-count: list.length(map.keys(map.merge($functions, ($function: updated))));
        }
        SCSS;

        $expected = /** @lang text */ <<<'CSS'
        .references {
          function-key: true;
          function-value: function-value;
          function-index: 1;
          mixin-key: true;
          mixin-value: mixin-value;
          mixin-index: 1;
          nested-key: true;
          removed-count: 0;
          updated: updated;
          updated-count: 1;
        }
        CSS;

        expect((new Compiler())->compileString($source))->toEqualCss($expected);
    });

    it('distinguishes a builtin from a css reference with the same name', function () {
        $source = <<<'SCSS'
        @use "sass:meta";
        @use "sass:map";
        @use "sass:list";
        $sass: meta.get-function("round");
        $css: meta.get-function("round", $css: true);
        $values: ($sass: sass, $css: css);
        .references {
          equal: $sass == $css;
          different: $sass != $css;
          same-css: $css == meta.get-function("round", $css: true);
          sass-value: map.get($values, $sass);
          css-value: map.get($values, meta.get-function("round", $css: true));
          sass-index: list.index(($sass, $css), $sass);
          css-index: list.index(($sass, $css), meta.get-function("round", $css: true));
          count: list.length(map.keys($values));
          sass-call: meta.call($sass, 1.2);
          css-call: meta.call($css, 1.2);
        }
        SCSS;

        $expected = /** @lang text */ <<<'CSS'
        .references {
          equal: false;
          different: true;
          same-css: true;
          sass-value: sass;
          css-value: css;
          sass-index: 1;
          css-index: 2;
          count: 2;
          sass-call: 1;
          css-call: round(1.2);
        }
        CSS;

        expect((new Compiler())->compileString($source))->toEqualCss($expected);
    });

    it('keeps distinct locked definitions after the function is redefined', function () {
        $source = <<<'SCSS'
        @use "sass:meta";
        @use "sass:map";
        @use "sass:list";
        @function callback() { @return 1; }
        $original: meta.get-function("callback");
        @function callback() { @return 2; }
        $replacement: meta.get-function("callback");
        $values: ($original: original, $replacement: replacement);
        .references {
          equal: $original == $replacement;
          original: map.get($values, $original);
          replacement: map.get($values, $replacement);
          original-index: list.index(($original, $replacement), $original);
          replacement-index: list.index(($original, $replacement), $replacement);
          original-call: meta.call($original);
          replacement-call: meta.call($replacement);
        }
        SCSS;

        $expected = /** @lang text */ <<<'CSS'
        .references {
          equal: false;
          original: original;
          replacement: replacement;
          original-index: 1;
          replacement-index: 2;
          original-call: 1;
          replacement-call: 2;
        }
        CSS;

        expect((new Compiler())->compileString($source))->toEqualCss($expected);
    });

    it('compares references nested in list and map keys by binding identity', function () {
        $source = <<<'SCSS'
        @use "sass:meta";
        @use "sass:map";
        @use "sass:list";
        @function callback() { @return 1; }
        @mixin button() { color: red; }
        $function: meta.get-function("callback");
        $mixin: meta.get-mixin("button");
        $key: ($function, $mixin);
        $same: (meta.get-function("callback"), meta.get-mixin("button"));
        $map-key: (callback: $function);
        .references {
          list-key: map.get(($key: found), $same);
          list-index: list.index(($key,), $same);
          map-key: map.get(($map-key: found), (callback: meta.get-function("callback")));
          map-index: list.index(($map-key,), (callback: meta.get-function("callback")));
        }
        SCSS;

        $expected = /** @lang text */ <<<'CSS'
        .references {
          list-key: found;
          list-index: 1;
          map-key: found;
          map-index: 1;
        }
        CSS;

        expect((new Compiler())->compileString($source))->toEqualCss($expected);
    });

    it('resolves shared user bindings through different module namespaces', function () {
        $loader = new MemoryLoader([
            '/_helpers.scss' => '@function callback() { @return 1; } @mixin button() { color: red; }',
        ], '/');

        $source = <<<'SCSS'
        @use "sass:meta";
        @use "sass:map";
        @use "sass:list";
        @use "helpers" as one;
        @use "helpers" as two;
        $function: meta.get-function("callback", $module: "one");
        $mixin: meta.get-mixin("button", $module: "one");
        $module: meta.get-module("one");
        .references {
          function-value: map.get(($function: found), meta.get-function("callback", $module: "two"));
          mixin-value: map.get(($mixin: found), meta.get-mixin("button", $module: "two"));
          module-value: map.get(($module: found), meta.get-module("two"));
          module-index: list.index(($module,), meta.get-module("two"));
          builtin-module-value: map.get((meta.get-module("meta"): found), meta.get-module("meta"));
        }
        SCSS;

        $expected = /** @lang text */ <<<'CSS'
        .references {
          function-value: found;
          mixin-value: found;
          module-value: found;
          module-index: 1;
          builtin-module-value: found;
        }
        CSS;

        expect((new Compiler(loader: $loader))->compileString($source))->toEqualCss($expected);
    });

    it(
        'shares builtin identity across aliases normalized names and module function exports',
        function () {
            $source = <<<'SCSS'
            @use "sass:meta";
            @use "sass:math" as one;
            @use "sass:math" as two;
            @use "sass:map";
            @use "sass:list";
            $first: meta.get-function("is_unitless", $module: "one");
            $second: meta.get-function("is-unitless", $module: "two");
            $exported: map.get(meta.module-functions("two"), "is-unitless");
            .bindings {
              equal: $first == $second;
              exported: $first == $exported;
              key: map.get(($first: found), $second);
              index: list.index(($first,), $exported);
              replaced: map.get(map.merge(($first: old), ($second: new)), $exported);
              count: list.length(map.keys(map.merge(($first: old), ($second: new))));
              call: meta.call($first, 2);
              exported-call: meta.call($exported, 2px);
              inspect: meta.inspect($first);
            }
            SCSS;

            $expected = /** @lang text */ <<<'CSS'
            .bindings {
              equal: true;
              exported: true;
              key: found;
              index: 1;
              replaced: new;
              count: 1;
              call: true;
              exported-call: false;
              inspect: get-function("is-unitless");
            }
            CSS;

            expect((new Compiler())->compileString($source))->toEqualCss($expected);
        },
    );

    it('keeps global namespaced and literal css callable identities distinct', function () {
        $source = <<<'SCSS'
        @use "sass:meta";
        @use "sass:math" as math;
        @use "sass:map";
        @use "sass:list";
        $global: meta.get-function("round");
        $module: meta.get-function("round", $module: "math");
        $css: meta.get-function("round", $css: true);
        $values: ($global: global, $module: module, $css: css);
        .bindings {
          global-module: $global == $module;
          module-css: $module == $css;
          global-css: $global == $css;
          global: map.get($values, meta.get-function("round"));
          module: map.get($values, meta.get-function("round", $module: "math"));
          css: map.get($values, meta.get-function("round", $css: true));
          count: list.length(map.keys($values));
          global-normalized: meta.get-function("fade_in") == meta.get-function("fade-in");
          global-alias: meta.get-function("fade-in") == meta.get-function("opacify");
          css-spelling: meta.get-function("is_unitless", $css: true) == meta.get-function("is-unitless", $css: true);
        }
        SCSS;

        $expected = /** @lang text */ <<<'CSS'
        .bindings {
          global-module: false;
          module-css: false;
          global-css: false;
          global: global;
          module: module;
          css: css;
          count: 3;
          global-normalized: true;
          global-alias: false;
          css-spelling: false;
        }
        CSS;

        expect((new Compiler())->compileString($source))->toEqualCss($expected);
    });

    it(
        'resolves star-imported builtins without global aliases as module callables',
        function () {
            $source = <<<'SCSS'
            @use "sass:meta";
            @use "sass:math" as *;
            @use "sass:math" as math;
            $first: meta.get-function("div");
            $second: meta.get-function("div", $module: "math");
            .bindings {
              equal: $first == $second;
              call: meta.call($first, 10, 2);
              module-call: meta.call($second, 10, 2);
              exists: meta.function-exists("div");
            }
            SCSS;

            $expected = /** @lang text */ <<<'CSS'
            .bindings {
              equal: true;
              call: 5;
              module-call: 5;
              exists: true;
            }
            CSS;

            expect((new Compiler())->compileString($source))->toEqualCss($expected);
        },
    );

    it('prefers explicit star imports over legacy global builtins', function () {
        $source = <<<'SCSS'
        @use "sass:meta";
        @use "sass:math" as *;
        @use "sass:math" as math;
        $first: meta.get-function("round");
        $second: meta.get-function("round", $module: "math");
        .bindings {
          equal: $first == $second;
          call: meta.call($first, 1.2);
          module-call: meta.call($second, 1.2);
          direct-call: round(1.2);
          legacy-unitless: meta.get-function("unitless") == meta.get-function("is-unitless", $module: "math");
        }
        SCSS;

        $expected = /** @lang text */ <<<'CSS'
        .bindings {
          equal: true;
          call: 1;
          module-call: 1;
          direct-call: 1;
          legacy-unitless: false;
        }
        CSS;

        expect((new Compiler())->compileString($source))->toEqualCss($expected);
    });
});
