<?php

declare(strict_types=1);

use Bugo\SCSS\Compiler;
use Bugo\SCSS\CompilerOptions;
use Bugo\SCSS\Exceptions\ModuleResolutionException;
use Bugo\SCSS\Style;
use Tests\Support\MemoryLoader;

describe('Mixin import conflicts', function () {
    it('rejects ambiguous mixin imports when they are used', function (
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
        'mixin-conflicts-ab-unused-expanded' => [
            '@use "sass:meta"; @use "sass:map"; @use "a" as *; @use "b" as *; .a { value: 1; }',
            ['/a.scss' => '@mixin same($x: 1) { first: $x; }', '/b.scss' => '@mixin same($x: 2) { second: $x; }', '/left.scss' => '@forward "a";', '/right.scss' => '@forward "a";', '/own.scss' => '@mixin same($x: 3) { owned: $x; }', '/meta.scss' => '@forward "sass:meta" show apply, load-css;', '/meta-left.scss' => '@forward "meta";', '/meta-right.scss' => '@forward "meta";', '/user.scss' => '@mixin apply($x) { user: $x; }', '/paint.scss' => '@mixin paint($x) { value: $x; }', '/wrapper.scss' => '@use "a" as *; @use "b" as *; @mixin wrap() { @include same($missing); }'],
            Style::EXPANDED,
            null,
            <<<'RESULT'
            .a {
              value: 1;
            }
            RESULT,
        ],
        'mixin-conflicts-ab-call-expanded' => [
            '@use "sass:meta"; @use "sass:map"; @use "a" as *; @use "b" as *; .a { @include same(4); }',
            ['/a.scss' => '@mixin same($x: 1) { first: $x; }', '/b.scss' => '@mixin same($x: 2) { second: $x; }', '/left.scss' => '@forward "a";', '/right.scss' => '@forward "a";', '/own.scss' => '@mixin same($x: 3) { owned: $x; }', '/meta.scss' => '@forward "sass:meta" show apply, load-css;', '/meta-left.scss' => '@forward "meta";', '/meta-right.scss' => '@forward "meta";', '/user.scss' => '@mixin apply($x) { user: $x; }', '/paint.scss' => '@mixin paint($x) { value: $x; }', '/wrapper.scss' => '@use "a" as *; @use "b" as *; @mixin wrap() { @include same($missing); }'],
            Style::EXPANDED,
            ModuleResolutionException::class,
            'Mixin \'same\' is available from multiple global modules.',
        ],
        'mixin-conflicts-ab-before-args-expanded' => [
            '@use "sass:meta"; @use "sass:map"; @use "a" as *; @use "b" as *; .a { @include same($missing); }',
            ['/a.scss' => '@mixin same($x: 1) { first: $x; }', '/b.scss' => '@mixin same($x: 2) { second: $x; }', '/left.scss' => '@forward "a";', '/right.scss' => '@forward "a";', '/own.scss' => '@mixin same($x: 3) { owned: $x; }', '/meta.scss' => '@forward "sass:meta" show apply, load-css;', '/meta-left.scss' => '@forward "meta";', '/meta-right.scss' => '@forward "meta";', '/user.scss' => '@mixin apply($x) { user: $x; }', '/paint.scss' => '@mixin paint($x) { value: $x; }', '/wrapper.scss' => '@use "a" as *; @use "b" as *; @mixin wrap() { @include same($missing); }'],
            Style::EXPANDED,
            ModuleResolutionException::class,
            'Mixin \'same\' is available from multiple global modules.',
        ],
        'mixin-conflicts-ab-exists-expanded' => [
            '@use "sass:meta"; @use "sass:map"; @use "a" as *; @use "b" as *; .a { value: meta.mixin-exists("same"); }',
            ['/a.scss' => '@mixin same($x: 1) { first: $x; }', '/b.scss' => '@mixin same($x: 2) { second: $x; }', '/left.scss' => '@forward "a";', '/right.scss' => '@forward "a";', '/own.scss' => '@mixin same($x: 3) { owned: $x; }', '/meta.scss' => '@forward "sass:meta" show apply, load-css;', '/meta-left.scss' => '@forward "meta";', '/meta-right.scss' => '@forward "meta";', '/user.scss' => '@mixin apply($x) { user: $x; }', '/paint.scss' => '@mixin paint($x) { value: $x; }', '/wrapper.scss' => '@use "a" as *; @use "b" as *; @mixin wrap() { @include same($missing); }'],
            Style::EXPANDED,
            ModuleResolutionException::class,
            'Mixin \'same\' is available from multiple global modules.',
        ],
        'mixin-conflicts-ab-get-expanded' => [
            '@use "sass:meta"; @use "sass:map"; @use "a" as *; @use "b" as *; $m: meta.get-mixin("same");',
            ['/a.scss' => '@mixin same($x: 1) { first: $x; }', '/b.scss' => '@mixin same($x: 2) { second: $x; }', '/left.scss' => '@forward "a";', '/right.scss' => '@forward "a";', '/own.scss' => '@mixin same($x: 3) { owned: $x; }', '/meta.scss' => '@forward "sass:meta" show apply, load-css;', '/meta-left.scss' => '@forward "meta";', '/meta-right.scss' => '@forward "meta";', '/user.scss' => '@mixin apply($x) { user: $x; }', '/paint.scss' => '@mixin paint($x) { value: $x; }', '/wrapper.scss' => '@use "a" as *; @use "b" as *; @mixin wrap() { @include same($missing); }'],
            Style::EXPANDED,
            ModuleResolutionException::class,
            'Mixin \'same\' is available from multiple global modules.',
        ],
        'mixin-conflicts-ab-local-expanded' => [
            '@use "sass:meta"; @use "sass:map"; @use "a" as *; @use "b" as *; @mixin same($x) { owned: $x; } .a { @include same(5); }',
            ['/a.scss' => '@mixin same($x: 1) { first: $x; }', '/b.scss' => '@mixin same($x: 2) { second: $x; }', '/left.scss' => '@forward "a";', '/right.scss' => '@forward "a";', '/own.scss' => '@mixin same($x: 3) { owned: $x; }', '/meta.scss' => '@forward "sass:meta" show apply, load-css;', '/meta-left.scss' => '@forward "meta";', '/meta-right.scss' => '@forward "meta";', '/user.scss' => '@mixin apply($x) { user: $x; }', '/paint.scss' => '@mixin paint($x) { value: $x; }', '/wrapper.scss' => '@use "a" as *; @use "b" as *; @mixin wrap() { @include same($missing); }'],
            Style::EXPANDED,
            null,
            <<<'RESULT'
            .a {
              owned: 5;
            }
            RESULT,
        ],
        'mixin-conflicts-ab-local-query-expanded' => [
            '@use "sass:meta"; @use "sass:map"; @use "a" as *; @use "b" as *; 
@mixin same($x) { owned: $x; }
.a { value: meta.mixin-exists("same"); }',
            ['/a.scss' => '@mixin same($x: 1) { first: $x; }', '/b.scss' => '@mixin same($x: 2) { second: $x; }', '/left.scss' => '@forward "a";', '/right.scss' => '@forward "a";', '/own.scss' => '@mixin same($x: 3) { owned: $x; }', '/meta.scss' => '@forward "sass:meta" show apply, load-css;', '/meta-left.scss' => '@forward "meta";', '/meta-right.scss' => '@forward "meta";', '/user.scss' => '@mixin apply($x) { user: $x; }', '/paint.scss' => '@mixin paint($x) { value: $x; }', '/wrapper.scss' => '@use "a" as *; @use "b" as *; @mixin wrap() { @include same($missing); }'],
            Style::EXPANDED,
            null,
            <<<'RESULT'
            .a {
              value: true;
            }
            RESULT,
        ],
        'mixin-conflicts-ab-local-get-expanded' => [
            '@use "sass:meta"; @use "sass:map"; @use "a" as *; @use "b" as *; @mixin same($x) { owned: $x; } $m: meta.get-mixin("same"); .a { @include meta.apply($m, 6); }',
            ['/a.scss' => '@mixin same($x: 1) { first: $x; }', '/b.scss' => '@mixin same($x: 2) { second: $x; }', '/left.scss' => '@forward "a";', '/right.scss' => '@forward "a";', '/own.scss' => '@mixin same($x: 3) { owned: $x; }', '/meta.scss' => '@forward "sass:meta" show apply, load-css;', '/meta-left.scss' => '@forward "meta";', '/meta-right.scss' => '@forward "meta";', '/user.scss' => '@mixin apply($x) { user: $x; }', '/paint.scss' => '@mixin paint($x) { value: $x; }', '/wrapper.scss' => '@use "a" as *; @use "b" as *; @mixin wrap() { @include same($missing); }'],
            Style::EXPANDED,
            null,
            <<<'RESULT'
            .a {
              owned: 6;
            }
            RESULT,
        ],
        'mixin-conflicts-ba-unused-expanded' => [
            '@use "sass:meta"; @use "sass:map"; @use "b" as *; @use "a" as *; .a { value: 1; }',
            ['/a.scss' => '@mixin same($x: 1) { first: $x; }', '/b.scss' => '@mixin same($x: 2) { second: $x; }', '/left.scss' => '@forward "a";', '/right.scss' => '@forward "a";', '/own.scss' => '@mixin same($x: 3) { owned: $x; }', '/meta.scss' => '@forward "sass:meta" show apply, load-css;', '/meta-left.scss' => '@forward "meta";', '/meta-right.scss' => '@forward "meta";', '/user.scss' => '@mixin apply($x) { user: $x; }', '/paint.scss' => '@mixin paint($x) { value: $x; }', '/wrapper.scss' => '@use "a" as *; @use "b" as *; @mixin wrap() { @include same($missing); }'],
            Style::EXPANDED,
            null,
            <<<'RESULT'
            .a {
              value: 1;
            }
            RESULT,
        ],
        'mixin-conflicts-ba-call-expanded' => [
            '@use "sass:meta"; @use "sass:map"; @use "b" as *; @use "a" as *; .a { @include same(4); }',
            ['/a.scss' => '@mixin same($x: 1) { first: $x; }', '/b.scss' => '@mixin same($x: 2) { second: $x; }', '/left.scss' => '@forward "a";', '/right.scss' => '@forward "a";', '/own.scss' => '@mixin same($x: 3) { owned: $x; }', '/meta.scss' => '@forward "sass:meta" show apply, load-css;', '/meta-left.scss' => '@forward "meta";', '/meta-right.scss' => '@forward "meta";', '/user.scss' => '@mixin apply($x) { user: $x; }', '/paint.scss' => '@mixin paint($x) { value: $x; }', '/wrapper.scss' => '@use "a" as *; @use "b" as *; @mixin wrap() { @include same($missing); }'],
            Style::EXPANDED,
            ModuleResolutionException::class,
            'Mixin \'same\' is available from multiple global modules.',
        ],
        'mixin-conflicts-ba-before-args-expanded' => [
            '@use "sass:meta"; @use "sass:map"; @use "b" as *; @use "a" as *; .a { @include same($missing); }',
            ['/a.scss' => '@mixin same($x: 1) { first: $x; }', '/b.scss' => '@mixin same($x: 2) { second: $x; }', '/left.scss' => '@forward "a";', '/right.scss' => '@forward "a";', '/own.scss' => '@mixin same($x: 3) { owned: $x; }', '/meta.scss' => '@forward "sass:meta" show apply, load-css;', '/meta-left.scss' => '@forward "meta";', '/meta-right.scss' => '@forward "meta";', '/user.scss' => '@mixin apply($x) { user: $x; }', '/paint.scss' => '@mixin paint($x) { value: $x; }', '/wrapper.scss' => '@use "a" as *; @use "b" as *; @mixin wrap() { @include same($missing); }'],
            Style::EXPANDED,
            ModuleResolutionException::class,
            'Mixin \'same\' is available from multiple global modules.',
        ],
        'mixin-conflicts-ba-exists-expanded' => [
            '@use "sass:meta"; @use "sass:map"; @use "b" as *; @use "a" as *; .a { value: meta.mixin-exists("same"); }',
            ['/a.scss' => '@mixin same($x: 1) { first: $x; }', '/b.scss' => '@mixin same($x: 2) { second: $x; }', '/left.scss' => '@forward "a";', '/right.scss' => '@forward "a";', '/own.scss' => '@mixin same($x: 3) { owned: $x; }', '/meta.scss' => '@forward "sass:meta" show apply, load-css;', '/meta-left.scss' => '@forward "meta";', '/meta-right.scss' => '@forward "meta";', '/user.scss' => '@mixin apply($x) { user: $x; }', '/paint.scss' => '@mixin paint($x) { value: $x; }', '/wrapper.scss' => '@use "a" as *; @use "b" as *; @mixin wrap() { @include same($missing); }'],
            Style::EXPANDED,
            ModuleResolutionException::class,
            'Mixin \'same\' is available from multiple global modules.',
        ],
        'mixin-conflicts-ba-get-expanded' => [
            '@use "sass:meta"; @use "sass:map"; @use "b" as *; @use "a" as *; $m: meta.get-mixin("same");',
            ['/a.scss' => '@mixin same($x: 1) { first: $x; }', '/b.scss' => '@mixin same($x: 2) { second: $x; }', '/left.scss' => '@forward "a";', '/right.scss' => '@forward "a";', '/own.scss' => '@mixin same($x: 3) { owned: $x; }', '/meta.scss' => '@forward "sass:meta" show apply, load-css;', '/meta-left.scss' => '@forward "meta";', '/meta-right.scss' => '@forward "meta";', '/user.scss' => '@mixin apply($x) { user: $x; }', '/paint.scss' => '@mixin paint($x) { value: $x; }', '/wrapper.scss' => '@use "a" as *; @use "b" as *; @mixin wrap() { @include same($missing); }'],
            Style::EXPANDED,
            ModuleResolutionException::class,
            'Mixin \'same\' is available from multiple global modules.',
        ],
        'mixin-conflicts-ba-local-expanded' => [
            '@use "sass:meta"; @use "sass:map"; @use "b" as *; @use "a" as *; @mixin same($x) { owned: $x; } .a { @include same(5); }',
            ['/a.scss' => '@mixin same($x: 1) { first: $x; }', '/b.scss' => '@mixin same($x: 2) { second: $x; }', '/left.scss' => '@forward "a";', '/right.scss' => '@forward "a";', '/own.scss' => '@mixin same($x: 3) { owned: $x; }', '/meta.scss' => '@forward "sass:meta" show apply, load-css;', '/meta-left.scss' => '@forward "meta";', '/meta-right.scss' => '@forward "meta";', '/user.scss' => '@mixin apply($x) { user: $x; }', '/paint.scss' => '@mixin paint($x) { value: $x; }', '/wrapper.scss' => '@use "a" as *; @use "b" as *; @mixin wrap() { @include same($missing); }'],
            Style::EXPANDED,
            null,
            <<<'RESULT'
            .a {
              owned: 5;
            }
            RESULT,
        ],
        'mixin-conflicts-ba-local-query-expanded' => [
            '@use "sass:meta"; @use "sass:map"; @use "b" as *; @use "a" as *; 
@mixin same($x) { owned: $x; }
.a { value: meta.mixin-exists("same"); }',
            ['/a.scss' => '@mixin same($x: 1) { first: $x; }', '/b.scss' => '@mixin same($x: 2) { second: $x; }', '/left.scss' => '@forward "a";', '/right.scss' => '@forward "a";', '/own.scss' => '@mixin same($x: 3) { owned: $x; }', '/meta.scss' => '@forward "sass:meta" show apply, load-css;', '/meta-left.scss' => '@forward "meta";', '/meta-right.scss' => '@forward "meta";', '/user.scss' => '@mixin apply($x) { user: $x; }', '/paint.scss' => '@mixin paint($x) { value: $x; }', '/wrapper.scss' => '@use "a" as *; @use "b" as *; @mixin wrap() { @include same($missing); }'],
            Style::EXPANDED,
            null,
            <<<'RESULT'
            .a {
              value: true;
            }
            RESULT,
        ],
        'mixin-conflicts-ba-local-get-expanded' => [
            '@use "sass:meta"; @use "sass:map"; @use "b" as *; @use "a" as *; @mixin same($x) { owned: $x; } $m: meta.get-mixin("same"); .a { @include meta.apply($m, 6); }',
            ['/a.scss' => '@mixin same($x: 1) { first: $x; }', '/b.scss' => '@mixin same($x: 2) { second: $x; }', '/left.scss' => '@forward "a";', '/right.scss' => '@forward "a";', '/own.scss' => '@mixin same($x: 3) { owned: $x; }', '/meta.scss' => '@forward "sass:meta" show apply, load-css;', '/meta-left.scss' => '@forward "meta";', '/meta-right.scss' => '@forward "meta";', '/user.scss' => '@mixin apply($x) { user: $x; }', '/paint.scss' => '@mixin paint($x) { value: $x; }', '/wrapper.scss' => '@use "a" as *; @use "b" as *; @mixin wrap() { @include same($missing); }'],
            Style::EXPANDED,
            null,
            <<<'RESULT'
            .a {
              owned: 6;
            }
            RESULT,
        ],
        'mixin-conflicts-sticky-expanded' => [
            '@use "sass:meta"; @use "sass:map"; @use "a" as *; @use "b" as *; @use "a" as again; .a { @include same(); }',
            ['/a.scss' => '@mixin same($x: 1) { first: $x; }', '/b.scss' => '@mixin same($x: 2) { second: $x; }', '/left.scss' => '@forward "a";', '/right.scss' => '@forward "a";', '/own.scss' => '@mixin same($x: 3) { owned: $x; }', '/meta.scss' => '@forward "sass:meta" show apply, load-css;', '/meta-left.scss' => '@forward "meta";', '/meta-right.scss' => '@forward "meta";', '/user.scss' => '@mixin apply($x) { user: $x; }', '/paint.scss' => '@mixin paint($x) { value: $x; }', '/wrapper.scss' => '@use "a" as *; @use "b" as *; @mixin wrap() { @include same($missing); }'],
            Style::EXPANDED,
            ModuleResolutionException::class,
            'Mixin \'same\' is available from multiple global modules.',
        ],
        'mixin-conflicts-same-user-origin-expanded' => [
            '@use "sass:meta"; @use "sass:map"; @use "left" as *; @use "right" as *; .a { @include same(7); }',
            ['/a.scss' => '@mixin same($x: 1) { first: $x; }', '/b.scss' => '@mixin same($x: 2) { second: $x; }', '/left.scss' => '@forward "a";', '/right.scss' => '@forward "a";', '/own.scss' => '@mixin same($x: 3) { owned: $x; }', '/meta.scss' => '@forward "sass:meta" show apply, load-css;', '/meta-left.scss' => '@forward "meta";', '/meta-right.scss' => '@forward "meta";', '/user.scss' => '@mixin apply($x) { user: $x; }', '/paint.scss' => '@mixin paint($x) { value: $x; }', '/wrapper.scss' => '@use "a" as *; @use "b" as *; @mixin wrap() { @include same($missing); }'],
            Style::EXPANDED,
            null,
            <<<'RESULT'
            .a {
              first: 7;
            }
            RESULT,
        ],
        'mixin-conflicts-same-user-query-expanded' => [
            '@use "sass:meta"; @use "sass:map"; @use "left" as *; @use "right" as *; .a { value: meta.mixin-exists("same"); }',
            ['/a.scss' => '@mixin same($x: 1) { first: $x; }', '/b.scss' => '@mixin same($x: 2) { second: $x; }', '/left.scss' => '@forward "a";', '/right.scss' => '@forward "a";', '/own.scss' => '@mixin same($x: 3) { owned: $x; }', '/meta.scss' => '@forward "sass:meta" show apply, load-css;', '/meta-left.scss' => '@forward "meta";', '/meta-right.scss' => '@forward "meta";', '/user.scss' => '@mixin apply($x) { user: $x; }', '/paint.scss' => '@mixin paint($x) { value: $x; }', '/wrapper.scss' => '@use "a" as *; @use "b" as *; @mixin wrap() { @include same($missing); }'],
            Style::EXPANDED,
            null,
            <<<'RESULT'
            .a {
              value: true;
            }
            RESULT,
        ],
        'mixin-conflicts-same-builtin-origin-expanded' => [
            '@use "sass:meta"; @use "sass:map"; @use "meta-left" as *; @use "meta-right" as *; @use "paint"; $p: meta.get-mixin("paint", $module: "paint"); .a { @include apply($p, 8); }',
            ['/a.scss' => '@mixin same($x: 1) { first: $x; }', '/b.scss' => '@mixin same($x: 2) { second: $x; }', '/left.scss' => '@forward "a";', '/right.scss' => '@forward "a";', '/own.scss' => '@mixin same($x: 3) { owned: $x; }', '/meta.scss' => '@forward "sass:meta" show apply, load-css;', '/meta-left.scss' => '@forward "meta";', '/meta-right.scss' => '@forward "meta";', '/user.scss' => '@mixin apply($x) { user: $x; }', '/paint.scss' => '@mixin paint($x) { value: $x; }', '/wrapper.scss' => '@use "a" as *; @use "b" as *; @mixin wrap() { @include same($missing); }'],
            Style::EXPANDED,
            null,
            <<<'RESULT'
            .a {
              value: 8;
            }
            RESULT,
        ],
        'mixin-conflicts-builtin-first-unused-expanded' => [
            '@use "sass:meta"; @use "sass:map"; @use "meta" as *; @use "user" as *; .a { value: 1; }',
            ['/a.scss' => '@mixin same($x: 1) { first: $x; }', '/b.scss' => '@mixin same($x: 2) { second: $x; }', '/left.scss' => '@forward "a";', '/right.scss' => '@forward "a";', '/own.scss' => '@mixin same($x: 3) { owned: $x; }', '/meta.scss' => '@forward "sass:meta" show apply, load-css;', '/meta-left.scss' => '@forward "meta";', '/meta-right.scss' => '@forward "meta";', '/user.scss' => '@mixin apply($x) { user: $x; }', '/paint.scss' => '@mixin paint($x) { value: $x; }', '/wrapper.scss' => '@use "a" as *; @use "b" as *; @mixin wrap() { @include same($missing); }'],
            Style::EXPANDED,
            null,
            <<<'RESULT'
            .a {
              value: 1;
            }
            RESULT,
        ],
        'mixin-conflicts-builtin-first-call-expanded' => [
            '@use "sass:meta"; @use "sass:map"; @use "meta" as *; @use "user" as *; .a { @include apply($missing); }',
            ['/a.scss' => '@mixin same($x: 1) { first: $x; }', '/b.scss' => '@mixin same($x: 2) { second: $x; }', '/left.scss' => '@forward "a";', '/right.scss' => '@forward "a";', '/own.scss' => '@mixin same($x: 3) { owned: $x; }', '/meta.scss' => '@forward "sass:meta" show apply, load-css;', '/meta-left.scss' => '@forward "meta";', '/meta-right.scss' => '@forward "meta";', '/user.scss' => '@mixin apply($x) { user: $x; }', '/paint.scss' => '@mixin paint($x) { value: $x; }', '/wrapper.scss' => '@use "a" as *; @use "b" as *; @mixin wrap() { @include same($missing); }'],
            Style::EXPANDED,
            ModuleResolutionException::class,
            'Mixin \'apply\' is available from multiple global modules.',
        ],
        'mixin-conflicts-builtin-first-exists-expanded' => [
            '@use "sass:meta"; @use "sass:map"; @use "meta" as *; @use "user" as *; .a { value: meta.mixin-exists("apply"); }',
            ['/a.scss' => '@mixin same($x: 1) { first: $x; }', '/b.scss' => '@mixin same($x: 2) { second: $x; }', '/left.scss' => '@forward "a";', '/right.scss' => '@forward "a";', '/own.scss' => '@mixin same($x: 3) { owned: $x; }', '/meta.scss' => '@forward "sass:meta" show apply, load-css;', '/meta-left.scss' => '@forward "meta";', '/meta-right.scss' => '@forward "meta";', '/user.scss' => '@mixin apply($x) { user: $x; }', '/paint.scss' => '@mixin paint($x) { value: $x; }', '/wrapper.scss' => '@use "a" as *; @use "b" as *; @mixin wrap() { @include same($missing); }'],
            Style::EXPANDED,
            ModuleResolutionException::class,
            'Mixin \'apply\' is available from multiple global modules.',
        ],
        'mixin-conflicts-builtin-first-get-expanded' => [
            '@use "sass:meta"; @use "sass:map"; @use "meta" as *; @use "user" as *; $m: meta.get-mixin("apply");',
            ['/a.scss' => '@mixin same($x: 1) { first: $x; }', '/b.scss' => '@mixin same($x: 2) { second: $x; }', '/left.scss' => '@forward "a";', '/right.scss' => '@forward "a";', '/own.scss' => '@mixin same($x: 3) { owned: $x; }', '/meta.scss' => '@forward "sass:meta" show apply, load-css;', '/meta-left.scss' => '@forward "meta";', '/meta-right.scss' => '@forward "meta";', '/user.scss' => '@mixin apply($x) { user: $x; }', '/paint.scss' => '@mixin paint($x) { value: $x; }', '/wrapper.scss' => '@use "a" as *; @use "b" as *; @mixin wrap() { @include same($missing); }'],
            Style::EXPANDED,
            ModuleResolutionException::class,
            'Mixin \'apply\' is available from multiple global modules.',
        ],
        'mixin-conflicts-builtin-first-owned-expanded' => [
            '@use "sass:meta"; @use "sass:map"; @use "meta" as *; @use "user" as *; @mixin apply($x) { owned: $x; } .a { @include apply(9); }',
            ['/a.scss' => '@mixin same($x: 1) { first: $x; }', '/b.scss' => '@mixin same($x: 2) { second: $x; }', '/left.scss' => '@forward "a";', '/right.scss' => '@forward "a";', '/own.scss' => '@mixin same($x: 3) { owned: $x; }', '/meta.scss' => '@forward "sass:meta" show apply, load-css;', '/meta-left.scss' => '@forward "meta";', '/meta-right.scss' => '@forward "meta";', '/user.scss' => '@mixin apply($x) { user: $x; }', '/paint.scss' => '@mixin paint($x) { value: $x; }', '/wrapper.scss' => '@use "a" as *; @use "b" as *; @mixin wrap() { @include same($missing); }'],
            Style::EXPANDED,
            null,
            <<<'RESULT'
            .a {
              owned: 9;
            }
            RESULT,
        ],
        'mixin-conflicts-builtin-first-owned-query-expanded' => [
            '@use "sass:meta"; @use "sass:map"; @use "meta" as *; @use "user" as *; @mixin apply($x) { owned: $x; }
.a { value: meta.mixin-exists("apply"); }',
            ['/a.scss' => '@mixin same($x: 1) { first: $x; }', '/b.scss' => '@mixin same($x: 2) { second: $x; }', '/left.scss' => '@forward "a";', '/right.scss' => '@forward "a";', '/own.scss' => '@mixin same($x: 3) { owned: $x; }', '/meta.scss' => '@forward "sass:meta" show apply, load-css;', '/meta-left.scss' => '@forward "meta";', '/meta-right.scss' => '@forward "meta";', '/user.scss' => '@mixin apply($x) { user: $x; }', '/paint.scss' => '@mixin paint($x) { value: $x; }', '/wrapper.scss' => '@use "a" as *; @use "b" as *; @mixin wrap() { @include same($missing); }'],
            Style::EXPANDED,
            null,
            <<<'RESULT'
            .a {
              value: true;
            }
            RESULT,
        ],
        'mixin-conflicts-user-first-unused-expanded' => [
            '@use "sass:meta"; @use "sass:map"; @use "user" as *; @use "meta" as *; .a { value: 1; }',
            ['/a.scss' => '@mixin same($x: 1) { first: $x; }', '/b.scss' => '@mixin same($x: 2) { second: $x; }', '/left.scss' => '@forward "a";', '/right.scss' => '@forward "a";', '/own.scss' => '@mixin same($x: 3) { owned: $x; }', '/meta.scss' => '@forward "sass:meta" show apply, load-css;', '/meta-left.scss' => '@forward "meta";', '/meta-right.scss' => '@forward "meta";', '/user.scss' => '@mixin apply($x) { user: $x; }', '/paint.scss' => '@mixin paint($x) { value: $x; }', '/wrapper.scss' => '@use "a" as *; @use "b" as *; @mixin wrap() { @include same($missing); }'],
            Style::EXPANDED,
            null,
            <<<'RESULT'
            .a {
              value: 1;
            }
            RESULT,
        ],
        'mixin-conflicts-user-first-call-expanded' => [
            '@use "sass:meta"; @use "sass:map"; @use "user" as *; @use "meta" as *; .a { @include apply($missing); }',
            ['/a.scss' => '@mixin same($x: 1) { first: $x; }', '/b.scss' => '@mixin same($x: 2) { second: $x; }', '/left.scss' => '@forward "a";', '/right.scss' => '@forward "a";', '/own.scss' => '@mixin same($x: 3) { owned: $x; }', '/meta.scss' => '@forward "sass:meta" show apply, load-css;', '/meta-left.scss' => '@forward "meta";', '/meta-right.scss' => '@forward "meta";', '/user.scss' => '@mixin apply($x) { user: $x; }', '/paint.scss' => '@mixin paint($x) { value: $x; }', '/wrapper.scss' => '@use "a" as *; @use "b" as *; @mixin wrap() { @include same($missing); }'],
            Style::EXPANDED,
            ModuleResolutionException::class,
            'Mixin \'apply\' is available from multiple global modules.',
        ],
        'mixin-conflicts-user-first-exists-expanded' => [
            '@use "sass:meta"; @use "sass:map"; @use "user" as *; @use "meta" as *; .a { value: meta.mixin-exists("apply"); }',
            ['/a.scss' => '@mixin same($x: 1) { first: $x; }', '/b.scss' => '@mixin same($x: 2) { second: $x; }', '/left.scss' => '@forward "a";', '/right.scss' => '@forward "a";', '/own.scss' => '@mixin same($x: 3) { owned: $x; }', '/meta.scss' => '@forward "sass:meta" show apply, load-css;', '/meta-left.scss' => '@forward "meta";', '/meta-right.scss' => '@forward "meta";', '/user.scss' => '@mixin apply($x) { user: $x; }', '/paint.scss' => '@mixin paint($x) { value: $x; }', '/wrapper.scss' => '@use "a" as *; @use "b" as *; @mixin wrap() { @include same($missing); }'],
            Style::EXPANDED,
            ModuleResolutionException::class,
            'Mixin \'apply\' is available from multiple global modules.',
        ],
        'mixin-conflicts-user-first-get-expanded' => [
            '@use "sass:meta"; @use "sass:map"; @use "user" as *; @use "meta" as *; $m: meta.get-mixin("apply");',
            ['/a.scss' => '@mixin same($x: 1) { first: $x; }', '/b.scss' => '@mixin same($x: 2) { second: $x; }', '/left.scss' => '@forward "a";', '/right.scss' => '@forward "a";', '/own.scss' => '@mixin same($x: 3) { owned: $x; }', '/meta.scss' => '@forward "sass:meta" show apply, load-css;', '/meta-left.scss' => '@forward "meta";', '/meta-right.scss' => '@forward "meta";', '/user.scss' => '@mixin apply($x) { user: $x; }', '/paint.scss' => '@mixin paint($x) { value: $x; }', '/wrapper.scss' => '@use "a" as *; @use "b" as *; @mixin wrap() { @include same($missing); }'],
            Style::EXPANDED,
            ModuleResolutionException::class,
            'Mixin \'apply\' is available from multiple global modules.',
        ],
        'mixin-conflicts-user-first-owned-expanded' => [
            '@use "sass:meta"; @use "sass:map"; @use "user" as *; @use "meta" as *; @mixin apply($x) { owned: $x; } .a { @include apply(9); }',
            ['/a.scss' => '@mixin same($x: 1) { first: $x; }', '/b.scss' => '@mixin same($x: 2) { second: $x; }', '/left.scss' => '@forward "a";', '/right.scss' => '@forward "a";', '/own.scss' => '@mixin same($x: 3) { owned: $x; }', '/meta.scss' => '@forward "sass:meta" show apply, load-css;', '/meta-left.scss' => '@forward "meta";', '/meta-right.scss' => '@forward "meta";', '/user.scss' => '@mixin apply($x) { user: $x; }', '/paint.scss' => '@mixin paint($x) { value: $x; }', '/wrapper.scss' => '@use "a" as *; @use "b" as *; @mixin wrap() { @include same($missing); }'],
            Style::EXPANDED,
            null,
            <<<'RESULT'
            .a {
              owned: 9;
            }
            RESULT,
        ],
        'mixin-conflicts-user-first-owned-query-expanded' => [
            '@use "sass:meta"; @use "sass:map"; @use "user" as *; @use "meta" as *; @mixin apply($x) { owned: $x; }
.a { value: meta.mixin-exists("apply"); }',
            ['/a.scss' => '@mixin same($x: 1) { first: $x; }', '/b.scss' => '@mixin same($x: 2) { second: $x; }', '/left.scss' => '@forward "a";', '/right.scss' => '@forward "a";', '/own.scss' => '@mixin same($x: 3) { owned: $x; }', '/meta.scss' => '@forward "sass:meta" show apply, load-css;', '/meta-left.scss' => '@forward "meta";', '/meta-right.scss' => '@forward "meta";', '/user.scss' => '@mixin apply($x) { user: $x; }', '/paint.scss' => '@mixin paint($x) { value: $x; }', '/wrapper.scss' => '@use "a" as *; @use "b" as *; @mixin wrap() { @include same($missing); }'],
            Style::EXPANDED,
            null,
            <<<'RESULT'
            .a {
              value: true;
            }
            RESULT,
        ],
        'mixin-conflicts-direct-meta-star-expanded' => [
            '@use "sass:meta"; @use "sass:map"; @use "sass:meta" as *; @use "user" as *; .a { @include apply($missing); }',
            ['/a.scss' => '@mixin same($x: 1) { first: $x; }', '/b.scss' => '@mixin same($x: 2) { second: $x; }', '/left.scss' => '@forward "a";', '/right.scss' => '@forward "a";', '/own.scss' => '@mixin same($x: 3) { owned: $x; }', '/meta.scss' => '@forward "sass:meta" show apply, load-css;', '/meta-left.scss' => '@forward "meta";', '/meta-right.scss' => '@forward "meta";', '/user.scss' => '@mixin apply($x) { user: $x; }', '/paint.scss' => '@mixin paint($x) { value: $x; }', '/wrapper.scss' => '@use "a" as *; @use "b" as *; @mixin wrap() { @include same($missing); }'],
            Style::EXPANDED,
            ModuleResolutionException::class,
            'Mixin \'apply\' is available from multiple global modules.',
        ],
        'mixin-conflicts-legacy-user-replaces-expanded' => [
            '@use "sass:meta"; @use "sass:map"; @use "a" as *; @use "b" as *; @import "own"; .a { @include same(10); }',
            ['/a.scss' => '@mixin same($x: 1) { first: $x; }', '/b.scss' => '@mixin same($x: 2) { second: $x; }', '/left.scss' => '@forward "a";', '/right.scss' => '@forward "a";', '/own.scss' => '@mixin same($x: 3) { owned: $x; }', '/meta.scss' => '@forward "sass:meta" show apply, load-css;', '/meta-left.scss' => '@forward "meta";', '/meta-right.scss' => '@forward "meta";', '/user.scss' => '@mixin apply($x) { user: $x; }', '/paint.scss' => '@mixin paint($x) { value: $x; }', '/wrapper.scss' => '@use "a" as *; @use "b" as *; @mixin wrap() { @include same($missing); }'],
            Style::EXPANDED,
            null,
            <<<'RESULT'
            .a {
              owned: 10;
            }
            RESULT,
        ],
        'mixin-conflicts-legacy-builtin-replaces-expanded' => [
            '@use "sass:meta"; @use "sass:map"; @use "user" as *; @use "paint"; @import "meta"; $p: meta.get-mixin("paint", $module: "paint"); .a { @include apply($p, 11); }',
            ['/a.scss' => '@mixin same($x: 1) { first: $x; }', '/b.scss' => '@mixin same($x: 2) { second: $x; }', '/left.scss' => '@forward "a";', '/right.scss' => '@forward "a";', '/own.scss' => '@mixin same($x: 3) { owned: $x; }', '/meta.scss' => '@forward "sass:meta" show apply, load-css;', '/meta-left.scss' => '@forward "meta";', '/meta-right.scss' => '@forward "meta";', '/user.scss' => '@mixin apply($x) { user: $x; }', '/paint.scss' => '@mixin paint($x) { value: $x; }', '/wrapper.scss' => '@use "a" as *; @use "b" as *; @mixin wrap() { @include same($missing); }'],
            Style::EXPANDED,
            null,
            <<<'RESULT'
            .a {
              value: 11;
            }
            RESULT,
        ],
        'mixin-conflicts-legacy-mixed-query-expanded' => [
            '@use "sass:meta"; @use "sass:map"; @use "user" as *; @import "meta"; .a { value: meta.mixin-exists("apply"); }',
            ['/a.scss' => '@mixin same($x: 1) { first: $x; }', '/b.scss' => '@mixin same($x: 2) { second: $x; }', '/left.scss' => '@forward "a";', '/right.scss' => '@forward "a";', '/own.scss' => '@mixin same($x: 3) { owned: $x; }', '/meta.scss' => '@forward "sass:meta" show apply, load-css;', '/meta-left.scss' => '@forward "meta";', '/meta-right.scss' => '@forward "meta";', '/user.scss' => '@mixin apply($x) { user: $x; }', '/paint.scss' => '@mixin paint($x) { value: $x; }', '/wrapper.scss' => '@use "a" as *; @use "b" as *; @mixin wrap() { @include same($missing); }'],
            Style::EXPANDED,
            null,
            <<<'RESULT'
            .a {
              value: true;
            }
            RESULT,
        ],
        'mixin-conflicts-legacy-last-user-expanded' => [
            '@use "sass:meta"; @use "sass:map"; @use "meta" as *; @import "user"; .a { @include apply(12); }',
            ['/a.scss' => '@mixin same($x: 1) { first: $x; }', '/b.scss' => '@mixin same($x: 2) { second: $x; }', '/left.scss' => '@forward "a";', '/right.scss' => '@forward "a";', '/own.scss' => '@mixin same($x: 3) { owned: $x; }', '/meta.scss' => '@forward "sass:meta" show apply, load-css;', '/meta-left.scss' => '@forward "meta";', '/meta-right.scss' => '@forward "meta";', '/user.scss' => '@mixin apply($x) { user: $x; }', '/paint.scss' => '@mixin paint($x) { value: $x; }', '/wrapper.scss' => '@use "a" as *; @use "b" as *; @mixin wrap() { @include same($missing); }'],
            Style::EXPANDED,
            null,
            <<<'RESULT'
            .a {
              user: 12;
            }
            RESULT,
        ],
        'mixin-conflicts-function-namespace-expanded' => [
            '@use "sass:meta"; @use "sass:map"; @use "a" as *; @use "b" as *; @function same() { @return 13; } .a { value: same(); }',
            ['/a.scss' => '@mixin same($x: 1) { first: $x; }', '/b.scss' => '@mixin same($x: 2) { second: $x; }', '/left.scss' => '@forward "a";', '/right.scss' => '@forward "a";', '/own.scss' => '@mixin same($x: 3) { owned: $x; }', '/meta.scss' => '@forward "sass:meta" show apply, load-css;', '/meta-left.scss' => '@forward "meta";', '/meta-right.scss' => '@forward "meta";', '/user.scss' => '@mixin apply($x) { user: $x; }', '/paint.scss' => '@mixin paint($x) { value: $x; }', '/wrapper.scss' => '@use "a" as *; @use "b" as *; @mixin wrap() { @include same($missing); }'],
            Style::EXPANDED,
            null,
            <<<'RESULT'
            .a {
              value: 13;
            }
            RESULT,
        ],
        'mixin-conflicts-variable-namespace-expanded' => [
            '@use "sass:meta"; @use "sass:map"; @use "a" as *; @use "b" as *; $same: 14; .a { value: $same; }',
            ['/a.scss' => '@mixin same($x: 1) { first: $x; }', '/b.scss' => '@mixin same($x: 2) { second: $x; }', '/left.scss' => '@forward "a";', '/right.scss' => '@forward "a";', '/own.scss' => '@mixin same($x: 3) { owned: $x; }', '/meta.scss' => '@forward "sass:meta" show apply, load-css;', '/meta-left.scss' => '@forward "meta";', '/meta-right.scss' => '@forward "meta";', '/user.scss' => '@mixin apply($x) { user: $x; }', '/paint.scss' => '@mixin paint($x) { value: $x; }', '/wrapper.scss' => '@use "a" as *; @use "b" as *; @mixin wrap() { @include same($missing); }'],
            Style::EXPANDED,
            null,
            <<<'RESULT'
            .a {
              value: 14;
            }
            RESULT,
        ],
        'mixin-conflicts-qualified-ignores-ambiguity-expanded' => [
            '@use "sass:meta"; @use "sass:map"; @use "a" as *; @use "b" as *; @use "a" as first; .a { @include first.same(15); }',
            ['/a.scss' => '@mixin same($x: 1) { first: $x; }', '/b.scss' => '@mixin same($x: 2) { second: $x; }', '/left.scss' => '@forward "a";', '/right.scss' => '@forward "a";', '/own.scss' => '@mixin same($x: 3) { owned: $x; }', '/meta.scss' => '@forward "sass:meta" show apply, load-css;', '/meta-left.scss' => '@forward "meta";', '/meta-right.scss' => '@forward "meta";', '/user.scss' => '@mixin apply($x) { user: $x; }', '/paint.scss' => '@mixin paint($x) { value: $x; }', '/wrapper.scss' => '@use "a" as *; @use "b" as *; @mixin wrap() { @include same($missing); }'],
            Style::EXPANDED,
            null,
            <<<'RESULT'
            .a {
              first: 15;
            }
            RESULT,
        ],
        'mixin-conflicts-saved-qualified-ignores-ambiguity-expanded' => [
            '@use "sass:meta"; @use "sass:map"; @use "a" as *; @use "b" as *; @use "a" as first; $m: meta.get-mixin("same", $module: "first"); .a { @include meta.apply($m, 16); }',
            ['/a.scss' => '@mixin same($x: 1) { first: $x; }', '/b.scss' => '@mixin same($x: 2) { second: $x; }', '/left.scss' => '@forward "a";', '/right.scss' => '@forward "a";', '/own.scss' => '@mixin same($x: 3) { owned: $x; }', '/meta.scss' => '@forward "sass:meta" show apply, load-css;', '/meta-left.scss' => '@forward "meta";', '/meta-right.scss' => '@forward "meta";', '/user.scss' => '@mixin apply($x) { user: $x; }', '/paint.scss' => '@mixin paint($x) { value: $x; }', '/wrapper.scss' => '@use "a" as *; @use "b" as *; @mixin wrap() { @include same($missing); }'],
            Style::EXPANDED,
            null,
            <<<'RESULT'
            .a {
              first: 16;
            }
            RESULT,
        ],
        'mixin-conflicts-captured-unused-expanded' => [
            '@use "sass:meta"; @use "sass:map"; @import "wrapper"; .a { value: 1; }',
            ['/a.scss' => '@mixin same($x: 1) { first: $x; }', '/b.scss' => '@mixin same($x: 2) { second: $x; }', '/left.scss' => '@forward "a";', '/right.scss' => '@forward "a";', '/own.scss' => '@mixin same($x: 3) { owned: $x; }', '/meta.scss' => '@forward "sass:meta" show apply, load-css;', '/meta-left.scss' => '@forward "meta";', '/meta-right.scss' => '@forward "meta";', '/user.scss' => '@mixin apply($x) { user: $x; }', '/paint.scss' => '@mixin paint($x) { value: $x; }', '/wrapper.scss' => '@use "a" as *; @use "b" as *; @mixin wrap() { @include same($missing); }'],
            Style::EXPANDED,
            null,
            <<<'RESULT'
            .a {
              value: 1;
            }
            RESULT,
        ],
        'mixin-conflicts-captured-call-expanded' => [
            '@use "sass:meta"; @use "sass:map"; @import "wrapper"; .a { @include wrap(); }',
            ['/a.scss' => '@mixin same($x: 1) { first: $x; }', '/b.scss' => '@mixin same($x: 2) { second: $x; }', '/left.scss' => '@forward "a";', '/right.scss' => '@forward "a";', '/own.scss' => '@mixin same($x: 3) { owned: $x; }', '/meta.scss' => '@forward "sass:meta" show apply, load-css;', '/meta-left.scss' => '@forward "meta";', '/meta-right.scss' => '@forward "meta";', '/user.scss' => '@mixin apply($x) { user: $x; }', '/paint.scss' => '@mixin paint($x) { value: $x; }', '/wrapper.scss' => '@use "a" as *; @use "b" as *; @mixin wrap() { @include same($missing); }'],
            Style::EXPANDED,
            ModuleResolutionException::class,
            'Mixin \'same\' is available from multiple global modules.',
        ],
        'mixin-conflicts-captured-same-origin-expanded' => [
            '@use "sass:meta"; @use "sass:map"; @import "dedup"; .a { @include wrap(); }',
            ['/a.scss' => '@mixin same($x: 1) { first: $x; }', '/b.scss' => '@mixin same($x: 2) { second: $x; }', '/left.scss' => '@forward "a";', '/right.scss' => '@forward "a";', '/own.scss' => '@mixin same($x: 3) { owned: $x; }', '/meta.scss' => '@forward "sass:meta" show apply, load-css;', '/meta-left.scss' => '@forward "meta";', '/meta-right.scss' => '@forward "meta";', '/user.scss' => '@mixin apply($x) { user: $x; }', '/paint.scss' => '@mixin paint($x) { value: $x; }', '/wrapper.scss' => '@use "a" as *; @use "b" as *; @mixin wrap() { @include same($missing); }', '/dedup.scss' => '@use "left" as *; @use "right" as *; @mixin wrap() { @include same(17); }'],
            Style::EXPANDED,
            null,
            <<<'RESULT'
            .a {
              first: 17;
            }
            RESULT,
        ],
        'mixin-conflicts-normalized-expanded' => [
            '@use "sass:meta"; @use "sass:map"; @use "underscore" as *; @use "hyphen" as *; .a { @include some_name(); }',
            ['/a.scss' => '@mixin same($x: 1) { first: $x; }', '/b.scss' => '@mixin same($x: 2) { second: $x; }', '/left.scss' => '@forward "a";', '/right.scss' => '@forward "a";', '/own.scss' => '@mixin same($x: 3) { owned: $x; }', '/meta.scss' => '@forward "sass:meta" show apply, load-css;', '/meta-left.scss' => '@forward "meta";', '/meta-right.scss' => '@forward "meta";', '/user.scss' => '@mixin apply($x) { user: $x; }', '/paint.scss' => '@mixin paint($x) { value: $x; }', '/wrapper.scss' => '@use "a" as *; @use "b" as *; @mixin wrap() { @include same($missing); }', '/underscore.scss' => '@mixin some_name() { a: 1; }', '/hyphen.scss' => '@mixin some-name() { b: 2; }'],
            Style::EXPANDED,
            ModuleResolutionException::class,
            'Mixin \'some-name\' is available from multiple global modules.',
        ],
        'mixin-conflicts-prefixed-expanded' => [
            '@use "sass:meta"; @use "sass:map"; @use "first" as *; @use "second" as *; .a { @include x-same(); }',
            ['/a.scss' => '@mixin same($x: 1) { first: $x; }', '/b.scss' => '@mixin same($x: 2) { second: $x; }', '/left.scss' => '@forward "a";', '/right.scss' => '@forward "a";', '/own.scss' => '@mixin same($x: 3) { owned: $x; }', '/meta.scss' => '@forward "sass:meta" show apply, load-css;', '/meta-left.scss' => '@forward "meta";', '/meta-right.scss' => '@forward "meta";', '/user.scss' => '@mixin apply($x) { user: $x; }', '/paint.scss' => '@mixin paint($x) { value: $x; }', '/wrapper.scss' => '@use "a" as *; @use "b" as *; @mixin wrap() { @include same($missing); }', '/first.scss' => '@forward "a" as x-*;', '/second.scss' => '@forward "b" as x-*;'],
            Style::EXPANDED,
            ModuleResolutionException::class,
            'Mixin \'x-same\' is available from multiple global modules.',
        ],
        'mixin-conflicts-same-builtin-user-name-namespaces-expanded' => [
            '@use "sass:meta"; @use "sass:map"; @use "meta" as *; @function apply() { @return 18; } .a { value: apply(); exists: meta.mixin-exists("apply"); }',
            ['/a.scss' => '@mixin same($x: 1) { first: $x; }', '/b.scss' => '@mixin same($x: 2) { second: $x; }', '/left.scss' => '@forward "a";', '/right.scss' => '@forward "a";', '/own.scss' => '@mixin same($x: 3) { owned: $x; }', '/meta.scss' => '@forward "sass:meta" show apply, load-css;', '/meta-left.scss' => '@forward "meta";', '/meta-right.scss' => '@forward "meta";', '/user.scss' => '@mixin apply($x) { user: $x; }', '/paint.scss' => '@mixin paint($x) { value: $x; }', '/wrapper.scss' => '@use "a" as *; @use "b" as *; @mixin wrap() { @include same($missing); }'],
            Style::EXPANDED,
            null,
            <<<'RESULT'
            .a {
              value: 18;
              exists: true;
            }
            RESULT,
        ],
        'mixin-conflicts-ab-unused-compressed' => [
            '@use "sass:meta"; @use "sass:map"; @use "a" as *; @use "b" as *; .a { value: 1; }',
            ['/a.scss' => '@mixin same($x: 1) { first: $x; }', '/b.scss' => '@mixin same($x: 2) { second: $x; }', '/left.scss' => '@forward "a";', '/right.scss' => '@forward "a";', '/own.scss' => '@mixin same($x: 3) { owned: $x; }', '/meta.scss' => '@forward "sass:meta" show apply, load-css;', '/meta-left.scss' => '@forward "meta";', '/meta-right.scss' => '@forward "meta";', '/user.scss' => '@mixin apply($x) { user: $x; }', '/paint.scss' => '@mixin paint($x) { value: $x; }', '/wrapper.scss' => '@use "a" as *; @use "b" as *; @mixin wrap() { @include same($missing); }'],
            Style::COMPRESSED,
            null,
            '.a{value:1}',
        ],
        'mixin-conflicts-ab-call-compressed' => [
            '@use "sass:meta"; @use "sass:map"; @use "a" as *; @use "b" as *; .a { @include same(4); }',
            ['/a.scss' => '@mixin same($x: 1) { first: $x; }', '/b.scss' => '@mixin same($x: 2) { second: $x; }', '/left.scss' => '@forward "a";', '/right.scss' => '@forward "a";', '/own.scss' => '@mixin same($x: 3) { owned: $x; }', '/meta.scss' => '@forward "sass:meta" show apply, load-css;', '/meta-left.scss' => '@forward "meta";', '/meta-right.scss' => '@forward "meta";', '/user.scss' => '@mixin apply($x) { user: $x; }', '/paint.scss' => '@mixin paint($x) { value: $x; }', '/wrapper.scss' => '@use "a" as *; @use "b" as *; @mixin wrap() { @include same($missing); }'],
            Style::COMPRESSED,
            ModuleResolutionException::class,
            'Mixin \'same\' is available from multiple global modules.',
        ],
        'mixin-conflicts-ab-before-args-compressed' => [
            '@use "sass:meta"; @use "sass:map"; @use "a" as *; @use "b" as *; .a { @include same($missing); }',
            ['/a.scss' => '@mixin same($x: 1) { first: $x; }', '/b.scss' => '@mixin same($x: 2) { second: $x; }', '/left.scss' => '@forward "a";', '/right.scss' => '@forward "a";', '/own.scss' => '@mixin same($x: 3) { owned: $x; }', '/meta.scss' => '@forward "sass:meta" show apply, load-css;', '/meta-left.scss' => '@forward "meta";', '/meta-right.scss' => '@forward "meta";', '/user.scss' => '@mixin apply($x) { user: $x; }', '/paint.scss' => '@mixin paint($x) { value: $x; }', '/wrapper.scss' => '@use "a" as *; @use "b" as *; @mixin wrap() { @include same($missing); }'],
            Style::COMPRESSED,
            ModuleResolutionException::class,
            'Mixin \'same\' is available from multiple global modules.',
        ],
        'mixin-conflicts-ab-exists-compressed' => [
            '@use "sass:meta"; @use "sass:map"; @use "a" as *; @use "b" as *; .a { value: meta.mixin-exists("same"); }',
            ['/a.scss' => '@mixin same($x: 1) { first: $x; }', '/b.scss' => '@mixin same($x: 2) { second: $x; }', '/left.scss' => '@forward "a";', '/right.scss' => '@forward "a";', '/own.scss' => '@mixin same($x: 3) { owned: $x; }', '/meta.scss' => '@forward "sass:meta" show apply, load-css;', '/meta-left.scss' => '@forward "meta";', '/meta-right.scss' => '@forward "meta";', '/user.scss' => '@mixin apply($x) { user: $x; }', '/paint.scss' => '@mixin paint($x) { value: $x; }', '/wrapper.scss' => '@use "a" as *; @use "b" as *; @mixin wrap() { @include same($missing); }'],
            Style::COMPRESSED,
            ModuleResolutionException::class,
            'Mixin \'same\' is available from multiple global modules.',
        ],
        'mixin-conflicts-ab-get-compressed' => [
            '@use "sass:meta"; @use "sass:map"; @use "a" as *; @use "b" as *; $m: meta.get-mixin("same");',
            ['/a.scss' => '@mixin same($x: 1) { first: $x; }', '/b.scss' => '@mixin same($x: 2) { second: $x; }', '/left.scss' => '@forward "a";', '/right.scss' => '@forward "a";', '/own.scss' => '@mixin same($x: 3) { owned: $x; }', '/meta.scss' => '@forward "sass:meta" show apply, load-css;', '/meta-left.scss' => '@forward "meta";', '/meta-right.scss' => '@forward "meta";', '/user.scss' => '@mixin apply($x) { user: $x; }', '/paint.scss' => '@mixin paint($x) { value: $x; }', '/wrapper.scss' => '@use "a" as *; @use "b" as *; @mixin wrap() { @include same($missing); }'],
            Style::COMPRESSED,
            ModuleResolutionException::class,
            'Mixin \'same\' is available from multiple global modules.',
        ],
        'mixin-conflicts-ab-local-compressed' => [
            '@use "sass:meta"; @use "sass:map"; @use "a" as *; @use "b" as *; @mixin same($x) { owned: $x; } .a { @include same(5); }',
            ['/a.scss' => '@mixin same($x: 1) { first: $x; }', '/b.scss' => '@mixin same($x: 2) { second: $x; }', '/left.scss' => '@forward "a";', '/right.scss' => '@forward "a";', '/own.scss' => '@mixin same($x: 3) { owned: $x; }', '/meta.scss' => '@forward "sass:meta" show apply, load-css;', '/meta-left.scss' => '@forward "meta";', '/meta-right.scss' => '@forward "meta";', '/user.scss' => '@mixin apply($x) { user: $x; }', '/paint.scss' => '@mixin paint($x) { value: $x; }', '/wrapper.scss' => '@use "a" as *; @use "b" as *; @mixin wrap() { @include same($missing); }'],
            Style::COMPRESSED,
            null,
            '.a{owned:5}',
        ],
        'mixin-conflicts-ab-local-query-compressed' => [
            '@use "sass:meta"; @use "sass:map"; @use "a" as *; @use "b" as *; 
@mixin same($x) { owned: $x; }
.a { value: meta.mixin-exists("same"); }',
            ['/a.scss' => '@mixin same($x: 1) { first: $x; }', '/b.scss' => '@mixin same($x: 2) { second: $x; }', '/left.scss' => '@forward "a";', '/right.scss' => '@forward "a";', '/own.scss' => '@mixin same($x: 3) { owned: $x; }', '/meta.scss' => '@forward "sass:meta" show apply, load-css;', '/meta-left.scss' => '@forward "meta";', '/meta-right.scss' => '@forward "meta";', '/user.scss' => '@mixin apply($x) { user: $x; }', '/paint.scss' => '@mixin paint($x) { value: $x; }', '/wrapper.scss' => '@use "a" as *; @use "b" as *; @mixin wrap() { @include same($missing); }'],
            Style::COMPRESSED,
            null,
            '.a{value:true}',
        ],
        'mixin-conflicts-ab-local-get-compressed' => [
            '@use "sass:meta"; @use "sass:map"; @use "a" as *; @use "b" as *; @mixin same($x) { owned: $x; } $m: meta.get-mixin("same"); .a { @include meta.apply($m, 6); }',
            ['/a.scss' => '@mixin same($x: 1) { first: $x; }', '/b.scss' => '@mixin same($x: 2) { second: $x; }', '/left.scss' => '@forward "a";', '/right.scss' => '@forward "a";', '/own.scss' => '@mixin same($x: 3) { owned: $x; }', '/meta.scss' => '@forward "sass:meta" show apply, load-css;', '/meta-left.scss' => '@forward "meta";', '/meta-right.scss' => '@forward "meta";', '/user.scss' => '@mixin apply($x) { user: $x; }', '/paint.scss' => '@mixin paint($x) { value: $x; }', '/wrapper.scss' => '@use "a" as *; @use "b" as *; @mixin wrap() { @include same($missing); }'],
            Style::COMPRESSED,
            null,
            '.a{owned:6}',
        ],
        'mixin-conflicts-ba-unused-compressed' => [
            '@use "sass:meta"; @use "sass:map"; @use "b" as *; @use "a" as *; .a { value: 1; }',
            ['/a.scss' => '@mixin same($x: 1) { first: $x; }', '/b.scss' => '@mixin same($x: 2) { second: $x; }', '/left.scss' => '@forward "a";', '/right.scss' => '@forward "a";', '/own.scss' => '@mixin same($x: 3) { owned: $x; }', '/meta.scss' => '@forward "sass:meta" show apply, load-css;', '/meta-left.scss' => '@forward "meta";', '/meta-right.scss' => '@forward "meta";', '/user.scss' => '@mixin apply($x) { user: $x; }', '/paint.scss' => '@mixin paint($x) { value: $x; }', '/wrapper.scss' => '@use "a" as *; @use "b" as *; @mixin wrap() { @include same($missing); }'],
            Style::COMPRESSED,
            null,
            '.a{value:1}',
        ],
        'mixin-conflicts-ba-call-compressed' => [
            '@use "sass:meta"; @use "sass:map"; @use "b" as *; @use "a" as *; .a { @include same(4); }',
            ['/a.scss' => '@mixin same($x: 1) { first: $x; }', '/b.scss' => '@mixin same($x: 2) { second: $x; }', '/left.scss' => '@forward "a";', '/right.scss' => '@forward "a";', '/own.scss' => '@mixin same($x: 3) { owned: $x; }', '/meta.scss' => '@forward "sass:meta" show apply, load-css;', '/meta-left.scss' => '@forward "meta";', '/meta-right.scss' => '@forward "meta";', '/user.scss' => '@mixin apply($x) { user: $x; }', '/paint.scss' => '@mixin paint($x) { value: $x; }', '/wrapper.scss' => '@use "a" as *; @use "b" as *; @mixin wrap() { @include same($missing); }'],
            Style::COMPRESSED,
            ModuleResolutionException::class,
            'Mixin \'same\' is available from multiple global modules.',
        ],
        'mixin-conflicts-ba-before-args-compressed' => [
            '@use "sass:meta"; @use "sass:map"; @use "b" as *; @use "a" as *; .a { @include same($missing); }',
            ['/a.scss' => '@mixin same($x: 1) { first: $x; }', '/b.scss' => '@mixin same($x: 2) { second: $x; }', '/left.scss' => '@forward "a";', '/right.scss' => '@forward "a";', '/own.scss' => '@mixin same($x: 3) { owned: $x; }', '/meta.scss' => '@forward "sass:meta" show apply, load-css;', '/meta-left.scss' => '@forward "meta";', '/meta-right.scss' => '@forward "meta";', '/user.scss' => '@mixin apply($x) { user: $x; }', '/paint.scss' => '@mixin paint($x) { value: $x; }', '/wrapper.scss' => '@use "a" as *; @use "b" as *; @mixin wrap() { @include same($missing); }'],
            Style::COMPRESSED,
            ModuleResolutionException::class,
            'Mixin \'same\' is available from multiple global modules.',
        ],
        'mixin-conflicts-ba-exists-compressed' => [
            '@use "sass:meta"; @use "sass:map"; @use "b" as *; @use "a" as *; .a { value: meta.mixin-exists("same"); }',
            ['/a.scss' => '@mixin same($x: 1) { first: $x; }', '/b.scss' => '@mixin same($x: 2) { second: $x; }', '/left.scss' => '@forward "a";', '/right.scss' => '@forward "a";', '/own.scss' => '@mixin same($x: 3) { owned: $x; }', '/meta.scss' => '@forward "sass:meta" show apply, load-css;', '/meta-left.scss' => '@forward "meta";', '/meta-right.scss' => '@forward "meta";', '/user.scss' => '@mixin apply($x) { user: $x; }', '/paint.scss' => '@mixin paint($x) { value: $x; }', '/wrapper.scss' => '@use "a" as *; @use "b" as *; @mixin wrap() { @include same($missing); }'],
            Style::COMPRESSED,
            ModuleResolutionException::class,
            'Mixin \'same\' is available from multiple global modules.',
        ],
        'mixin-conflicts-ba-get-compressed' => [
            '@use "sass:meta"; @use "sass:map"; @use "b" as *; @use "a" as *; $m: meta.get-mixin("same");',
            ['/a.scss' => '@mixin same($x: 1) { first: $x; }', '/b.scss' => '@mixin same($x: 2) { second: $x; }', '/left.scss' => '@forward "a";', '/right.scss' => '@forward "a";', '/own.scss' => '@mixin same($x: 3) { owned: $x; }', '/meta.scss' => '@forward "sass:meta" show apply, load-css;', '/meta-left.scss' => '@forward "meta";', '/meta-right.scss' => '@forward "meta";', '/user.scss' => '@mixin apply($x) { user: $x; }', '/paint.scss' => '@mixin paint($x) { value: $x; }', '/wrapper.scss' => '@use "a" as *; @use "b" as *; @mixin wrap() { @include same($missing); }'],
            Style::COMPRESSED,
            ModuleResolutionException::class,
            'Mixin \'same\' is available from multiple global modules.',
        ],
        'mixin-conflicts-ba-local-compressed' => [
            '@use "sass:meta"; @use "sass:map"; @use "b" as *; @use "a" as *; @mixin same($x) { owned: $x; } .a { @include same(5); }',
            ['/a.scss' => '@mixin same($x: 1) { first: $x; }', '/b.scss' => '@mixin same($x: 2) { second: $x; }', '/left.scss' => '@forward "a";', '/right.scss' => '@forward "a";', '/own.scss' => '@mixin same($x: 3) { owned: $x; }', '/meta.scss' => '@forward "sass:meta" show apply, load-css;', '/meta-left.scss' => '@forward "meta";', '/meta-right.scss' => '@forward "meta";', '/user.scss' => '@mixin apply($x) { user: $x; }', '/paint.scss' => '@mixin paint($x) { value: $x; }', '/wrapper.scss' => '@use "a" as *; @use "b" as *; @mixin wrap() { @include same($missing); }'],
            Style::COMPRESSED,
            null,
            '.a{owned:5}',
        ],
        'mixin-conflicts-ba-local-query-compressed' => [
            '@use "sass:meta"; @use "sass:map"; @use "b" as *; @use "a" as *; 
@mixin same($x) { owned: $x; }
.a { value: meta.mixin-exists("same"); }',
            ['/a.scss' => '@mixin same($x: 1) { first: $x; }', '/b.scss' => '@mixin same($x: 2) { second: $x; }', '/left.scss' => '@forward "a";', '/right.scss' => '@forward "a";', '/own.scss' => '@mixin same($x: 3) { owned: $x; }', '/meta.scss' => '@forward "sass:meta" show apply, load-css;', '/meta-left.scss' => '@forward "meta";', '/meta-right.scss' => '@forward "meta";', '/user.scss' => '@mixin apply($x) { user: $x; }', '/paint.scss' => '@mixin paint($x) { value: $x; }', '/wrapper.scss' => '@use "a" as *; @use "b" as *; @mixin wrap() { @include same($missing); }'],
            Style::COMPRESSED,
            null,
            '.a{value:true}',
        ],
        'mixin-conflicts-ba-local-get-compressed' => [
            '@use "sass:meta"; @use "sass:map"; @use "b" as *; @use "a" as *; @mixin same($x) { owned: $x; } $m: meta.get-mixin("same"); .a { @include meta.apply($m, 6); }',
            ['/a.scss' => '@mixin same($x: 1) { first: $x; }', '/b.scss' => '@mixin same($x: 2) { second: $x; }', '/left.scss' => '@forward "a";', '/right.scss' => '@forward "a";', '/own.scss' => '@mixin same($x: 3) { owned: $x; }', '/meta.scss' => '@forward "sass:meta" show apply, load-css;', '/meta-left.scss' => '@forward "meta";', '/meta-right.scss' => '@forward "meta";', '/user.scss' => '@mixin apply($x) { user: $x; }', '/paint.scss' => '@mixin paint($x) { value: $x; }', '/wrapper.scss' => '@use "a" as *; @use "b" as *; @mixin wrap() { @include same($missing); }'],
            Style::COMPRESSED,
            null,
            '.a{owned:6}',
        ],
        'mixin-conflicts-sticky-compressed' => [
            '@use "sass:meta"; @use "sass:map"; @use "a" as *; @use "b" as *; @use "a" as again; .a { @include same(); }',
            ['/a.scss' => '@mixin same($x: 1) { first: $x; }', '/b.scss' => '@mixin same($x: 2) { second: $x; }', '/left.scss' => '@forward "a";', '/right.scss' => '@forward "a";', '/own.scss' => '@mixin same($x: 3) { owned: $x; }', '/meta.scss' => '@forward "sass:meta" show apply, load-css;', '/meta-left.scss' => '@forward "meta";', '/meta-right.scss' => '@forward "meta";', '/user.scss' => '@mixin apply($x) { user: $x; }', '/paint.scss' => '@mixin paint($x) { value: $x; }', '/wrapper.scss' => '@use "a" as *; @use "b" as *; @mixin wrap() { @include same($missing); }'],
            Style::COMPRESSED,
            ModuleResolutionException::class,
            'Mixin \'same\' is available from multiple global modules.',
        ],
        'mixin-conflicts-same-user-origin-compressed' => [
            '@use "sass:meta"; @use "sass:map"; @use "left" as *; @use "right" as *; .a { @include same(7); }',
            ['/a.scss' => '@mixin same($x: 1) { first: $x; }', '/b.scss' => '@mixin same($x: 2) { second: $x; }', '/left.scss' => '@forward "a";', '/right.scss' => '@forward "a";', '/own.scss' => '@mixin same($x: 3) { owned: $x; }', '/meta.scss' => '@forward "sass:meta" show apply, load-css;', '/meta-left.scss' => '@forward "meta";', '/meta-right.scss' => '@forward "meta";', '/user.scss' => '@mixin apply($x) { user: $x; }', '/paint.scss' => '@mixin paint($x) { value: $x; }', '/wrapper.scss' => '@use "a" as *; @use "b" as *; @mixin wrap() { @include same($missing); }'],
            Style::COMPRESSED,
            null,
            '.a{first:7}',
        ],
        'mixin-conflicts-same-user-query-compressed' => [
            '@use "sass:meta"; @use "sass:map"; @use "left" as *; @use "right" as *; .a { value: meta.mixin-exists("same"); }',
            ['/a.scss' => '@mixin same($x: 1) { first: $x; }', '/b.scss' => '@mixin same($x: 2) { second: $x; }', '/left.scss' => '@forward "a";', '/right.scss' => '@forward "a";', '/own.scss' => '@mixin same($x: 3) { owned: $x; }', '/meta.scss' => '@forward "sass:meta" show apply, load-css;', '/meta-left.scss' => '@forward "meta";', '/meta-right.scss' => '@forward "meta";', '/user.scss' => '@mixin apply($x) { user: $x; }', '/paint.scss' => '@mixin paint($x) { value: $x; }', '/wrapper.scss' => '@use "a" as *; @use "b" as *; @mixin wrap() { @include same($missing); }'],
            Style::COMPRESSED,
            null,
            '.a{value:true}',
        ],
        'mixin-conflicts-same-builtin-origin-compressed' => [
            '@use "sass:meta"; @use "sass:map"; @use "meta-left" as *; @use "meta-right" as *; @use "paint"; $p: meta.get-mixin("paint", $module: "paint"); .a { @include apply($p, 8); }',
            ['/a.scss' => '@mixin same($x: 1) { first: $x; }', '/b.scss' => '@mixin same($x: 2) { second: $x; }', '/left.scss' => '@forward "a";', '/right.scss' => '@forward "a";', '/own.scss' => '@mixin same($x: 3) { owned: $x; }', '/meta.scss' => '@forward "sass:meta" show apply, load-css;', '/meta-left.scss' => '@forward "meta";', '/meta-right.scss' => '@forward "meta";', '/user.scss' => '@mixin apply($x) { user: $x; }', '/paint.scss' => '@mixin paint($x) { value: $x; }', '/wrapper.scss' => '@use "a" as *; @use "b" as *; @mixin wrap() { @include same($missing); }'],
            Style::COMPRESSED,
            null,
            '.a{value:8}',
        ],
        'mixin-conflicts-builtin-first-unused-compressed' => [
            '@use "sass:meta"; @use "sass:map"; @use "meta" as *; @use "user" as *; .a { value: 1; }',
            ['/a.scss' => '@mixin same($x: 1) { first: $x; }', '/b.scss' => '@mixin same($x: 2) { second: $x; }', '/left.scss' => '@forward "a";', '/right.scss' => '@forward "a";', '/own.scss' => '@mixin same($x: 3) { owned: $x; }', '/meta.scss' => '@forward "sass:meta" show apply, load-css;', '/meta-left.scss' => '@forward "meta";', '/meta-right.scss' => '@forward "meta";', '/user.scss' => '@mixin apply($x) { user: $x; }', '/paint.scss' => '@mixin paint($x) { value: $x; }', '/wrapper.scss' => '@use "a" as *; @use "b" as *; @mixin wrap() { @include same($missing); }'],
            Style::COMPRESSED,
            null,
            '.a{value:1}',
        ],
        'mixin-conflicts-builtin-first-call-compressed' => [
            '@use "sass:meta"; @use "sass:map"; @use "meta" as *; @use "user" as *; .a { @include apply($missing); }',
            ['/a.scss' => '@mixin same($x: 1) { first: $x; }', '/b.scss' => '@mixin same($x: 2) { second: $x; }', '/left.scss' => '@forward "a";', '/right.scss' => '@forward "a";', '/own.scss' => '@mixin same($x: 3) { owned: $x; }', '/meta.scss' => '@forward "sass:meta" show apply, load-css;', '/meta-left.scss' => '@forward "meta";', '/meta-right.scss' => '@forward "meta";', '/user.scss' => '@mixin apply($x) { user: $x; }', '/paint.scss' => '@mixin paint($x) { value: $x; }', '/wrapper.scss' => '@use "a" as *; @use "b" as *; @mixin wrap() { @include same($missing); }'],
            Style::COMPRESSED,
            ModuleResolutionException::class,
            'Mixin \'apply\' is available from multiple global modules.',
        ],
        'mixin-conflicts-builtin-first-exists-compressed' => [
            '@use "sass:meta"; @use "sass:map"; @use "meta" as *; @use "user" as *; .a { value: meta.mixin-exists("apply"); }',
            ['/a.scss' => '@mixin same($x: 1) { first: $x; }', '/b.scss' => '@mixin same($x: 2) { second: $x; }', '/left.scss' => '@forward "a";', '/right.scss' => '@forward "a";', '/own.scss' => '@mixin same($x: 3) { owned: $x; }', '/meta.scss' => '@forward "sass:meta" show apply, load-css;', '/meta-left.scss' => '@forward "meta";', '/meta-right.scss' => '@forward "meta";', '/user.scss' => '@mixin apply($x) { user: $x; }', '/paint.scss' => '@mixin paint($x) { value: $x; }', '/wrapper.scss' => '@use "a" as *; @use "b" as *; @mixin wrap() { @include same($missing); }'],
            Style::COMPRESSED,
            ModuleResolutionException::class,
            'Mixin \'apply\' is available from multiple global modules.',
        ],
        'mixin-conflicts-builtin-first-get-compressed' => [
            '@use "sass:meta"; @use "sass:map"; @use "meta" as *; @use "user" as *; $m: meta.get-mixin("apply");',
            ['/a.scss' => '@mixin same($x: 1) { first: $x; }', '/b.scss' => '@mixin same($x: 2) { second: $x; }', '/left.scss' => '@forward "a";', '/right.scss' => '@forward "a";', '/own.scss' => '@mixin same($x: 3) { owned: $x; }', '/meta.scss' => '@forward "sass:meta" show apply, load-css;', '/meta-left.scss' => '@forward "meta";', '/meta-right.scss' => '@forward "meta";', '/user.scss' => '@mixin apply($x) { user: $x; }', '/paint.scss' => '@mixin paint($x) { value: $x; }', '/wrapper.scss' => '@use "a" as *; @use "b" as *; @mixin wrap() { @include same($missing); }'],
            Style::COMPRESSED,
            ModuleResolutionException::class,
            'Mixin \'apply\' is available from multiple global modules.',
        ],
        'mixin-conflicts-builtin-first-owned-compressed' => [
            '@use "sass:meta"; @use "sass:map"; @use "meta" as *; @use "user" as *; @mixin apply($x) { owned: $x; } .a { @include apply(9); }',
            ['/a.scss' => '@mixin same($x: 1) { first: $x; }', '/b.scss' => '@mixin same($x: 2) { second: $x; }', '/left.scss' => '@forward "a";', '/right.scss' => '@forward "a";', '/own.scss' => '@mixin same($x: 3) { owned: $x; }', '/meta.scss' => '@forward "sass:meta" show apply, load-css;', '/meta-left.scss' => '@forward "meta";', '/meta-right.scss' => '@forward "meta";', '/user.scss' => '@mixin apply($x) { user: $x; }', '/paint.scss' => '@mixin paint($x) { value: $x; }', '/wrapper.scss' => '@use "a" as *; @use "b" as *; @mixin wrap() { @include same($missing); }'],
            Style::COMPRESSED,
            null,
            '.a{owned:9}',
        ],
        'mixin-conflicts-builtin-first-owned-query-compressed' => [
            '@use "sass:meta"; @use "sass:map"; @use "meta" as *; @use "user" as *; @mixin apply($x) { owned: $x; }
.a { value: meta.mixin-exists("apply"); }',
            ['/a.scss' => '@mixin same($x: 1) { first: $x; }', '/b.scss' => '@mixin same($x: 2) { second: $x; }', '/left.scss' => '@forward "a";', '/right.scss' => '@forward "a";', '/own.scss' => '@mixin same($x: 3) { owned: $x; }', '/meta.scss' => '@forward "sass:meta" show apply, load-css;', '/meta-left.scss' => '@forward "meta";', '/meta-right.scss' => '@forward "meta";', '/user.scss' => '@mixin apply($x) { user: $x; }', '/paint.scss' => '@mixin paint($x) { value: $x; }', '/wrapper.scss' => '@use "a" as *; @use "b" as *; @mixin wrap() { @include same($missing); }'],
            Style::COMPRESSED,
            null,
            '.a{value:true}',
        ],
        'mixin-conflicts-user-first-unused-compressed' => [
            '@use "sass:meta"; @use "sass:map"; @use "user" as *; @use "meta" as *; .a { value: 1; }',
            ['/a.scss' => '@mixin same($x: 1) { first: $x; }', '/b.scss' => '@mixin same($x: 2) { second: $x; }', '/left.scss' => '@forward "a";', '/right.scss' => '@forward "a";', '/own.scss' => '@mixin same($x: 3) { owned: $x; }', '/meta.scss' => '@forward "sass:meta" show apply, load-css;', '/meta-left.scss' => '@forward "meta";', '/meta-right.scss' => '@forward "meta";', '/user.scss' => '@mixin apply($x) { user: $x; }', '/paint.scss' => '@mixin paint($x) { value: $x; }', '/wrapper.scss' => '@use "a" as *; @use "b" as *; @mixin wrap() { @include same($missing); }'],
            Style::COMPRESSED,
            null,
            '.a{value:1}',
        ],
        'mixin-conflicts-user-first-call-compressed' => [
            '@use "sass:meta"; @use "sass:map"; @use "user" as *; @use "meta" as *; .a { @include apply($missing); }',
            ['/a.scss' => '@mixin same($x: 1) { first: $x; }', '/b.scss' => '@mixin same($x: 2) { second: $x; }', '/left.scss' => '@forward "a";', '/right.scss' => '@forward "a";', '/own.scss' => '@mixin same($x: 3) { owned: $x; }', '/meta.scss' => '@forward "sass:meta" show apply, load-css;', '/meta-left.scss' => '@forward "meta";', '/meta-right.scss' => '@forward "meta";', '/user.scss' => '@mixin apply($x) { user: $x; }', '/paint.scss' => '@mixin paint($x) { value: $x; }', '/wrapper.scss' => '@use "a" as *; @use "b" as *; @mixin wrap() { @include same($missing); }'],
            Style::COMPRESSED,
            ModuleResolutionException::class,
            'Mixin \'apply\' is available from multiple global modules.',
        ],
        'mixin-conflicts-user-first-exists-compressed' => [
            '@use "sass:meta"; @use "sass:map"; @use "user" as *; @use "meta" as *; .a { value: meta.mixin-exists("apply"); }',
            ['/a.scss' => '@mixin same($x: 1) { first: $x; }', '/b.scss' => '@mixin same($x: 2) { second: $x; }', '/left.scss' => '@forward "a";', '/right.scss' => '@forward "a";', '/own.scss' => '@mixin same($x: 3) { owned: $x; }', '/meta.scss' => '@forward "sass:meta" show apply, load-css;', '/meta-left.scss' => '@forward "meta";', '/meta-right.scss' => '@forward "meta";', '/user.scss' => '@mixin apply($x) { user: $x; }', '/paint.scss' => '@mixin paint($x) { value: $x; }', '/wrapper.scss' => '@use "a" as *; @use "b" as *; @mixin wrap() { @include same($missing); }'],
            Style::COMPRESSED,
            ModuleResolutionException::class,
            'Mixin \'apply\' is available from multiple global modules.',
        ],
        'mixin-conflicts-user-first-get-compressed' => [
            '@use "sass:meta"; @use "sass:map"; @use "user" as *; @use "meta" as *; $m: meta.get-mixin("apply");',
            ['/a.scss' => '@mixin same($x: 1) { first: $x; }', '/b.scss' => '@mixin same($x: 2) { second: $x; }', '/left.scss' => '@forward "a";', '/right.scss' => '@forward "a";', '/own.scss' => '@mixin same($x: 3) { owned: $x; }', '/meta.scss' => '@forward "sass:meta" show apply, load-css;', '/meta-left.scss' => '@forward "meta";', '/meta-right.scss' => '@forward "meta";', '/user.scss' => '@mixin apply($x) { user: $x; }', '/paint.scss' => '@mixin paint($x) { value: $x; }', '/wrapper.scss' => '@use "a" as *; @use "b" as *; @mixin wrap() { @include same($missing); }'],
            Style::COMPRESSED,
            ModuleResolutionException::class,
            'Mixin \'apply\' is available from multiple global modules.',
        ],
        'mixin-conflicts-user-first-owned-compressed' => [
            '@use "sass:meta"; @use "sass:map"; @use "user" as *; @use "meta" as *; @mixin apply($x) { owned: $x; } .a { @include apply(9); }',
            ['/a.scss' => '@mixin same($x: 1) { first: $x; }', '/b.scss' => '@mixin same($x: 2) { second: $x; }', '/left.scss' => '@forward "a";', '/right.scss' => '@forward "a";', '/own.scss' => '@mixin same($x: 3) { owned: $x; }', '/meta.scss' => '@forward "sass:meta" show apply, load-css;', '/meta-left.scss' => '@forward "meta";', '/meta-right.scss' => '@forward "meta";', '/user.scss' => '@mixin apply($x) { user: $x; }', '/paint.scss' => '@mixin paint($x) { value: $x; }', '/wrapper.scss' => '@use "a" as *; @use "b" as *; @mixin wrap() { @include same($missing); }'],
            Style::COMPRESSED,
            null,
            '.a{owned:9}',
        ],
        'mixin-conflicts-user-first-owned-query-compressed' => [
            '@use "sass:meta"; @use "sass:map"; @use "user" as *; @use "meta" as *; @mixin apply($x) { owned: $x; }
.a { value: meta.mixin-exists("apply"); }',
            ['/a.scss' => '@mixin same($x: 1) { first: $x; }', '/b.scss' => '@mixin same($x: 2) { second: $x; }', '/left.scss' => '@forward "a";', '/right.scss' => '@forward "a";', '/own.scss' => '@mixin same($x: 3) { owned: $x; }', '/meta.scss' => '@forward "sass:meta" show apply, load-css;', '/meta-left.scss' => '@forward "meta";', '/meta-right.scss' => '@forward "meta";', '/user.scss' => '@mixin apply($x) { user: $x; }', '/paint.scss' => '@mixin paint($x) { value: $x; }', '/wrapper.scss' => '@use "a" as *; @use "b" as *; @mixin wrap() { @include same($missing); }'],
            Style::COMPRESSED,
            null,
            '.a{value:true}',
        ],
        'mixin-conflicts-direct-meta-star-compressed' => [
            '@use "sass:meta"; @use "sass:map"; @use "sass:meta" as *; @use "user" as *; .a { @include apply($missing); }',
            ['/a.scss' => '@mixin same($x: 1) { first: $x; }', '/b.scss' => '@mixin same($x: 2) { second: $x; }', '/left.scss' => '@forward "a";', '/right.scss' => '@forward "a";', '/own.scss' => '@mixin same($x: 3) { owned: $x; }', '/meta.scss' => '@forward "sass:meta" show apply, load-css;', '/meta-left.scss' => '@forward "meta";', '/meta-right.scss' => '@forward "meta";', '/user.scss' => '@mixin apply($x) { user: $x; }', '/paint.scss' => '@mixin paint($x) { value: $x; }', '/wrapper.scss' => '@use "a" as *; @use "b" as *; @mixin wrap() { @include same($missing); }'],
            Style::COMPRESSED,
            ModuleResolutionException::class,
            'Mixin \'apply\' is available from multiple global modules.',
        ],
        'mixin-conflicts-legacy-user-replaces-compressed' => [
            '@use "sass:meta"; @use "sass:map"; @use "a" as *; @use "b" as *; @import "own"; .a { @include same(10); }',
            ['/a.scss' => '@mixin same($x: 1) { first: $x; }', '/b.scss' => '@mixin same($x: 2) { second: $x; }', '/left.scss' => '@forward "a";', '/right.scss' => '@forward "a";', '/own.scss' => '@mixin same($x: 3) { owned: $x; }', '/meta.scss' => '@forward "sass:meta" show apply, load-css;', '/meta-left.scss' => '@forward "meta";', '/meta-right.scss' => '@forward "meta";', '/user.scss' => '@mixin apply($x) { user: $x; }', '/paint.scss' => '@mixin paint($x) { value: $x; }', '/wrapper.scss' => '@use "a" as *; @use "b" as *; @mixin wrap() { @include same($missing); }'],
            Style::COMPRESSED,
            null,
            '.a{owned:10}',
        ],
        'mixin-conflicts-legacy-builtin-replaces-compressed' => [
            '@use "sass:meta"; @use "sass:map"; @use "user" as *; @use "paint"; @import "meta"; $p: meta.get-mixin("paint", $module: "paint"); .a { @include apply($p, 11); }',
            ['/a.scss' => '@mixin same($x: 1) { first: $x; }', '/b.scss' => '@mixin same($x: 2) { second: $x; }', '/left.scss' => '@forward "a";', '/right.scss' => '@forward "a";', '/own.scss' => '@mixin same($x: 3) { owned: $x; }', '/meta.scss' => '@forward "sass:meta" show apply, load-css;', '/meta-left.scss' => '@forward "meta";', '/meta-right.scss' => '@forward "meta";', '/user.scss' => '@mixin apply($x) { user: $x; }', '/paint.scss' => '@mixin paint($x) { value: $x; }', '/wrapper.scss' => '@use "a" as *; @use "b" as *; @mixin wrap() { @include same($missing); }'],
            Style::COMPRESSED,
            null,
            '.a{value:11}',
        ],
        'mixin-conflicts-legacy-mixed-query-compressed' => [
            '@use "sass:meta"; @use "sass:map"; @use "user" as *; @import "meta"; .a { value: meta.mixin-exists("apply"); }',
            ['/a.scss' => '@mixin same($x: 1) { first: $x; }', '/b.scss' => '@mixin same($x: 2) { second: $x; }', '/left.scss' => '@forward "a";', '/right.scss' => '@forward "a";', '/own.scss' => '@mixin same($x: 3) { owned: $x; }', '/meta.scss' => '@forward "sass:meta" show apply, load-css;', '/meta-left.scss' => '@forward "meta";', '/meta-right.scss' => '@forward "meta";', '/user.scss' => '@mixin apply($x) { user: $x; }', '/paint.scss' => '@mixin paint($x) { value: $x; }', '/wrapper.scss' => '@use "a" as *; @use "b" as *; @mixin wrap() { @include same($missing); }'],
            Style::COMPRESSED,
            null,
            '.a{value:true}',
        ],
        'mixin-conflicts-legacy-last-user-compressed' => [
            '@use "sass:meta"; @use "sass:map"; @use "meta" as *; @import "user"; .a { @include apply(12); }',
            ['/a.scss' => '@mixin same($x: 1) { first: $x; }', '/b.scss' => '@mixin same($x: 2) { second: $x; }', '/left.scss' => '@forward "a";', '/right.scss' => '@forward "a";', '/own.scss' => '@mixin same($x: 3) { owned: $x; }', '/meta.scss' => '@forward "sass:meta" show apply, load-css;', '/meta-left.scss' => '@forward "meta";', '/meta-right.scss' => '@forward "meta";', '/user.scss' => '@mixin apply($x) { user: $x; }', '/paint.scss' => '@mixin paint($x) { value: $x; }', '/wrapper.scss' => '@use "a" as *; @use "b" as *; @mixin wrap() { @include same($missing); }'],
            Style::COMPRESSED,
            null,
            '.a{user:12}',
        ],
        'mixin-conflicts-function-namespace-compressed' => [
            '@use "sass:meta"; @use "sass:map"; @use "a" as *; @use "b" as *; @function same() { @return 13; } .a { value: same(); }',
            ['/a.scss' => '@mixin same($x: 1) { first: $x; }', '/b.scss' => '@mixin same($x: 2) { second: $x; }', '/left.scss' => '@forward "a";', '/right.scss' => '@forward "a";', '/own.scss' => '@mixin same($x: 3) { owned: $x; }', '/meta.scss' => '@forward "sass:meta" show apply, load-css;', '/meta-left.scss' => '@forward "meta";', '/meta-right.scss' => '@forward "meta";', '/user.scss' => '@mixin apply($x) { user: $x; }', '/paint.scss' => '@mixin paint($x) { value: $x; }', '/wrapper.scss' => '@use "a" as *; @use "b" as *; @mixin wrap() { @include same($missing); }'],
            Style::COMPRESSED,
            null,
            '.a{value:13}',
        ],
        'mixin-conflicts-variable-namespace-compressed' => [
            '@use "sass:meta"; @use "sass:map"; @use "a" as *; @use "b" as *; $same: 14; .a { value: $same; }',
            ['/a.scss' => '@mixin same($x: 1) { first: $x; }', '/b.scss' => '@mixin same($x: 2) { second: $x; }', '/left.scss' => '@forward "a";', '/right.scss' => '@forward "a";', '/own.scss' => '@mixin same($x: 3) { owned: $x; }', '/meta.scss' => '@forward "sass:meta" show apply, load-css;', '/meta-left.scss' => '@forward "meta";', '/meta-right.scss' => '@forward "meta";', '/user.scss' => '@mixin apply($x) { user: $x; }', '/paint.scss' => '@mixin paint($x) { value: $x; }', '/wrapper.scss' => '@use "a" as *; @use "b" as *; @mixin wrap() { @include same($missing); }'],
            Style::COMPRESSED,
            null,
            '.a{value:14}',
        ],
        'mixin-conflicts-qualified-ignores-ambiguity-compressed' => [
            '@use "sass:meta"; @use "sass:map"; @use "a" as *; @use "b" as *; @use "a" as first; .a { @include first.same(15); }',
            ['/a.scss' => '@mixin same($x: 1) { first: $x; }', '/b.scss' => '@mixin same($x: 2) { second: $x; }', '/left.scss' => '@forward "a";', '/right.scss' => '@forward "a";', '/own.scss' => '@mixin same($x: 3) { owned: $x; }', '/meta.scss' => '@forward "sass:meta" show apply, load-css;', '/meta-left.scss' => '@forward "meta";', '/meta-right.scss' => '@forward "meta";', '/user.scss' => '@mixin apply($x) { user: $x; }', '/paint.scss' => '@mixin paint($x) { value: $x; }', '/wrapper.scss' => '@use "a" as *; @use "b" as *; @mixin wrap() { @include same($missing); }'],
            Style::COMPRESSED,
            null,
            '.a{first:15}',
        ],
        'mixin-conflicts-saved-qualified-ignores-ambiguity-compressed' => [
            '@use "sass:meta"; @use "sass:map"; @use "a" as *; @use "b" as *; @use "a" as first; $m: meta.get-mixin("same", $module: "first"); .a { @include meta.apply($m, 16); }',
            ['/a.scss' => '@mixin same($x: 1) { first: $x; }', '/b.scss' => '@mixin same($x: 2) { second: $x; }', '/left.scss' => '@forward "a";', '/right.scss' => '@forward "a";', '/own.scss' => '@mixin same($x: 3) { owned: $x; }', '/meta.scss' => '@forward "sass:meta" show apply, load-css;', '/meta-left.scss' => '@forward "meta";', '/meta-right.scss' => '@forward "meta";', '/user.scss' => '@mixin apply($x) { user: $x; }', '/paint.scss' => '@mixin paint($x) { value: $x; }', '/wrapper.scss' => '@use "a" as *; @use "b" as *; @mixin wrap() { @include same($missing); }'],
            Style::COMPRESSED,
            null,
            '.a{first:16}',
        ],
        'mixin-conflicts-captured-unused-compressed' => [
            '@use "sass:meta"; @use "sass:map"; @import "wrapper"; .a { value: 1; }',
            ['/a.scss' => '@mixin same($x: 1) { first: $x; }', '/b.scss' => '@mixin same($x: 2) { second: $x; }', '/left.scss' => '@forward "a";', '/right.scss' => '@forward "a";', '/own.scss' => '@mixin same($x: 3) { owned: $x; }', '/meta.scss' => '@forward "sass:meta" show apply, load-css;', '/meta-left.scss' => '@forward "meta";', '/meta-right.scss' => '@forward "meta";', '/user.scss' => '@mixin apply($x) { user: $x; }', '/paint.scss' => '@mixin paint($x) { value: $x; }', '/wrapper.scss' => '@use "a" as *; @use "b" as *; @mixin wrap() { @include same($missing); }'],
            Style::COMPRESSED,
            null,
            '.a{value:1}',
        ],
        'mixin-conflicts-captured-call-compressed' => [
            '@use "sass:meta"; @use "sass:map"; @import "wrapper"; .a { @include wrap(); }',
            ['/a.scss' => '@mixin same($x: 1) { first: $x; }', '/b.scss' => '@mixin same($x: 2) { second: $x; }', '/left.scss' => '@forward "a";', '/right.scss' => '@forward "a";', '/own.scss' => '@mixin same($x: 3) { owned: $x; }', '/meta.scss' => '@forward "sass:meta" show apply, load-css;', '/meta-left.scss' => '@forward "meta";', '/meta-right.scss' => '@forward "meta";', '/user.scss' => '@mixin apply($x) { user: $x; }', '/paint.scss' => '@mixin paint($x) { value: $x; }', '/wrapper.scss' => '@use "a" as *; @use "b" as *; @mixin wrap() { @include same($missing); }'],
            Style::COMPRESSED,
            ModuleResolutionException::class,
            'Mixin \'same\' is available from multiple global modules.',
        ],
        'mixin-conflicts-captured-same-origin-compressed' => [
            '@use "sass:meta"; @use "sass:map"; @import "dedup"; .a { @include wrap(); }',
            ['/a.scss' => '@mixin same($x: 1) { first: $x; }', '/b.scss' => '@mixin same($x: 2) { second: $x; }', '/left.scss' => '@forward "a";', '/right.scss' => '@forward "a";', '/own.scss' => '@mixin same($x: 3) { owned: $x; }', '/meta.scss' => '@forward "sass:meta" show apply, load-css;', '/meta-left.scss' => '@forward "meta";', '/meta-right.scss' => '@forward "meta";', '/user.scss' => '@mixin apply($x) { user: $x; }', '/paint.scss' => '@mixin paint($x) { value: $x; }', '/wrapper.scss' => '@use "a" as *; @use "b" as *; @mixin wrap() { @include same($missing); }', '/dedup.scss' => '@use "left" as *; @use "right" as *; @mixin wrap() { @include same(17); }'],
            Style::COMPRESSED,
            null,
            '.a{first:17}',
        ],
        'mixin-conflicts-normalized-compressed' => [
            '@use "sass:meta"; @use "sass:map"; @use "underscore" as *; @use "hyphen" as *; .a { @include some_name(); }',
            ['/a.scss' => '@mixin same($x: 1) { first: $x; }', '/b.scss' => '@mixin same($x: 2) { second: $x; }', '/left.scss' => '@forward "a";', '/right.scss' => '@forward "a";', '/own.scss' => '@mixin same($x: 3) { owned: $x; }', '/meta.scss' => '@forward "sass:meta" show apply, load-css;', '/meta-left.scss' => '@forward "meta";', '/meta-right.scss' => '@forward "meta";', '/user.scss' => '@mixin apply($x) { user: $x; }', '/paint.scss' => '@mixin paint($x) { value: $x; }', '/wrapper.scss' => '@use "a" as *; @use "b" as *; @mixin wrap() { @include same($missing); }', '/underscore.scss' => '@mixin some_name() { a: 1; }', '/hyphen.scss' => '@mixin some-name() { b: 2; }'],
            Style::COMPRESSED,
            ModuleResolutionException::class,
            'Mixin \'some-name\' is available from multiple global modules.',
        ],
        'mixin-conflicts-prefixed-compressed' => [
            '@use "sass:meta"; @use "sass:map"; @use "first" as *; @use "second" as *; .a { @include x-same(); }',
            ['/a.scss' => '@mixin same($x: 1) { first: $x; }', '/b.scss' => '@mixin same($x: 2) { second: $x; }', '/left.scss' => '@forward "a";', '/right.scss' => '@forward "a";', '/own.scss' => '@mixin same($x: 3) { owned: $x; }', '/meta.scss' => '@forward "sass:meta" show apply, load-css;', '/meta-left.scss' => '@forward "meta";', '/meta-right.scss' => '@forward "meta";', '/user.scss' => '@mixin apply($x) { user: $x; }', '/paint.scss' => '@mixin paint($x) { value: $x; }', '/wrapper.scss' => '@use "a" as *; @use "b" as *; @mixin wrap() { @include same($missing); }', '/first.scss' => '@forward "a" as x-*;', '/second.scss' => '@forward "b" as x-*;'],
            Style::COMPRESSED,
            ModuleResolutionException::class,
            'Mixin \'x-same\' is available from multiple global modules.',
        ],
        'mixin-conflicts-same-builtin-user-name-namespaces-compressed' => [
            '@use "sass:meta"; @use "sass:map"; @use "meta" as *; @function apply() { @return 18; } .a { value: apply(); exists: meta.mixin-exists("apply"); }',
            ['/a.scss' => '@mixin same($x: 1) { first: $x; }', '/b.scss' => '@mixin same($x: 2) { second: $x; }', '/left.scss' => '@forward "a";', '/right.scss' => '@forward "a";', '/own.scss' => '@mixin same($x: 3) { owned: $x; }', '/meta.scss' => '@forward "sass:meta" show apply, load-css;', '/meta-left.scss' => '@forward "meta";', '/meta-right.scss' => '@forward "meta";', '/user.scss' => '@mixin apply($x) { user: $x; }', '/paint.scss' => '@mixin paint($x) { value: $x; }', '/wrapper.scss' => '@use "a" as *; @use "b" as *; @mixin wrap() { @include same($missing); }'],
            Style::COMPRESSED,
            null,
            '.a{value:18;exists:true}',
        ],
    ]);
});
