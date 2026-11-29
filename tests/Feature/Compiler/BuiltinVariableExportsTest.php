<?php

declare(strict_types=1);

use Bugo\SCSS\Compiler;
use Bugo\SCSS\CompilerOptions;
use Bugo\SCSS\Exceptions\CannotModifyBuiltInVariableException;
use Bugo\SCSS\Exceptions\ModuleResolutionException;
use Bugo\SCSS\Exceptions\UndefinedSymbolException;
use Bugo\SCSS\Style;
use Tests\Support\MemoryLoader;

describe('Builtin variable exports', function () {
    it('exports builtin variables through existing module bindings', function (
        string $source,
        array $files,
        Style $style,
        ?string $error,
        string $expected,
    ) {
        $compiler = new Compiler(new CompilerOptions(style: $style), loader: new MemoryLoader(
            $files,
            '/',
        ));

        if ($error !== null) {
            expect(fn() => $compiler->compileString($source))->toThrow($error, $expected);
            expect($compiler->compileString('.recovered { value: 2; }'))
                ->toEqualCss(
                    $style === Style::EXPANDED ? ".recovered {\n  value: 2;\n}" : '.recovered{value:2}',
                );

            return;
        }

        expect($compiler->compileString($source))->toEqualCss($expected);
        expect($compiler->compileString($source))->toEqualCss($expected);
    })->with([
        'builtin-vars-read-expanded' => [
            '@use "bridge"; .a { value: bridge.$pi; epsilon: bridge.$epsilon; e: bridge.$e; }',
            ['/bridge.scss' => '@forward "sass:math";', '/user.scss' => '$pi: 3.141592653589793;', '/left.scss' => '@forward "bridge";', '/right.scss' => '@forward "bridge";'],
            Style::EXPANDED,
            null,
            <<<'RESULT'
            .a {
              value: 3.1415926536;
              epsilon: 0;
              e: 2.7182818285;
            }
            RESULT,
        ],
        'builtin-vars-all-variables-expanded' => [
            '@use "sass:meta"; @use "sass:map"; @use "sass:list"; @use "bridge"; $v: meta.module-variables("bridge"); .a { count: list.length(map.keys($v)); pi: map.get($v, "pi"); safe: map.get($v, "max-safe-integer"); }',
            ['/bridge.scss' => '@forward "sass:math";', '/user.scss' => '$pi: 3.141592653589793;', '/left.scss' => '@forward "bridge";', '/right.scss' => '@forward "bridge";'],
            Style::EXPANDED,
            null,
            <<<'RESULT'
            .a {
              count: 7;
              pi: 3.1415926536;
              safe: 9007199254740991;
            }
            RESULT,
        ],
        'builtin-vars-named-and-forwarded-expanded' => [
            '@use "sass:meta"; @use "sass:map"; @use "sass:math" as m; @use "bridge" as b; .a { same: map.get(meta.module-variables("b"), "pi") == m.$pi; value: b.$pi == m.$pi; }',
            ['/bridge.scss' => '@forward "sass:math";', '/user.scss' => '$pi: 3.141592653589793;', '/left.scss' => '@forward "bridge";', '/right.scss' => '@forward "bridge";'],
            Style::EXPANDED,
            null,
            <<<'RESULT'
            .a {
              same: true;
              value: true;
            }
            RESULT,
        ],
        'builtin-vars-prefixed-show-expanded' => [
            '@use "bridge" as b; .a { value: b.$x-pi; }',
            ['/bridge.scss' => '@forward "sass:math" as x-* show $x-pi;', '/user.scss' => '$pi: 3.141592653589793;', '/left.scss' => '@forward "bridge";', '/right.scss' => '@forward "bridge";'],
            Style::EXPANDED,
            null,
            <<<'RESULT'
            .a {
              value: 3.1415926536;
            }
            RESULT,
        ],
        'builtin-vars-prefixed-hide-expanded' => [
            '@use "sass:meta"; @use "sass:map"; @use "sass:list"; @use "bridge" as b; $v: meta.module-variables("b"); .a { count: list.length(map.keys($v)); pi: map.has-key($v, "x-pi"); e: map.get($v, "x-e"); }',
            ['/bridge.scss' => '@forward "sass:math" as x-* hide $x-pi, $x-epsilon;', '/user.scss' => '$pi: 3.141592653589793;', '/left.scss' => '@forward "bridge";', '/right.scss' => '@forward "bridge";'],
            Style::EXPANDED,
            null,
            <<<'RESULT'
            .a {
              count: 5;
              pi: false;
              e: 2.7182818285;
            }
            RESULT,
        ],
        'builtin-vars-transitive-expanded' => [
            '@use "outer" as b; .a { value: b.$x-y-pi; }',
            ['/bridge.scss' => '@forward "sass:math" as y-* show $y-pi;', '/user.scss' => '$pi: 3.141592653589793;', '/left.scss' => '@forward "bridge";', '/right.scss' => '@forward "bridge";', '/outer.scss' => '@forward "bridge" as x-* show $x-y-pi;'],
            Style::EXPANDED,
            null,
            <<<'RESULT'
            .a {
              value: 3.1415926536;
            }
            RESULT,
        ],
        'builtin-vars-normalized-expanded' => [
            '@use "bridge" as b; .a { value: b.$x_max_safe_integer; }',
            ['/bridge.scss' => '@forward "sass:math" as x-* show $x_max_safe_integer;', '/user.scss' => '$pi: 3.141592653589793;', '/left.scss' => '@forward "bridge";', '/right.scss' => '@forward "bridge";'],
            Style::EXPANDED,
            null,
            <<<'RESULT'
            .a {
              value: 9007199254740991;
            }
            RESULT,
        ],
        'builtin-vars-filtered-away-expanded' => [
            '@use "bridge"; .a { value: bridge.$pi; }',
            ['/bridge.scss' => '@forward "sass:math" hide $pi;', '/user.scss' => '$pi: 3.141592653589793;', '/left.scss' => '@forward "bridge";', '/right.scss' => '@forward "bridge";'],
            Style::EXPANDED,
            UndefinedSymbolException::class,
            'Undefined variable $pi in module \'bridge\'.',
        ],
        'builtin-vars-diamond-expanded' => [
            '@use "combined" as b; .a { value: b.$pi; }',
            ['/bridge.scss' => '@forward "sass:math";', '/user.scss' => '$pi: 3.141592653589793;', '/left.scss' => '@forward "bridge";', '/right.scss' => '@forward "bridge";', '/combined.scss' => '@forward "left"; @forward "right";'],
            Style::EXPANDED,
            null,
            <<<'RESULT'
            .a {
              value: 3.1415926536;
            }
            RESULT,
        ],
        'builtin-vars-repeated-direct-expanded' => [
            '@use "combined" as b; .a { value: b.$pi; }',
            ['/bridge.scss' => '@forward "sass:math";', '/user.scss' => '$pi: 3.141592653589793;', '/left.scss' => '@forward "bridge";', '/right.scss' => '@forward "bridge";', '/combined.scss' => '@forward "sass:math"; @forward "sass:math";'],
            Style::EXPANDED,
            null,
            <<<'RESULT'
            .a {
              value: 3.1415926536;
            }
            RESULT,
        ],
        'builtin-vars-direct-and-transitive-expanded' => [
            '@use "combined" as b; .a { value: b.$pi; }',
            ['/bridge.scss' => '@forward "sass:math";', '/user.scss' => '$pi: 3.141592653589793;', '/left.scss' => '@forward "bridge";', '/right.scss' => '@forward "bridge";', '/combined.scss' => '@forward "sass:math"; @forward "bridge";'],
            Style::EXPANDED,
            null,
            <<<'RESULT'
            .a {
              value: 3.1415926536;
            }
            RESULT,
        ],
        'builtin-vars-named-before-forward-expanded' => [
            '@use "combined" as b; .a { value: b.$pi; }',
            ['/bridge.scss' => '@forward "sass:math";', '/user.scss' => '$pi: 3.141592653589793;', '/left.scss' => '@forward "bridge";', '/right.scss' => '@forward "bridge";', '/combined.scss' => '@use "sass:math" as m; @forward "sass:math";'],
            Style::EXPANDED,
            null,
            <<<'RESULT'
            .a {
              value: 3.1415926536;
            }
            RESULT,
        ],
        'builtin-vars-root-bare-hidden-expanded' => [
            '@forward "sass:math"; .a { value: $pi; }',
            ['/bridge.scss' => '@forward "sass:math";', '/user.scss' => '$pi: 3.141592653589793;', '/left.scss' => '@forward "bridge";', '/right.scss' => '@forward "bridge";'],
            Style::EXPANDED,
            UndefinedSymbolException::class,
            'Undefined variable: $pi',
        ],
        'builtin-vars-unused-root-expanded' => [
            '@forward "sass:math"; .a { value: 1; }',
            ['/bridge.scss' => '@forward "sass:math";', '/user.scss' => '$pi: 3.141592653589793;', '/left.scss' => '@forward "bridge";', '/right.scss' => '@forward "bridge";'],
            Style::EXPANDED,
            null,
            <<<'RESULT'
            .a {
              value: 1;
            }
            RESULT,
        ],
        'builtin-vars-conflict-math-user-expanded' => [
            '@forward "sass:math" show $pi; @forward "user" show $pi; .a { value: 1; }',
            ['/bridge.scss' => '@forward "sass:math";', '/user.scss' => '$pi: 3.141592653589793;', '/left.scss' => '@forward "bridge";', '/right.scss' => '@forward "bridge";'],
            Style::EXPANDED,
            ModuleResolutionException::class,
            'Two forwarded modules both define a variable named $pi.',
        ],
        'builtin-vars-shadow-conflict-math-user-expanded' => [
            '@use "combined";',
            ['/bridge.scss' => '@forward "sass:math";', '/user.scss' => '$pi: 3.141592653589793;', '/left.scss' => '@forward "bridge";', '/right.scss' => '@forward "bridge";', '/combined.scss' => '$pi: 1; @forward "sass:math" show $pi; @forward "user" show $pi; '],
            Style::EXPANDED,
            ModuleResolutionException::class,
            'Two forwarded modules both define a variable named $pi.',
        ],
        'builtin-vars-prefix-conflict-math-user-expanded' => [
            '@use "combined";',
            ['/bridge.scss' => '@forward "sass:math";', '/user.scss' => '$pi: 3.141592653589793;', '/left.scss' => '@forward "bridge";', '/right.scss' => '@forward "bridge";', '/combined.scss' => '@forward "sass:math" as x-* show $x-pi; @forward "user" as x-* show $x-pi; '],
            Style::EXPANDED,
            ModuleResolutionException::class,
            'Two forwarded modules both define a variable named $x-pi.',
        ],
        'builtin-vars-conflict-user-math-expanded' => [
            '@forward "user" show $pi; @forward "sass:math" show $pi; .a { value: 1; }',
            ['/bridge.scss' => '@forward "sass:math";', '/user.scss' => '$pi: 3.141592653589793;', '/left.scss' => '@forward "bridge";', '/right.scss' => '@forward "bridge";'],
            Style::EXPANDED,
            ModuleResolutionException::class,
            'Two forwarded modules both define a variable named $pi.',
        ],
        'builtin-vars-shadow-conflict-user-math-expanded' => [
            '@use "combined";',
            ['/bridge.scss' => '@forward "sass:math";', '/user.scss' => '$pi: 3.141592653589793;', '/left.scss' => '@forward "bridge";', '/right.scss' => '@forward "bridge";', '/combined.scss' => '$pi: 1; @forward "user" show $pi; @forward "sass:math" show $pi; '],
            Style::EXPANDED,
            ModuleResolutionException::class,
            'Two forwarded modules both define a variable named $pi.',
        ],
        'builtin-vars-prefix-conflict-user-math-expanded' => [
            '@use "combined";',
            ['/bridge.scss' => '@forward "sass:math";', '/user.scss' => '$pi: 3.141592653589793;', '/left.scss' => '@forward "bridge";', '/right.scss' => '@forward "bridge";', '/combined.scss' => '@forward "user" as x-* show $x-pi; @forward "sass:math" as x-* show $x-pi; '],
            Style::EXPANDED,
            ModuleResolutionException::class,
            'Two forwarded modules both define a variable named $x-pi.',
        ],
        'builtin-vars-different-namespaces-expanded' => [
            '@use "combined" as b; .a { value: b.$pi; fn: b.pi(); @include b.pi(); }',
            ['/bridge.scss' => '@forward "sass:math";', '/user.scss' => '$pi: 3.141592653589793;', '/left.scss' => '@forward "bridge";', '/right.scss' => '@forward "bridge";', '/combined.scss' => '@forward "sass:math" show $pi; @forward "callables";', '/callables.scss' => '@function pi() { @return 1; } @mixin pi() { mixin: 2; }'],
            Style::EXPANDED,
            null,
            <<<'RESULT'
            .a {
              value: 3.1415926536;
              fn: 1;
              mixin: 2;
            }
            RESULT,
        ],
        'builtin-vars-hidden-conflict-expanded' => [
            '@use "combined" as b; .a { value: b.$pi; }',
            ['/bridge.scss' => '@forward "sass:math";', '/user.scss' => '$pi: 3.141592653589793;', '/left.scss' => '@forward "bridge";', '/right.scss' => '@forward "bridge";', '/combined.scss' => '@forward "sass:math" show $pi; @forward "user" hide $pi;'],
            Style::EXPANDED,
            null,
            <<<'RESULT'
            .a {
              value: 3.1415926536;
            }
            RESULT,
        ],
        'builtin-vars-local-shadow-expanded' => [
            '@use "bridge" as b; .a { value: b.$pi; }',
            ['/bridge.scss' => '@forward "sass:math"; $pi: 2;', '/user.scss' => '$pi: 3.141592653589793;', '/left.scss' => '@forward "bridge";', '/right.scss' => '@forward "bridge";'],
            Style::EXPANDED,
            null,
            <<<'RESULT'
            .a {
              value: 2;
            }
            RESULT,
        ],
        'builtin-vars-write-namespace-expanded' => [
            '@use "bridge" as b; b.$pi: 2;',
            ['/bridge.scss' => '@forward "sass:math";', '/user.scss' => '$pi: 3.141592653589793;', '/left.scss' => '@forward "bridge";', '/right.scss' => '@forward "bridge";'],
            Style::EXPANDED,
            CannotModifyBuiltInVariableException::class,
            'Cannot modify built-in variable.',
        ],
        'builtin-vars-write-before-expression-expanded' => [
            '@use "bridge" as b; b.$pi: $missing;',
            ['/bridge.scss' => '@forward "sass:math";', '/user.scss' => '$pi: 3.141592653589793;', '/left.scss' => '@forward "bridge";', '/right.scss' => '@forward "bridge";'],
            Style::EXPANDED,
            UndefinedSymbolException::class,
            'Undefined variable: $missing',
        ],
        'builtin-vars-write-prefixed-transitive-expanded' => [
            '@use "outer" as b; b.$x-y-pi: $missing;',
            ['/bridge.scss' => '@forward "sass:math" as y-*;', '/user.scss' => '$pi: 3.141592653589793;', '/left.scss' => '@forward "bridge";', '/right.scss' => '@forward "bridge";', '/outer.scss' => '@forward "bridge" as x-*;'],
            Style::EXPANDED,
            UndefinedSymbolException::class,
            'Undefined variable: $missing',
        ],
        'builtin-vars-write-default-expanded' => [
            '@use "bridge" as b; b.$pi: 2 !default;',
            ['/bridge.scss' => '@forward "sass:math";', '/user.scss' => '$pi: 3.141592653589793;', '/left.scss' => '@forward "bridge";', '/right.scss' => '@forward "bridge";'],
            Style::EXPANDED,
            null,
            '',
        ],
        'builtin-vars-star-forward-read-expanded' => [
            '@use "bridge" as *; .a { value: $pi; }',
            ['/bridge.scss' => '@forward "sass:math";', '/user.scss' => '$pi: 3.141592653589793;', '/left.scss' => '@forward "bridge";', '/right.scss' => '@forward "bridge";'],
            Style::EXPANDED,
            null,
            <<<'RESULT'
            .a {
              value: 3.1415926536;
            }
            RESULT,
        ],
        'builtin-vars-star-global-default-expanded' => [
            '@use "bridge" as *; $pi: 2 !global !default; .a { value: $pi; }',
            ['/bridge.scss' => '@forward "sass:math";', '/user.scss' => '$pi: 3.141592653589793;', '/left.scss' => '@forward "bridge";', '/right.scss' => '@forward "bridge";'],
            Style::EXPANDED,
            null,
            <<<'RESULT'
            .a {
              value: 3.1415926536;
            }
            RESULT,
        ],
        'builtin-vars-legacy-import-expanded' => [
            '@import "bridge"; .a { value: $pi; }',
            ['/bridge.scss' => '@forward "sass:math";', '/user.scss' => '$pi: 3.141592653589793;', '/left.scss' => '@forward "bridge";', '/right.scss' => '@forward "bridge";'],
            Style::EXPANDED,
            null,
            <<<'RESULT'
            .a {
              value: 3.1415926536;
            }
            RESULT,
        ],
        'builtin-vars-legacy-caller-value-expanded' => [
            '$pi: 2; .a { @import "bridge"; value: $pi; }',
            ['/bridge.scss' => '@forward "sass:math";', '/user.scss' => '$pi: 3.141592653589793;', '/left.scss' => '@forward "bridge";', '/right.scss' => '@forward "bridge";'],
            Style::EXPANDED,
            null,
            <<<'RESULT'
            .a {
              value: 2;
            }
            RESULT,
        ],
        'builtin-vars-legacy-caller-null-expanded' => [
            '$pi: null; .a { @import "bridge"; value: $pi; fallback: 1; }',
            ['/bridge.scss' => '@forward "sass:math";', '/user.scss' => '$pi: 3.141592653589793;', '/left.scss' => '@forward "bridge";', '/right.scss' => '@forward "bridge";'],
            Style::EXPANDED,
            null,
            <<<'RESULT'
            .a {
              fallback: 1;
            }
            RESULT,
        ],
        'builtin-vars-legacy-caller-false-expanded' => [
            '$pi: false; .a { @import "bridge"; value: $pi; fallback: 1; }',
            ['/bridge.scss' => '@forward "sass:math";', '/user.scss' => '$pi: 3.141592653589793;', '/left.scss' => '@forward "bridge";', '/right.scss' => '@forward "bridge";'],
            Style::EXPANDED,
            null,
            <<<'RESULT'
            .a {
              value: false;
              fallback: 1;
            }
            RESULT,
        ],
        'builtin-vars-legacy-caller-0-expanded' => [
            '$pi: 0; .a { @import "bridge"; value: $pi; fallback: 1; }',
            ['/bridge.scss' => '@forward "sass:math";', '/user.scss' => '$pi: 3.141592653589793;', '/left.scss' => '@forward "bridge";', '/right.scss' => '@forward "bridge";'],
            Style::EXPANDED,
            null,
            <<<'RESULT'
            .a {
              value: 0;
              fallback: 1;
            }
            RESULT,
        ],
        'builtin-vars-forward-config-expanded' => [
            '@forward "sass:math" with ($pi: 2);',
            ['/bridge.scss' => '@forward "sass:math";', '/user.scss' => '$pi: 3.141592653589793;', '/left.scss' => '@forward "bridge";', '/right.scss' => '@forward "bridge";'],
            Style::EXPANDED,
            ModuleResolutionException::class,
            'Built-in module \'sass:math\' can\'t be configured.',
        ],
        'builtin-vars-forward-config-expression-expanded' => [
            '@forward "sass:math" with ($pi: $missing);',
            ['/bridge.scss' => '@forward "sass:math";', '/user.scss' => '$pi: 3.141592653589793;', '/left.scss' => '@forward "bridge";', '/right.scss' => '@forward "bridge";'],
            Style::EXPANDED,
            UndefinedSymbolException::class,
            'Undefined variable: $missing',
        ],
        'builtin-vars-load-css-config-expanded' => [
            '@use "sass:meta"; @include meta.load-css("sass:math", $with: (pi: 2));',
            ['/bridge.scss' => '@forward "sass:math";', '/user.scss' => '$pi: 3.141592653589793;', '/left.scss' => '@forward "bridge";', '/right.scss' => '@forward "bridge";'],
            Style::EXPANDED,
            ModuleResolutionException::class,
            'Built-in module \'sass:math\' can\'t be configured.',
        ],
        'builtin-vars-empty-module-expanded' => [
            '@use "sass:meta"; @use "sass:list"; @use "sass:map"; @use "bridge"; .a { count: list.length(map.keys(meta.module-variables("bridge"))); }',
            ['/bridge.scss' => '@forward "sass:list";', '/user.scss' => '$pi: 3.141592653589793;', '/left.scss' => '@forward "bridge";', '/right.scss' => '@forward "bridge";'],
            Style::EXPANDED,
            null,
            <<<'RESULT'
            .a {
              count: 0;
            }
            RESULT,
        ],
        'builtin-vars-root-legacy-forward-expanded' => [
            '$caller: 1; @import "combined"; .a { value: $pi; }',
            ['/bridge.scss' => '@forward "sass:math";', '/user.scss' => '$pi: 3.141592653589793;', '/left.scss' => '@forward "bridge";', '/right.scss' => '@forward "bridge";', '/combined.scss' => '@forward "sass:math";'],
            Style::EXPANDED,
            null,
            <<<'RESULT'
            .a {
              value: 3.1415926536;
            }
            RESULT,
        ],
        'builtin-vars-read-compressed' => [
            '@use "bridge"; .a { value: bridge.$pi; epsilon: bridge.$epsilon; e: bridge.$e; }',
            ['/bridge.scss' => '@forward "sass:math";', '/user.scss' => '$pi: 3.141592653589793;', '/left.scss' => '@forward "bridge";', '/right.scss' => '@forward "bridge";'],
            Style::COMPRESSED,
            null,
            '.a{value:3.1415926536;epsilon:0;e:2.7182818285}',
        ],
        'builtin-vars-all-variables-compressed' => [
            '@use "sass:meta"; @use "sass:map"; @use "sass:list"; @use "bridge"; $v: meta.module-variables("bridge"); .a { count: list.length(map.keys($v)); pi: map.get($v, "pi"); safe: map.get($v, "max-safe-integer"); }',
            ['/bridge.scss' => '@forward "sass:math";', '/user.scss' => '$pi: 3.141592653589793;', '/left.scss' => '@forward "bridge";', '/right.scss' => '@forward "bridge";'],
            Style::COMPRESSED,
            null,
            '.a{count:7;pi:3.1415926536;safe:9007199254740991}',
        ],
        'builtin-vars-named-and-forwarded-compressed' => [
            '@use "sass:meta"; @use "sass:map"; @use "sass:math" as m; @use "bridge" as b; .a { same: map.get(meta.module-variables("b"), "pi") == m.$pi; value: b.$pi == m.$pi; }',
            ['/bridge.scss' => '@forward "sass:math";', '/user.scss' => '$pi: 3.141592653589793;', '/left.scss' => '@forward "bridge";', '/right.scss' => '@forward "bridge";'],
            Style::COMPRESSED,
            null,
            '.a{same:true;value:true}',
        ],
        'builtin-vars-prefixed-show-compressed' => [
            '@use "bridge" as b; .a { value: b.$x-pi; }',
            ['/bridge.scss' => '@forward "sass:math" as x-* show $x-pi;', '/user.scss' => '$pi: 3.141592653589793;', '/left.scss' => '@forward "bridge";', '/right.scss' => '@forward "bridge";'],
            Style::COMPRESSED,
            null,
            '.a{value:3.1415926536}',
        ],
        'builtin-vars-prefixed-hide-compressed' => [
            '@use "sass:meta"; @use "sass:map"; @use "sass:list"; @use "bridge" as b; $v: meta.module-variables("b"); .a { count: list.length(map.keys($v)); pi: map.has-key($v, "x-pi"); e: map.get($v, "x-e"); }',
            ['/bridge.scss' => '@forward "sass:math" as x-* hide $x-pi, $x-epsilon;', '/user.scss' => '$pi: 3.141592653589793;', '/left.scss' => '@forward "bridge";', '/right.scss' => '@forward "bridge";'],
            Style::COMPRESSED,
            null,
            '.a{count:5;pi:false;e:2.7182818285}',
        ],
        'builtin-vars-transitive-compressed' => [
            '@use "outer" as b; .a { value: b.$x-y-pi; }',
            ['/bridge.scss' => '@forward "sass:math" as y-* show $y-pi;', '/user.scss' => '$pi: 3.141592653589793;', '/left.scss' => '@forward "bridge";', '/right.scss' => '@forward "bridge";', '/outer.scss' => '@forward "bridge" as x-* show $x-y-pi;'],
            Style::COMPRESSED,
            null,
            '.a{value:3.1415926536}',
        ],
        'builtin-vars-normalized-compressed' => [
            '@use "bridge" as b; .a { value: b.$x_max_safe_integer; }',
            ['/bridge.scss' => '@forward "sass:math" as x-* show $x_max_safe_integer;', '/user.scss' => '$pi: 3.141592653589793;', '/left.scss' => '@forward "bridge";', '/right.scss' => '@forward "bridge";'],
            Style::COMPRESSED,
            null,
            '.a{value:9007199254740991}',
        ],
        'builtin-vars-filtered-away-compressed' => [
            '@use "bridge"; .a { value: bridge.$pi; }',
            ['/bridge.scss' => '@forward "sass:math" hide $pi;', '/user.scss' => '$pi: 3.141592653589793;', '/left.scss' => '@forward "bridge";', '/right.scss' => '@forward "bridge";'],
            Style::COMPRESSED,
            UndefinedSymbolException::class,
            'Undefined variable $pi in module \'bridge\'.',
        ],
        'builtin-vars-diamond-compressed' => [
            '@use "combined" as b; .a { value: b.$pi; }',
            ['/bridge.scss' => '@forward "sass:math";', '/user.scss' => '$pi: 3.141592653589793;', '/left.scss' => '@forward "bridge";', '/right.scss' => '@forward "bridge";', '/combined.scss' => '@forward "left"; @forward "right";'],
            Style::COMPRESSED,
            null,
            '.a{value:3.1415926536}',
        ],
        'builtin-vars-repeated-direct-compressed' => [
            '@use "combined" as b; .a { value: b.$pi; }',
            ['/bridge.scss' => '@forward "sass:math";', '/user.scss' => '$pi: 3.141592653589793;', '/left.scss' => '@forward "bridge";', '/right.scss' => '@forward "bridge";', '/combined.scss' => '@forward "sass:math"; @forward "sass:math";'],
            Style::COMPRESSED,
            null,
            '.a{value:3.1415926536}',
        ],
        'builtin-vars-direct-and-transitive-compressed' => [
            '@use "combined" as b; .a { value: b.$pi; }',
            ['/bridge.scss' => '@forward "sass:math";', '/user.scss' => '$pi: 3.141592653589793;', '/left.scss' => '@forward "bridge";', '/right.scss' => '@forward "bridge";', '/combined.scss' => '@forward "sass:math"; @forward "bridge";'],
            Style::COMPRESSED,
            null,
            '.a{value:3.1415926536}',
        ],
        'builtin-vars-named-before-forward-compressed' => [
            '@use "combined" as b; .a { value: b.$pi; }',
            ['/bridge.scss' => '@forward "sass:math";', '/user.scss' => '$pi: 3.141592653589793;', '/left.scss' => '@forward "bridge";', '/right.scss' => '@forward "bridge";', '/combined.scss' => '@use "sass:math" as m; @forward "sass:math";'],
            Style::COMPRESSED,
            null,
            '.a{value:3.1415926536}',
        ],
        'builtin-vars-root-bare-hidden-compressed' => [
            '@forward "sass:math"; .a { value: $pi; }',
            ['/bridge.scss' => '@forward "sass:math";', '/user.scss' => '$pi: 3.141592653589793;', '/left.scss' => '@forward "bridge";', '/right.scss' => '@forward "bridge";'],
            Style::COMPRESSED,
            UndefinedSymbolException::class,
            'Undefined variable: $pi',
        ],
        'builtin-vars-unused-root-compressed' => [
            '@forward "sass:math"; .a { value: 1; }',
            ['/bridge.scss' => '@forward "sass:math";', '/user.scss' => '$pi: 3.141592653589793;', '/left.scss' => '@forward "bridge";', '/right.scss' => '@forward "bridge";'],
            Style::COMPRESSED,
            null,
            '.a{value:1}',
        ],
        'builtin-vars-conflict-math-user-compressed' => [
            '@forward "sass:math" show $pi; @forward "user" show $pi; .a { value: 1; }',
            ['/bridge.scss' => '@forward "sass:math";', '/user.scss' => '$pi: 3.141592653589793;', '/left.scss' => '@forward "bridge";', '/right.scss' => '@forward "bridge";'],
            Style::COMPRESSED,
            ModuleResolutionException::class,
            'Two forwarded modules both define a variable named $pi.',
        ],
        'builtin-vars-shadow-conflict-math-user-compressed' => [
            '@use "combined";',
            ['/bridge.scss' => '@forward "sass:math";', '/user.scss' => '$pi: 3.141592653589793;', '/left.scss' => '@forward "bridge";', '/right.scss' => '@forward "bridge";', '/combined.scss' => '$pi: 1; @forward "sass:math" show $pi; @forward "user" show $pi; '],
            Style::COMPRESSED,
            ModuleResolutionException::class,
            'Two forwarded modules both define a variable named $pi.',
        ],
        'builtin-vars-prefix-conflict-math-user-compressed' => [
            '@use "combined";',
            ['/bridge.scss' => '@forward "sass:math";', '/user.scss' => '$pi: 3.141592653589793;', '/left.scss' => '@forward "bridge";', '/right.scss' => '@forward "bridge";', '/combined.scss' => '@forward "sass:math" as x-* show $x-pi; @forward "user" as x-* show $x-pi; '],
            Style::COMPRESSED,
            ModuleResolutionException::class,
            'Two forwarded modules both define a variable named $x-pi.',
        ],
        'builtin-vars-conflict-user-math-compressed' => [
            '@forward "user" show $pi; @forward "sass:math" show $pi; .a { value: 1; }',
            ['/bridge.scss' => '@forward "sass:math";', '/user.scss' => '$pi: 3.141592653589793;', '/left.scss' => '@forward "bridge";', '/right.scss' => '@forward "bridge";'],
            Style::COMPRESSED,
            ModuleResolutionException::class,
            'Two forwarded modules both define a variable named $pi.',
        ],
        'builtin-vars-shadow-conflict-user-math-compressed' => [
            '@use "combined";',
            ['/bridge.scss' => '@forward "sass:math";', '/user.scss' => '$pi: 3.141592653589793;', '/left.scss' => '@forward "bridge";', '/right.scss' => '@forward "bridge";', '/combined.scss' => '$pi: 1; @forward "user" show $pi; @forward "sass:math" show $pi; '],
            Style::COMPRESSED,
            ModuleResolutionException::class,
            'Two forwarded modules both define a variable named $pi.',
        ],
        'builtin-vars-prefix-conflict-user-math-compressed' => [
            '@use "combined";',
            ['/bridge.scss' => '@forward "sass:math";', '/user.scss' => '$pi: 3.141592653589793;', '/left.scss' => '@forward "bridge";', '/right.scss' => '@forward "bridge";', '/combined.scss' => '@forward "user" as x-* show $x-pi; @forward "sass:math" as x-* show $x-pi; '],
            Style::COMPRESSED,
            ModuleResolutionException::class,
            'Two forwarded modules both define a variable named $x-pi.',
        ],
        'builtin-vars-different-namespaces-compressed' => [
            '@use "combined" as b; .a { value: b.$pi; fn: b.pi(); @include b.pi(); }',
            ['/bridge.scss' => '@forward "sass:math";', '/user.scss' => '$pi: 3.141592653589793;', '/left.scss' => '@forward "bridge";', '/right.scss' => '@forward "bridge";', '/combined.scss' => '@forward "sass:math" show $pi; @forward "callables";', '/callables.scss' => '@function pi() { @return 1; } @mixin pi() { mixin: 2; }'],
            Style::COMPRESSED,
            null,
            '.a{value:3.1415926536;fn:1;mixin:2}',
        ],
        'builtin-vars-hidden-conflict-compressed' => [
            '@use "combined" as b; .a { value: b.$pi; }',
            ['/bridge.scss' => '@forward "sass:math";', '/user.scss' => '$pi: 3.141592653589793;', '/left.scss' => '@forward "bridge";', '/right.scss' => '@forward "bridge";', '/combined.scss' => '@forward "sass:math" show $pi; @forward "user" hide $pi;'],
            Style::COMPRESSED,
            null,
            '.a{value:3.1415926536}',
        ],
        'builtin-vars-local-shadow-compressed' => [
            '@use "bridge" as b; .a { value: b.$pi; }',
            ['/bridge.scss' => '@forward "sass:math"; $pi: 2;', '/user.scss' => '$pi: 3.141592653589793;', '/left.scss' => '@forward "bridge";', '/right.scss' => '@forward "bridge";'],
            Style::COMPRESSED,
            null,
            '.a{value:2}',
        ],
        'builtin-vars-write-namespace-compressed' => [
            '@use "bridge" as b; b.$pi: 2;',
            ['/bridge.scss' => '@forward "sass:math";', '/user.scss' => '$pi: 3.141592653589793;', '/left.scss' => '@forward "bridge";', '/right.scss' => '@forward "bridge";'],
            Style::COMPRESSED,
            CannotModifyBuiltInVariableException::class,
            'Cannot modify built-in variable.',
        ],
        'builtin-vars-write-before-expression-compressed' => [
            '@use "bridge" as b; b.$pi: $missing;',
            ['/bridge.scss' => '@forward "sass:math";', '/user.scss' => '$pi: 3.141592653589793;', '/left.scss' => '@forward "bridge";', '/right.scss' => '@forward "bridge";'],
            Style::COMPRESSED,
            UndefinedSymbolException::class,
            'Undefined variable: $missing',
        ],
        'builtin-vars-write-prefixed-transitive-compressed' => [
            '@use "outer" as b; b.$x-y-pi: $missing;',
            ['/bridge.scss' => '@forward "sass:math" as y-*;', '/user.scss' => '$pi: 3.141592653589793;', '/left.scss' => '@forward "bridge";', '/right.scss' => '@forward "bridge";', '/outer.scss' => '@forward "bridge" as x-*;'],
            Style::COMPRESSED,
            UndefinedSymbolException::class,
            'Undefined variable: $missing',
        ],
        'builtin-vars-write-default-compressed' => [
            '@use "bridge" as b; b.$pi: 2 !default;',
            ['/bridge.scss' => '@forward "sass:math";', '/user.scss' => '$pi: 3.141592653589793;', '/left.scss' => '@forward "bridge";', '/right.scss' => '@forward "bridge";'],
            Style::COMPRESSED,
            null,
            '',
        ],
        'builtin-vars-star-forward-read-compressed' => [
            '@use "bridge" as *; .a { value: $pi; }',
            ['/bridge.scss' => '@forward "sass:math";', '/user.scss' => '$pi: 3.141592653589793;', '/left.scss' => '@forward "bridge";', '/right.scss' => '@forward "bridge";'],
            Style::COMPRESSED,
            null,
            '.a{value:3.1415926536}',
        ],
        'builtin-vars-star-global-default-compressed' => [
            '@use "bridge" as *; $pi: 2 !global !default; .a { value: $pi; }',
            ['/bridge.scss' => '@forward "sass:math";', '/user.scss' => '$pi: 3.141592653589793;', '/left.scss' => '@forward "bridge";', '/right.scss' => '@forward "bridge";'],
            Style::COMPRESSED,
            null,
            '.a{value:3.1415926536}',
        ],
        'builtin-vars-legacy-import-compressed' => [
            '@import "bridge"; .a { value: $pi; }',
            ['/bridge.scss' => '@forward "sass:math";', '/user.scss' => '$pi: 3.141592653589793;', '/left.scss' => '@forward "bridge";', '/right.scss' => '@forward "bridge";'],
            Style::COMPRESSED,
            null,
            '.a{value:3.1415926536}',
        ],
        'builtin-vars-legacy-caller-value-compressed' => [
            '$pi: 2; .a { @import "bridge"; value: $pi; }',
            ['/bridge.scss' => '@forward "sass:math";', '/user.scss' => '$pi: 3.141592653589793;', '/left.scss' => '@forward "bridge";', '/right.scss' => '@forward "bridge";'],
            Style::COMPRESSED,
            null,
            '.a{value:2}',
        ],
        'builtin-vars-legacy-caller-null-compressed' => [
            '$pi: null; .a { @import "bridge"; value: $pi; fallback: 1; }',
            ['/bridge.scss' => '@forward "sass:math";', '/user.scss' => '$pi: 3.141592653589793;', '/left.scss' => '@forward "bridge";', '/right.scss' => '@forward "bridge";'],
            Style::COMPRESSED,
            null,
            '.a{fallback:1}',
        ],
        'builtin-vars-legacy-caller-false-compressed' => [
            '$pi: false; .a { @import "bridge"; value: $pi; fallback: 1; }',
            ['/bridge.scss' => '@forward "sass:math";', '/user.scss' => '$pi: 3.141592653589793;', '/left.scss' => '@forward "bridge";', '/right.scss' => '@forward "bridge";'],
            Style::COMPRESSED,
            null,
            '.a{value:false;fallback:1}',
        ],
        'builtin-vars-legacy-caller-0-compressed' => [
            '$pi: 0; .a { @import "bridge"; value: $pi; fallback: 1; }',
            ['/bridge.scss' => '@forward "sass:math";', '/user.scss' => '$pi: 3.141592653589793;', '/left.scss' => '@forward "bridge";', '/right.scss' => '@forward "bridge";'],
            Style::COMPRESSED,
            null,
            '.a{value:0;fallback:1}',
        ],
        'builtin-vars-forward-config-compressed' => [
            '@forward "sass:math" with ($pi: 2);',
            ['/bridge.scss' => '@forward "sass:math";', '/user.scss' => '$pi: 3.141592653589793;', '/left.scss' => '@forward "bridge";', '/right.scss' => '@forward "bridge";'],
            Style::COMPRESSED,
            ModuleResolutionException::class,
            'Built-in module \'sass:math\' can\'t be configured.',
        ],
        'builtin-vars-forward-config-expression-compressed' => [
            '@forward "sass:math" with ($pi: $missing);',
            ['/bridge.scss' => '@forward "sass:math";', '/user.scss' => '$pi: 3.141592653589793;', '/left.scss' => '@forward "bridge";', '/right.scss' => '@forward "bridge";'],
            Style::COMPRESSED,
            UndefinedSymbolException::class,
            'Undefined variable: $missing',
        ],
        'builtin-vars-load-css-config-compressed' => [
            '@use "sass:meta"; @include meta.load-css("sass:math", $with: (pi: 2));',
            ['/bridge.scss' => '@forward "sass:math";', '/user.scss' => '$pi: 3.141592653589793;', '/left.scss' => '@forward "bridge";', '/right.scss' => '@forward "bridge";'],
            Style::COMPRESSED,
            ModuleResolutionException::class,
            'Built-in module \'sass:math\' can\'t be configured.',
        ],
        'builtin-vars-empty-module-compressed' => [
            '@use "sass:meta"; @use "sass:list"; @use "sass:map"; @use "bridge"; .a { count: list.length(map.keys(meta.module-variables("bridge"))); }',
            ['/bridge.scss' => '@forward "sass:list";', '/user.scss' => '$pi: 3.141592653589793;', '/left.scss' => '@forward "bridge";', '/right.scss' => '@forward "bridge";'],
            Style::COMPRESSED,
            null,
            '.a{count:0}',
        ],
        'builtin-vars-root-legacy-forward-compressed' => [
            '$caller: 1; @import "combined"; .a { value: $pi; }',
            ['/bridge.scss' => '@forward "sass:math";', '/user.scss' => '$pi: 3.141592653589793;', '/left.scss' => '@forward "bridge";', '/right.scss' => '@forward "bridge";', '/combined.scss' => '@forward "sass:math";'],
            Style::COMPRESSED,
            null,
            '.a{value:3.1415926536}',
        ],
    ]);
});
