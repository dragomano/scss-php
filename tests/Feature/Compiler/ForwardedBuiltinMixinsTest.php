<?php

declare(strict_types=1);

use Bugo\SCSS\Compiler;
use Bugo\SCSS\CompilerOptions;
use Bugo\SCSS\Exceptions\DuplicateArgumentException;
use Bugo\SCSS\Exceptions\InvalidArgumentTypeException;
use Bugo\SCSS\Exceptions\ModuleResolutionException;
use Bugo\SCSS\Exceptions\UndefinedSymbolException;
use Bugo\SCSS\Style;
use Tests\Support\MemoryLoader;

describe('Forwarded builtin mixins', function () {
    it('resolves forwarded builtin mixins for calls and metadata queries', function (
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
        'forwarded-mixins-qualified-apply-expanded' => [
            '@use "sass:meta"; @use "sass:map"; @use "fw" as f; $paint: meta.get-mixin("paint", $module: "f"); .a { @include f.m-apply($paint, 4); }',
            ['/fw.scss' => '@forward "sass:meta" as m-* show m-apply, m-load-css; @mixin paint($x: 3) { value: $x; @content; }', '/outer.scss' => '@forward "fw" as out-* show out-m-apply, out-m-load-css, out-paint;', '/hidden.scss' => '@forward "fw" hide m-apply;', '/private.scss' => '@forward "sass:meta" as _m-*;', '/private-outer.scss' => '@forward "private" as public-*;', '/theme.scss' => '.theme { color: red; }', '/math.scss' => '@forward "sass:math" as m-*;', '/override.scss' => '@forward "fw"; @mixin m-apply($x: 7) { owned: $x; }'],
            Style::EXPANDED,
            null,
            <<<'RESULT'
            .a {
              value: 4;
            }
            RESULT,
        ],
        'forwarded-mixins-qualified-content-expanded' => [
            '@use "sass:meta"; @use "sass:map"; @use "fw" as f; $paint: meta.get-mixin("paint", $module: "f"); .a { @include f.m-apply($paint, 4) { extra: 5; } }',
            ['/fw.scss' => '@forward "sass:meta" as m-* show m-apply, m-load-css; @mixin paint($x: 3) { value: $x; @content; }', '/outer.scss' => '@forward "fw" as out-* show out-m-apply, out-m-load-css, out-paint;', '/hidden.scss' => '@forward "fw" hide m-apply;', '/private.scss' => '@forward "sass:meta" as _m-*;', '/private-outer.scss' => '@forward "private" as public-*;', '/theme.scss' => '.theme { color: red; }', '/math.scss' => '@forward "sass:math" as m-*;', '/override.scss' => '@forward "fw"; @mixin m-apply($x: 7) { owned: $x; }'],
            Style::EXPANDED,
            null,
            <<<'RESULT'
            .a {
              value: 4;
              extra: 5;
            }
            RESULT,
        ],
        'forwarded-mixins-qualified-named-expanded' => [
            '@use "sass:meta"; @use "sass:map"; @use "fw" as f; $paint: meta.get-mixin("paint", $module: "f"); .a { @include f.m_apply($mixin: $paint, $x: 8); }',
            ['/fw.scss' => '@forward "sass:meta" as m-* show m-apply, m-load-css; @mixin paint($x: 3) { value: $x; @content; }', '/outer.scss' => '@forward "fw" as out-* show out-m-apply, out-m-load-css, out-paint;', '/hidden.scss' => '@forward "fw" hide m-apply;', '/private.scss' => '@forward "sass:meta" as _m-*;', '/private-outer.scss' => '@forward "private" as public-*;', '/theme.scss' => '.theme { color: red; }', '/math.scss' => '@forward "sass:math" as m-*;', '/override.scss' => '@forward "fw"; @mixin m-apply($x: 7) { owned: $x; }'],
            Style::EXPANDED,
            null,
            <<<'RESULT'
            .a {
              value: 8;
            }
            RESULT,
        ],
        'forwarded-mixins-qualified-spread-expanded' => [
            '@use "sass:meta"; @use "sass:map"; @use "fw" as f; $paint: meta.get-mixin("paint", $module: "f"); $args: ($paint, 9); .a { @include f.m-apply($args...); }',
            ['/fw.scss' => '@forward "sass:meta" as m-* show m-apply, m-load-css; @mixin paint($x: 3) { value: $x; @content; }', '/outer.scss' => '@forward "fw" as out-* show out-m-apply, out-m-load-css, out-paint;', '/hidden.scss' => '@forward "fw" hide m-apply;', '/private.scss' => '@forward "sass:meta" as _m-*;', '/private-outer.scss' => '@forward "private" as public-*;', '/theme.scss' => '.theme { color: red; }', '/math.scss' => '@forward "sass:math" as m-*;', '/override.scss' => '@forward "fw"; @mixin m-apply($x: 7) { owned: $x; }'],
            Style::EXPANDED,
            null,
            <<<'RESULT'
            .a {
              value: 9;
            }
            RESULT,
        ],
        'forwarded-mixins-qualified-map-spread-expanded' => [
            '@use "sass:meta"; @use "sass:map"; @use "fw" as f; $paint: meta.get-mixin("paint", $module: "f"); $args: (mixin: $paint, x: 10); .a { @include f.m-apply($args...); }',
            ['/fw.scss' => '@forward "sass:meta" as m-* show m-apply, m-load-css; @mixin paint($x: 3) { value: $x; @content; }', '/outer.scss' => '@forward "fw" as out-* show out-m-apply, out-m-load-css, out-paint;', '/hidden.scss' => '@forward "fw" hide m-apply;', '/private.scss' => '@forward "sass:meta" as _m-*;', '/private-outer.scss' => '@forward "private" as public-*;', '/theme.scss' => '.theme { color: red; }', '/math.scss' => '@forward "sass:math" as m-*;', '/override.scss' => '@forward "fw"; @mixin m-apply($x: 7) { owned: $x; }'],
            Style::EXPANDED,
            null,
            <<<'RESULT'
            .a {
              value: 10;
            }
            RESULT,
        ],
        'forwarded-mixins-saved-apply-expanded' => [
            '@use "sass:meta"; @use "sass:map"; @use "fw" as f; $paint: meta.get-mixin("paint", $module: "f"); $apply: meta.get-mixin("m_apply", $module: "f"); .a { @include meta.apply($apply, $paint, 5); }',
            ['/fw.scss' => '@forward "sass:meta" as m-* show m-apply, m-load-css; @mixin paint($x: 3) { value: $x; @content; }', '/outer.scss' => '@forward "fw" as out-* show out-m-apply, out-m-load-css, out-paint;', '/hidden.scss' => '@forward "fw" hide m-apply;', '/private.scss' => '@forward "sass:meta" as _m-*;', '/private-outer.scss' => '@forward "private" as public-*;', '/theme.scss' => '.theme { color: red; }', '/math.scss' => '@forward "sass:math" as m-*;', '/override.scss' => '@forward "fw"; @mixin m-apply($x: 7) { owned: $x; }'],
            Style::EXPANDED,
            null,
            <<<'RESULT'
            .a {
              value: 5;
            }
            RESULT,
        ],
        'forwarded-mixins-listed-apply-expanded' => [
            '@use "sass:meta"; @use "sass:map"; @use "fw" as f; $paint: meta.get-mixin("paint", $module: "f"); $apply: map.get(meta.module-mixins("f"), "m-apply"); .a { @include meta.apply($apply, $paint, 6); }',
            ['/fw.scss' => '@forward "sass:meta" as m-* show m-apply, m-load-css; @mixin paint($x: 3) { value: $x; @content; }', '/outer.scss' => '@forward "fw" as out-* show out-m-apply, out-m-load-css, out-paint;', '/hidden.scss' => '@forward "fw" hide m-apply;', '/private.scss' => '@forward "sass:meta" as _m-*;', '/private-outer.scss' => '@forward "private" as public-*;', '/theme.scss' => '.theme { color: red; }', '/math.scss' => '@forward "sass:math" as m-*;', '/override.scss' => '@forward "fw"; @mixin m-apply($x: 7) { owned: $x; }'],
            Style::EXPANDED,
            null,
            <<<'RESULT'
            .a {
              value: 6;
            }
            RESULT,
        ],
        'forwarded-mixins-qualified-load-css-expanded' => [
            '@use "sass:meta"; @use "sass:map"; @use "fw" as f; @include f.m-load-css("theme");',
            ['/fw.scss' => '@forward "sass:meta" as m-* show m-apply, m-load-css; @mixin paint($x: 3) { value: $x; @content; }', '/outer.scss' => '@forward "fw" as out-* show out-m-apply, out-m-load-css, out-paint;', '/hidden.scss' => '@forward "fw" hide m-apply;', '/private.scss' => '@forward "sass:meta" as _m-*;', '/private-outer.scss' => '@forward "private" as public-*;', '/theme.scss' => '.theme { color: red; }', '/math.scss' => '@forward "sass:math" as m-*;', '/override.scss' => '@forward "fw"; @mixin m-apply($x: 7) { owned: $x; }'],
            Style::EXPANDED,
            null,
            <<<'RESULT'
            .theme {
              color: red;
            }
            RESULT,
        ],
        'forwarded-mixins-load-css-variable-expanded' => [
            '@use "sass:meta"; @use "sass:map"; @use "fw" as f; $url: "theme"; @include f.m-load-css($url);',
            ['/fw.scss' => '@forward "sass:meta" as m-* show m-apply, m-load-css; @mixin paint($x: 3) { value: $x; @content; }', '/outer.scss' => '@forward "fw" as out-* show out-m-apply, out-m-load-css, out-paint;', '/hidden.scss' => '@forward "fw" hide m-apply;', '/private.scss' => '@forward "sass:meta" as _m-*;', '/private-outer.scss' => '@forward "private" as public-*;', '/theme.scss' => '.theme { color: red; }', '/math.scss' => '@forward "sass:math" as m-*;', '/override.scss' => '@forward "fw"; @mixin m-apply($x: 7) { owned: $x; }'],
            Style::EXPANDED,
            null,
            <<<'RESULT'
            .theme {
              color: red;
            }
            RESULT,
        ],
        'forwarded-mixins-saved-load-css-expanded' => [
            '@use "sass:meta"; @use "sass:map"; @use "fw" as f; $load: meta.get-mixin("m-load-css", $module: "f"); @include meta.apply($load, "theme");',
            ['/fw.scss' => '@forward "sass:meta" as m-* show m-apply, m-load-css; @mixin paint($x: 3) { value: $x; @content; }', '/outer.scss' => '@forward "fw" as out-* show out-m-apply, out-m-load-css, out-paint;', '/hidden.scss' => '@forward "fw" hide m-apply;', '/private.scss' => '@forward "sass:meta" as _m-*;', '/private-outer.scss' => '@forward "private" as public-*;', '/theme.scss' => '.theme { color: red; }', '/math.scss' => '@forward "sass:math" as m-*;', '/override.scss' => '@forward "fw"; @mixin m-apply($x: 7) { owned: $x; }'],
            Style::EXPANDED,
            null,
            <<<'RESULT'
            .theme {
              color: red;
            }
            RESULT,
        ],
        'forwarded-mixins-listed-load-css-expanded' => [
            '@use "sass:meta"; @use "sass:map"; @use "fw" as f; $load: map.get(meta.module-mixins("f"), "m-load-css"); @include meta.apply($load, "theme");',
            ['/fw.scss' => '@forward "sass:meta" as m-* show m-apply, m-load-css; @mixin paint($x: 3) { value: $x; @content; }', '/outer.scss' => '@forward "fw" as out-* show out-m-apply, out-m-load-css, out-paint;', '/hidden.scss' => '@forward "fw" hide m-apply;', '/private.scss' => '@forward "sass:meta" as _m-*;', '/private-outer.scss' => '@forward "private" as public-*;', '/theme.scss' => '.theme { color: red; }', '/math.scss' => '@forward "sass:math" as m-*;', '/override.scss' => '@forward "fw"; @mixin m-apply($x: 7) { owned: $x; }'],
            Style::EXPANDED,
            null,
            <<<'RESULT'
            .theme {
              color: red;
            }
            RESULT,
        ],
        'forwarded-mixins-exists-expanded' => [
            '@use "sass:meta"; @use "sass:map"; @use "fw" as f; .a { yes: meta.mixin-exists("m_apply", "f"); no: meta.mixin-exists("apply", "f"); unknown: meta.mixin-exists("m-missing", "f"); }',
            ['/fw.scss' => '@forward "sass:meta" as m-* show m-apply, m-load-css; @mixin paint($x: 3) { value: $x; @content; }', '/outer.scss' => '@forward "fw" as out-* show out-m-apply, out-m-load-css, out-paint;', '/hidden.scss' => '@forward "fw" hide m-apply;', '/private.scss' => '@forward "sass:meta" as _m-*;', '/private-outer.scss' => '@forward "private" as public-*;', '/theme.scss' => '.theme { color: red; }', '/math.scss' => '@forward "sass:math" as m-*;', '/override.scss' => '@forward "fw"; @mixin m-apply($x: 7) { owned: $x; }'],
            Style::EXPANDED,
            null,
            <<<'RESULT'
            .a {
              yes: true;
              no: false;
              unknown: false;
            }
            RESULT,
        ],
        'forwarded-mixins-accepts-content-expanded' => [
            '@use "sass:meta"; @use "sass:map"; @use "fw" as f; .a { apply: meta.accepts-content(meta.get-mixin("m-apply", $module: "f")); load: meta.accepts-content(meta.get-mixin("m-load-css", $module: "f")); }',
            ['/fw.scss' => '@forward "sass:meta" as m-* show m-apply, m-load-css; @mixin paint($x: 3) { value: $x; @content; }', '/outer.scss' => '@forward "fw" as out-* show out-m-apply, out-m-load-css, out-paint;', '/hidden.scss' => '@forward "fw" hide m-apply;', '/private.scss' => '@forward "sass:meta" as _m-*;', '/private-outer.scss' => '@forward "private" as public-*;', '/theme.scss' => '.theme { color: red; }', '/math.scss' => '@forward "sass:math" as m-*;', '/override.scss' => '@forward "fw"; @mixin m-apply($x: 7) { owned: $x; }'],
            Style::EXPANDED,
            null,
            <<<'RESULT'
            .a {
              apply: true;
              load: false;
            }
            RESULT,
        ],
        'forwarded-mixins-list-members-expanded' => [
            '@use "sass:meta"; @use "sass:map"; @use "fw" as f; .a { keys: map.keys(meta.module-mixins("f")); }',
            ['/fw.scss' => '@forward "sass:meta" as m-* show m-apply, m-load-css; @mixin paint($x: 3) { value: $x; @content; }', '/outer.scss' => '@forward "fw" as out-* show out-m-apply, out-m-load-css, out-paint;', '/hidden.scss' => '@forward "fw" hide m-apply;', '/private.scss' => '@forward "sass:meta" as _m-*;', '/private-outer.scss' => '@forward "private" as public-*;', '/theme.scss' => '.theme { color: red; }', '/math.scss' => '@forward "sass:math" as m-*;', '/override.scss' => '@forward "fw"; @mixin m-apply($x: 7) { owned: $x; }'],
            Style::EXPANDED,
            null,
            <<<'RESULT'
            .a {
              keys: "m-apply", "m-load-css", "paint";
            }
            RESULT,
        ],
        'forwarded-mixins-reference-identity-expanded' => [
            '@use "sass:meta"; @use "sass:map"; @use "fw" as f; @use "outer" as o; .a { same: meta.get-mixin("m-apply", $module: "f") == meta.get-mixin("out-m-apply", $module: "o"); }',
            ['/fw.scss' => '@forward "sass:meta" as m-* show m-apply, m-load-css; @mixin paint($x: 3) { value: $x; @content; }', '/outer.scss' => '@forward "fw" as out-* show out-m-apply, out-m-load-css, out-paint;', '/hidden.scss' => '@forward "fw" hide m-apply;', '/private.scss' => '@forward "sass:meta" as _m-*;', '/private-outer.scss' => '@forward "private" as public-*;', '/theme.scss' => '.theme { color: red; }', '/math.scss' => '@forward "sass:math" as m-*;', '/override.scss' => '@forward "fw"; @mixin m-apply($x: 7) { owned: $x; }'],
            Style::EXPANDED,
            null,
            <<<'RESULT'
            .a {
              same: true;
            }
            RESULT,
        ],
        'forwarded-mixins-outer-apply-expanded' => [
            '@use "sass:meta"; @use "sass:map"; @use "fw" as f; @use "outer" as o; $paint: meta.get-mixin("paint", $module: "f"); .a { @include o.out-m-apply($paint, 11); }',
            ['/fw.scss' => '@forward "sass:meta" as m-* show m-apply, m-load-css; @mixin paint($x: 3) { value: $x; @content; }', '/outer.scss' => '@forward "fw" as out-* show out-m-apply, out-m-load-css, out-paint;', '/hidden.scss' => '@forward "fw" hide m-apply;', '/private.scss' => '@forward "sass:meta" as _m-*;', '/private-outer.scss' => '@forward "private" as public-*;', '/theme.scss' => '.theme { color: red; }', '/math.scss' => '@forward "sass:math" as m-*;', '/override.scss' => '@forward "fw"; @mixin m-apply($x: 7) { owned: $x; }'],
            Style::EXPANDED,
            null,
            <<<'RESULT'
            .a {
              value: 11;
            }
            RESULT,
        ],
        'forwarded-mixins-outer-exists-expanded' => [
            '@use "sass:meta"; @use "sass:map"; @use "fw" as f; @use "outer" as o; .a { yes: meta.mixin-exists("out-m-apply", "o"); no: meta.mixin-exists("m-apply", "o"); }',
            ['/fw.scss' => '@forward "sass:meta" as m-* show m-apply, m-load-css; @mixin paint($x: 3) { value: $x; @content; }', '/outer.scss' => '@forward "fw" as out-* show out-m-apply, out-m-load-css, out-paint;', '/hidden.scss' => '@forward "fw" hide m-apply;', '/private.scss' => '@forward "sass:meta" as _m-*;', '/private-outer.scss' => '@forward "private" as public-*;', '/theme.scss' => '.theme { color: red; }', '/math.scss' => '@forward "sass:math" as m-*;', '/override.scss' => '@forward "fw"; @mixin m-apply($x: 7) { owned: $x; }'],
            Style::EXPANDED,
            null,
            <<<'RESULT'
            .a {
              yes: true;
              no: false;
            }
            RESULT,
        ],
        'forwarded-mixins-hidden-query-expanded' => [
            '@use "sass:meta"; @use "sass:map"; @use "fw" as f; @use "hidden" as h; .a { no: meta.mixin-exists("m-apply", "h"); yes: meta.mixin-exists("m-load-css", "h"); }',
            ['/fw.scss' => '@forward "sass:meta" as m-* show m-apply, m-load-css; @mixin paint($x: 3) { value: $x; @content; }', '/outer.scss' => '@forward "fw" as out-* show out-m-apply, out-m-load-css, out-paint;', '/hidden.scss' => '@forward "fw" hide m-apply;', '/private.scss' => '@forward "sass:meta" as _m-*;', '/private-outer.scss' => '@forward "private" as public-*;', '/theme.scss' => '.theme { color: red; }', '/math.scss' => '@forward "sass:math" as m-*;', '/override.scss' => '@forward "fw"; @mixin m-apply($x: 7) { owned: $x; }'],
            Style::EXPANDED,
            null,
            <<<'RESULT'
            .a {
              no: false;
              yes: true;
            }
            RESULT,
        ],
        'forwarded-mixins-hidden-call-expanded' => [
            '@use "sass:meta"; @use "sass:map"; @use "fw" as f; @use "hidden" as h; .a { @include h.m-apply($missing); }',
            ['/fw.scss' => '@forward "sass:meta" as m-* show m-apply, m-load-css; @mixin paint($x: 3) { value: $x; @content; }', '/outer.scss' => '@forward "fw" as out-* show out-m-apply, out-m-load-css, out-paint;', '/hidden.scss' => '@forward "fw" hide m-apply;', '/private.scss' => '@forward "sass:meta" as _m-*;', '/private-outer.scss' => '@forward "private" as public-*;', '/theme.scss' => '.theme { color: red; }', '/math.scss' => '@forward "sass:math" as m-*;', '/override.scss' => '@forward "fw"; @mixin m-apply($x: 7) { owned: $x; }'],
            Style::EXPANDED,
            UndefinedSymbolException::class,
            'Undefined mixin: m-apply',
        ],
        'forwarded-mixins-bare-forward-not-imported-expanded' => [
            '@use "sass:meta"; @use "sass:map"; @use "fw" as f; $paint: meta.get-mixin("paint", $module: "f"); .a { @include m-apply($paint); }',
            ['/fw.scss' => '@forward "sass:meta" as m-* show m-apply, m-load-css; @mixin paint($x: 3) { value: $x; @content; }', '/outer.scss' => '@forward "fw" as out-* show out-m-apply, out-m-load-css, out-paint;', '/hidden.scss' => '@forward "fw" hide m-apply;', '/private.scss' => '@forward "sass:meta" as _m-*;', '/private-outer.scss' => '@forward "private" as public-*;', '/theme.scss' => '.theme { color: red; }', '/math.scss' => '@forward "sass:math" as m-*;', '/override.scss' => '@forward "fw"; @mixin m-apply($x: 7) { owned: $x; }'],
            Style::EXPANDED,
            UndefinedSymbolException::class,
            'Undefined mixin: m-apply',
        ],
        'forwarded-mixins-math-valid-query-expanded' => [
            '@use "sass:meta"; @use "sass:map"; @use "fw" as f; @use "math" as m; .a { no: meta.mixin-exists("m-apply", "m"); empty: map.has-key(meta.module-mixins("m"), "m-apply"); }',
            ['/fw.scss' => '@forward "sass:meta" as m-* show m-apply, m-load-css; @mixin paint($x: 3) { value: $x; @content; }', '/outer.scss' => '@forward "fw" as out-* show out-m-apply, out-m-load-css, out-paint;', '/hidden.scss' => '@forward "fw" hide m-apply;', '/private.scss' => '@forward "sass:meta" as _m-*;', '/private-outer.scss' => '@forward "private" as public-*;', '/theme.scss' => '.theme { color: red; }', '/math.scss' => '@forward "sass:math" as m-*;', '/override.scss' => '@forward "fw"; @mixin m-apply($x: 7) { owned: $x; }'],
            Style::EXPANDED,
            null,
            <<<'RESULT'
            .a {
              no: false;
              empty: false;
            }
            RESULT,
        ],
        'forwarded-mixins-missing-before-args-expanded' => [
            '@use "sass:meta"; @use "sass:map"; @use "fw" as f; .a { @include f.m-missing($missing); }',
            ['/fw.scss' => '@forward "sass:meta" as m-* show m-apply, m-load-css; @mixin paint($x: 3) { value: $x; @content; }', '/outer.scss' => '@forward "fw" as out-* show out-m-apply, out-m-load-css, out-paint;', '/hidden.scss' => '@forward "fw" hide m-apply;', '/private.scss' => '@forward "sass:meta" as _m-*;', '/private-outer.scss' => '@forward "private" as public-*;', '/theme.scss' => '.theme { color: red; }', '/math.scss' => '@forward "sass:math" as m-*;', '/override.scss' => '@forward "fw"; @mixin m-apply($x: 7) { owned: $x; }'],
            Style::EXPANDED,
            UndefinedSymbolException::class,
            'Undefined mixin: m-missing',
        ],
        'forwarded-mixins-missing-get-expanded' => [
            '@use "sass:meta"; @use "sass:map"; @use "fw" as f; $m: meta.get-mixin("m-missing", $module: "f");',
            ['/fw.scss' => '@forward "sass:meta" as m-* show m-apply, m-load-css; @mixin paint($x: 3) { value: $x; @content; }', '/outer.scss' => '@forward "fw" as out-* show out-m-apply, out-m-load-css, out-paint;', '/hidden.scss' => '@forward "fw" hide m-apply;', '/private.scss' => '@forward "sass:meta" as _m-*;', '/private-outer.scss' => '@forward "private" as public-*;', '/theme.scss' => '.theme { color: red; }', '/math.scss' => '@forward "sass:math" as m-*;', '/override.scss' => '@forward "fw"; @mixin m-apply($x: 7) { owned: $x; }'],
            Style::EXPANDED,
            ModuleResolutionException::class,
            'meta.get-mixin() could not find \'m-missing\' in module \'f\'.',
        ],
        'forwarded-mixins-same-name-namespace-expanded' => [
            '@use "sass:meta" as inspect; @use "fw" as meta; $p: inspect.get-mixin("paint", $module: "meta"); .a { @include meta.m-apply($p, 12); }',
            ['/fw.scss' => '@forward "sass:meta" as m-* show m-apply, m-load-css; @mixin paint($x: 3) { value: $x; @content; }', '/outer.scss' => '@forward "fw" as out-* show out-m-apply, out-m-load-css, out-paint;', '/hidden.scss' => '@forward "fw" hide m-apply;', '/private.scss' => '@forward "sass:meta" as _m-*;', '/private-outer.scss' => '@forward "private" as public-*;', '/theme.scss' => '.theme { color: red; }', '/math.scss' => '@forward "sass:math" as m-*;', '/override.scss' => '@forward "fw"; @mixin m-apply($x: 7) { owned: $x; }'],
            Style::EXPANDED,
            null,
            <<<'RESULT'
            .a {
              value: 12;
            }
            RESULT,
        ],
        'forwarded-mixins-owned-override-expanded' => [
            '@use "sass:meta"; @use "sass:map"; @use "fw" as f; @use "override" as own; .a { @include own.m-apply(13); }',
            ['/fw.scss' => '@forward "sass:meta" as m-* show m-apply, m-load-css; @mixin paint($x: 3) { value: $x; @content; }', '/outer.scss' => '@forward "fw" as out-* show out-m-apply, out-m-load-css, out-paint;', '/hidden.scss' => '@forward "fw" hide m-apply;', '/private.scss' => '@forward "sass:meta" as _m-*;', '/private-outer.scss' => '@forward "private" as public-*;', '/theme.scss' => '.theme { color: red; }', '/math.scss' => '@forward "sass:math" as m-*;', '/override.scss' => '@forward "fw"; @mixin m-apply($x: 7) { owned: $x; }'],
            Style::EXPANDED,
            null,
            <<<'RESULT'
            .a {
              owned: 13;
            }
            RESULT,
        ],
        'forwarded-mixins-owned-list-expanded' => [
            '@use "sass:meta"; @use "sass:map"; @use "fw" as f; @use "override" as own; $m: map.get(meta.module-mixins("own"), "m-apply"); .a { @include meta.apply($m, 14); }',
            ['/fw.scss' => '@forward "sass:meta" as m-* show m-apply, m-load-css; @mixin paint($x: 3) { value: $x; @content; }', '/outer.scss' => '@forward "fw" as out-* show out-m-apply, out-m-load-css, out-paint;', '/hidden.scss' => '@forward "fw" hide m-apply;', '/private.scss' => '@forward "sass:meta" as _m-*;', '/private-outer.scss' => '@forward "private" as public-*;', '/theme.scss' => '.theme { color: red; }', '/math.scss' => '@forward "sass:math" as m-*;', '/override.scss' => '@forward "fw"; @mixin m-apply($x: 7) { owned: $x; }'],
            Style::EXPANDED,
            null,
            <<<'RESULT'
            .a {
              owned: 14;
            }
            RESULT,
        ],
        'forwarded-mixins-owned-get-expanded' => [
            '@use "sass:meta"; @use "sass:map"; @use "fw" as f; @use "override" as own; $m: meta.get-mixin("m-apply", $module: "own"); .a { @include meta.apply($m, 15); }',
            ['/fw.scss' => '@forward "sass:meta" as m-* show m-apply, m-load-css; @mixin paint($x: 3) { value: $x; @content; }', '/outer.scss' => '@forward "fw" as out-* show out-m-apply, out-m-load-css, out-paint;', '/hidden.scss' => '@forward "fw" hide m-apply;', '/private.scss' => '@forward "sass:meta" as _m-*;', '/private-outer.scss' => '@forward "private" as public-*;', '/theme.scss' => '.theme { color: red; }', '/math.scss' => '@forward "sass:math" as m-*;', '/override.scss' => '@forward "fw"; @mixin m-apply($x: 7) { owned: $x; }'],
            Style::EXPANDED,
            null,
            <<<'RESULT'
            .a {
              owned: 15;
            }
            RESULT,
        ],
        'forwarded-mixins-direct-meta-exists-expanded' => [
            '@use "sass:meta"; @use "sass:map"; @use "fw" as f; .a { apply: meta.mixin-exists("apply", "meta"); load: meta.mixin-exists("load_css", "meta"); no: meta.mixin-exists("missing", "meta"); }',
            ['/fw.scss' => '@forward "sass:meta" as m-* show m-apply, m-load-css; @mixin paint($x: 3) { value: $x; @content; }', '/outer.scss' => '@forward "fw" as out-* show out-m-apply, out-m-load-css, out-paint;', '/hidden.scss' => '@forward "fw" hide m-apply;', '/private.scss' => '@forward "sass:meta" as _m-*;', '/private-outer.scss' => '@forward "private" as public-*;', '/theme.scss' => '.theme { color: red; }', '/math.scss' => '@forward "sass:math" as m-*;', '/override.scss' => '@forward "fw"; @mixin m-apply($x: 7) { owned: $x; }'],
            Style::EXPANDED,
            null,
            <<<'RESULT'
            .a {
              apply: true;
              load: true;
              no: false;
            }
            RESULT,
        ],
        'forwarded-mixins-argument-evaluated-once-expanded' => [
            '@use "sass:meta"; @use "sass:map"; @use "fw" as f; $paint: meta.get-mixin("paint", $module: "f"); $n: 0; @function next() { $n: $n + 1 !global; @return $n; } .a { @include f.m-apply($paint, next()); count: $n; }',
            ['/fw.scss' => '@forward "sass:meta" as m-* show m-apply, m-load-css; @mixin paint($x: 3) { value: $x; @content; }', '/outer.scss' => '@forward "fw" as out-* show out-m-apply, out-m-load-css, out-paint;', '/hidden.scss' => '@forward "fw" hide m-apply;', '/private.scss' => '@forward "sass:meta" as _m-*;', '/private-outer.scss' => '@forward "private" as public-*;', '/theme.scss' => '.theme { color: red; }', '/math.scss' => '@forward "sass:math" as m-*;', '/override.scss' => '@forward "fw"; @mixin m-apply($x: 7) { owned: $x; }'],
            Style::EXPANDED,
            null,
            <<<'RESULT'
            .a {
              value: 1;
              count: 1;
            }
            RESULT,
        ],
        'forwarded-mixins-builtin-type-error-expanded' => [
            '@use "sass:meta"; @use "sass:map"; @use "fw" as f; .a { @include f.m-apply(1); }',
            ['/fw.scss' => '@forward "sass:meta" as m-* show m-apply, m-load-css; @mixin paint($x: 3) { value: $x; @content; }', '/outer.scss' => '@forward "fw" as out-* show out-m-apply, out-m-load-css, out-paint;', '/hidden.scss' => '@forward "fw" hide m-apply;', '/private.scss' => '@forward "sass:meta" as _m-*;', '/private-outer.scss' => '@forward "private" as public-*;', '/theme.scss' => '.theme { color: red; }', '/math.scss' => '@forward "sass:math" as m-*;', '/override.scss' => '@forward "fw"; @mixin m-apply($x: 7) { owned: $x; }'],
            Style::EXPANDED,
            InvalidArgumentTypeException::class,
            'meta.apply() $mixin expects a mixin reference, got number.',
        ],
        'forwarded-mixins-builtin-duplicate-expanded' => [
            '@use "sass:meta"; @use "sass:map"; @use "fw" as f; $paint: meta.get-mixin("paint", $module: "f"); .a { @include f.m-apply($paint, $mixin: $paint); }',
            ['/fw.scss' => '@forward "sass:meta" as m-* show m-apply, m-load-css; @mixin paint($x: 3) { value: $x; @content; }', '/outer.scss' => '@forward "fw" as out-* show out-m-apply, out-m-load-css, out-paint;', '/hidden.scss' => '@forward "fw" hide m-apply;', '/private.scss' => '@forward "sass:meta" as _m-*;', '/private-outer.scss' => '@forward "private" as public-*;', '/theme.scss' => '.theme { color: red; }', '/math.scss' => '@forward "sass:math" as m-*;', '/override.scss' => '@forward "fw"; @mixin m-apply($x: 7) { owned: $x; }'],
            Style::EXPANDED,
            DuplicateArgumentException::class,
            'Argument $mixin was passed both by position and by name.',
        ],
        'forwarded-mixins-module-reference-expanded' => [
            '@use "sass:meta"; @use "sass:map"; @use "fw" as f; $m: meta.get-module("f"); $p: meta.get-mixin("paint", $module: $m); $a: meta.get-mixin("m-apply", $module: $m); .a { @include meta.apply($a, $p, 16); exists: meta.mixin-exists("m-apply", $m); }',
            ['/fw.scss' => '@forward "sass:meta" as m-* show m-apply, m-load-css; @mixin paint($x: 3) { value: $x; @content; }', '/outer.scss' => '@forward "fw" as out-* show out-m-apply, out-m-load-css, out-paint;', '/hidden.scss' => '@forward "fw" hide m-apply;', '/private.scss' => '@forward "sass:meta" as _m-*;', '/private-outer.scss' => '@forward "private" as public-*;', '/theme.scss' => '.theme { color: red; }', '/math.scss' => '@forward "sass:math" as m-*;', '/override.scss' => '@forward "fw"; @mixin m-apply($x: 7) { owned: $x; }'],
            Style::EXPANDED,
            null,
            <<<'RESULT'
            .a {
              value: 16;
              exists: true;
            }
            RESULT,
        ],
        'forwarded-mixins-css-checkpoint-expanded' => [
            '@use "sass:meta"; @use "all-meta" as a; .a { css: meta.mixin-exists("m-css", "a"); }',
            ['/fw.scss' => '@forward "sass:meta" as m-* show m-apply, m-load-css; @mixin paint($x: 3) { value: $x; @content; }', '/outer.scss' => '@forward "fw" as out-* show out-m-apply, out-m-load-css, out-paint;', '/hidden.scss' => '@forward "fw" hide m-apply;', '/private.scss' => '@forward "sass:meta" as _m-*;', '/private-outer.scss' => '@forward "private" as public-*;', '/theme.scss' => '.theme { color: red; }', '/math.scss' => '@forward "sass:math" as m-*;', '/override.scss' => '@forward "fw"; @mixin m-apply($x: 7) { owned: $x; }', '/all-meta.scss' => '@forward "sass:meta" as m-*;'],
            Style::EXPANDED,
            null,
            <<<'RESULT'
            .a {
              css: true;
            }
            RESULT,
        ],
        'forwarded-mixins-qualified-apply-compressed' => [
            '@use "sass:meta"; @use "sass:map"; @use "fw" as f; $paint: meta.get-mixin("paint", $module: "f"); .a { @include f.m-apply($paint, 4); }',
            ['/fw.scss' => '@forward "sass:meta" as m-* show m-apply, m-load-css; @mixin paint($x: 3) { value: $x; @content; }', '/outer.scss' => '@forward "fw" as out-* show out-m-apply, out-m-load-css, out-paint;', '/hidden.scss' => '@forward "fw" hide m-apply;', '/private.scss' => '@forward "sass:meta" as _m-*;', '/private-outer.scss' => '@forward "private" as public-*;', '/theme.scss' => '.theme { color: red; }', '/math.scss' => '@forward "sass:math" as m-*;', '/override.scss' => '@forward "fw"; @mixin m-apply($x: 7) { owned: $x; }'],
            Style::COMPRESSED,
            null,
            '.a{value:4}',
        ],
        'forwarded-mixins-qualified-content-compressed' => [
            '@use "sass:meta"; @use "sass:map"; @use "fw" as f; $paint: meta.get-mixin("paint", $module: "f"); .a { @include f.m-apply($paint, 4) { extra: 5; } }',
            ['/fw.scss' => '@forward "sass:meta" as m-* show m-apply, m-load-css; @mixin paint($x: 3) { value: $x; @content; }', '/outer.scss' => '@forward "fw" as out-* show out-m-apply, out-m-load-css, out-paint;', '/hidden.scss' => '@forward "fw" hide m-apply;', '/private.scss' => '@forward "sass:meta" as _m-*;', '/private-outer.scss' => '@forward "private" as public-*;', '/theme.scss' => '.theme { color: red; }', '/math.scss' => '@forward "sass:math" as m-*;', '/override.scss' => '@forward "fw"; @mixin m-apply($x: 7) { owned: $x; }'],
            Style::COMPRESSED,
            null,
            '.a{value:4;extra:5}',
        ],
        'forwarded-mixins-qualified-named-compressed' => [
            '@use "sass:meta"; @use "sass:map"; @use "fw" as f; $paint: meta.get-mixin("paint", $module: "f"); .a { @include f.m_apply($mixin: $paint, $x: 8); }',
            ['/fw.scss' => '@forward "sass:meta" as m-* show m-apply, m-load-css; @mixin paint($x: 3) { value: $x; @content; }', '/outer.scss' => '@forward "fw" as out-* show out-m-apply, out-m-load-css, out-paint;', '/hidden.scss' => '@forward "fw" hide m-apply;', '/private.scss' => '@forward "sass:meta" as _m-*;', '/private-outer.scss' => '@forward "private" as public-*;', '/theme.scss' => '.theme { color: red; }', '/math.scss' => '@forward "sass:math" as m-*;', '/override.scss' => '@forward "fw"; @mixin m-apply($x: 7) { owned: $x; }'],
            Style::COMPRESSED,
            null,
            '.a{value:8}',
        ],
        'forwarded-mixins-qualified-spread-compressed' => [
            '@use "sass:meta"; @use "sass:map"; @use "fw" as f; $paint: meta.get-mixin("paint", $module: "f"); $args: ($paint, 9); .a { @include f.m-apply($args...); }',
            ['/fw.scss' => '@forward "sass:meta" as m-* show m-apply, m-load-css; @mixin paint($x: 3) { value: $x; @content; }', '/outer.scss' => '@forward "fw" as out-* show out-m-apply, out-m-load-css, out-paint;', '/hidden.scss' => '@forward "fw" hide m-apply;', '/private.scss' => '@forward "sass:meta" as _m-*;', '/private-outer.scss' => '@forward "private" as public-*;', '/theme.scss' => '.theme { color: red; }', '/math.scss' => '@forward "sass:math" as m-*;', '/override.scss' => '@forward "fw"; @mixin m-apply($x: 7) { owned: $x; }'],
            Style::COMPRESSED,
            null,
            '.a{value:9}',
        ],
        'forwarded-mixins-qualified-map-spread-compressed' => [
            '@use "sass:meta"; @use "sass:map"; @use "fw" as f; $paint: meta.get-mixin("paint", $module: "f"); $args: (mixin: $paint, x: 10); .a { @include f.m-apply($args...); }',
            ['/fw.scss' => '@forward "sass:meta" as m-* show m-apply, m-load-css; @mixin paint($x: 3) { value: $x; @content; }', '/outer.scss' => '@forward "fw" as out-* show out-m-apply, out-m-load-css, out-paint;', '/hidden.scss' => '@forward "fw" hide m-apply;', '/private.scss' => '@forward "sass:meta" as _m-*;', '/private-outer.scss' => '@forward "private" as public-*;', '/theme.scss' => '.theme { color: red; }', '/math.scss' => '@forward "sass:math" as m-*;', '/override.scss' => '@forward "fw"; @mixin m-apply($x: 7) { owned: $x; }'],
            Style::COMPRESSED,
            null,
            '.a{value:10}',
        ],
        'forwarded-mixins-saved-apply-compressed' => [
            '@use "sass:meta"; @use "sass:map"; @use "fw" as f; $paint: meta.get-mixin("paint", $module: "f"); $apply: meta.get-mixin("m_apply", $module: "f"); .a { @include meta.apply($apply, $paint, 5); }',
            ['/fw.scss' => '@forward "sass:meta" as m-* show m-apply, m-load-css; @mixin paint($x: 3) { value: $x; @content; }', '/outer.scss' => '@forward "fw" as out-* show out-m-apply, out-m-load-css, out-paint;', '/hidden.scss' => '@forward "fw" hide m-apply;', '/private.scss' => '@forward "sass:meta" as _m-*;', '/private-outer.scss' => '@forward "private" as public-*;', '/theme.scss' => '.theme { color: red; }', '/math.scss' => '@forward "sass:math" as m-*;', '/override.scss' => '@forward "fw"; @mixin m-apply($x: 7) { owned: $x; }'],
            Style::COMPRESSED,
            null,
            '.a{value:5}',
        ],
        'forwarded-mixins-listed-apply-compressed' => [
            '@use "sass:meta"; @use "sass:map"; @use "fw" as f; $paint: meta.get-mixin("paint", $module: "f"); $apply: map.get(meta.module-mixins("f"), "m-apply"); .a { @include meta.apply($apply, $paint, 6); }',
            ['/fw.scss' => '@forward "sass:meta" as m-* show m-apply, m-load-css; @mixin paint($x: 3) { value: $x; @content; }', '/outer.scss' => '@forward "fw" as out-* show out-m-apply, out-m-load-css, out-paint;', '/hidden.scss' => '@forward "fw" hide m-apply;', '/private.scss' => '@forward "sass:meta" as _m-*;', '/private-outer.scss' => '@forward "private" as public-*;', '/theme.scss' => '.theme { color: red; }', '/math.scss' => '@forward "sass:math" as m-*;', '/override.scss' => '@forward "fw"; @mixin m-apply($x: 7) { owned: $x; }'],
            Style::COMPRESSED,
            null,
            '.a{value:6}',
        ],
        'forwarded-mixins-exists-compressed' => [
            '@use "sass:meta"; @use "sass:map"; @use "fw" as f; .a { yes: meta.mixin-exists("m_apply", "f"); no: meta.mixin-exists("apply", "f"); unknown: meta.mixin-exists("m-missing", "f"); }',
            ['/fw.scss' => '@forward "sass:meta" as m-* show m-apply, m-load-css; @mixin paint($x: 3) { value: $x; @content; }', '/outer.scss' => '@forward "fw" as out-* show out-m-apply, out-m-load-css, out-paint;', '/hidden.scss' => '@forward "fw" hide m-apply;', '/private.scss' => '@forward "sass:meta" as _m-*;', '/private-outer.scss' => '@forward "private" as public-*;', '/theme.scss' => '.theme { color: red; }', '/math.scss' => '@forward "sass:math" as m-*;', '/override.scss' => '@forward "fw"; @mixin m-apply($x: 7) { owned: $x; }'],
            Style::COMPRESSED,
            null,
            '.a{yes:true;no:false;unknown:false}',
        ],
        'forwarded-mixins-accepts-content-compressed' => [
            '@use "sass:meta"; @use "sass:map"; @use "fw" as f; .a { apply: meta.accepts-content(meta.get-mixin("m-apply", $module: "f")); load: meta.accepts-content(meta.get-mixin("m-load-css", $module: "f")); }',
            ['/fw.scss' => '@forward "sass:meta" as m-* show m-apply, m-load-css; @mixin paint($x: 3) { value: $x; @content; }', '/outer.scss' => '@forward "fw" as out-* show out-m-apply, out-m-load-css, out-paint;', '/hidden.scss' => '@forward "fw" hide m-apply;', '/private.scss' => '@forward "sass:meta" as _m-*;', '/private-outer.scss' => '@forward "private" as public-*;', '/theme.scss' => '.theme { color: red; }', '/math.scss' => '@forward "sass:math" as m-*;', '/override.scss' => '@forward "fw"; @mixin m-apply($x: 7) { owned: $x; }'],
            Style::COMPRESSED,
            null,
            '.a{apply:true;load:false}',
        ],
        'forwarded-mixins-list-members-compressed' => [
            '@use "sass:meta"; @use "sass:map"; @use "fw" as f; .a { keys: map.keys(meta.module-mixins("f")); }',
            ['/fw.scss' => '@forward "sass:meta" as m-* show m-apply, m-load-css; @mixin paint($x: 3) { value: $x; @content; }', '/outer.scss' => '@forward "fw" as out-* show out-m-apply, out-m-load-css, out-paint;', '/hidden.scss' => '@forward "fw" hide m-apply;', '/private.scss' => '@forward "sass:meta" as _m-*;', '/private-outer.scss' => '@forward "private" as public-*;', '/theme.scss' => '.theme { color: red; }', '/math.scss' => '@forward "sass:math" as m-*;', '/override.scss' => '@forward "fw"; @mixin m-apply($x: 7) { owned: $x; }'],
            Style::COMPRESSED,
            null,
            '.a{keys:"m-apply","m-load-css","paint"}',
        ],
        'forwarded-mixins-reference-identity-compressed' => [
            '@use "sass:meta"; @use "sass:map"; @use "fw" as f; @use "outer" as o; .a { same: meta.get-mixin("m-apply", $module: "f") == meta.get-mixin("out-m-apply", $module: "o"); }',
            ['/fw.scss' => '@forward "sass:meta" as m-* show m-apply, m-load-css; @mixin paint($x: 3) { value: $x; @content; }', '/outer.scss' => '@forward "fw" as out-* show out-m-apply, out-m-load-css, out-paint;', '/hidden.scss' => '@forward "fw" hide m-apply;', '/private.scss' => '@forward "sass:meta" as _m-*;', '/private-outer.scss' => '@forward "private" as public-*;', '/theme.scss' => '.theme { color: red; }', '/math.scss' => '@forward "sass:math" as m-*;', '/override.scss' => '@forward "fw"; @mixin m-apply($x: 7) { owned: $x; }'],
            Style::COMPRESSED,
            null,
            '.a{same:true}',
        ],
        'forwarded-mixins-outer-apply-compressed' => [
            '@use "sass:meta"; @use "sass:map"; @use "fw" as f; @use "outer" as o; $paint: meta.get-mixin("paint", $module: "f"); .a { @include o.out-m-apply($paint, 11); }',
            ['/fw.scss' => '@forward "sass:meta" as m-* show m-apply, m-load-css; @mixin paint($x: 3) { value: $x; @content; }', '/outer.scss' => '@forward "fw" as out-* show out-m-apply, out-m-load-css, out-paint;', '/hidden.scss' => '@forward "fw" hide m-apply;', '/private.scss' => '@forward "sass:meta" as _m-*;', '/private-outer.scss' => '@forward "private" as public-*;', '/theme.scss' => '.theme { color: red; }', '/math.scss' => '@forward "sass:math" as m-*;', '/override.scss' => '@forward "fw"; @mixin m-apply($x: 7) { owned: $x; }'],
            Style::COMPRESSED,
            null,
            '.a{value:11}',
        ],
        'forwarded-mixins-outer-exists-compressed' => [
            '@use "sass:meta"; @use "sass:map"; @use "fw" as f; @use "outer" as o; .a { yes: meta.mixin-exists("out-m-apply", "o"); no: meta.mixin-exists("m-apply", "o"); }',
            ['/fw.scss' => '@forward "sass:meta" as m-* show m-apply, m-load-css; @mixin paint($x: 3) { value: $x; @content; }', '/outer.scss' => '@forward "fw" as out-* show out-m-apply, out-m-load-css, out-paint;', '/hidden.scss' => '@forward "fw" hide m-apply;', '/private.scss' => '@forward "sass:meta" as _m-*;', '/private-outer.scss' => '@forward "private" as public-*;', '/theme.scss' => '.theme { color: red; }', '/math.scss' => '@forward "sass:math" as m-*;', '/override.scss' => '@forward "fw"; @mixin m-apply($x: 7) { owned: $x; }'],
            Style::COMPRESSED,
            null,
            '.a{yes:true;no:false}',
        ],
        'forwarded-mixins-hidden-query-compressed' => [
            '@use "sass:meta"; @use "sass:map"; @use "fw" as f; @use "hidden" as h; .a { no: meta.mixin-exists("m-apply", "h"); yes: meta.mixin-exists("m-load-css", "h"); }',
            ['/fw.scss' => '@forward "sass:meta" as m-* show m-apply, m-load-css; @mixin paint($x: 3) { value: $x; @content; }', '/outer.scss' => '@forward "fw" as out-* show out-m-apply, out-m-load-css, out-paint;', '/hidden.scss' => '@forward "fw" hide m-apply;', '/private.scss' => '@forward "sass:meta" as _m-*;', '/private-outer.scss' => '@forward "private" as public-*;', '/theme.scss' => '.theme { color: red; }', '/math.scss' => '@forward "sass:math" as m-*;', '/override.scss' => '@forward "fw"; @mixin m-apply($x: 7) { owned: $x; }'],
            Style::COMPRESSED,
            null,
            '.a{no:false;yes:true}',
        ],
        'forwarded-mixins-hidden-call-compressed' => [
            '@use "sass:meta"; @use "sass:map"; @use "fw" as f; @use "hidden" as h; .a { @include h.m-apply($missing); }',
            ['/fw.scss' => '@forward "sass:meta" as m-* show m-apply, m-load-css; @mixin paint($x: 3) { value: $x; @content; }', '/outer.scss' => '@forward "fw" as out-* show out-m-apply, out-m-load-css, out-paint;', '/hidden.scss' => '@forward "fw" hide m-apply;', '/private.scss' => '@forward "sass:meta" as _m-*;', '/private-outer.scss' => '@forward "private" as public-*;', '/theme.scss' => '.theme { color: red; }', '/math.scss' => '@forward "sass:math" as m-*;', '/override.scss' => '@forward "fw"; @mixin m-apply($x: 7) { owned: $x; }'],
            Style::COMPRESSED,
            UndefinedSymbolException::class,
            'Undefined mixin: m-apply',
        ],
        'forwarded-mixins-bare-forward-not-imported-compressed' => [
            '@use "sass:meta"; @use "sass:map"; @use "fw" as f; $paint: meta.get-mixin("paint", $module: "f"); .a { @include m-apply($paint); }',
            ['/fw.scss' => '@forward "sass:meta" as m-* show m-apply, m-load-css; @mixin paint($x: 3) { value: $x; @content; }', '/outer.scss' => '@forward "fw" as out-* show out-m-apply, out-m-load-css, out-paint;', '/hidden.scss' => '@forward "fw" hide m-apply;', '/private.scss' => '@forward "sass:meta" as _m-*;', '/private-outer.scss' => '@forward "private" as public-*;', '/theme.scss' => '.theme { color: red; }', '/math.scss' => '@forward "sass:math" as m-*;', '/override.scss' => '@forward "fw"; @mixin m-apply($x: 7) { owned: $x; }'],
            Style::COMPRESSED,
            UndefinedSymbolException::class,
            'Undefined mixin: m-apply',
        ],
        'forwarded-mixins-math-valid-query-compressed' => [
            '@use "sass:meta"; @use "sass:map"; @use "fw" as f; @use "math" as m; .a { no: meta.mixin-exists("m-apply", "m"); empty: map.has-key(meta.module-mixins("m"), "m-apply"); }',
            ['/fw.scss' => '@forward "sass:meta" as m-* show m-apply, m-load-css; @mixin paint($x: 3) { value: $x; @content; }', '/outer.scss' => '@forward "fw" as out-* show out-m-apply, out-m-load-css, out-paint;', '/hidden.scss' => '@forward "fw" hide m-apply;', '/private.scss' => '@forward "sass:meta" as _m-*;', '/private-outer.scss' => '@forward "private" as public-*;', '/theme.scss' => '.theme { color: red; }', '/math.scss' => '@forward "sass:math" as m-*;', '/override.scss' => '@forward "fw"; @mixin m-apply($x: 7) { owned: $x; }'],
            Style::COMPRESSED,
            null,
            '.a{no:false;empty:false}',
        ],
        'forwarded-mixins-missing-before-args-compressed' => [
            '@use "sass:meta"; @use "sass:map"; @use "fw" as f; .a { @include f.m-missing($missing); }',
            ['/fw.scss' => '@forward "sass:meta" as m-* show m-apply, m-load-css; @mixin paint($x: 3) { value: $x; @content; }', '/outer.scss' => '@forward "fw" as out-* show out-m-apply, out-m-load-css, out-paint;', '/hidden.scss' => '@forward "fw" hide m-apply;', '/private.scss' => '@forward "sass:meta" as _m-*;', '/private-outer.scss' => '@forward "private" as public-*;', '/theme.scss' => '.theme { color: red; }', '/math.scss' => '@forward "sass:math" as m-*;', '/override.scss' => '@forward "fw"; @mixin m-apply($x: 7) { owned: $x; }'],
            Style::COMPRESSED,
            UndefinedSymbolException::class,
            'Undefined mixin: m-missing',
        ],
        'forwarded-mixins-missing-get-compressed' => [
            '@use "sass:meta"; @use "sass:map"; @use "fw" as f; $m: meta.get-mixin("m-missing", $module: "f");',
            ['/fw.scss' => '@forward "sass:meta" as m-* show m-apply, m-load-css; @mixin paint($x: 3) { value: $x; @content; }', '/outer.scss' => '@forward "fw" as out-* show out-m-apply, out-m-load-css, out-paint;', '/hidden.scss' => '@forward "fw" hide m-apply;', '/private.scss' => '@forward "sass:meta" as _m-*;', '/private-outer.scss' => '@forward "private" as public-*;', '/theme.scss' => '.theme { color: red; }', '/math.scss' => '@forward "sass:math" as m-*;', '/override.scss' => '@forward "fw"; @mixin m-apply($x: 7) { owned: $x; }'],
            Style::COMPRESSED,
            ModuleResolutionException::class,
            'meta.get-mixin() could not find \'m-missing\' in module \'f\'.',
        ],
        'forwarded-mixins-same-name-namespace-compressed' => [
            '@use "sass:meta" as inspect; @use "fw" as meta; $p: inspect.get-mixin("paint", $module: "meta"); .a { @include meta.m-apply($p, 12); }',
            ['/fw.scss' => '@forward "sass:meta" as m-* show m-apply, m-load-css; @mixin paint($x: 3) { value: $x; @content; }', '/outer.scss' => '@forward "fw" as out-* show out-m-apply, out-m-load-css, out-paint;', '/hidden.scss' => '@forward "fw" hide m-apply;', '/private.scss' => '@forward "sass:meta" as _m-*;', '/private-outer.scss' => '@forward "private" as public-*;', '/theme.scss' => '.theme { color: red; }', '/math.scss' => '@forward "sass:math" as m-*;', '/override.scss' => '@forward "fw"; @mixin m-apply($x: 7) { owned: $x; }'],
            Style::COMPRESSED,
            null,
            '.a{value:12}',
        ],
        'forwarded-mixins-owned-override-compressed' => [
            '@use "sass:meta"; @use "sass:map"; @use "fw" as f; @use "override" as own; .a { @include own.m-apply(13); }',
            ['/fw.scss' => '@forward "sass:meta" as m-* show m-apply, m-load-css; @mixin paint($x: 3) { value: $x; @content; }', '/outer.scss' => '@forward "fw" as out-* show out-m-apply, out-m-load-css, out-paint;', '/hidden.scss' => '@forward "fw" hide m-apply;', '/private.scss' => '@forward "sass:meta" as _m-*;', '/private-outer.scss' => '@forward "private" as public-*;', '/theme.scss' => '.theme { color: red; }', '/math.scss' => '@forward "sass:math" as m-*;', '/override.scss' => '@forward "fw"; @mixin m-apply($x: 7) { owned: $x; }'],
            Style::COMPRESSED,
            null,
            '.a{owned:13}',
        ],
        'forwarded-mixins-owned-list-compressed' => [
            '@use "sass:meta"; @use "sass:map"; @use "fw" as f; @use "override" as own; $m: map.get(meta.module-mixins("own"), "m-apply"); .a { @include meta.apply($m, 14); }',
            ['/fw.scss' => '@forward "sass:meta" as m-* show m-apply, m-load-css; @mixin paint($x: 3) { value: $x; @content; }', '/outer.scss' => '@forward "fw" as out-* show out-m-apply, out-m-load-css, out-paint;', '/hidden.scss' => '@forward "fw" hide m-apply;', '/private.scss' => '@forward "sass:meta" as _m-*;', '/private-outer.scss' => '@forward "private" as public-*;', '/theme.scss' => '.theme { color: red; }', '/math.scss' => '@forward "sass:math" as m-*;', '/override.scss' => '@forward "fw"; @mixin m-apply($x: 7) { owned: $x; }'],
            Style::COMPRESSED,
            null,
            '.a{owned:14}',
        ],
        'forwarded-mixins-owned-get-compressed' => [
            '@use "sass:meta"; @use "sass:map"; @use "fw" as f; @use "override" as own; $m: meta.get-mixin("m-apply", $module: "own"); .a { @include meta.apply($m, 15); }',
            ['/fw.scss' => '@forward "sass:meta" as m-* show m-apply, m-load-css; @mixin paint($x: 3) { value: $x; @content; }', '/outer.scss' => '@forward "fw" as out-* show out-m-apply, out-m-load-css, out-paint;', '/hidden.scss' => '@forward "fw" hide m-apply;', '/private.scss' => '@forward "sass:meta" as _m-*;', '/private-outer.scss' => '@forward "private" as public-*;', '/theme.scss' => '.theme { color: red; }', '/math.scss' => '@forward "sass:math" as m-*;', '/override.scss' => '@forward "fw"; @mixin m-apply($x: 7) { owned: $x; }'],
            Style::COMPRESSED,
            null,
            '.a{owned:15}',
        ],
        'forwarded-mixins-direct-meta-exists-compressed' => [
            '@use "sass:meta"; @use "sass:map"; @use "fw" as f; .a { apply: meta.mixin-exists("apply", "meta"); load: meta.mixin-exists("load_css", "meta"); no: meta.mixin-exists("missing", "meta"); }',
            ['/fw.scss' => '@forward "sass:meta" as m-* show m-apply, m-load-css; @mixin paint($x: 3) { value: $x; @content; }', '/outer.scss' => '@forward "fw" as out-* show out-m-apply, out-m-load-css, out-paint;', '/hidden.scss' => '@forward "fw" hide m-apply;', '/private.scss' => '@forward "sass:meta" as _m-*;', '/private-outer.scss' => '@forward "private" as public-*;', '/theme.scss' => '.theme { color: red; }', '/math.scss' => '@forward "sass:math" as m-*;', '/override.scss' => '@forward "fw"; @mixin m-apply($x: 7) { owned: $x; }'],
            Style::COMPRESSED,
            null,
            '.a{apply:true;load:true;no:false}',
        ],
        'forwarded-mixins-argument-evaluated-once-compressed' => [
            '@use "sass:meta"; @use "sass:map"; @use "fw" as f; $paint: meta.get-mixin("paint", $module: "f"); $n: 0; @function next() { $n: $n + 1 !global; @return $n; } .a { @include f.m-apply($paint, next()); count: $n; }',
            ['/fw.scss' => '@forward "sass:meta" as m-* show m-apply, m-load-css; @mixin paint($x: 3) { value: $x; @content; }', '/outer.scss' => '@forward "fw" as out-* show out-m-apply, out-m-load-css, out-paint;', '/hidden.scss' => '@forward "fw" hide m-apply;', '/private.scss' => '@forward "sass:meta" as _m-*;', '/private-outer.scss' => '@forward "private" as public-*;', '/theme.scss' => '.theme { color: red; }', '/math.scss' => '@forward "sass:math" as m-*;', '/override.scss' => '@forward "fw"; @mixin m-apply($x: 7) { owned: $x; }'],
            Style::COMPRESSED,
            null,
            '.a{value:1;count:1}',
        ],
        'forwarded-mixins-builtin-type-error-compressed' => [
            '@use "sass:meta"; @use "sass:map"; @use "fw" as f; .a { @include f.m-apply(1); }',
            ['/fw.scss' => '@forward "sass:meta" as m-* show m-apply, m-load-css; @mixin paint($x: 3) { value: $x; @content; }', '/outer.scss' => '@forward "fw" as out-* show out-m-apply, out-m-load-css, out-paint;', '/hidden.scss' => '@forward "fw" hide m-apply;', '/private.scss' => '@forward "sass:meta" as _m-*;', '/private-outer.scss' => '@forward "private" as public-*;', '/theme.scss' => '.theme { color: red; }', '/math.scss' => '@forward "sass:math" as m-*;', '/override.scss' => '@forward "fw"; @mixin m-apply($x: 7) { owned: $x; }'],
            Style::COMPRESSED,
            InvalidArgumentTypeException::class,
            'meta.apply() $mixin expects a mixin reference, got number.',
        ],
        'forwarded-mixins-builtin-duplicate-compressed' => [
            '@use "sass:meta"; @use "sass:map"; @use "fw" as f; $paint: meta.get-mixin("paint", $module: "f"); .a { @include f.m-apply($paint, $mixin: $paint); }',
            ['/fw.scss' => '@forward "sass:meta" as m-* show m-apply, m-load-css; @mixin paint($x: 3) { value: $x; @content; }', '/outer.scss' => '@forward "fw" as out-* show out-m-apply, out-m-load-css, out-paint;', '/hidden.scss' => '@forward "fw" hide m-apply;', '/private.scss' => '@forward "sass:meta" as _m-*;', '/private-outer.scss' => '@forward "private" as public-*;', '/theme.scss' => '.theme { color: red; }', '/math.scss' => '@forward "sass:math" as m-*;', '/override.scss' => '@forward "fw"; @mixin m-apply($x: 7) { owned: $x; }'],
            Style::COMPRESSED,
            DuplicateArgumentException::class,
            'Argument $mixin was passed both by position and by name.',
        ],
        'forwarded-mixins-module-reference-compressed' => [
            '@use "sass:meta"; @use "sass:map"; @use "fw" as f; $m: meta.get-module("f"); $p: meta.get-mixin("paint", $module: $m); $a: meta.get-mixin("m-apply", $module: $m); .a { @include meta.apply($a, $p, 16); exists: meta.mixin-exists("m-apply", $m); }',
            ['/fw.scss' => '@forward "sass:meta" as m-* show m-apply, m-load-css; @mixin paint($x: 3) { value: $x; @content; }', '/outer.scss' => '@forward "fw" as out-* show out-m-apply, out-m-load-css, out-paint;', '/hidden.scss' => '@forward "fw" hide m-apply;', '/private.scss' => '@forward "sass:meta" as _m-*;', '/private-outer.scss' => '@forward "private" as public-*;', '/theme.scss' => '.theme { color: red; }', '/math.scss' => '@forward "sass:math" as m-*;', '/override.scss' => '@forward "fw"; @mixin m-apply($x: 7) { owned: $x; }'],
            Style::COMPRESSED,
            null,
            '.a{value:16;exists:true}',
        ],
        'forwarded-mixins-css-checkpoint-compressed' => [
            '@use "sass:meta"; @use "all-meta" as a; .a { css: meta.mixin-exists("m-css", "a"); }',
            ['/fw.scss' => '@forward "sass:meta" as m-* show m-apply, m-load-css; @mixin paint($x: 3) { value: $x; @content; }', '/outer.scss' => '@forward "fw" as out-* show out-m-apply, out-m-load-css, out-paint;', '/hidden.scss' => '@forward "fw" hide m-apply;', '/private.scss' => '@forward "sass:meta" as _m-*;', '/private-outer.scss' => '@forward "private" as public-*;', '/theme.scss' => '.theme { color: red; }', '/math.scss' => '@forward "sass:math" as m-*;', '/override.scss' => '@forward "fw"; @mixin m-apply($x: 7) { owned: $x; }', '/all-meta.scss' => '@forward "sass:meta" as m-*;'],
            Style::COMPRESSED,
            null,
            '.a{css:true}',
        ],
    ]);
});
