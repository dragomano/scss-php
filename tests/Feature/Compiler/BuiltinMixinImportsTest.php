<?php

declare(strict_types=1);

use Bugo\SCSS\Compiler;
use Bugo\SCSS\CompilerOptions;
use Bugo\SCSS\Exceptions\InvalidArgumentTypeException;
use Bugo\SCSS\Exceptions\UndefinedSymbolException;
use Bugo\SCSS\Style;
use Tests\Support\MemoryLoader;

describe('Builtin mixin imports', function () {
    it('imports builtin mixins with lexical bindings and captured closures', function (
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
        'mixin-imports-star-apply-expanded' => [
            '@use "sass:meta"; @use "sass:map"; @use "fw" as *; $paint: meta.get-mixin("paint"); .a { @include m-apply($paint, 4); }',
            ['/fw.scss' => '@forward "sass:meta" as m-* show m-apply, m-load-css; @mixin paint($x: 3) { value: $x; @content; }', '/outer.scss' => '@forward "fw" as out-* show out-m-apply, out-m-load-css, out-paint;', '/hidden.scss' => '@forward "fw" hide m-apply;', '/theme.scss' => '.theme { color: red; }', '/wrapper.scss' => '@use "fw" as *; $paint: get-mixin("paint"); @mixin wrap($x) { @include m-apply($paint, $x); }', '/direct.scss' => '@use "sass:meta" as *; @mixin paint($x) { value: $x; } $paint: get-mixin("paint"); @mixin wrap($x) { @include apply($paint, $x); }', '/plain.scss' => '$plain: 1;', '/uses-only.scss' => '@use "fw" as *;', '/pre.scss' => '@forward "fw" as pre-*;'],
            Style::EXPANDED,
            null,
            <<<'RESULT'
            .a {
              value: 4;
            }
            RESULT,
        ],
        'mixin-imports-star-named-expanded' => [
            '@use "sass:meta"; @use "sass:map"; @use "fw" as *; $paint: meta.get-mixin("paint"); .a { @include m_apply($mixin: $paint, $x: 5); }',
            ['/fw.scss' => '@forward "sass:meta" as m-* show m-apply, m-load-css; @mixin paint($x: 3) { value: $x; @content; }', '/outer.scss' => '@forward "fw" as out-* show out-m-apply, out-m-load-css, out-paint;', '/hidden.scss' => '@forward "fw" hide m-apply;', '/theme.scss' => '.theme { color: red; }', '/wrapper.scss' => '@use "fw" as *; $paint: get-mixin("paint"); @mixin wrap($x) { @include m-apply($paint, $x); }', '/direct.scss' => '@use "sass:meta" as *; @mixin paint($x) { value: $x; } $paint: get-mixin("paint"); @mixin wrap($x) { @include apply($paint, $x); }', '/plain.scss' => '$plain: 1;', '/uses-only.scss' => '@use "fw" as *;', '/pre.scss' => '@forward "fw" as pre-*;'],
            Style::EXPANDED,
            null,
            <<<'RESULT'
            .a {
              value: 5;
            }
            RESULT,
        ],
        'mixin-imports-star-spread-expanded' => [
            '@use "sass:meta"; @use "sass:map"; @use "fw" as *; $paint: meta.get-mixin("paint"); $args: ($paint, 6); .a { @include m-apply($args...); }',
            ['/fw.scss' => '@forward "sass:meta" as m-* show m-apply, m-load-css; @mixin paint($x: 3) { value: $x; @content; }', '/outer.scss' => '@forward "fw" as out-* show out-m-apply, out-m-load-css, out-paint;', '/hidden.scss' => '@forward "fw" hide m-apply;', '/theme.scss' => '.theme { color: red; }', '/wrapper.scss' => '@use "fw" as *; $paint: get-mixin("paint"); @mixin wrap($x) { @include m-apply($paint, $x); }', '/direct.scss' => '@use "sass:meta" as *; @mixin paint($x) { value: $x; } $paint: get-mixin("paint"); @mixin wrap($x) { @include apply($paint, $x); }', '/plain.scss' => '$plain: 1;', '/uses-only.scss' => '@use "fw" as *;', '/pre.scss' => '@forward "fw" as pre-*;'],
            Style::EXPANDED,
            null,
            <<<'RESULT'
            .a {
              value: 6;
            }
            RESULT,
        ],
        'mixin-imports-star-map-spread-expanded' => [
            '@use "sass:meta"; @use "sass:map"; @use "fw" as *; $paint: meta.get-mixin("paint"); $args: (mixin: $paint, x: 7); .a { @include m-apply($args...); }',
            ['/fw.scss' => '@forward "sass:meta" as m-* show m-apply, m-load-css; @mixin paint($x: 3) { value: $x; @content; }', '/outer.scss' => '@forward "fw" as out-* show out-m-apply, out-m-load-css, out-paint;', '/hidden.scss' => '@forward "fw" hide m-apply;', '/theme.scss' => '.theme { color: red; }', '/wrapper.scss' => '@use "fw" as *; $paint: get-mixin("paint"); @mixin wrap($x) { @include m-apply($paint, $x); }', '/direct.scss' => '@use "sass:meta" as *; @mixin paint($x) { value: $x; } $paint: get-mixin("paint"); @mixin wrap($x) { @include apply($paint, $x); }', '/plain.scss' => '$plain: 1;', '/uses-only.scss' => '@use "fw" as *;', '/pre.scss' => '@forward "fw" as pre-*;'],
            Style::EXPANDED,
            null,
            <<<'RESULT'
            .a {
              value: 7;
            }
            RESULT,
        ],
        'mixin-imports-star-content-expanded' => [
            '@use "sass:meta"; @use "sass:map"; @use "fw" as *; $paint: meta.get-mixin("paint"); .a { @include m-apply($paint, 8) { extra: 9; } }',
            ['/fw.scss' => '@forward "sass:meta" as m-* show m-apply, m-load-css; @mixin paint($x: 3) { value: $x; @content; }', '/outer.scss' => '@forward "fw" as out-* show out-m-apply, out-m-load-css, out-paint;', '/hidden.scss' => '@forward "fw" hide m-apply;', '/theme.scss' => '.theme { color: red; }', '/wrapper.scss' => '@use "fw" as *; $paint: get-mixin("paint"); @mixin wrap($x) { @include m-apply($paint, $x); }', '/direct.scss' => '@use "sass:meta" as *; @mixin paint($x) { value: $x; } $paint: get-mixin("paint"); @mixin wrap($x) { @include apply($paint, $x); }', '/plain.scss' => '$plain: 1;', '/uses-only.scss' => '@use "fw" as *;', '/pre.scss' => '@forward "fw" as pre-*;'],
            Style::EXPANDED,
            null,
            <<<'RESULT'
            .a {
              value: 8;
              extra: 9;
            }
            RESULT,
        ],
        'mixin-imports-star-saved-expanded' => [
            '@use "sass:meta"; @use "sass:map"; @use "fw" as *; $paint: meta.get-mixin("paint"); $apply: meta.get-mixin("m_apply"); .a { @include meta.apply($apply, $paint, 10); }',
            ['/fw.scss' => '@forward "sass:meta" as m-* show m-apply, m-load-css; @mixin paint($x: 3) { value: $x; @content; }', '/outer.scss' => '@forward "fw" as out-* show out-m-apply, out-m-load-css, out-paint;', '/hidden.scss' => '@forward "fw" hide m-apply;', '/theme.scss' => '.theme { color: red; }', '/wrapper.scss' => '@use "fw" as *; $paint: get-mixin("paint"); @mixin wrap($x) { @include m-apply($paint, $x); }', '/direct.scss' => '@use "sass:meta" as *; @mixin paint($x) { value: $x; } $paint: get-mixin("paint"); @mixin wrap($x) { @include apply($paint, $x); }', '/plain.scss' => '$plain: 1;', '/uses-only.scss' => '@use "fw" as *;', '/pre.scss' => '@forward "fw" as pre-*;'],
            Style::EXPANDED,
            null,
            <<<'RESULT'
            .a {
              value: 10;
            }
            RESULT,
        ],
        'mixin-imports-star-exists-expanded' => [
            '@use "sass:meta"; @use "sass:map"; @use "fw" as *; $paint: meta.get-mixin("paint"); .a { yes: meta.mixin-exists("m-apply"); no: meta.mixin-exists("missing"); }',
            ['/fw.scss' => '@forward "sass:meta" as m-* show m-apply, m-load-css; @mixin paint($x: 3) { value: $x; @content; }', '/outer.scss' => '@forward "fw" as out-* show out-m-apply, out-m-load-css, out-paint;', '/hidden.scss' => '@forward "fw" hide m-apply;', '/theme.scss' => '.theme { color: red; }', '/wrapper.scss' => '@use "fw" as *; $paint: get-mixin("paint"); @mixin wrap($x) { @include m-apply($paint, $x); }', '/direct.scss' => '@use "sass:meta" as *; @mixin paint($x) { value: $x; } $paint: get-mixin("paint"); @mixin wrap($x) { @include apply($paint, $x); }', '/plain.scss' => '$plain: 1;', '/uses-only.scss' => '@use "fw" as *;', '/pre.scss' => '@forward "fw" as pre-*;'],
            Style::EXPANDED,
            null,
            <<<'RESULT'
            .a {
              yes: true;
              no: false;
            }
            RESULT,
        ],
        'mixin-imports-star-load-css-expanded' => [
            '@use "sass:meta"; @use "sass:map"; @use "fw" as *; $paint: meta.get-mixin("paint"); @include m-load-css("theme");',
            ['/fw.scss' => '@forward "sass:meta" as m-* show m-apply, m-load-css; @mixin paint($x: 3) { value: $x; @content; }', '/outer.scss' => '@forward "fw" as out-* show out-m-apply, out-m-load-css, out-paint;', '/hidden.scss' => '@forward "fw" hide m-apply;', '/theme.scss' => '.theme { color: red; }', '/wrapper.scss' => '@use "fw" as *; $paint: get-mixin("paint"); @mixin wrap($x) { @include m-apply($paint, $x); }', '/direct.scss' => '@use "sass:meta" as *; @mixin paint($x) { value: $x; } $paint: get-mixin("paint"); @mixin wrap($x) { @include apply($paint, $x); }', '/plain.scss' => '$plain: 1;', '/uses-only.scss' => '@use "fw" as *;', '/pre.scss' => '@forward "fw" as pre-*;'],
            Style::EXPANDED,
            null,
            <<<'RESULT'
            .theme {
              color: red;
            }
            RESULT,
        ],
        'mixin-imports-star-saved-load-css-expanded' => [
            '@use "sass:meta"; @use "sass:map"; @use "fw" as *; $paint: meta.get-mixin("paint"); $load: meta.get-mixin("m-load-css"); @include meta.apply($load, "theme");',
            ['/fw.scss' => '@forward "sass:meta" as m-* show m-apply, m-load-css; @mixin paint($x: 3) { value: $x; @content; }', '/outer.scss' => '@forward "fw" as out-* show out-m-apply, out-m-load-css, out-paint;', '/hidden.scss' => '@forward "fw" hide m-apply;', '/theme.scss' => '.theme { color: red; }', '/wrapper.scss' => '@use "fw" as *; $paint: get-mixin("paint"); @mixin wrap($x) { @include m-apply($paint, $x); }', '/direct.scss' => '@use "sass:meta" as *; @mixin paint($x) { value: $x; } $paint: get-mixin("paint"); @mixin wrap($x) { @include apply($paint, $x); }', '/plain.scss' => '$plain: 1;', '/uses-only.scss' => '@use "fw" as *;', '/pre.scss' => '@forward "fw" as pre-*;'],
            Style::EXPANDED,
            null,
            <<<'RESULT'
            .theme {
              color: red;
            }
            RESULT,
        ],
        'mixin-imports-star-owned-priority-expanded' => [
            '@use "sass:meta"; @use "sass:map"; @use "fw" as *; $paint: meta.get-mixin("paint"); @mixin m-apply($x) { owned: $x; } .a { @include m-apply(11); }',
            ['/fw.scss' => '@forward "sass:meta" as m-* show m-apply, m-load-css; @mixin paint($x: 3) { value: $x; @content; }', '/outer.scss' => '@forward "fw" as out-* show out-m-apply, out-m-load-css, out-paint;', '/hidden.scss' => '@forward "fw" hide m-apply;', '/theme.scss' => '.theme { color: red; }', '/wrapper.scss' => '@use "fw" as *; $paint: get-mixin("paint"); @mixin wrap($x) { @include m-apply($paint, $x); }', '/direct.scss' => '@use "sass:meta" as *; @mixin paint($x) { value: $x; } $paint: get-mixin("paint"); @mixin wrap($x) { @include apply($paint, $x); }', '/plain.scss' => '$plain: 1;', '/uses-only.scss' => '@use "fw" as *;', '/pre.scss' => '@forward "fw" as pre-*;'],
            Style::EXPANDED,
            null,
            <<<'RESULT'
            .a {
              owned: 11;
            }
            RESULT,
        ],
        'mixin-imports-star-owned-get-expanded' => [
            '@use "sass:meta"; @use "sass:map"; @use "fw" as *; $paint: meta.get-mixin("paint"); @mixin m-apply($x) { owned: $x; } $apply: meta.get-mixin("m-apply"); .a { @include meta.apply($apply, 12); }',
            ['/fw.scss' => '@forward "sass:meta" as m-* show m-apply, m-load-css; @mixin paint($x: 3) { value: $x; @content; }', '/outer.scss' => '@forward "fw" as out-* show out-m-apply, out-m-load-css, out-paint;', '/hidden.scss' => '@forward "fw" hide m-apply;', '/theme.scss' => '.theme { color: red; }', '/wrapper.scss' => '@use "fw" as *; $paint: get-mixin("paint"); @mixin wrap($x) { @include m-apply($paint, $x); }', '/direct.scss' => '@use "sass:meta" as *; @mixin paint($x) { value: $x; } $paint: get-mixin("paint"); @mixin wrap($x) { @include apply($paint, $x); }', '/plain.scss' => '$plain: 1;', '/uses-only.scss' => '@use "fw" as *;', '/pre.scss' => '@forward "fw" as pre-*;'],
            Style::EXPANDED,
            null,
            <<<'RESULT'
            .a {
              owned: 12;
            }
            RESULT,
        ],
        'mixin-imports-star-type-error-expanded' => [
            '@use "sass:meta"; @use "sass:map"; @use "fw" as *; $paint: meta.get-mixin("paint"); .a { @include m-apply(1); }',
            ['/fw.scss' => '@forward "sass:meta" as m-* show m-apply, m-load-css; @mixin paint($x: 3) { value: $x; @content; }', '/outer.scss' => '@forward "fw" as out-* show out-m-apply, out-m-load-css, out-paint;', '/hidden.scss' => '@forward "fw" hide m-apply;', '/theme.scss' => '.theme { color: red; }', '/wrapper.scss' => '@use "fw" as *; $paint: get-mixin("paint"); @mixin wrap($x) { @include m-apply($paint, $x); }', '/direct.scss' => '@use "sass:meta" as *; @mixin paint($x) { value: $x; } $paint: get-mixin("paint"); @mixin wrap($x) { @include apply($paint, $x); }', '/plain.scss' => '$plain: 1;', '/uses-only.scss' => '@use "fw" as *;', '/pre.scss' => '@forward "fw" as pre-*;'],
            Style::EXPANDED,
            InvalidArgumentTypeException::class,
            'meta.apply() $mixin expects a mixin reference, got number.',
        ],
        'mixin-imports-star-missing-before-args-expanded' => [
            '@use "sass:meta"; @use "sass:map"; @use "fw" as *; $paint: meta.get-mixin("paint"); .a { @include missing($missing); }',
            ['/fw.scss' => '@forward "sass:meta" as m-* show m-apply, m-load-css; @mixin paint($x: 3) { value: $x; @content; }', '/outer.scss' => '@forward "fw" as out-* show out-m-apply, out-m-load-css, out-paint;', '/hidden.scss' => '@forward "fw" hide m-apply;', '/theme.scss' => '.theme { color: red; }', '/wrapper.scss' => '@use "fw" as *; $paint: get-mixin("paint"); @mixin wrap($x) { @include m-apply($paint, $x); }', '/direct.scss' => '@use "sass:meta" as *; @mixin paint($x) { value: $x; } $paint: get-mixin("paint"); @mixin wrap($x) { @include apply($paint, $x); }', '/plain.scss' => '$plain: 1;', '/uses-only.scss' => '@use "fw" as *;', '/pre.scss' => '@forward "fw" as pre-*;'],
            Style::EXPANDED,
            UndefinedSymbolException::class,
            'Undefined mixin: missing',
        ],
        'mixin-imports-star-function-namespace-expanded' => [
            '@use "sass:meta"; @use "sass:map"; @use "fw" as *; $paint: meta.get-mixin("paint"); @function m-apply() { @return 13; } .a { fn: m-apply(); @include m-apply($paint, 14); }',
            ['/fw.scss' => '@forward "sass:meta" as m-* show m-apply, m-load-css; @mixin paint($x: 3) { value: $x; @content; }', '/outer.scss' => '@forward "fw" as out-* show out-m-apply, out-m-load-css, out-paint;', '/hidden.scss' => '@forward "fw" hide m-apply;', '/theme.scss' => '.theme { color: red; }', '/wrapper.scss' => '@use "fw" as *; $paint: get-mixin("paint"); @mixin wrap($x) { @include m-apply($paint, $x); }', '/direct.scss' => '@use "sass:meta" as *; @mixin paint($x) { value: $x; } $paint: get-mixin("paint"); @mixin wrap($x) { @include apply($paint, $x); }', '/plain.scss' => '$plain: 1;', '/uses-only.scss' => '@use "fw" as *;', '/pre.scss' => '@forward "fw" as pre-*;'],
            Style::EXPANDED,
            null,
            <<<'RESULT'
            .a {
              fn: 13;
              value: 14;
            }
            RESULT,
        ],
        'mixin-imports-star-evaluated-once-expanded' => [
            '@use "sass:meta"; @use "sass:map"; @use "fw" as *; $paint: meta.get-mixin("paint"); $n: 0; @function next() { $n: $n + 1 !global; @return $n; } .a { @include m-apply($paint, next()); count: $n; }',
            ['/fw.scss' => '@forward "sass:meta" as m-* show m-apply, m-load-css; @mixin paint($x: 3) { value: $x; @content; }', '/outer.scss' => '@forward "fw" as out-* show out-m-apply, out-m-load-css, out-paint;', '/hidden.scss' => '@forward "fw" hide m-apply;', '/theme.scss' => '.theme { color: red; }', '/wrapper.scss' => '@use "fw" as *; $paint: get-mixin("paint"); @mixin wrap($x) { @include m-apply($paint, $x); }', '/direct.scss' => '@use "sass:meta" as *; @mixin paint($x) { value: $x; } $paint: get-mixin("paint"); @mixin wrap($x) { @include apply($paint, $x); }', '/plain.scss' => '$plain: 1;', '/uses-only.scss' => '@use "fw" as *;', '/pre.scss' => '@forward "fw" as pre-*;'],
            Style::EXPANDED,
            null,
            <<<'RESULT'
            .a {
              value: 1;
              count: 1;
            }
            RESULT,
        ],
        'mixin-imports-legacy-apply-expanded' => [
            '@use "sass:meta"; @use "sass:map"; @import "fw"; $paint: meta.get-mixin("paint"); .a { @include m-apply($paint, 4); }',
            ['/fw.scss' => '@forward "sass:meta" as m-* show m-apply, m-load-css; @mixin paint($x: 3) { value: $x; @content; }', '/outer.scss' => '@forward "fw" as out-* show out-m-apply, out-m-load-css, out-paint;', '/hidden.scss' => '@forward "fw" hide m-apply;', '/theme.scss' => '.theme { color: red; }', '/wrapper.scss' => '@use "fw" as *; $paint: get-mixin("paint"); @mixin wrap($x) { @include m-apply($paint, $x); }', '/direct.scss' => '@use "sass:meta" as *; @mixin paint($x) { value: $x; } $paint: get-mixin("paint"); @mixin wrap($x) { @include apply($paint, $x); }', '/plain.scss' => '$plain: 1;', '/uses-only.scss' => '@use "fw" as *;', '/pre.scss' => '@forward "fw" as pre-*;'],
            Style::EXPANDED,
            null,
            <<<'RESULT'
            .a {
              value: 4;
            }
            RESULT,
        ],
        'mixin-imports-legacy-named-expanded' => [
            '@use "sass:meta"; @use "sass:map"; @import "fw"; $paint: meta.get-mixin("paint"); .a { @include m_apply($mixin: $paint, $x: 5); }',
            ['/fw.scss' => '@forward "sass:meta" as m-* show m-apply, m-load-css; @mixin paint($x: 3) { value: $x; @content; }', '/outer.scss' => '@forward "fw" as out-* show out-m-apply, out-m-load-css, out-paint;', '/hidden.scss' => '@forward "fw" hide m-apply;', '/theme.scss' => '.theme { color: red; }', '/wrapper.scss' => '@use "fw" as *; $paint: get-mixin("paint"); @mixin wrap($x) { @include m-apply($paint, $x); }', '/direct.scss' => '@use "sass:meta" as *; @mixin paint($x) { value: $x; } $paint: get-mixin("paint"); @mixin wrap($x) { @include apply($paint, $x); }', '/plain.scss' => '$plain: 1;', '/uses-only.scss' => '@use "fw" as *;', '/pre.scss' => '@forward "fw" as pre-*;'],
            Style::EXPANDED,
            null,
            <<<'RESULT'
            .a {
              value: 5;
            }
            RESULT,
        ],
        'mixin-imports-legacy-spread-expanded' => [
            '@use "sass:meta"; @use "sass:map"; @import "fw"; $paint: meta.get-mixin("paint"); $args: ($paint, 6); .a { @include m-apply($args...); }',
            ['/fw.scss' => '@forward "sass:meta" as m-* show m-apply, m-load-css; @mixin paint($x: 3) { value: $x; @content; }', '/outer.scss' => '@forward "fw" as out-* show out-m-apply, out-m-load-css, out-paint;', '/hidden.scss' => '@forward "fw" hide m-apply;', '/theme.scss' => '.theme { color: red; }', '/wrapper.scss' => '@use "fw" as *; $paint: get-mixin("paint"); @mixin wrap($x) { @include m-apply($paint, $x); }', '/direct.scss' => '@use "sass:meta" as *; @mixin paint($x) { value: $x; } $paint: get-mixin("paint"); @mixin wrap($x) { @include apply($paint, $x); }', '/plain.scss' => '$plain: 1;', '/uses-only.scss' => '@use "fw" as *;', '/pre.scss' => '@forward "fw" as pre-*;'],
            Style::EXPANDED,
            null,
            <<<'RESULT'
            .a {
              value: 6;
            }
            RESULT,
        ],
        'mixin-imports-legacy-map-spread-expanded' => [
            '@use "sass:meta"; @use "sass:map"; @import "fw"; $paint: meta.get-mixin("paint"); $args: (mixin: $paint, x: 7); .a { @include m-apply($args...); }',
            ['/fw.scss' => '@forward "sass:meta" as m-* show m-apply, m-load-css; @mixin paint($x: 3) { value: $x; @content; }', '/outer.scss' => '@forward "fw" as out-* show out-m-apply, out-m-load-css, out-paint;', '/hidden.scss' => '@forward "fw" hide m-apply;', '/theme.scss' => '.theme { color: red; }', '/wrapper.scss' => '@use "fw" as *; $paint: get-mixin("paint"); @mixin wrap($x) { @include m-apply($paint, $x); }', '/direct.scss' => '@use "sass:meta" as *; @mixin paint($x) { value: $x; } $paint: get-mixin("paint"); @mixin wrap($x) { @include apply($paint, $x); }', '/plain.scss' => '$plain: 1;', '/uses-only.scss' => '@use "fw" as *;', '/pre.scss' => '@forward "fw" as pre-*;'],
            Style::EXPANDED,
            null,
            <<<'RESULT'
            .a {
              value: 7;
            }
            RESULT,
        ],
        'mixin-imports-legacy-content-expanded' => [
            '@use "sass:meta"; @use "sass:map"; @import "fw"; $paint: meta.get-mixin("paint"); .a { @include m-apply($paint, 8) { extra: 9; } }',
            ['/fw.scss' => '@forward "sass:meta" as m-* show m-apply, m-load-css; @mixin paint($x: 3) { value: $x; @content; }', '/outer.scss' => '@forward "fw" as out-* show out-m-apply, out-m-load-css, out-paint;', '/hidden.scss' => '@forward "fw" hide m-apply;', '/theme.scss' => '.theme { color: red; }', '/wrapper.scss' => '@use "fw" as *; $paint: get-mixin("paint"); @mixin wrap($x) { @include m-apply($paint, $x); }', '/direct.scss' => '@use "sass:meta" as *; @mixin paint($x) { value: $x; } $paint: get-mixin("paint"); @mixin wrap($x) { @include apply($paint, $x); }', '/plain.scss' => '$plain: 1;', '/uses-only.scss' => '@use "fw" as *;', '/pre.scss' => '@forward "fw" as pre-*;'],
            Style::EXPANDED,
            null,
            <<<'RESULT'
            .a {
              value: 8;
              extra: 9;
            }
            RESULT,
        ],
        'mixin-imports-legacy-saved-expanded' => [
            '@use "sass:meta"; @use "sass:map"; @import "fw"; $paint: meta.get-mixin("paint"); $apply: meta.get-mixin("m_apply"); .a { @include meta.apply($apply, $paint, 10); }',
            ['/fw.scss' => '@forward "sass:meta" as m-* show m-apply, m-load-css; @mixin paint($x: 3) { value: $x; @content; }', '/outer.scss' => '@forward "fw" as out-* show out-m-apply, out-m-load-css, out-paint;', '/hidden.scss' => '@forward "fw" hide m-apply;', '/theme.scss' => '.theme { color: red; }', '/wrapper.scss' => '@use "fw" as *; $paint: get-mixin("paint"); @mixin wrap($x) { @include m-apply($paint, $x); }', '/direct.scss' => '@use "sass:meta" as *; @mixin paint($x) { value: $x; } $paint: get-mixin("paint"); @mixin wrap($x) { @include apply($paint, $x); }', '/plain.scss' => '$plain: 1;', '/uses-only.scss' => '@use "fw" as *;', '/pre.scss' => '@forward "fw" as pre-*;'],
            Style::EXPANDED,
            null,
            <<<'RESULT'
            .a {
              value: 10;
            }
            RESULT,
        ],
        'mixin-imports-legacy-exists-expanded' => [
            '@use "sass:meta"; @use "sass:map"; @import "fw"; $paint: meta.get-mixin("paint"); .a { yes: meta.mixin-exists("m-apply"); no: meta.mixin-exists("missing"); }',
            ['/fw.scss' => '@forward "sass:meta" as m-* show m-apply, m-load-css; @mixin paint($x: 3) { value: $x; @content; }', '/outer.scss' => '@forward "fw" as out-* show out-m-apply, out-m-load-css, out-paint;', '/hidden.scss' => '@forward "fw" hide m-apply;', '/theme.scss' => '.theme { color: red; }', '/wrapper.scss' => '@use "fw" as *; $paint: get-mixin("paint"); @mixin wrap($x) { @include m-apply($paint, $x); }', '/direct.scss' => '@use "sass:meta" as *; @mixin paint($x) { value: $x; } $paint: get-mixin("paint"); @mixin wrap($x) { @include apply($paint, $x); }', '/plain.scss' => '$plain: 1;', '/uses-only.scss' => '@use "fw" as *;', '/pre.scss' => '@forward "fw" as pre-*;'],
            Style::EXPANDED,
            null,
            <<<'RESULT'
            .a {
              yes: true;
              no: false;
            }
            RESULT,
        ],
        'mixin-imports-legacy-load-css-expanded' => [
            '@use "sass:meta"; @use "sass:map"; @import "fw"; $paint: meta.get-mixin("paint"); @include m-load-css("theme");',
            ['/fw.scss' => '@forward "sass:meta" as m-* show m-apply, m-load-css; @mixin paint($x: 3) { value: $x; @content; }', '/outer.scss' => '@forward "fw" as out-* show out-m-apply, out-m-load-css, out-paint;', '/hidden.scss' => '@forward "fw" hide m-apply;', '/theme.scss' => '.theme { color: red; }', '/wrapper.scss' => '@use "fw" as *; $paint: get-mixin("paint"); @mixin wrap($x) { @include m-apply($paint, $x); }', '/direct.scss' => '@use "sass:meta" as *; @mixin paint($x) { value: $x; } $paint: get-mixin("paint"); @mixin wrap($x) { @include apply($paint, $x); }', '/plain.scss' => '$plain: 1;', '/uses-only.scss' => '@use "fw" as *;', '/pre.scss' => '@forward "fw" as pre-*;'],
            Style::EXPANDED,
            null,
            <<<'RESULT'
            .theme {
              color: red;
            }
            RESULT,
        ],
        'mixin-imports-legacy-saved-load-css-expanded' => [
            '@use "sass:meta"; @use "sass:map"; @import "fw"; $paint: meta.get-mixin("paint"); $load: meta.get-mixin("m-load-css"); @include meta.apply($load, "theme");',
            ['/fw.scss' => '@forward "sass:meta" as m-* show m-apply, m-load-css; @mixin paint($x: 3) { value: $x; @content; }', '/outer.scss' => '@forward "fw" as out-* show out-m-apply, out-m-load-css, out-paint;', '/hidden.scss' => '@forward "fw" hide m-apply;', '/theme.scss' => '.theme { color: red; }', '/wrapper.scss' => '@use "fw" as *; $paint: get-mixin("paint"); @mixin wrap($x) { @include m-apply($paint, $x); }', '/direct.scss' => '@use "sass:meta" as *; @mixin paint($x) { value: $x; } $paint: get-mixin("paint"); @mixin wrap($x) { @include apply($paint, $x); }', '/plain.scss' => '$plain: 1;', '/uses-only.scss' => '@use "fw" as *;', '/pre.scss' => '@forward "fw" as pre-*;'],
            Style::EXPANDED,
            null,
            <<<'RESULT'
            .theme {
              color: red;
            }
            RESULT,
        ],
        'mixin-imports-legacy-owned-priority-expanded' => [
            '@use "sass:meta"; @use "sass:map"; @import "fw"; $paint: meta.get-mixin("paint"); @mixin m-apply($x) { owned: $x; } .a { @include m-apply(11); }',
            ['/fw.scss' => '@forward "sass:meta" as m-* show m-apply, m-load-css; @mixin paint($x: 3) { value: $x; @content; }', '/outer.scss' => '@forward "fw" as out-* show out-m-apply, out-m-load-css, out-paint;', '/hidden.scss' => '@forward "fw" hide m-apply;', '/theme.scss' => '.theme { color: red; }', '/wrapper.scss' => '@use "fw" as *; $paint: get-mixin("paint"); @mixin wrap($x) { @include m-apply($paint, $x); }', '/direct.scss' => '@use "sass:meta" as *; @mixin paint($x) { value: $x; } $paint: get-mixin("paint"); @mixin wrap($x) { @include apply($paint, $x); }', '/plain.scss' => '$plain: 1;', '/uses-only.scss' => '@use "fw" as *;', '/pre.scss' => '@forward "fw" as pre-*;'],
            Style::EXPANDED,
            null,
            <<<'RESULT'
            .a {
              owned: 11;
            }
            RESULT,
        ],
        'mixin-imports-legacy-owned-get-expanded' => [
            '@use "sass:meta"; @use "sass:map"; @import "fw"; $paint: meta.get-mixin("paint"); @mixin m-apply($x) { owned: $x; } $apply: meta.get-mixin("m-apply"); .a { @include meta.apply($apply, 12); }',
            ['/fw.scss' => '@forward "sass:meta" as m-* show m-apply, m-load-css; @mixin paint($x: 3) { value: $x; @content; }', '/outer.scss' => '@forward "fw" as out-* show out-m-apply, out-m-load-css, out-paint;', '/hidden.scss' => '@forward "fw" hide m-apply;', '/theme.scss' => '.theme { color: red; }', '/wrapper.scss' => '@use "fw" as *; $paint: get-mixin("paint"); @mixin wrap($x) { @include m-apply($paint, $x); }', '/direct.scss' => '@use "sass:meta" as *; @mixin paint($x) { value: $x; } $paint: get-mixin("paint"); @mixin wrap($x) { @include apply($paint, $x); }', '/plain.scss' => '$plain: 1;', '/uses-only.scss' => '@use "fw" as *;', '/pre.scss' => '@forward "fw" as pre-*;'],
            Style::EXPANDED,
            null,
            <<<'RESULT'
            .a {
              owned: 12;
            }
            RESULT,
        ],
        'mixin-imports-legacy-type-error-expanded' => [
            '@use "sass:meta"; @use "sass:map"; @import "fw"; $paint: meta.get-mixin("paint"); .a { @include m-apply(1); }',
            ['/fw.scss' => '@forward "sass:meta" as m-* show m-apply, m-load-css; @mixin paint($x: 3) { value: $x; @content; }', '/outer.scss' => '@forward "fw" as out-* show out-m-apply, out-m-load-css, out-paint;', '/hidden.scss' => '@forward "fw" hide m-apply;', '/theme.scss' => '.theme { color: red; }', '/wrapper.scss' => '@use "fw" as *; $paint: get-mixin("paint"); @mixin wrap($x) { @include m-apply($paint, $x); }', '/direct.scss' => '@use "sass:meta" as *; @mixin paint($x) { value: $x; } $paint: get-mixin("paint"); @mixin wrap($x) { @include apply($paint, $x); }', '/plain.scss' => '$plain: 1;', '/uses-only.scss' => '@use "fw" as *;', '/pre.scss' => '@forward "fw" as pre-*;'],
            Style::EXPANDED,
            InvalidArgumentTypeException::class,
            'meta.apply() $mixin expects a mixin reference, got number.',
        ],
        'mixin-imports-legacy-missing-before-args-expanded' => [
            '@use "sass:meta"; @use "sass:map"; @import "fw"; $paint: meta.get-mixin("paint"); .a { @include missing($missing); }',
            ['/fw.scss' => '@forward "sass:meta" as m-* show m-apply, m-load-css; @mixin paint($x: 3) { value: $x; @content; }', '/outer.scss' => '@forward "fw" as out-* show out-m-apply, out-m-load-css, out-paint;', '/hidden.scss' => '@forward "fw" hide m-apply;', '/theme.scss' => '.theme { color: red; }', '/wrapper.scss' => '@use "fw" as *; $paint: get-mixin("paint"); @mixin wrap($x) { @include m-apply($paint, $x); }', '/direct.scss' => '@use "sass:meta" as *; @mixin paint($x) { value: $x; } $paint: get-mixin("paint"); @mixin wrap($x) { @include apply($paint, $x); }', '/plain.scss' => '$plain: 1;', '/uses-only.scss' => '@use "fw" as *;', '/pre.scss' => '@forward "fw" as pre-*;'],
            Style::EXPANDED,
            UndefinedSymbolException::class,
            'Undefined mixin: missing',
        ],
        'mixin-imports-legacy-function-namespace-expanded' => [
            '@use "sass:meta"; @use "sass:map"; @import "fw"; $paint: meta.get-mixin("paint"); @function m-apply() { @return 13; } .a { fn: m-apply(); @include m-apply($paint, 14); }',
            ['/fw.scss' => '@forward "sass:meta" as m-* show m-apply, m-load-css; @mixin paint($x: 3) { value: $x; @content; }', '/outer.scss' => '@forward "fw" as out-* show out-m-apply, out-m-load-css, out-paint;', '/hidden.scss' => '@forward "fw" hide m-apply;', '/theme.scss' => '.theme { color: red; }', '/wrapper.scss' => '@use "fw" as *; $paint: get-mixin("paint"); @mixin wrap($x) { @include m-apply($paint, $x); }', '/direct.scss' => '@use "sass:meta" as *; @mixin paint($x) { value: $x; } $paint: get-mixin("paint"); @mixin wrap($x) { @include apply($paint, $x); }', '/plain.scss' => '$plain: 1;', '/uses-only.scss' => '@use "fw" as *;', '/pre.scss' => '@forward "fw" as pre-*;'],
            Style::EXPANDED,
            null,
            <<<'RESULT'
            .a {
              fn: 13;
              value: 14;
            }
            RESULT,
        ],
        'mixin-imports-legacy-evaluated-once-expanded' => [
            '@use "sass:meta"; @use "sass:map"; @import "fw"; $paint: meta.get-mixin("paint"); $n: 0; @function next() { $n: $n + 1 !global; @return $n; } .a { @include m-apply($paint, next()); count: $n; }',
            ['/fw.scss' => '@forward "sass:meta" as m-* show m-apply, m-load-css; @mixin paint($x: 3) { value: $x; @content; }', '/outer.scss' => '@forward "fw" as out-* show out-m-apply, out-m-load-css, out-paint;', '/hidden.scss' => '@forward "fw" hide m-apply;', '/theme.scss' => '.theme { color: red; }', '/wrapper.scss' => '@use "fw" as *; $paint: get-mixin("paint"); @mixin wrap($x) { @include m-apply($paint, $x); }', '/direct.scss' => '@use "sass:meta" as *; @mixin paint($x) { value: $x; } $paint: get-mixin("paint"); @mixin wrap($x) { @include apply($paint, $x); }', '/plain.scss' => '$plain: 1;', '/uses-only.scss' => '@use "fw" as *;', '/pre.scss' => '@forward "fw" as pre-*;'],
            Style::EXPANDED,
            null,
            <<<'RESULT'
            .a {
              value: 1;
              count: 1;
            }
            RESULT,
        ],
        'mixin-imports-direct-star-expanded' => [
            '@use "sass:meta" as *; @mixin paint($x) { value: $x; } $p: get-mixin("paint"); .a { @include apply($p, 15); exists: mixin-exists("apply"); }',
            ['/fw.scss' => '@forward "sass:meta" as m-* show m-apply, m-load-css; @mixin paint($x: 3) { value: $x; @content; }', '/outer.scss' => '@forward "fw" as out-* show out-m-apply, out-m-load-css, out-paint;', '/hidden.scss' => '@forward "fw" hide m-apply;', '/theme.scss' => '.theme { color: red; }', '/wrapper.scss' => '@use "fw" as *; $paint: get-mixin("paint"); @mixin wrap($x) { @include m-apply($paint, $x); }', '/direct.scss' => '@use "sass:meta" as *; @mixin paint($x) { value: $x; } $paint: get-mixin("paint"); @mixin wrap($x) { @include apply($paint, $x); }', '/plain.scss' => '$plain: 1;', '/uses-only.scss' => '@use "fw" as *;', '/pre.scss' => '@forward "fw" as pre-*;'],
            Style::EXPANDED,
            null,
            <<<'RESULT'
            .a {
              value: 15;
              exists: true;
            }
            RESULT,
        ],
        'mixin-imports-outer-star-expanded' => [
            '@use "sass:meta"; @use "sass:map"; @use "outer" as *; $p: meta.get-mixin("out-paint"); .a { @include out-m-apply($p, 16); }',
            ['/fw.scss' => '@forward "sass:meta" as m-* show m-apply, m-load-css; @mixin paint($x: 3) { value: $x; @content; }', '/outer.scss' => '@forward "fw" as out-* show out-m-apply, out-m-load-css, out-paint;', '/hidden.scss' => '@forward "fw" hide m-apply;', '/theme.scss' => '.theme { color: red; }', '/wrapper.scss' => '@use "fw" as *; $paint: get-mixin("paint"); @mixin wrap($x) { @include m-apply($paint, $x); }', '/direct.scss' => '@use "sass:meta" as *; @mixin paint($x) { value: $x; } $paint: get-mixin("paint"); @mixin wrap($x) { @include apply($paint, $x); }', '/plain.scss' => '$plain: 1;', '/uses-only.scss' => '@use "fw" as *;', '/pre.scss' => '@forward "fw" as pre-*;'],
            Style::EXPANDED,
            null,
            <<<'RESULT'
            .a {
              value: 16;
            }
            RESULT,
        ],
        'mixin-imports-hidden-star-expanded' => [
            '@use "sass:meta"; @use "sass:map"; @use "hidden" as *; .a { no: meta.mixin-exists("m-apply"); yes: meta.mixin-exists("m-load-css"); }',
            ['/fw.scss' => '@forward "sass:meta" as m-* show m-apply, m-load-css; @mixin paint($x: 3) { value: $x; @content; }', '/outer.scss' => '@forward "fw" as out-* show out-m-apply, out-m-load-css, out-paint;', '/hidden.scss' => '@forward "fw" hide m-apply;', '/theme.scss' => '.theme { color: red; }', '/wrapper.scss' => '@use "fw" as *; $paint: get-mixin("paint"); @mixin wrap($x) { @include m-apply($paint, $x); }', '/direct.scss' => '@use "sass:meta" as *; @mixin paint($x) { value: $x; } $paint: get-mixin("paint"); @mixin wrap($x) { @include apply($paint, $x); }', '/plain.scss' => '$plain: 1;', '/uses-only.scss' => '@use "fw" as *;', '/pre.scss' => '@forward "fw" as pre-*;'],
            Style::EXPANDED,
            null,
            <<<'RESULT'
            .a {
              no: false;
              yes: true;
            }
            RESULT,
        ],
        'mixin-imports-hidden-call-expanded' => [
            '@use "sass:meta"; @use "sass:map"; @use "hidden" as *; .a { @include m-apply($missing); }',
            ['/fw.scss' => '@forward "sass:meta" as m-* show m-apply, m-load-css; @mixin paint($x: 3) { value: $x; @content; }', '/outer.scss' => '@forward "fw" as out-* show out-m-apply, out-m-load-css, out-paint;', '/hidden.scss' => '@forward "fw" hide m-apply;', '/theme.scss' => '.theme { color: red; }', '/wrapper.scss' => '@use "fw" as *; $paint: get-mixin("paint"); @mixin wrap($x) { @include m-apply($paint, $x); }', '/direct.scss' => '@use "sass:meta" as *; @mixin paint($x) { value: $x; } $paint: get-mixin("paint"); @mixin wrap($x) { @include apply($paint, $x); }', '/plain.scss' => '$plain: 1;', '/uses-only.scss' => '@use "fw" as *;', '/pre.scss' => '@forward "fw" as pre-*;'],
            Style::EXPANDED,
            UndefinedSymbolException::class,
            'Undefined mixin: m-apply',
        ],
        'mixin-imports-not-reexported-expanded' => [
            '@use "sass:meta"; @use "sass:map"; @use "uses-only" as u; .a { no: meta.mixin-exists("m-apply", "u"); key: map.has-key(meta.module-mixins("u"), "m-apply"); }',
            ['/fw.scss' => '@forward "sass:meta" as m-* show m-apply, m-load-css; @mixin paint($x: 3) { value: $x; @content; }', '/outer.scss' => '@forward "fw" as out-* show out-m-apply, out-m-load-css, out-paint;', '/hidden.scss' => '@forward "fw" hide m-apply;', '/theme.scss' => '.theme { color: red; }', '/wrapper.scss' => '@use "fw" as *; $paint: get-mixin("paint"); @mixin wrap($x) { @include m-apply($paint, $x); }', '/direct.scss' => '@use "sass:meta" as *; @mixin paint($x) { value: $x; } $paint: get-mixin("paint"); @mixin wrap($x) { @include apply($paint, $x); }', '/plain.scss' => '$plain: 1;', '/uses-only.scss' => '@use "fw" as *;', '/pre.scss' => '@forward "fw" as pre-*;'],
            Style::EXPANDED,
            null,
            <<<'RESULT'
            .a {
              no: false;
              key: false;
            }
            RESULT,
        ],
        'mixin-imports-local-block-expanded' => [
            '@use "sass:meta"; @use "sass:map"; @import "fw"; $p: meta.get-mixin("paint"); .a { @include m-apply($p, 17); @if true { @include m-apply($p, 18); } }',
            ['/fw.scss' => '@forward "sass:meta" as m-* show m-apply, m-load-css; @mixin paint($x: 3) { value: $x; @content; }', '/outer.scss' => '@forward "fw" as out-* show out-m-apply, out-m-load-css, out-paint;', '/hidden.scss' => '@forward "fw" hide m-apply;', '/theme.scss' => '.theme { color: red; }', '/wrapper.scss' => '@use "fw" as *; $paint: get-mixin("paint"); @mixin wrap($x) { @include m-apply($paint, $x); }', '/direct.scss' => '@use "sass:meta" as *; @mixin paint($x) { value: $x; } $paint: get-mixin("paint"); @mixin wrap($x) { @include apply($paint, $x); }', '/plain.scss' => '$plain: 1;', '/uses-only.scss' => '@use "fw" as *;', '/pre.scss' => '@forward "fw" as pre-*;'],
            Style::EXPANDED,
            null,
            <<<'RESULT'
            .a {
              value: 17;
              value: 18;
            }
            RESULT,
        ],
        'mixin-imports-wrapper-star-expanded' => [
            '@use "sass:meta"; @use "sass:map"; @use "wrapper" as w; .a { @include w.wrap(19); }',
            ['/fw.scss' => '@forward "sass:meta" as m-* show m-apply, m-load-css; @mixin paint($x: 3) { value: $x; @content; }', '/outer.scss' => '@forward "fw" as out-* show out-m-apply, out-m-load-css, out-paint;', '/hidden.scss' => '@forward "fw" hide m-apply;', '/theme.scss' => '.theme { color: red; }', '/wrapper.scss' => '@use "fw" as *; $paint: get-mixin("paint"); @mixin wrap($x) { @include m-apply($paint, $x); }', '/direct.scss' => '@use "sass:meta" as *; @mixin paint($x) { value: $x; } $paint: get-mixin("paint"); @mixin wrap($x) { @include apply($paint, $x); }', '/plain.scss' => '$plain: 1;', '/uses-only.scss' => '@use "fw" as *;', '/pre.scss' => '@forward "fw" as pre-*;'],
            Style::EXPANDED,
            null,
            <<<'RESULT'
            .a {
              value: 19;
            }
            RESULT,
        ],
        'mixin-imports-wrapper-legacy-expanded' => [
            '@use "sass:meta"; @use "sass:map"; @import "wrapper"; .a { @include wrap(20); }',
            ['/fw.scss' => '@forward "sass:meta" as m-* show m-apply, m-load-css; @mixin paint($x: 3) { value: $x; @content; }', '/outer.scss' => '@forward "fw" as out-* show out-m-apply, out-m-load-css, out-paint;', '/hidden.scss' => '@forward "fw" hide m-apply;', '/theme.scss' => '.theme { color: red; }', '/wrapper.scss' => '@use "fw" as *; $paint: get-mixin("paint"); @mixin wrap($x) { @include m-apply($paint, $x); }', '/direct.scss' => '@use "sass:meta" as *; @mixin paint($x) { value: $x; } $paint: get-mixin("paint"); @mixin wrap($x) { @include apply($paint, $x); }', '/plain.scss' => '$plain: 1;', '/uses-only.scss' => '@use "fw" as *;', '/pre.scss' => '@forward "fw" as pre-*;'],
            Style::EXPANDED,
            null,
            <<<'RESULT'
            .a {
              value: 20;
            }
            RESULT,
        ],
        'mixin-imports-direct-wrapper-legacy-expanded' => [
            '@use "sass:meta"; @use "sass:map"; @import "direct"; .a { @include wrap(21); }',
            ['/fw.scss' => '@forward "sass:meta" as m-* show m-apply, m-load-css; @mixin paint($x: 3) { value: $x; @content; }', '/outer.scss' => '@forward "fw" as out-* show out-m-apply, out-m-load-css, out-paint;', '/hidden.scss' => '@forward "fw" hide m-apply;', '/theme.scss' => '.theme { color: red; }', '/wrapper.scss' => '@use "fw" as *; $paint: get-mixin("paint"); @mixin wrap($x) { @include m-apply($paint, $x); }', '/direct.scss' => '@use "sass:meta" as *; @mixin paint($x) { value: $x; } $paint: get-mixin("paint"); @mixin wrap($x) { @include apply($paint, $x); }', '/plain.scss' => '$plain: 1;', '/uses-only.scss' => '@use "fw" as *;', '/pre.scss' => '@forward "fw" as pre-*;'],
            Style::EXPANDED,
            null,
            <<<'RESULT'
            .a {
              value: 21;
            }
            RESULT,
        ],
        'mixin-imports-unrelated-import-does-not-import-old-forwards-expanded' => [
            '@use "sass:meta"; @use "sass:map"; @forward "fw"; @import "plain"; .a { @include m-apply($missing); }',
            ['/fw.scss' => '@forward "sass:meta" as m-* show m-apply, m-load-css; @mixin paint($x: 3) { value: $x; @content; }', '/outer.scss' => '@forward "fw" as out-* show out-m-apply, out-m-load-css, out-paint;', '/hidden.scss' => '@forward "fw" hide m-apply;', '/theme.scss' => '.theme { color: red; }', '/wrapper.scss' => '@use "fw" as *; $paint: get-mixin("paint"); @mixin wrap($x) { @include m-apply($paint, $x); }', '/direct.scss' => '@use "sass:meta" as *; @mixin paint($x) { value: $x; } $paint: get-mixin("paint"); @mixin wrap($x) { @include apply($paint, $x); }', '/plain.scss' => '$plain: 1;', '/uses-only.scss' => '@use "fw" as *;', '/pre.scss' => '@forward "fw" as pre-*;'],
            Style::EXPANDED,
            UndefinedSymbolException::class,
            'Undefined mixin: m-apply',
        ],
        'mixin-imports-nested-import-expanded' => [
            '@use "sass:meta"; @use "sass:map"; @import "nested"; $p: meta.get-mixin("paint"); .a { @include m-apply($p, 22); }',
            ['/fw.scss' => '@forward "sass:meta" as m-* show m-apply, m-load-css; @mixin paint($x: 3) { value: $x; @content; }', '/outer.scss' => '@forward "fw" as out-* show out-m-apply, out-m-load-css, out-paint;', '/hidden.scss' => '@forward "fw" hide m-apply;', '/theme.scss' => '.theme { color: red; }', '/wrapper.scss' => '@use "fw" as *; $paint: get-mixin("paint"); @mixin wrap($x) { @include m-apply($paint, $x); }', '/direct.scss' => '@use "sass:meta" as *; @mixin paint($x) { value: $x; } $paint: get-mixin("paint"); @mixin wrap($x) { @include apply($paint, $x); }', '/plain.scss' => '$plain: 1;', '/uses-only.scss' => '@use "fw" as *;', '/pre.scss' => '@forward "fw" as pre-*;', '/nested.scss' => '@import "fw";'],
            Style::EXPANDED,
            null,
            <<<'RESULT'
            .a {
              value: 22;
            }
            RESULT,
        ],
        'mixin-imports-saved-before-owned-expanded' => [
            '@use "sass:meta"; @use "sass:map"; @use "fw" as *; $paint: meta.get-mixin("paint"); $apply: meta.get-mixin("m-apply"); @mixin m-apply($x) { owned: $x; } .a { @include meta.apply($apply, $paint, 23); }',
            ['/fw.scss' => '@forward "sass:meta" as m-* show m-apply, m-load-css; @mixin paint($x: 3) { value: $x; @content; }', '/outer.scss' => '@forward "fw" as out-* show out-m-apply, out-m-load-css, out-paint;', '/hidden.scss' => '@forward "fw" hide m-apply;', '/theme.scss' => '.theme { color: red; }', '/wrapper.scss' => '@use "fw" as *; $paint: get-mixin("paint"); @mixin wrap($x) { @include m-apply($paint, $x); }', '/direct.scss' => '@use "sass:meta" as *; @mixin paint($x) { value: $x; } $paint: get-mixin("paint"); @mixin wrap($x) { @include apply($paint, $x); }', '/plain.scss' => '$plain: 1;', '/uses-only.scss' => '@use "fw" as *;', '/pre.scss' => '@forward "fw" as pre-*;'],
            Style::EXPANDED,
            null,
            <<<'RESULT'
            .a {
              value: 23;
            }
            RESULT,
        ],
        'mixin-imports-independent-module-expanded' => [
            '@use "sass:meta"; @use "sass:map"; @use "fw" as *; @use "island" as i; .a { yes: meta.mixin-exists("m-apply"); }',
            ['/fw.scss' => '@forward "sass:meta" as m-* show m-apply, m-load-css; @mixin paint($x: 3) { value: $x; @content; }', '/outer.scss' => '@forward "fw" as out-* show out-m-apply, out-m-load-css, out-paint;', '/hidden.scss' => '@forward "fw" hide m-apply;', '/theme.scss' => '.theme { color: red; }', '/wrapper.scss' => '@use "fw" as *; $paint: get-mixin("paint"); @mixin wrap($x) { @include m-apply($paint, $x); }', '/direct.scss' => '@use "sass:meta" as *; @mixin paint($x) { value: $x; } $paint: get-mixin("paint"); @mixin wrap($x) { @include apply($paint, $x); }', '/plain.scss' => '$plain: 1;', '/uses-only.scss' => '@use "fw" as *;', '/pre.scss' => '@forward "fw" as pre-*;', '/island.scss' => '@use "sass:meta"; .island { no: meta.mixin-exists("m-apply"); }'],
            Style::EXPANDED,
            null,
            <<<'RESULT'
            .island {
              no: false;
            }
            
            .a {
              yes: true;
            }
            RESULT,
        ],
        'mixin-imports-star-apply-compressed' => [
            '@use "sass:meta"; @use "sass:map"; @use "fw" as *; $paint: meta.get-mixin("paint"); .a { @include m-apply($paint, 4); }',
            ['/fw.scss' => '@forward "sass:meta" as m-* show m-apply, m-load-css; @mixin paint($x: 3) { value: $x; @content; }', '/outer.scss' => '@forward "fw" as out-* show out-m-apply, out-m-load-css, out-paint;', '/hidden.scss' => '@forward "fw" hide m-apply;', '/theme.scss' => '.theme { color: red; }', '/wrapper.scss' => '@use "fw" as *; $paint: get-mixin("paint"); @mixin wrap($x) { @include m-apply($paint, $x); }', '/direct.scss' => '@use "sass:meta" as *; @mixin paint($x) { value: $x; } $paint: get-mixin("paint"); @mixin wrap($x) { @include apply($paint, $x); }', '/plain.scss' => '$plain: 1;', '/uses-only.scss' => '@use "fw" as *;', '/pre.scss' => '@forward "fw" as pre-*;'],
            Style::COMPRESSED,
            null,
            '.a{value:4}',
        ],
        'mixin-imports-star-named-compressed' => [
            '@use "sass:meta"; @use "sass:map"; @use "fw" as *; $paint: meta.get-mixin("paint"); .a { @include m_apply($mixin: $paint, $x: 5); }',
            ['/fw.scss' => '@forward "sass:meta" as m-* show m-apply, m-load-css; @mixin paint($x: 3) { value: $x; @content; }', '/outer.scss' => '@forward "fw" as out-* show out-m-apply, out-m-load-css, out-paint;', '/hidden.scss' => '@forward "fw" hide m-apply;', '/theme.scss' => '.theme { color: red; }', '/wrapper.scss' => '@use "fw" as *; $paint: get-mixin("paint"); @mixin wrap($x) { @include m-apply($paint, $x); }', '/direct.scss' => '@use "sass:meta" as *; @mixin paint($x) { value: $x; } $paint: get-mixin("paint"); @mixin wrap($x) { @include apply($paint, $x); }', '/plain.scss' => '$plain: 1;', '/uses-only.scss' => '@use "fw" as *;', '/pre.scss' => '@forward "fw" as pre-*;'],
            Style::COMPRESSED,
            null,
            '.a{value:5}',
        ],
        'mixin-imports-star-spread-compressed' => [
            '@use "sass:meta"; @use "sass:map"; @use "fw" as *; $paint: meta.get-mixin("paint"); $args: ($paint, 6); .a { @include m-apply($args...); }',
            ['/fw.scss' => '@forward "sass:meta" as m-* show m-apply, m-load-css; @mixin paint($x: 3) { value: $x; @content; }', '/outer.scss' => '@forward "fw" as out-* show out-m-apply, out-m-load-css, out-paint;', '/hidden.scss' => '@forward "fw" hide m-apply;', '/theme.scss' => '.theme { color: red; }', '/wrapper.scss' => '@use "fw" as *; $paint: get-mixin("paint"); @mixin wrap($x) { @include m-apply($paint, $x); }', '/direct.scss' => '@use "sass:meta" as *; @mixin paint($x) { value: $x; } $paint: get-mixin("paint"); @mixin wrap($x) { @include apply($paint, $x); }', '/plain.scss' => '$plain: 1;', '/uses-only.scss' => '@use "fw" as *;', '/pre.scss' => '@forward "fw" as pre-*;'],
            Style::COMPRESSED,
            null,
            '.a{value:6}',
        ],
        'mixin-imports-star-map-spread-compressed' => [
            '@use "sass:meta"; @use "sass:map"; @use "fw" as *; $paint: meta.get-mixin("paint"); $args: (mixin: $paint, x: 7); .a { @include m-apply($args...); }',
            ['/fw.scss' => '@forward "sass:meta" as m-* show m-apply, m-load-css; @mixin paint($x: 3) { value: $x; @content; }', '/outer.scss' => '@forward "fw" as out-* show out-m-apply, out-m-load-css, out-paint;', '/hidden.scss' => '@forward "fw" hide m-apply;', '/theme.scss' => '.theme { color: red; }', '/wrapper.scss' => '@use "fw" as *; $paint: get-mixin("paint"); @mixin wrap($x) { @include m-apply($paint, $x); }', '/direct.scss' => '@use "sass:meta" as *; @mixin paint($x) { value: $x; } $paint: get-mixin("paint"); @mixin wrap($x) { @include apply($paint, $x); }', '/plain.scss' => '$plain: 1;', '/uses-only.scss' => '@use "fw" as *;', '/pre.scss' => '@forward "fw" as pre-*;'],
            Style::COMPRESSED,
            null,
            '.a{value:7}',
        ],
        'mixin-imports-star-content-compressed' => [
            '@use "sass:meta"; @use "sass:map"; @use "fw" as *; $paint: meta.get-mixin("paint"); .a { @include m-apply($paint, 8) { extra: 9; } }',
            ['/fw.scss' => '@forward "sass:meta" as m-* show m-apply, m-load-css; @mixin paint($x: 3) { value: $x; @content; }', '/outer.scss' => '@forward "fw" as out-* show out-m-apply, out-m-load-css, out-paint;', '/hidden.scss' => '@forward "fw" hide m-apply;', '/theme.scss' => '.theme { color: red; }', '/wrapper.scss' => '@use "fw" as *; $paint: get-mixin("paint"); @mixin wrap($x) { @include m-apply($paint, $x); }', '/direct.scss' => '@use "sass:meta" as *; @mixin paint($x) { value: $x; } $paint: get-mixin("paint"); @mixin wrap($x) { @include apply($paint, $x); }', '/plain.scss' => '$plain: 1;', '/uses-only.scss' => '@use "fw" as *;', '/pre.scss' => '@forward "fw" as pre-*;'],
            Style::COMPRESSED,
            null,
            '.a{value:8;extra:9}',
        ],
        'mixin-imports-star-saved-compressed' => [
            '@use "sass:meta"; @use "sass:map"; @use "fw" as *; $paint: meta.get-mixin("paint"); $apply: meta.get-mixin("m_apply"); .a { @include meta.apply($apply, $paint, 10); }',
            ['/fw.scss' => '@forward "sass:meta" as m-* show m-apply, m-load-css; @mixin paint($x: 3) { value: $x; @content; }', '/outer.scss' => '@forward "fw" as out-* show out-m-apply, out-m-load-css, out-paint;', '/hidden.scss' => '@forward "fw" hide m-apply;', '/theme.scss' => '.theme { color: red; }', '/wrapper.scss' => '@use "fw" as *; $paint: get-mixin("paint"); @mixin wrap($x) { @include m-apply($paint, $x); }', '/direct.scss' => '@use "sass:meta" as *; @mixin paint($x) { value: $x; } $paint: get-mixin("paint"); @mixin wrap($x) { @include apply($paint, $x); }', '/plain.scss' => '$plain: 1;', '/uses-only.scss' => '@use "fw" as *;', '/pre.scss' => '@forward "fw" as pre-*;'],
            Style::COMPRESSED,
            null,
            '.a{value:10}',
        ],
        'mixin-imports-star-exists-compressed' => [
            '@use "sass:meta"; @use "sass:map"; @use "fw" as *; $paint: meta.get-mixin("paint"); .a { yes: meta.mixin-exists("m-apply"); no: meta.mixin-exists("missing"); }',
            ['/fw.scss' => '@forward "sass:meta" as m-* show m-apply, m-load-css; @mixin paint($x: 3) { value: $x; @content; }', '/outer.scss' => '@forward "fw" as out-* show out-m-apply, out-m-load-css, out-paint;', '/hidden.scss' => '@forward "fw" hide m-apply;', '/theme.scss' => '.theme { color: red; }', '/wrapper.scss' => '@use "fw" as *; $paint: get-mixin("paint"); @mixin wrap($x) { @include m-apply($paint, $x); }', '/direct.scss' => '@use "sass:meta" as *; @mixin paint($x) { value: $x; } $paint: get-mixin("paint"); @mixin wrap($x) { @include apply($paint, $x); }', '/plain.scss' => '$plain: 1;', '/uses-only.scss' => '@use "fw" as *;', '/pre.scss' => '@forward "fw" as pre-*;'],
            Style::COMPRESSED,
            null,
            '.a{yes:true;no:false}',
        ],
        'mixin-imports-star-owned-priority-compressed' => [
            '@use "sass:meta"; @use "sass:map"; @use "fw" as *; $paint: meta.get-mixin("paint"); @mixin m-apply($x) { owned: $x; } .a { @include m-apply(11); }',
            ['/fw.scss' => '@forward "sass:meta" as m-* show m-apply, m-load-css; @mixin paint($x: 3) { value: $x; @content; }', '/outer.scss' => '@forward "fw" as out-* show out-m-apply, out-m-load-css, out-paint;', '/hidden.scss' => '@forward "fw" hide m-apply;', '/theme.scss' => '.theme { color: red; }', '/wrapper.scss' => '@use "fw" as *; $paint: get-mixin("paint"); @mixin wrap($x) { @include m-apply($paint, $x); }', '/direct.scss' => '@use "sass:meta" as *; @mixin paint($x) { value: $x; } $paint: get-mixin("paint"); @mixin wrap($x) { @include apply($paint, $x); }', '/plain.scss' => '$plain: 1;', '/uses-only.scss' => '@use "fw" as *;', '/pre.scss' => '@forward "fw" as pre-*;'],
            Style::COMPRESSED,
            null,
            '.a{owned:11}',
        ],
        'mixin-imports-star-owned-get-compressed' => [
            '@use "sass:meta"; @use "sass:map"; @use "fw" as *; $paint: meta.get-mixin("paint"); @mixin m-apply($x) { owned: $x; } $apply: meta.get-mixin("m-apply"); .a { @include meta.apply($apply, 12); }',
            ['/fw.scss' => '@forward "sass:meta" as m-* show m-apply, m-load-css; @mixin paint($x: 3) { value: $x; @content; }', '/outer.scss' => '@forward "fw" as out-* show out-m-apply, out-m-load-css, out-paint;', '/hidden.scss' => '@forward "fw" hide m-apply;', '/theme.scss' => '.theme { color: red; }', '/wrapper.scss' => '@use "fw" as *; $paint: get-mixin("paint"); @mixin wrap($x) { @include m-apply($paint, $x); }', '/direct.scss' => '@use "sass:meta" as *; @mixin paint($x) { value: $x; } $paint: get-mixin("paint"); @mixin wrap($x) { @include apply($paint, $x); }', '/plain.scss' => '$plain: 1;', '/uses-only.scss' => '@use "fw" as *;', '/pre.scss' => '@forward "fw" as pre-*;'],
            Style::COMPRESSED,
            null,
            '.a{owned:12}',
        ],
        'mixin-imports-star-type-error-compressed' => [
            '@use "sass:meta"; @use "sass:map"; @use "fw" as *; $paint: meta.get-mixin("paint"); .a { @include m-apply(1); }',
            ['/fw.scss' => '@forward "sass:meta" as m-* show m-apply, m-load-css; @mixin paint($x: 3) { value: $x; @content; }', '/outer.scss' => '@forward "fw" as out-* show out-m-apply, out-m-load-css, out-paint;', '/hidden.scss' => '@forward "fw" hide m-apply;', '/theme.scss' => '.theme { color: red; }', '/wrapper.scss' => '@use "fw" as *; $paint: get-mixin("paint"); @mixin wrap($x) { @include m-apply($paint, $x); }', '/direct.scss' => '@use "sass:meta" as *; @mixin paint($x) { value: $x; } $paint: get-mixin("paint"); @mixin wrap($x) { @include apply($paint, $x); }', '/plain.scss' => '$plain: 1;', '/uses-only.scss' => '@use "fw" as *;', '/pre.scss' => '@forward "fw" as pre-*;'],
            Style::COMPRESSED,
            InvalidArgumentTypeException::class,
            'meta.apply() $mixin expects a mixin reference, got number.',
        ],
        'mixin-imports-star-missing-before-args-compressed' => [
            '@use "sass:meta"; @use "sass:map"; @use "fw" as *; $paint: meta.get-mixin("paint"); .a { @include missing($missing); }',
            ['/fw.scss' => '@forward "sass:meta" as m-* show m-apply, m-load-css; @mixin paint($x: 3) { value: $x; @content; }', '/outer.scss' => '@forward "fw" as out-* show out-m-apply, out-m-load-css, out-paint;', '/hidden.scss' => '@forward "fw" hide m-apply;', '/theme.scss' => '.theme { color: red; }', '/wrapper.scss' => '@use "fw" as *; $paint: get-mixin("paint"); @mixin wrap($x) { @include m-apply($paint, $x); }', '/direct.scss' => '@use "sass:meta" as *; @mixin paint($x) { value: $x; } $paint: get-mixin("paint"); @mixin wrap($x) { @include apply($paint, $x); }', '/plain.scss' => '$plain: 1;', '/uses-only.scss' => '@use "fw" as *;', '/pre.scss' => '@forward "fw" as pre-*;'],
            Style::COMPRESSED,
            UndefinedSymbolException::class,
            'Undefined mixin: missing',
        ],
        'mixin-imports-star-function-namespace-compressed' => [
            '@use "sass:meta"; @use "sass:map"; @use "fw" as *; $paint: meta.get-mixin("paint"); @function m-apply() { @return 13; } .a { fn: m-apply(); @include m-apply($paint, 14); }',
            ['/fw.scss' => '@forward "sass:meta" as m-* show m-apply, m-load-css; @mixin paint($x: 3) { value: $x; @content; }', '/outer.scss' => '@forward "fw" as out-* show out-m-apply, out-m-load-css, out-paint;', '/hidden.scss' => '@forward "fw" hide m-apply;', '/theme.scss' => '.theme { color: red; }', '/wrapper.scss' => '@use "fw" as *; $paint: get-mixin("paint"); @mixin wrap($x) { @include m-apply($paint, $x); }', '/direct.scss' => '@use "sass:meta" as *; @mixin paint($x) { value: $x; } $paint: get-mixin("paint"); @mixin wrap($x) { @include apply($paint, $x); }', '/plain.scss' => '$plain: 1;', '/uses-only.scss' => '@use "fw" as *;', '/pre.scss' => '@forward "fw" as pre-*;'],
            Style::COMPRESSED,
            null,
            '.a{fn:13;value:14}',
        ],
        'mixin-imports-star-evaluated-once-compressed' => [
            '@use "sass:meta"; @use "sass:map"; @use "fw" as *; $paint: meta.get-mixin("paint"); $n: 0; @function next() { $n: $n + 1 !global; @return $n; } .a { @include m-apply($paint, next()); count: $n; }',
            ['/fw.scss' => '@forward "sass:meta" as m-* show m-apply, m-load-css; @mixin paint($x: 3) { value: $x; @content; }', '/outer.scss' => '@forward "fw" as out-* show out-m-apply, out-m-load-css, out-paint;', '/hidden.scss' => '@forward "fw" hide m-apply;', '/theme.scss' => '.theme { color: red; }', '/wrapper.scss' => '@use "fw" as *; $paint: get-mixin("paint"); @mixin wrap($x) { @include m-apply($paint, $x); }', '/direct.scss' => '@use "sass:meta" as *; @mixin paint($x) { value: $x; } $paint: get-mixin("paint"); @mixin wrap($x) { @include apply($paint, $x); }', '/plain.scss' => '$plain: 1;', '/uses-only.scss' => '@use "fw" as *;', '/pre.scss' => '@forward "fw" as pre-*;'],
            Style::COMPRESSED,
            null,
            '.a{value:1;count:1}',
        ],
        'mixin-imports-legacy-apply-compressed' => [
            '@use "sass:meta"; @use "sass:map"; @import "fw"; $paint: meta.get-mixin("paint"); .a { @include m-apply($paint, 4); }',
            ['/fw.scss' => '@forward "sass:meta" as m-* show m-apply, m-load-css; @mixin paint($x: 3) { value: $x; @content; }', '/outer.scss' => '@forward "fw" as out-* show out-m-apply, out-m-load-css, out-paint;', '/hidden.scss' => '@forward "fw" hide m-apply;', '/theme.scss' => '.theme { color: red; }', '/wrapper.scss' => '@use "fw" as *; $paint: get-mixin("paint"); @mixin wrap($x) { @include m-apply($paint, $x); }', '/direct.scss' => '@use "sass:meta" as *; @mixin paint($x) { value: $x; } $paint: get-mixin("paint"); @mixin wrap($x) { @include apply($paint, $x); }', '/plain.scss' => '$plain: 1;', '/uses-only.scss' => '@use "fw" as *;', '/pre.scss' => '@forward "fw" as pre-*;'],
            Style::COMPRESSED,
            null,
            '.a{value:4}',
        ],
        'mixin-imports-legacy-named-compressed' => [
            '@use "sass:meta"; @use "sass:map"; @import "fw"; $paint: meta.get-mixin("paint"); .a { @include m_apply($mixin: $paint, $x: 5); }',
            ['/fw.scss' => '@forward "sass:meta" as m-* show m-apply, m-load-css; @mixin paint($x: 3) { value: $x; @content; }', '/outer.scss' => '@forward "fw" as out-* show out-m-apply, out-m-load-css, out-paint;', '/hidden.scss' => '@forward "fw" hide m-apply;', '/theme.scss' => '.theme { color: red; }', '/wrapper.scss' => '@use "fw" as *; $paint: get-mixin("paint"); @mixin wrap($x) { @include m-apply($paint, $x); }', '/direct.scss' => '@use "sass:meta" as *; @mixin paint($x) { value: $x; } $paint: get-mixin("paint"); @mixin wrap($x) { @include apply($paint, $x); }', '/plain.scss' => '$plain: 1;', '/uses-only.scss' => '@use "fw" as *;', '/pre.scss' => '@forward "fw" as pre-*;'],
            Style::COMPRESSED,
            null,
            '.a{value:5}',
        ],
        'mixin-imports-legacy-spread-compressed' => [
            '@use "sass:meta"; @use "sass:map"; @import "fw"; $paint: meta.get-mixin("paint"); $args: ($paint, 6); .a { @include m-apply($args...); }',
            ['/fw.scss' => '@forward "sass:meta" as m-* show m-apply, m-load-css; @mixin paint($x: 3) { value: $x; @content; }', '/outer.scss' => '@forward "fw" as out-* show out-m-apply, out-m-load-css, out-paint;', '/hidden.scss' => '@forward "fw" hide m-apply;', '/theme.scss' => '.theme { color: red; }', '/wrapper.scss' => '@use "fw" as *; $paint: get-mixin("paint"); @mixin wrap($x) { @include m-apply($paint, $x); }', '/direct.scss' => '@use "sass:meta" as *; @mixin paint($x) { value: $x; } $paint: get-mixin("paint"); @mixin wrap($x) { @include apply($paint, $x); }', '/plain.scss' => '$plain: 1;', '/uses-only.scss' => '@use "fw" as *;', '/pre.scss' => '@forward "fw" as pre-*;'],
            Style::COMPRESSED,
            null,
            '.a{value:6}',
        ],
        'mixin-imports-legacy-map-spread-compressed' => [
            '@use "sass:meta"; @use "sass:map"; @import "fw"; $paint: meta.get-mixin("paint"); $args: (mixin: $paint, x: 7); .a { @include m-apply($args...); }',
            ['/fw.scss' => '@forward "sass:meta" as m-* show m-apply, m-load-css; @mixin paint($x: 3) { value: $x; @content; }', '/outer.scss' => '@forward "fw" as out-* show out-m-apply, out-m-load-css, out-paint;', '/hidden.scss' => '@forward "fw" hide m-apply;', '/theme.scss' => '.theme { color: red; }', '/wrapper.scss' => '@use "fw" as *; $paint: get-mixin("paint"); @mixin wrap($x) { @include m-apply($paint, $x); }', '/direct.scss' => '@use "sass:meta" as *; @mixin paint($x) { value: $x; } $paint: get-mixin("paint"); @mixin wrap($x) { @include apply($paint, $x); }', '/plain.scss' => '$plain: 1;', '/uses-only.scss' => '@use "fw" as *;', '/pre.scss' => '@forward "fw" as pre-*;'],
            Style::COMPRESSED,
            null,
            '.a{value:7}',
        ],
        'mixin-imports-legacy-content-compressed' => [
            '@use "sass:meta"; @use "sass:map"; @import "fw"; $paint: meta.get-mixin("paint"); .a { @include m-apply($paint, 8) { extra: 9; } }',
            ['/fw.scss' => '@forward "sass:meta" as m-* show m-apply, m-load-css; @mixin paint($x: 3) { value: $x; @content; }', '/outer.scss' => '@forward "fw" as out-* show out-m-apply, out-m-load-css, out-paint;', '/hidden.scss' => '@forward "fw" hide m-apply;', '/theme.scss' => '.theme { color: red; }', '/wrapper.scss' => '@use "fw" as *; $paint: get-mixin("paint"); @mixin wrap($x) { @include m-apply($paint, $x); }', '/direct.scss' => '@use "sass:meta" as *; @mixin paint($x) { value: $x; } $paint: get-mixin("paint"); @mixin wrap($x) { @include apply($paint, $x); }', '/plain.scss' => '$plain: 1;', '/uses-only.scss' => '@use "fw" as *;', '/pre.scss' => '@forward "fw" as pre-*;'],
            Style::COMPRESSED,
            null,
            '.a{value:8;extra:9}',
        ],
        'mixin-imports-legacy-saved-compressed' => [
            '@use "sass:meta"; @use "sass:map"; @import "fw"; $paint: meta.get-mixin("paint"); $apply: meta.get-mixin("m_apply"); .a { @include meta.apply($apply, $paint, 10); }',
            ['/fw.scss' => '@forward "sass:meta" as m-* show m-apply, m-load-css; @mixin paint($x: 3) { value: $x; @content; }', '/outer.scss' => '@forward "fw" as out-* show out-m-apply, out-m-load-css, out-paint;', '/hidden.scss' => '@forward "fw" hide m-apply;', '/theme.scss' => '.theme { color: red; }', '/wrapper.scss' => '@use "fw" as *; $paint: get-mixin("paint"); @mixin wrap($x) { @include m-apply($paint, $x); }', '/direct.scss' => '@use "sass:meta" as *; @mixin paint($x) { value: $x; } $paint: get-mixin("paint"); @mixin wrap($x) { @include apply($paint, $x); }', '/plain.scss' => '$plain: 1;', '/uses-only.scss' => '@use "fw" as *;', '/pre.scss' => '@forward "fw" as pre-*;'],
            Style::COMPRESSED,
            null,
            '.a{value:10}',
        ],
        'mixin-imports-legacy-exists-compressed' => [
            '@use "sass:meta"; @use "sass:map"; @import "fw"; $paint: meta.get-mixin("paint"); .a { yes: meta.mixin-exists("m-apply"); no: meta.mixin-exists("missing"); }',
            ['/fw.scss' => '@forward "sass:meta" as m-* show m-apply, m-load-css; @mixin paint($x: 3) { value: $x; @content; }', '/outer.scss' => '@forward "fw" as out-* show out-m-apply, out-m-load-css, out-paint;', '/hidden.scss' => '@forward "fw" hide m-apply;', '/theme.scss' => '.theme { color: red; }', '/wrapper.scss' => '@use "fw" as *; $paint: get-mixin("paint"); @mixin wrap($x) { @include m-apply($paint, $x); }', '/direct.scss' => '@use "sass:meta" as *; @mixin paint($x) { value: $x; } $paint: get-mixin("paint"); @mixin wrap($x) { @include apply($paint, $x); }', '/plain.scss' => '$plain: 1;', '/uses-only.scss' => '@use "fw" as *;', '/pre.scss' => '@forward "fw" as pre-*;'],
            Style::COMPRESSED,
            null,
            '.a{yes:true;no:false}',
        ],
        'mixin-imports-legacy-owned-priority-compressed' => [
            '@use "sass:meta"; @use "sass:map"; @import "fw"; $paint: meta.get-mixin("paint"); @mixin m-apply($x) { owned: $x; } .a { @include m-apply(11); }',
            ['/fw.scss' => '@forward "sass:meta" as m-* show m-apply, m-load-css; @mixin paint($x: 3) { value: $x; @content; }', '/outer.scss' => '@forward "fw" as out-* show out-m-apply, out-m-load-css, out-paint;', '/hidden.scss' => '@forward "fw" hide m-apply;', '/theme.scss' => '.theme { color: red; }', '/wrapper.scss' => '@use "fw" as *; $paint: get-mixin("paint"); @mixin wrap($x) { @include m-apply($paint, $x); }', '/direct.scss' => '@use "sass:meta" as *; @mixin paint($x) { value: $x; } $paint: get-mixin("paint"); @mixin wrap($x) { @include apply($paint, $x); }', '/plain.scss' => '$plain: 1;', '/uses-only.scss' => '@use "fw" as *;', '/pre.scss' => '@forward "fw" as pre-*;'],
            Style::COMPRESSED,
            null,
            '.a{owned:11}',
        ],
        'mixin-imports-legacy-owned-get-compressed' => [
            '@use "sass:meta"; @use "sass:map"; @import "fw"; $paint: meta.get-mixin("paint"); @mixin m-apply($x) { owned: $x; } $apply: meta.get-mixin("m-apply"); .a { @include meta.apply($apply, 12); }',
            ['/fw.scss' => '@forward "sass:meta" as m-* show m-apply, m-load-css; @mixin paint($x: 3) { value: $x; @content; }', '/outer.scss' => '@forward "fw" as out-* show out-m-apply, out-m-load-css, out-paint;', '/hidden.scss' => '@forward "fw" hide m-apply;', '/theme.scss' => '.theme { color: red; }', '/wrapper.scss' => '@use "fw" as *; $paint: get-mixin("paint"); @mixin wrap($x) { @include m-apply($paint, $x); }', '/direct.scss' => '@use "sass:meta" as *; @mixin paint($x) { value: $x; } $paint: get-mixin("paint"); @mixin wrap($x) { @include apply($paint, $x); }', '/plain.scss' => '$plain: 1;', '/uses-only.scss' => '@use "fw" as *;', '/pre.scss' => '@forward "fw" as pre-*;'],
            Style::COMPRESSED,
            null,
            '.a{owned:12}',
        ],
        'mixin-imports-legacy-type-error-compressed' => [
            '@use "sass:meta"; @use "sass:map"; @import "fw"; $paint: meta.get-mixin("paint"); .a { @include m-apply(1); }',
            ['/fw.scss' => '@forward "sass:meta" as m-* show m-apply, m-load-css; @mixin paint($x: 3) { value: $x; @content; }', '/outer.scss' => '@forward "fw" as out-* show out-m-apply, out-m-load-css, out-paint;', '/hidden.scss' => '@forward "fw" hide m-apply;', '/theme.scss' => '.theme { color: red; }', '/wrapper.scss' => '@use "fw" as *; $paint: get-mixin("paint"); @mixin wrap($x) { @include m-apply($paint, $x); }', '/direct.scss' => '@use "sass:meta" as *; @mixin paint($x) { value: $x; } $paint: get-mixin("paint"); @mixin wrap($x) { @include apply($paint, $x); }', '/plain.scss' => '$plain: 1;', '/uses-only.scss' => '@use "fw" as *;', '/pre.scss' => '@forward "fw" as pre-*;'],
            Style::COMPRESSED,
            InvalidArgumentTypeException::class,
            'meta.apply() $mixin expects a mixin reference, got number.',
        ],
        'mixin-imports-legacy-missing-before-args-compressed' => [
            '@use "sass:meta"; @use "sass:map"; @import "fw"; $paint: meta.get-mixin("paint"); .a { @include missing($missing); }',
            ['/fw.scss' => '@forward "sass:meta" as m-* show m-apply, m-load-css; @mixin paint($x: 3) { value: $x; @content; }', '/outer.scss' => '@forward "fw" as out-* show out-m-apply, out-m-load-css, out-paint;', '/hidden.scss' => '@forward "fw" hide m-apply;', '/theme.scss' => '.theme { color: red; }', '/wrapper.scss' => '@use "fw" as *; $paint: get-mixin("paint"); @mixin wrap($x) { @include m-apply($paint, $x); }', '/direct.scss' => '@use "sass:meta" as *; @mixin paint($x) { value: $x; } $paint: get-mixin("paint"); @mixin wrap($x) { @include apply($paint, $x); }', '/plain.scss' => '$plain: 1;', '/uses-only.scss' => '@use "fw" as *;', '/pre.scss' => '@forward "fw" as pre-*;'],
            Style::COMPRESSED,
            UndefinedSymbolException::class,
            'Undefined mixin: missing',
        ],
        'mixin-imports-legacy-function-namespace-compressed' => [
            '@use "sass:meta"; @use "sass:map"; @import "fw"; $paint: meta.get-mixin("paint"); @function m-apply() { @return 13; } .a { fn: m-apply(); @include m-apply($paint, 14); }',
            ['/fw.scss' => '@forward "sass:meta" as m-* show m-apply, m-load-css; @mixin paint($x: 3) { value: $x; @content; }', '/outer.scss' => '@forward "fw" as out-* show out-m-apply, out-m-load-css, out-paint;', '/hidden.scss' => '@forward "fw" hide m-apply;', '/theme.scss' => '.theme { color: red; }', '/wrapper.scss' => '@use "fw" as *; $paint: get-mixin("paint"); @mixin wrap($x) { @include m-apply($paint, $x); }', '/direct.scss' => '@use "sass:meta" as *; @mixin paint($x) { value: $x; } $paint: get-mixin("paint"); @mixin wrap($x) { @include apply($paint, $x); }', '/plain.scss' => '$plain: 1;', '/uses-only.scss' => '@use "fw" as *;', '/pre.scss' => '@forward "fw" as pre-*;'],
            Style::COMPRESSED,
            null,
            '.a{fn:13;value:14}',
        ],
        'mixin-imports-legacy-evaluated-once-compressed' => [
            '@use "sass:meta"; @use "sass:map"; @import "fw"; $paint: meta.get-mixin("paint"); $n: 0; @function next() { $n: $n + 1 !global; @return $n; } .a { @include m-apply($paint, next()); count: $n; }',
            ['/fw.scss' => '@forward "sass:meta" as m-* show m-apply, m-load-css; @mixin paint($x: 3) { value: $x; @content; }', '/outer.scss' => '@forward "fw" as out-* show out-m-apply, out-m-load-css, out-paint;', '/hidden.scss' => '@forward "fw" hide m-apply;', '/theme.scss' => '.theme { color: red; }', '/wrapper.scss' => '@use "fw" as *; $paint: get-mixin("paint"); @mixin wrap($x) { @include m-apply($paint, $x); }', '/direct.scss' => '@use "sass:meta" as *; @mixin paint($x) { value: $x; } $paint: get-mixin("paint"); @mixin wrap($x) { @include apply($paint, $x); }', '/plain.scss' => '$plain: 1;', '/uses-only.scss' => '@use "fw" as *;', '/pre.scss' => '@forward "fw" as pre-*;'],
            Style::COMPRESSED,
            null,
            '.a{value:1;count:1}',
        ],
        'mixin-imports-direct-star-compressed' => [
            '@use "sass:meta" as *; @mixin paint($x) { value: $x; } $p: get-mixin("paint"); .a { @include apply($p, 15); exists: mixin-exists("apply"); }',
            ['/fw.scss' => '@forward "sass:meta" as m-* show m-apply, m-load-css; @mixin paint($x: 3) { value: $x; @content; }', '/outer.scss' => '@forward "fw" as out-* show out-m-apply, out-m-load-css, out-paint;', '/hidden.scss' => '@forward "fw" hide m-apply;', '/theme.scss' => '.theme { color: red; }', '/wrapper.scss' => '@use "fw" as *; $paint: get-mixin("paint"); @mixin wrap($x) { @include m-apply($paint, $x); }', '/direct.scss' => '@use "sass:meta" as *; @mixin paint($x) { value: $x; } $paint: get-mixin("paint"); @mixin wrap($x) { @include apply($paint, $x); }', '/plain.scss' => '$plain: 1;', '/uses-only.scss' => '@use "fw" as *;', '/pre.scss' => '@forward "fw" as pre-*;'],
            Style::COMPRESSED,
            null,
            '.a{value:15;exists:true}',
        ],
        'mixin-imports-outer-star-compressed' => [
            '@use "sass:meta"; @use "sass:map"; @use "outer" as *; $p: meta.get-mixin("out-paint"); .a { @include out-m-apply($p, 16); }',
            ['/fw.scss' => '@forward "sass:meta" as m-* show m-apply, m-load-css; @mixin paint($x: 3) { value: $x; @content; }', '/outer.scss' => '@forward "fw" as out-* show out-m-apply, out-m-load-css, out-paint;', '/hidden.scss' => '@forward "fw" hide m-apply;', '/theme.scss' => '.theme { color: red; }', '/wrapper.scss' => '@use "fw" as *; $paint: get-mixin("paint"); @mixin wrap($x) { @include m-apply($paint, $x); }', '/direct.scss' => '@use "sass:meta" as *; @mixin paint($x) { value: $x; } $paint: get-mixin("paint"); @mixin wrap($x) { @include apply($paint, $x); }', '/plain.scss' => '$plain: 1;', '/uses-only.scss' => '@use "fw" as *;', '/pre.scss' => '@forward "fw" as pre-*;'],
            Style::COMPRESSED,
            null,
            '.a{value:16}',
        ],
        'mixin-imports-hidden-star-compressed' => [
            '@use "sass:meta"; @use "sass:map"; @use "hidden" as *; .a { no: meta.mixin-exists("m-apply"); yes: meta.mixin-exists("m-load-css"); }',
            ['/fw.scss' => '@forward "sass:meta" as m-* show m-apply, m-load-css; @mixin paint($x: 3) { value: $x; @content; }', '/outer.scss' => '@forward "fw" as out-* show out-m-apply, out-m-load-css, out-paint;', '/hidden.scss' => '@forward "fw" hide m-apply;', '/theme.scss' => '.theme { color: red; }', '/wrapper.scss' => '@use "fw" as *; $paint: get-mixin("paint"); @mixin wrap($x) { @include m-apply($paint, $x); }', '/direct.scss' => '@use "sass:meta" as *; @mixin paint($x) { value: $x; } $paint: get-mixin("paint"); @mixin wrap($x) { @include apply($paint, $x); }', '/plain.scss' => '$plain: 1;', '/uses-only.scss' => '@use "fw" as *;', '/pre.scss' => '@forward "fw" as pre-*;'],
            Style::COMPRESSED,
            null,
            '.a{no:false;yes:true}',
        ],
        'mixin-imports-hidden-call-compressed' => [
            '@use "sass:meta"; @use "sass:map"; @use "hidden" as *; .a { @include m-apply($missing); }',
            ['/fw.scss' => '@forward "sass:meta" as m-* show m-apply, m-load-css; @mixin paint($x: 3) { value: $x; @content; }', '/outer.scss' => '@forward "fw" as out-* show out-m-apply, out-m-load-css, out-paint;', '/hidden.scss' => '@forward "fw" hide m-apply;', '/theme.scss' => '.theme { color: red; }', '/wrapper.scss' => '@use "fw" as *; $paint: get-mixin("paint"); @mixin wrap($x) { @include m-apply($paint, $x); }', '/direct.scss' => '@use "sass:meta" as *; @mixin paint($x) { value: $x; } $paint: get-mixin("paint"); @mixin wrap($x) { @include apply($paint, $x); }', '/plain.scss' => '$plain: 1;', '/uses-only.scss' => '@use "fw" as *;', '/pre.scss' => '@forward "fw" as pre-*;'],
            Style::COMPRESSED,
            UndefinedSymbolException::class,
            'Undefined mixin: m-apply',
        ],
        'mixin-imports-not-reexported-compressed' => [
            '@use "sass:meta"; @use "sass:map"; @use "uses-only" as u; .a { no: meta.mixin-exists("m-apply", "u"); key: map.has-key(meta.module-mixins("u"), "m-apply"); }',
            ['/fw.scss' => '@forward "sass:meta" as m-* show m-apply, m-load-css; @mixin paint($x: 3) { value: $x; @content; }', '/outer.scss' => '@forward "fw" as out-* show out-m-apply, out-m-load-css, out-paint;', '/hidden.scss' => '@forward "fw" hide m-apply;', '/theme.scss' => '.theme { color: red; }', '/wrapper.scss' => '@use "fw" as *; $paint: get-mixin("paint"); @mixin wrap($x) { @include m-apply($paint, $x); }', '/direct.scss' => '@use "sass:meta" as *; @mixin paint($x) { value: $x; } $paint: get-mixin("paint"); @mixin wrap($x) { @include apply($paint, $x); }', '/plain.scss' => '$plain: 1;', '/uses-only.scss' => '@use "fw" as *;', '/pre.scss' => '@forward "fw" as pre-*;'],
            Style::COMPRESSED,
            null,
            '.a{no:false;key:false}',
        ],
        'mixin-imports-wrapper-star-compressed' => [
            '@use "sass:meta"; @use "sass:map"; @use "wrapper" as w; .a { @include w.wrap(19); }',
            ['/fw.scss' => '@forward "sass:meta" as m-* show m-apply, m-load-css; @mixin paint($x: 3) { value: $x; @content; }', '/outer.scss' => '@forward "fw" as out-* show out-m-apply, out-m-load-css, out-paint;', '/hidden.scss' => '@forward "fw" hide m-apply;', '/theme.scss' => '.theme { color: red; }', '/wrapper.scss' => '@use "fw" as *; $paint: get-mixin("paint"); @mixin wrap($x) { @include m-apply($paint, $x); }', '/direct.scss' => '@use "sass:meta" as *; @mixin paint($x) { value: $x; } $paint: get-mixin("paint"); @mixin wrap($x) { @include apply($paint, $x); }', '/plain.scss' => '$plain: 1;', '/uses-only.scss' => '@use "fw" as *;', '/pre.scss' => '@forward "fw" as pre-*;'],
            Style::COMPRESSED,
            null,
            '.a{value:19}',
        ],
        'mixin-imports-wrapper-legacy-compressed' => [
            '@use "sass:meta"; @use "sass:map"; @import "wrapper"; .a { @include wrap(20); }',
            ['/fw.scss' => '@forward "sass:meta" as m-* show m-apply, m-load-css; @mixin paint($x: 3) { value: $x; @content; }', '/outer.scss' => '@forward "fw" as out-* show out-m-apply, out-m-load-css, out-paint;', '/hidden.scss' => '@forward "fw" hide m-apply;', '/theme.scss' => '.theme { color: red; }', '/wrapper.scss' => '@use "fw" as *; $paint: get-mixin("paint"); @mixin wrap($x) { @include m-apply($paint, $x); }', '/direct.scss' => '@use "sass:meta" as *; @mixin paint($x) { value: $x; } $paint: get-mixin("paint"); @mixin wrap($x) { @include apply($paint, $x); }', '/plain.scss' => '$plain: 1;', '/uses-only.scss' => '@use "fw" as *;', '/pre.scss' => '@forward "fw" as pre-*;'],
            Style::COMPRESSED,
            null,
            '.a{value:20}',
        ],
        'mixin-imports-direct-wrapper-legacy-compressed' => [
            '@use "sass:meta"; @use "sass:map"; @import "direct"; .a { @include wrap(21); }',
            ['/fw.scss' => '@forward "sass:meta" as m-* show m-apply, m-load-css; @mixin paint($x: 3) { value: $x; @content; }', '/outer.scss' => '@forward "fw" as out-* show out-m-apply, out-m-load-css, out-paint;', '/hidden.scss' => '@forward "fw" hide m-apply;', '/theme.scss' => '.theme { color: red; }', '/wrapper.scss' => '@use "fw" as *; $paint: get-mixin("paint"); @mixin wrap($x) { @include m-apply($paint, $x); }', '/direct.scss' => '@use "sass:meta" as *; @mixin paint($x) { value: $x; } $paint: get-mixin("paint"); @mixin wrap($x) { @include apply($paint, $x); }', '/plain.scss' => '$plain: 1;', '/uses-only.scss' => '@use "fw" as *;', '/pre.scss' => '@forward "fw" as pre-*;'],
            Style::COMPRESSED,
            null,
            '.a{value:21}',
        ],
        'mixin-imports-unrelated-import-does-not-import-old-forwards-compressed' => [
            '@use "sass:meta"; @use "sass:map"; @forward "fw"; @import "plain"; .a { @include m-apply($missing); }',
            ['/fw.scss' => '@forward "sass:meta" as m-* show m-apply, m-load-css; @mixin paint($x: 3) { value: $x; @content; }', '/outer.scss' => '@forward "fw" as out-* show out-m-apply, out-m-load-css, out-paint;', '/hidden.scss' => '@forward "fw" hide m-apply;', '/theme.scss' => '.theme { color: red; }', '/wrapper.scss' => '@use "fw" as *; $paint: get-mixin("paint"); @mixin wrap($x) { @include m-apply($paint, $x); }', '/direct.scss' => '@use "sass:meta" as *; @mixin paint($x) { value: $x; } $paint: get-mixin("paint"); @mixin wrap($x) { @include apply($paint, $x); }', '/plain.scss' => '$plain: 1;', '/uses-only.scss' => '@use "fw" as *;', '/pre.scss' => '@forward "fw" as pre-*;'],
            Style::COMPRESSED,
            UndefinedSymbolException::class,
            'Undefined mixin: m-apply',
        ],
        'mixin-imports-nested-import-compressed' => [
            '@use "sass:meta"; @use "sass:map"; @import "nested"; $p: meta.get-mixin("paint"); .a { @include m-apply($p, 22); }',
            ['/fw.scss' => '@forward "sass:meta" as m-* show m-apply, m-load-css; @mixin paint($x: 3) { value: $x; @content; }', '/outer.scss' => '@forward "fw" as out-* show out-m-apply, out-m-load-css, out-paint;', '/hidden.scss' => '@forward "fw" hide m-apply;', '/theme.scss' => '.theme { color: red; }', '/wrapper.scss' => '@use "fw" as *; $paint: get-mixin("paint"); @mixin wrap($x) { @include m-apply($paint, $x); }', '/direct.scss' => '@use "sass:meta" as *; @mixin paint($x) { value: $x; } $paint: get-mixin("paint"); @mixin wrap($x) { @include apply($paint, $x); }', '/plain.scss' => '$plain: 1;', '/uses-only.scss' => '@use "fw" as *;', '/pre.scss' => '@forward "fw" as pre-*;', '/nested.scss' => '@import "fw";'],
            Style::COMPRESSED,
            null,
            '.a{value:22}',
        ],
        'mixin-imports-saved-before-owned-compressed' => [
            '@use "sass:meta"; @use "sass:map"; @use "fw" as *; $paint: meta.get-mixin("paint"); $apply: meta.get-mixin("m-apply"); @mixin m-apply($x) { owned: $x; } .a { @include meta.apply($apply, $paint, 23); }',
            ['/fw.scss' => '@forward "sass:meta" as m-* show m-apply, m-load-css; @mixin paint($x: 3) { value: $x; @content; }', '/outer.scss' => '@forward "fw" as out-* show out-m-apply, out-m-load-css, out-paint;', '/hidden.scss' => '@forward "fw" hide m-apply;', '/theme.scss' => '.theme { color: red; }', '/wrapper.scss' => '@use "fw" as *; $paint: get-mixin("paint"); @mixin wrap($x) { @include m-apply($paint, $x); }', '/direct.scss' => '@use "sass:meta" as *; @mixin paint($x) { value: $x; } $paint: get-mixin("paint"); @mixin wrap($x) { @include apply($paint, $x); }', '/plain.scss' => '$plain: 1;', '/uses-only.scss' => '@use "fw" as *;', '/pre.scss' => '@forward "fw" as pre-*;'],
            Style::COMPRESSED,
            null,
            '.a{value:23}',
        ],
        'mixin-imports-independent-module-compressed' => [
            '@use "sass:meta"; @use "sass:map"; @use "fw" as *; @use "island" as i; .a { yes: meta.mixin-exists("m-apply"); }',
            ['/fw.scss' => '@forward "sass:meta" as m-* show m-apply, m-load-css; @mixin paint($x: 3) { value: $x; @content; }', '/outer.scss' => '@forward "fw" as out-* show out-m-apply, out-m-load-css, out-paint;', '/hidden.scss' => '@forward "fw" hide m-apply;', '/theme.scss' => '.theme { color: red; }', '/wrapper.scss' => '@use "fw" as *; $paint: get-mixin("paint"); @mixin wrap($x) { @include m-apply($paint, $x); }', '/direct.scss' => '@use "sass:meta" as *; @mixin paint($x) { value: $x; } $paint: get-mixin("paint"); @mixin wrap($x) { @include apply($paint, $x); }', '/plain.scss' => '$plain: 1;', '/uses-only.scss' => '@use "fw" as *;', '/pre.scss' => '@forward "fw" as pre-*;', '/island.scss' => '@use "sass:meta"; .island { no: meta.mixin-exists("m-apply"); }'],
            Style::COMPRESSED,
            null,
            '.island{no:false}.a{yes:true}',
        ],
    ]);
});
