<?php

declare(strict_types=1);

use Bugo\SCSS\Compiler;
use Bugo\SCSS\CompilerOptions;
use Bugo\SCSS\Exceptions\CompilationSyntaxException;
use Bugo\SCSS\Exceptions\ModuleResolutionException;
use Bugo\SCSS\Exceptions\UndefinedSymbolException;
use Bugo\SCSS\Style;
use Tests\Support\MemoryLoader;

describe('Forward member conflicts', function () {
    it('validates forwarded member origins before merging exports', function (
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
        'forward-conflicts-variable-va-vb-root-unused-expanded' => [
            '@forward "va"; @forward "vb"; .a { value: 1; }',
            ['/a.scss' => '$same: 1; @mixin same($x: 1) { first: $x; }', '/b.scss' => '$same: 1; @mixin same($x: 2) { second: $x; }', '/va.scss' => '$same: 1;', '/vb.scss' => '$same: 1;', '/ma.scss' => '@mixin same($x: 1) { first: $x; }', '/mb.scss' => '@mixin same($x: 2) { second: $x; }', '/left.scss' => '@forward "a";', '/right.scss' => '@forward "a";', '/meta.scss' => '@forward "sass:meta" show apply, load-css;', '/user.scss' => '@mixin apply($x) { user: $x; }', '/paint.scss' => '@mixin paint($x) { value: $x; }'],
            Style::EXPANDED,
            ModuleResolutionException::class,
            'Two forwarded modules both define a variable named $same.',
        ],
        'forward-conflicts-variable-va-vb-module-unused-expanded' => [
            '@use "sass:meta"; @use "sass:map"; @use "combined"; .a { value: 1; }',
            ['/a.scss' => '$same: 1; @mixin same($x: 1) { first: $x; }', '/b.scss' => '$same: 1; @mixin same($x: 2) { second: $x; }', '/va.scss' => '$same: 1;', '/vb.scss' => '$same: 1;', '/ma.scss' => '@mixin same($x: 1) { first: $x; }', '/mb.scss' => '@mixin same($x: 2) { second: $x; }', '/left.scss' => '@forward "a";', '/right.scss' => '@forward "a";', '/meta.scss' => '@forward "sass:meta" show apply, load-css;', '/user.scss' => '@mixin apply($x) { user: $x; }', '/paint.scss' => '@mixin paint($x) { value: $x; }', '/combined.scss' => '@forward "va"; @forward "vb"; '],
            Style::EXPANDED,
            ModuleResolutionException::class,
            'Two forwarded modules both define a variable named $same.',
        ],
        'forward-conflicts-variable-va-vb-target-shadow-expanded' => [
            '@use "sass:meta"; @use "sass:map"; @use "combined"; .a { value: 1; }',
            ['/a.scss' => '$same: 1; @mixin same($x: 1) { first: $x; }', '/b.scss' => '$same: 1; @mixin same($x: 2) { second: $x; }', '/va.scss' => '$same: 1;', '/vb.scss' => '$same: 1;', '/ma.scss' => '@mixin same($x: 1) { first: $x; }', '/mb.scss' => '@mixin same($x: 2) { second: $x; }', '/left.scss' => '@forward "a";', '/right.scss' => '@forward "a";', '/meta.scss' => '@forward "sass:meta" show apply, load-css;', '/user.scss' => '@mixin apply($x) { user: $x; }', '/paint.scss' => '@mixin paint($x) { value: $x; }', '/combined.scss' => '$same: 3; @forward "va"; @forward "vb"; '],
            Style::EXPANDED,
            ModuleResolutionException::class,
            'Two forwarded modules both define a variable named $same.',
        ],
        'forward-conflicts-variable-va-vb-prefix-expanded' => [
            '@use "sass:meta"; @use "sass:map"; @use "combined"; .a { value: 1; }',
            ['/a.scss' => '$same: 1; @mixin same($x: 1) { first: $x; }', '/b.scss' => '$same: 1; @mixin same($x: 2) { second: $x; }', '/va.scss' => '$same: 1;', '/vb.scss' => '$same: 1;', '/ma.scss' => '@mixin same($x: 1) { first: $x; }', '/mb.scss' => '@mixin same($x: 2) { second: $x; }', '/left.scss' => '@forward "a";', '/right.scss' => '@forward "a";', '/meta.scss' => '@forward "sass:meta" show apply, load-css;', '/user.scss' => '@mixin apply($x) { user: $x; }', '/paint.scss' => '@mixin paint($x) { value: $x; }', '/combined.scss' => '@forward "va" as x-*; @forward "vb" as x-*; '],
            Style::EXPANDED,
            ModuleResolutionException::class,
            'Two forwarded modules both define a variable named $x-same.',
        ],
        'forward-conflicts-variable-va-vb-show-expanded' => [
            '@use "sass:meta"; @use "sass:map"; @use "combined"; .a { value: 1; }',
            ['/a.scss' => '$same: 1; @mixin same($x: 1) { first: $x; }', '/b.scss' => '$same: 1; @mixin same($x: 2) { second: $x; }', '/va.scss' => '$same: 1;', '/vb.scss' => '$same: 1;', '/ma.scss' => '@mixin same($x: 1) { first: $x; }', '/mb.scss' => '@mixin same($x: 2) { second: $x; }', '/left.scss' => '@forward "a";', '/right.scss' => '@forward "a";', '/meta.scss' => '@forward "sass:meta" show apply, load-css;', '/user.scss' => '@mixin apply($x) { user: $x; }', '/paint.scss' => '@mixin paint($x) { value: $x; }', '/combined.scss' => '@forward "va" show $same; @forward "vb" show $same; '],
            Style::EXPANDED,
            ModuleResolutionException::class,
            'Two forwarded modules both define a variable named $same.',
        ],
        'forward-conflicts-variable-va-vb-hide-expanded' => [
            '@use "sass:meta"; @use "sass:map"; @use "combined"; .a { value: 1; }',
            ['/a.scss' => '$same: 1; @mixin same($x: 1) { first: $x; }', '/b.scss' => '$same: 1; @mixin same($x: 2) { second: $x; }', '/va.scss' => '$same: 1;', '/vb.scss' => '$same: 1;', '/ma.scss' => '@mixin same($x: 1) { first: $x; }', '/mb.scss' => '@mixin same($x: 2) { second: $x; }', '/left.scss' => '@forward "a";', '/right.scss' => '@forward "a";', '/meta.scss' => '@forward "sass:meta" show apply, load-css;', '/user.scss' => '@mixin apply($x) { user: $x; }', '/paint.scss' => '@mixin paint($x) { value: $x; }', '/combined.scss' => '@forward "va"; @forward "vb" hide $same;'],
            Style::EXPANDED,
            null,
            <<<'RESULT'
            .a {
              value: 1;
            }
            RESULT,
        ],
        'forward-conflicts-variable-vb-va-root-unused-expanded' => [
            '@forward "vb"; @forward "va"; .a { value: 1; }',
            ['/a.scss' => '$same: 1; @mixin same($x: 1) { first: $x; }', '/b.scss' => '$same: 1; @mixin same($x: 2) { second: $x; }', '/va.scss' => '$same: 1;', '/vb.scss' => '$same: 1;', '/ma.scss' => '@mixin same($x: 1) { first: $x; }', '/mb.scss' => '@mixin same($x: 2) { second: $x; }', '/left.scss' => '@forward "a";', '/right.scss' => '@forward "a";', '/meta.scss' => '@forward "sass:meta" show apply, load-css;', '/user.scss' => '@mixin apply($x) { user: $x; }', '/paint.scss' => '@mixin paint($x) { value: $x; }'],
            Style::EXPANDED,
            ModuleResolutionException::class,
            'Two forwarded modules both define a variable named $same.',
        ],
        'forward-conflicts-variable-vb-va-module-unused-expanded' => [
            '@use "sass:meta"; @use "sass:map"; @use "combined"; .a { value: 1; }',
            ['/a.scss' => '$same: 1; @mixin same($x: 1) { first: $x; }', '/b.scss' => '$same: 1; @mixin same($x: 2) { second: $x; }', '/va.scss' => '$same: 1;', '/vb.scss' => '$same: 1;', '/ma.scss' => '@mixin same($x: 1) { first: $x; }', '/mb.scss' => '@mixin same($x: 2) { second: $x; }', '/left.scss' => '@forward "a";', '/right.scss' => '@forward "a";', '/meta.scss' => '@forward "sass:meta" show apply, load-css;', '/user.scss' => '@mixin apply($x) { user: $x; }', '/paint.scss' => '@mixin paint($x) { value: $x; }', '/combined.scss' => '@forward "vb"; @forward "va"; '],
            Style::EXPANDED,
            ModuleResolutionException::class,
            'Two forwarded modules both define a variable named $same.',
        ],
        'forward-conflicts-variable-vb-va-target-shadow-expanded' => [
            '@use "sass:meta"; @use "sass:map"; @use "combined"; .a { value: 1; }',
            ['/a.scss' => '$same: 1; @mixin same($x: 1) { first: $x; }', '/b.scss' => '$same: 1; @mixin same($x: 2) { second: $x; }', '/va.scss' => '$same: 1;', '/vb.scss' => '$same: 1;', '/ma.scss' => '@mixin same($x: 1) { first: $x; }', '/mb.scss' => '@mixin same($x: 2) { second: $x; }', '/left.scss' => '@forward "a";', '/right.scss' => '@forward "a";', '/meta.scss' => '@forward "sass:meta" show apply, load-css;', '/user.scss' => '@mixin apply($x) { user: $x; }', '/paint.scss' => '@mixin paint($x) { value: $x; }', '/combined.scss' => '$same: 3; @forward "vb"; @forward "va"; '],
            Style::EXPANDED,
            ModuleResolutionException::class,
            'Two forwarded modules both define a variable named $same.',
        ],
        'forward-conflicts-variable-vb-va-prefix-expanded' => [
            '@use "sass:meta"; @use "sass:map"; @use "combined"; .a { value: 1; }',
            ['/a.scss' => '$same: 1; @mixin same($x: 1) { first: $x; }', '/b.scss' => '$same: 1; @mixin same($x: 2) { second: $x; }', '/va.scss' => '$same: 1;', '/vb.scss' => '$same: 1;', '/ma.scss' => '@mixin same($x: 1) { first: $x; }', '/mb.scss' => '@mixin same($x: 2) { second: $x; }', '/left.scss' => '@forward "a";', '/right.scss' => '@forward "a";', '/meta.scss' => '@forward "sass:meta" show apply, load-css;', '/user.scss' => '@mixin apply($x) { user: $x; }', '/paint.scss' => '@mixin paint($x) { value: $x; }', '/combined.scss' => '@forward "vb" as x-*; @forward "va" as x-*; '],
            Style::EXPANDED,
            ModuleResolutionException::class,
            'Two forwarded modules both define a variable named $x-same.',
        ],
        'forward-conflicts-variable-vb-va-show-expanded' => [
            '@use "sass:meta"; @use "sass:map"; @use "combined"; .a { value: 1; }',
            ['/a.scss' => '$same: 1; @mixin same($x: 1) { first: $x; }', '/b.scss' => '$same: 1; @mixin same($x: 2) { second: $x; }', '/va.scss' => '$same: 1;', '/vb.scss' => '$same: 1;', '/ma.scss' => '@mixin same($x: 1) { first: $x; }', '/mb.scss' => '@mixin same($x: 2) { second: $x; }', '/left.scss' => '@forward "a";', '/right.scss' => '@forward "a";', '/meta.scss' => '@forward "sass:meta" show apply, load-css;', '/user.scss' => '@mixin apply($x) { user: $x; }', '/paint.scss' => '@mixin paint($x) { value: $x; }', '/combined.scss' => '@forward "vb" show $same; @forward "va" show $same; '],
            Style::EXPANDED,
            ModuleResolutionException::class,
            'Two forwarded modules both define a variable named $same.',
        ],
        'forward-conflicts-variable-vb-va-hide-expanded' => [
            '@use "sass:meta"; @use "sass:map"; @use "combined"; .a { value: 1; }',
            ['/a.scss' => '$same: 1; @mixin same($x: 1) { first: $x; }', '/b.scss' => '$same: 1; @mixin same($x: 2) { second: $x; }', '/va.scss' => '$same: 1;', '/vb.scss' => '$same: 1;', '/ma.scss' => '@mixin same($x: 1) { first: $x; }', '/mb.scss' => '@mixin same($x: 2) { second: $x; }', '/left.scss' => '@forward "a";', '/right.scss' => '@forward "a";', '/meta.scss' => '@forward "sass:meta" show apply, load-css;', '/user.scss' => '@mixin apply($x) { user: $x; }', '/paint.scss' => '@mixin paint($x) { value: $x; }', '/combined.scss' => '@forward "vb"; @forward "va" hide $same;'],
            Style::EXPANDED,
            null,
            <<<'RESULT'
            .a {
              value: 1;
            }
            RESULT,
        ],
        'forward-conflicts-mixin-ma-mb-root-unused-expanded' => [
            '@forward "ma"; @forward "mb"; .a { value: 1; }',
            ['/a.scss' => '$same: 1; @mixin same($x: 1) { first: $x; }', '/b.scss' => '$same: 1; @mixin same($x: 2) { second: $x; }', '/va.scss' => '$same: 1;', '/vb.scss' => '$same: 1;', '/ma.scss' => '@mixin same($x: 1) { first: $x; }', '/mb.scss' => '@mixin same($x: 2) { second: $x; }', '/left.scss' => '@forward "a";', '/right.scss' => '@forward "a";', '/meta.scss' => '@forward "sass:meta" show apply, load-css;', '/user.scss' => '@mixin apply($x) { user: $x; }', '/paint.scss' => '@mixin paint($x) { value: $x; }'],
            Style::EXPANDED,
            ModuleResolutionException::class,
            'Two forwarded modules both define a mixin named same.',
        ],
        'forward-conflicts-mixin-ma-mb-module-unused-expanded' => [
            '@use "sass:meta"; @use "sass:map"; @use "combined"; .a { value: 1; }',
            ['/a.scss' => '$same: 1; @mixin same($x: 1) { first: $x; }', '/b.scss' => '$same: 1; @mixin same($x: 2) { second: $x; }', '/va.scss' => '$same: 1;', '/vb.scss' => '$same: 1;', '/ma.scss' => '@mixin same($x: 1) { first: $x; }', '/mb.scss' => '@mixin same($x: 2) { second: $x; }', '/left.scss' => '@forward "a";', '/right.scss' => '@forward "a";', '/meta.scss' => '@forward "sass:meta" show apply, load-css;', '/user.scss' => '@mixin apply($x) { user: $x; }', '/paint.scss' => '@mixin paint($x) { value: $x; }', '/combined.scss' => '@forward "ma"; @forward "mb"; '],
            Style::EXPANDED,
            ModuleResolutionException::class,
            'Two forwarded modules both define a mixin named same.',
        ],
        'forward-conflicts-mixin-ma-mb-target-shadow-expanded' => [
            '@use "sass:meta"; @use "sass:map"; @use "combined"; .a { value: 1; }',
            ['/a.scss' => '$same: 1; @mixin same($x: 1) { first: $x; }', '/b.scss' => '$same: 1; @mixin same($x: 2) { second: $x; }', '/va.scss' => '$same: 1;', '/vb.scss' => '$same: 1;', '/ma.scss' => '@mixin same($x: 1) { first: $x; }', '/mb.scss' => '@mixin same($x: 2) { second: $x; }', '/left.scss' => '@forward "a";', '/right.scss' => '@forward "a";', '/meta.scss' => '@forward "sass:meta" show apply, load-css;', '/user.scss' => '@mixin apply($x) { user: $x; }', '/paint.scss' => '@mixin paint($x) { value: $x; }', '/combined.scss' => '@mixin same() { owned: 3; } @forward "ma"; @forward "mb"; '],
            Style::EXPANDED,
            CompilationSyntaxException::class,
            '@forward rules must be written before any other rules.',
        ],
        'forward-conflicts-mixin-ma-mb-prefix-expanded' => [
            '@use "sass:meta"; @use "sass:map"; @use "combined"; .a { value: 1; }',
            ['/a.scss' => '$same: 1; @mixin same($x: 1) { first: $x; }', '/b.scss' => '$same: 1; @mixin same($x: 2) { second: $x; }', '/va.scss' => '$same: 1;', '/vb.scss' => '$same: 1;', '/ma.scss' => '@mixin same($x: 1) { first: $x; }', '/mb.scss' => '@mixin same($x: 2) { second: $x; }', '/left.scss' => '@forward "a";', '/right.scss' => '@forward "a";', '/meta.scss' => '@forward "sass:meta" show apply, load-css;', '/user.scss' => '@mixin apply($x) { user: $x; }', '/paint.scss' => '@mixin paint($x) { value: $x; }', '/combined.scss' => '@forward "ma" as x-*; @forward "mb" as x-*; '],
            Style::EXPANDED,
            ModuleResolutionException::class,
            'Two forwarded modules both define a mixin named x-same.',
        ],
        'forward-conflicts-mixin-ma-mb-show-expanded' => [
            '@use "sass:meta"; @use "sass:map"; @use "combined"; .a { value: 1; }',
            ['/a.scss' => '$same: 1; @mixin same($x: 1) { first: $x; }', '/b.scss' => '$same: 1; @mixin same($x: 2) { second: $x; }', '/va.scss' => '$same: 1;', '/vb.scss' => '$same: 1;', '/ma.scss' => '@mixin same($x: 1) { first: $x; }', '/mb.scss' => '@mixin same($x: 2) { second: $x; }', '/left.scss' => '@forward "a";', '/right.scss' => '@forward "a";', '/meta.scss' => '@forward "sass:meta" show apply, load-css;', '/user.scss' => '@mixin apply($x) { user: $x; }', '/paint.scss' => '@mixin paint($x) { value: $x; }', '/combined.scss' => '@forward "ma" show same; @forward "mb" show same; '],
            Style::EXPANDED,
            ModuleResolutionException::class,
            'Two forwarded modules both define a mixin named same.',
        ],
        'forward-conflicts-mixin-ma-mb-hide-expanded' => [
            '@use "sass:meta"; @use "sass:map"; @use "combined"; .a { value: 1; }',
            ['/a.scss' => '$same: 1; @mixin same($x: 1) { first: $x; }', '/b.scss' => '$same: 1; @mixin same($x: 2) { second: $x; }', '/va.scss' => '$same: 1;', '/vb.scss' => '$same: 1;', '/ma.scss' => '@mixin same($x: 1) { first: $x; }', '/mb.scss' => '@mixin same($x: 2) { second: $x; }', '/left.scss' => '@forward "a";', '/right.scss' => '@forward "a";', '/meta.scss' => '@forward "sass:meta" show apply, load-css;', '/user.scss' => '@mixin apply($x) { user: $x; }', '/paint.scss' => '@mixin paint($x) { value: $x; }', '/combined.scss' => '@forward "ma"; @forward "mb" hide same;'],
            Style::EXPANDED,
            null,
            <<<'RESULT'
            .a {
              value: 1;
            }
            RESULT,
        ],
        'forward-conflicts-mixin-mb-ma-root-unused-expanded' => [
            '@forward "mb"; @forward "ma"; .a { value: 1; }',
            ['/a.scss' => '$same: 1; @mixin same($x: 1) { first: $x; }', '/b.scss' => '$same: 1; @mixin same($x: 2) { second: $x; }', '/va.scss' => '$same: 1;', '/vb.scss' => '$same: 1;', '/ma.scss' => '@mixin same($x: 1) { first: $x; }', '/mb.scss' => '@mixin same($x: 2) { second: $x; }', '/left.scss' => '@forward "a";', '/right.scss' => '@forward "a";', '/meta.scss' => '@forward "sass:meta" show apply, load-css;', '/user.scss' => '@mixin apply($x) { user: $x; }', '/paint.scss' => '@mixin paint($x) { value: $x; }'],
            Style::EXPANDED,
            ModuleResolutionException::class,
            'Two forwarded modules both define a mixin named same.',
        ],
        'forward-conflicts-mixin-mb-ma-module-unused-expanded' => [
            '@use "sass:meta"; @use "sass:map"; @use "combined"; .a { value: 1; }',
            ['/a.scss' => '$same: 1; @mixin same($x: 1) { first: $x; }', '/b.scss' => '$same: 1; @mixin same($x: 2) { second: $x; }', '/va.scss' => '$same: 1;', '/vb.scss' => '$same: 1;', '/ma.scss' => '@mixin same($x: 1) { first: $x; }', '/mb.scss' => '@mixin same($x: 2) { second: $x; }', '/left.scss' => '@forward "a";', '/right.scss' => '@forward "a";', '/meta.scss' => '@forward "sass:meta" show apply, load-css;', '/user.scss' => '@mixin apply($x) { user: $x; }', '/paint.scss' => '@mixin paint($x) { value: $x; }', '/combined.scss' => '@forward "mb"; @forward "ma"; '],
            Style::EXPANDED,
            ModuleResolutionException::class,
            'Two forwarded modules both define a mixin named same.',
        ],
        'forward-conflicts-mixin-mb-ma-target-shadow-expanded' => [
            '@use "sass:meta"; @use "sass:map"; @use "combined"; .a { value: 1; }',
            ['/a.scss' => '$same: 1; @mixin same($x: 1) { first: $x; }', '/b.scss' => '$same: 1; @mixin same($x: 2) { second: $x; }', '/va.scss' => '$same: 1;', '/vb.scss' => '$same: 1;', '/ma.scss' => '@mixin same($x: 1) { first: $x; }', '/mb.scss' => '@mixin same($x: 2) { second: $x; }', '/left.scss' => '@forward "a";', '/right.scss' => '@forward "a";', '/meta.scss' => '@forward "sass:meta" show apply, load-css;', '/user.scss' => '@mixin apply($x) { user: $x; }', '/paint.scss' => '@mixin paint($x) { value: $x; }', '/combined.scss' => '@mixin same() { owned: 3; } @forward "mb"; @forward "ma"; '],
            Style::EXPANDED,
            CompilationSyntaxException::class,
            '@forward rules must be written before any other rules.',
        ],
        'forward-conflicts-mixin-mb-ma-prefix-expanded' => [
            '@use "sass:meta"; @use "sass:map"; @use "combined"; .a { value: 1; }',
            ['/a.scss' => '$same: 1; @mixin same($x: 1) { first: $x; }', '/b.scss' => '$same: 1; @mixin same($x: 2) { second: $x; }', '/va.scss' => '$same: 1;', '/vb.scss' => '$same: 1;', '/ma.scss' => '@mixin same($x: 1) { first: $x; }', '/mb.scss' => '@mixin same($x: 2) { second: $x; }', '/left.scss' => '@forward "a";', '/right.scss' => '@forward "a";', '/meta.scss' => '@forward "sass:meta" show apply, load-css;', '/user.scss' => '@mixin apply($x) { user: $x; }', '/paint.scss' => '@mixin paint($x) { value: $x; }', '/combined.scss' => '@forward "mb" as x-*; @forward "ma" as x-*; '],
            Style::EXPANDED,
            ModuleResolutionException::class,
            'Two forwarded modules both define a mixin named x-same.',
        ],
        'forward-conflicts-mixin-mb-ma-show-expanded' => [
            '@use "sass:meta"; @use "sass:map"; @use "combined"; .a { value: 1; }',
            ['/a.scss' => '$same: 1; @mixin same($x: 1) { first: $x; }', '/b.scss' => '$same: 1; @mixin same($x: 2) { second: $x; }', '/va.scss' => '$same: 1;', '/vb.scss' => '$same: 1;', '/ma.scss' => '@mixin same($x: 1) { first: $x; }', '/mb.scss' => '@mixin same($x: 2) { second: $x; }', '/left.scss' => '@forward "a";', '/right.scss' => '@forward "a";', '/meta.scss' => '@forward "sass:meta" show apply, load-css;', '/user.scss' => '@mixin apply($x) { user: $x; }', '/paint.scss' => '@mixin paint($x) { value: $x; }', '/combined.scss' => '@forward "mb" show same; @forward "ma" show same; '],
            Style::EXPANDED,
            ModuleResolutionException::class,
            'Two forwarded modules both define a mixin named same.',
        ],
        'forward-conflicts-mixin-mb-ma-hide-expanded' => [
            '@use "sass:meta"; @use "sass:map"; @use "combined"; .a { value: 1; }',
            ['/a.scss' => '$same: 1; @mixin same($x: 1) { first: $x; }', '/b.scss' => '$same: 1; @mixin same($x: 2) { second: $x; }', '/va.scss' => '$same: 1;', '/vb.scss' => '$same: 1;', '/ma.scss' => '@mixin same($x: 1) { first: $x; }', '/mb.scss' => '@mixin same($x: 2) { second: $x; }', '/left.scss' => '@forward "a";', '/right.scss' => '@forward "a";', '/meta.scss' => '@forward "sass:meta" show apply, load-css;', '/user.scss' => '@mixin apply($x) { user: $x; }', '/paint.scss' => '@mixin paint($x) { value: $x; }', '/combined.scss' => '@forward "mb"; @forward "ma" hide same;'],
            Style::EXPANDED,
            null,
            <<<'RESULT'
            .a {
              value: 1;
            }
            RESULT,
        ],
        'forward-conflicts-same-origins-expanded' => [
            '@use "sass:meta"; @use "sass:map"; @use "combined" as c; .a { value: c.$same; @include c.same(4); }',
            ['/a.scss' => '$same: 1; @mixin same($x: 1) { first: $x; }', '/b.scss' => '$same: 1; @mixin same($x: 2) { second: $x; }', '/va.scss' => '$same: 1;', '/vb.scss' => '$same: 1;', '/ma.scss' => '@mixin same($x: 1) { first: $x; }', '/mb.scss' => '@mixin same($x: 2) { second: $x; }', '/left.scss' => '@forward "a";', '/right.scss' => '@forward "a";', '/meta.scss' => '@forward "sass:meta" show apply, load-css;', '/user.scss' => '@mixin apply($x) { user: $x; }', '/paint.scss' => '@mixin paint($x) { value: $x; }', '/combined.scss' => '@forward "left"; @forward "right";'],
            Style::EXPANDED,
            null,
            <<<'RESULT'
            .a {
              value: 1;
              first: 4;
            }
            RESULT,
        ],
        'forward-conflicts-same-variable-reassigned-expanded' => [
            '@use "sass:meta"; @use "sass:map"; @use "combined" as c; .a { value: c.$same; }',
            ['/a.scss' => '$same: 1; @mixin same($x: 1) { first: $x; }', '/b.scss' => '$same: 1; @mixin same($x: 2) { second: $x; }', '/va.scss' => '$same: 1;', '/vb.scss' => '$same: 1;', '/ma.scss' => '@mixin same($x: 1) { first: $x; }', '/mb.scss' => '@mixin same($x: 2) { second: $x; }', '/left.scss' => '@forward "a";', '/right.scss' => '@forward "a";', '/meta.scss' => '@forward "sass:meta" show apply, load-css;', '/user.scss' => '@mixin apply($x) { user: $x; }', '/paint.scss' => '@mixin paint($x) { value: $x; }', '/combined.scss' => '@forward "va"; @use "va"; va.$same: 5; @forward "va";'],
            Style::EXPANDED,
            null,
            <<<'RESULT'
            .a {
              value: 5;
            }
            RESULT,
        ],
        'forward-conflicts-local-source-shadow-expanded' => [
            '@use "sass:meta"; @use "sass:map"; @use "combined"; .a { value: 1; }',
            ['/a.scss' => '$same: 1; @mixin same($x: 1) { first: $x; }', '/b.scss' => '$same: 1; @mixin same($x: 2) { second: $x; }', '/va.scss' => '$same: 1;', '/vb.scss' => '$same: 1;', '/ma.scss' => '@mixin same($x: 1) { first: $x; }', '/mb.scss' => '@mixin same($x: 2) { second: $x; }', '/left.scss' => '@forward "a";', '/right.scss' => '@forward "a";', '/meta.scss' => '@forward "sass:meta" show apply, load-css;', '/user.scss' => '@mixin apply($x) { user: $x; }', '/paint.scss' => '@mixin paint($x) { value: $x; }', '/combined.scss' => '@forward "va"; @forward "shadow";', '/shadow.scss' => '@forward "va"; $same: 6;'],
            Style::EXPANDED,
            null,
            <<<'RESULT'
            .a {
              value: 1;
            }
            RESULT,
        ],
        'forward-conflicts-local-source-shadow-read-expanded' => [
            '@use "sass:meta"; @use "sass:map"; @use "combined" as c; @use "va"; .a { combined: c.$same; original: va.$same; }',
            ['/a.scss' => '$same: 1; @mixin same($x: 1) { first: $x; }', '/b.scss' => '$same: 1; @mixin same($x: 2) { second: $x; }', '/va.scss' => '$same: 1;', '/vb.scss' => '$same: 1;', '/ma.scss' => '@mixin same($x: 1) { first: $x; }', '/mb.scss' => '@mixin same($x: 2) { second: $x; }', '/left.scss' => '@forward "a";', '/right.scss' => '@forward "a";', '/meta.scss' => '@forward "sass:meta" show apply, load-css;', '/user.scss' => '@mixin apply($x) { user: $x; }', '/paint.scss' => '@mixin paint($x) { value: $x; }', '/combined.scss' => '@forward "va"; @forward "shadow";', '/shadow.scss' => '@forward "va"; $same: 6;'],
            Style::EXPANDED,
            null,
            <<<'RESULT'
            .a {
              combined: 6;
              original: 1;
            }
            RESULT,
        ],
        'forward-conflicts-local-mixin-source-shadow-expanded' => [
            '@use "sass:meta"; @use "sass:map"; @use "combined" as c; .a { @include c.same(); }',
            ['/a.scss' => '$same: 1; @mixin same($x: 1) { first: $x; }', '/b.scss' => '$same: 1; @mixin same($x: 2) { second: $x; }', '/va.scss' => '$same: 1;', '/vb.scss' => '$same: 1;', '/ma.scss' => '@mixin same($x: 1) { first: $x; }', '/mb.scss' => '@mixin same($x: 2) { second: $x; }', '/left.scss' => '@forward "a";', '/right.scss' => '@forward "a";', '/meta.scss' => '@forward "sass:meta" show apply, load-css;', '/user.scss' => '@mixin apply($x) { user: $x; }', '/paint.scss' => '@mixin paint($x) { value: $x; }', '/combined.scss' => '@forward "ma"; @forward "shadow";', '/shadow.scss' => '@forward "ma"; @mixin same($x: 3) { local: $x; }'],
            Style::EXPANDED,
            ModuleResolutionException::class,
            'Two forwarded modules both define a mixin named same.',
        ],
        'forward-conflicts-local-mixin-target-later-expanded' => [
            '@use "sass:meta"; @use "sass:map"; @use "combined"; .a { value: 1; }',
            ['/a.scss' => '$same: 1; @mixin same($x: 1) { first: $x; }', '/b.scss' => '$same: 1; @mixin same($x: 2) { second: $x; }', '/va.scss' => '$same: 1;', '/vb.scss' => '$same: 1;', '/ma.scss' => '@mixin same($x: 1) { first: $x; }', '/mb.scss' => '@mixin same($x: 2) { second: $x; }', '/left.scss' => '@forward "a";', '/right.scss' => '@forward "a";', '/meta.scss' => '@forward "sass:meta" show apply, load-css;', '/user.scss' => '@mixin apply($x) { user: $x; }', '/paint.scss' => '@mixin paint($x) { value: $x; }', '/combined.scss' => '@forward "ma"; @forward "mb"; @mixin same() { local: 1; }'],
            Style::EXPANDED,
            ModuleResolutionException::class,
            'Two forwarded modules both define a mixin named same.',
        ],
        'forward-conflicts-local-builtin-target-later-expanded' => [
            '@use "sass:meta"; @use "sass:map"; @use "combined"; .a { value: 1; }',
            ['/a.scss' => '$same: 1; @mixin same($x: 1) { first: $x; }', '/b.scss' => '$same: 1; @mixin same($x: 2) { second: $x; }', '/va.scss' => '$same: 1;', '/vb.scss' => '$same: 1;', '/ma.scss' => '@mixin same($x: 1) { first: $x; }', '/mb.scss' => '@mixin same($x: 2) { second: $x; }', '/left.scss' => '@forward "a";', '/right.scss' => '@forward "a";', '/meta.scss' => '@forward "sass:meta" show apply, load-css;', '/user.scss' => '@mixin apply($x) { user: $x; }', '/paint.scss' => '@mixin paint($x) { value: $x; }', '/combined.scss' => '@forward "meta"; @forward "user"; @mixin apply($x) { local: $x; }'],
            Style::EXPANDED,
            ModuleResolutionException::class,
            'Two forwarded modules both define a mixin named apply.',
        ],
        'forward-conflicts-mixin-after-first-variable-namespace-expanded' => [
            '@use "sass:meta"; @use "sass:map"; @use "combined" as c; .a { var: c.$same; @include c.same(); }',
            ['/a.scss' => '$same: 1; @mixin same($x: 1) { first: $x; }', '/b.scss' => '$same: 1; @mixin same($x: 2) { second: $x; }', '/va.scss' => '$same: 1;', '/vb.scss' => '$same: 1;', '/ma.scss' => '@mixin same($x: 1) { first: $x; }', '/mb.scss' => '@mixin same($x: 2) { second: $x; }', '/left.scss' => '@forward "a";', '/right.scss' => '@forward "a";', '/meta.scss' => '@forward "sass:meta" show apply, load-css;', '/user.scss' => '@mixin apply($x) { user: $x; }', '/paint.scss' => '@mixin paint($x) { value: $x; }', '/combined.scss' => '@forward "ma"; $same: 12;'],
            Style::EXPANDED,
            null,
            <<<'RESULT'
            .a {
              var: 12;
              first: 1;
            }
            RESULT,
        ],
        'forward-conflicts-distinct-namespaces-expanded' => [
            '@use "sass:meta"; @use "sass:map"; @use "combined" as c; .a { value: c.$same; @include c.same(7); fn: c.same(); }',
            ['/a.scss' => '$same: 1; @mixin same($x: 1) { first: $x; }', '/b.scss' => '$same: 1; @mixin same($x: 2) { second: $x; }', '/va.scss' => '$same: 1;', '/vb.scss' => '$same: 1;', '/ma.scss' => '@mixin same($x: 1) { first: $x; }', '/mb.scss' => '@mixin same($x: 2) { second: $x; }', '/left.scss' => '@forward "a";', '/right.scss' => '@forward "a";', '/meta.scss' => '@forward "sass:meta" show apply, load-css;', '/user.scss' => '@mixin apply($x) { user: $x; }', '/paint.scss' => '@mixin paint($x) { value: $x; }', '/combined.scss' => '@forward "va"; @forward "ma"; @forward "fn";', '/fn.scss' => '@function same() { @return 8; }'],
            Style::EXPANDED,
            null,
            <<<'RESULT'
            .a {
              value: 1;
              first: 7;
              fn: 8;
            }
            RESULT,
        ],
        'forward-conflicts-meta-user-unused-expanded' => [
            '@use "sass:meta"; @use "sass:map"; @use "combined"; .a { value: 1; }',
            ['/a.scss' => '$same: 1; @mixin same($x: 1) { first: $x; }', '/b.scss' => '$same: 1; @mixin same($x: 2) { second: $x; }', '/va.scss' => '$same: 1;', '/vb.scss' => '$same: 1;', '/ma.scss' => '@mixin same($x: 1) { first: $x; }', '/mb.scss' => '@mixin same($x: 2) { second: $x; }', '/left.scss' => '@forward "a";', '/right.scss' => '@forward "a";', '/meta.scss' => '@forward "sass:meta" show apply, load-css;', '/user.scss' => '@mixin apply($x) { user: $x; }', '/paint.scss' => '@mixin paint($x) { value: $x; }', '/combined.scss' => '@forward "meta"; @forward "user"; '],
            Style::EXPANDED,
            ModuleResolutionException::class,
            'Two forwarded modules both define a mixin named apply.',
        ],
        'forward-conflicts-meta-user-root-expanded' => [
            '@forward "meta"; @forward "user"; .a { value: 1; }',
            ['/a.scss' => '$same: 1; @mixin same($x: 1) { first: $x; }', '/b.scss' => '$same: 1; @mixin same($x: 2) { second: $x; }', '/va.scss' => '$same: 1;', '/vb.scss' => '$same: 1;', '/ma.scss' => '@mixin same($x: 1) { first: $x; }', '/mb.scss' => '@mixin same($x: 2) { second: $x; }', '/left.scss' => '@forward "a";', '/right.scss' => '@forward "a";', '/meta.scss' => '@forward "sass:meta" show apply, load-css;', '/user.scss' => '@mixin apply($x) { user: $x; }', '/paint.scss' => '@mixin paint($x) { value: $x; }'],
            Style::EXPANDED,
            ModuleResolutionException::class,
            'Two forwarded modules both define a mixin named apply.',
        ],
        'forward-conflicts-meta-user-shadow-expanded' => [
            '@use "sass:meta"; @use "sass:map"; @use "combined"; .a { value: 1; }',
            ['/a.scss' => '$same: 1; @mixin same($x: 1) { first: $x; }', '/b.scss' => '$same: 1; @mixin same($x: 2) { second: $x; }', '/va.scss' => '$same: 1;', '/vb.scss' => '$same: 1;', '/ma.scss' => '@mixin same($x: 1) { first: $x; }', '/mb.scss' => '@mixin same($x: 2) { second: $x; }', '/left.scss' => '@forward "a";', '/right.scss' => '@forward "a";', '/meta.scss' => '@forward "sass:meta" show apply, load-css;', '/user.scss' => '@mixin apply($x) { user: $x; }', '/paint.scss' => '@mixin paint($x) { value: $x; }', '/combined.scss' => '@mixin apply($x) { own: $x; } @forward "meta"; @forward "user"; '],
            Style::EXPANDED,
            CompilationSyntaxException::class,
            '@forward rules must be written before any other rules.',
        ],
        'forward-conflicts-user-meta-unused-expanded' => [
            '@use "sass:meta"; @use "sass:map"; @use "combined"; .a { value: 1; }',
            ['/a.scss' => '$same: 1; @mixin same($x: 1) { first: $x; }', '/b.scss' => '$same: 1; @mixin same($x: 2) { second: $x; }', '/va.scss' => '$same: 1;', '/vb.scss' => '$same: 1;', '/ma.scss' => '@mixin same($x: 1) { first: $x; }', '/mb.scss' => '@mixin same($x: 2) { second: $x; }', '/left.scss' => '@forward "a";', '/right.scss' => '@forward "a";', '/meta.scss' => '@forward "sass:meta" show apply, load-css;', '/user.scss' => '@mixin apply($x) { user: $x; }', '/paint.scss' => '@mixin paint($x) { value: $x; }', '/combined.scss' => '@forward "user"; @forward "meta"; '],
            Style::EXPANDED,
            ModuleResolutionException::class,
            'Two forwarded modules both define a mixin named apply.',
        ],
        'forward-conflicts-user-meta-root-expanded' => [
            '@forward "user"; @forward "meta"; .a { value: 1; }',
            ['/a.scss' => '$same: 1; @mixin same($x: 1) { first: $x; }', '/b.scss' => '$same: 1; @mixin same($x: 2) { second: $x; }', '/va.scss' => '$same: 1;', '/vb.scss' => '$same: 1;', '/ma.scss' => '@mixin same($x: 1) { first: $x; }', '/mb.scss' => '@mixin same($x: 2) { second: $x; }', '/left.scss' => '@forward "a";', '/right.scss' => '@forward "a";', '/meta.scss' => '@forward "sass:meta" show apply, load-css;', '/user.scss' => '@mixin apply($x) { user: $x; }', '/paint.scss' => '@mixin paint($x) { value: $x; }'],
            Style::EXPANDED,
            ModuleResolutionException::class,
            'Two forwarded modules both define a mixin named apply.',
        ],
        'forward-conflicts-user-meta-shadow-expanded' => [
            '@use "sass:meta"; @use "sass:map"; @use "combined"; .a { value: 1; }',
            ['/a.scss' => '$same: 1; @mixin same($x: 1) { first: $x; }', '/b.scss' => '$same: 1; @mixin same($x: 2) { second: $x; }', '/va.scss' => '$same: 1;', '/vb.scss' => '$same: 1;', '/ma.scss' => '@mixin same($x: 1) { first: $x; }', '/mb.scss' => '@mixin same($x: 2) { second: $x; }', '/left.scss' => '@forward "a";', '/right.scss' => '@forward "a";', '/meta.scss' => '@forward "sass:meta" show apply, load-css;', '/user.scss' => '@mixin apply($x) { user: $x; }', '/paint.scss' => '@mixin paint($x) { value: $x; }', '/combined.scss' => '@mixin apply($x) { own: $x; } @forward "user"; @forward "meta"; '],
            Style::EXPANDED,
            CompilationSyntaxException::class,
            '@forward rules must be written before any other rules.',
        ],
        'forward-conflicts-same-builtin-expanded' => [
            '@use "sass:meta"; @use "sass:map"; @use "combined" as c; @use "paint"; $p: meta.get-mixin("paint", $module: "paint"); .a { @include c.apply($p, 9); }',
            ['/a.scss' => '$same: 1; @mixin same($x: 1) { first: $x; }', '/b.scss' => '$same: 1; @mixin same($x: 2) { second: $x; }', '/va.scss' => '$same: 1;', '/vb.scss' => '$same: 1;', '/ma.scss' => '@mixin same($x: 1) { first: $x; }', '/mb.scss' => '@mixin same($x: 2) { second: $x; }', '/left.scss' => '@forward "a";', '/right.scss' => '@forward "a";', '/meta.scss' => '@forward "sass:meta" show apply, load-css;', '/user.scss' => '@mixin apply($x) { user: $x; }', '/paint.scss' => '@mixin paint($x) { value: $x; }', '/combined.scss' => '@forward "meta"; @forward "meta-again";', '/meta-again.scss' => '@forward "meta";'],
            Style::EXPANDED,
            null,
            <<<'RESULT'
            .a {
              value: 9;
            }
            RESULT,
        ],
        'forward-conflicts-builtin-suffix-collision-expanded' => [
            '@use "sass:meta"; @use "sass:map"; @use "combined"; .a { value: 1; }',
            ['/a.scss' => '$same: 1; @mixin same($x: 1) { first: $x; }', '/b.scss' => '$same: 1; @mixin same($x: 2) { second: $x; }', '/va.scss' => '$same: 1;', '/vb.scss' => '$same: 1;', '/ma.scss' => '@mixin same($x: 1) { first: $x; }', '/mb.scss' => '@mixin same($x: 2) { second: $x; }', '/left.scss' => '@forward "a";', '/right.scss' => '@forward "a";', '/meta.scss' => '@forward "sass:meta" show apply, load-css;', '/user.scss' => '@mixin apply($x) { user: $x; }', '/paint.scss' => '@mixin paint($x) { value: $x; }', '/combined.scss' => '@forward "sass:meta" show load-css; @forward "sass:meta" as load-* show load-css;'],
            Style::EXPANDED,
            ModuleResolutionException::class,
            'Two forwarded modules both define a mixin named load-css.',
        ],
        'forward-conflicts-normalized-variable-expanded' => [
            '@use "sass:meta"; @use "sass:map"; @use "combined"; .a { value: 1; }',
            ['/a.scss' => '$same: 1; @mixin same($x: 1) { first: $x; }', '/b.scss' => '$same: 1; @mixin same($x: 2) { second: $x; }', '/va.scss' => '$same: 1;', '/vb.scss' => '$same: 1;', '/ma.scss' => '@mixin same($x: 1) { first: $x; }', '/mb.scss' => '@mixin same($x: 2) { second: $x; }', '/left.scss' => '@forward "a";', '/right.scss' => '@forward "a";', '/meta.scss' => '@forward "sass:meta" show apply, load-css;', '/user.scss' => '@mixin apply($x) { user: $x; }', '/paint.scss' => '@mixin paint($x) { value: $x; }', '/combined.scss' => '@forward "under"; @forward "dash";', '/under.scss' => '$some_name: 1;', '/dash.scss' => '$some-name: 1;'],
            Style::EXPANDED,
            ModuleResolutionException::class,
            'Two forwarded modules both define a variable named $some-name.',
        ],
        'forward-conflicts-normalized-mixin-expanded' => [
            '@use "sass:meta"; @use "sass:map"; @use "combined"; .a { value: 1; }',
            ['/a.scss' => '$same: 1; @mixin same($x: 1) { first: $x; }', '/b.scss' => '$same: 1; @mixin same($x: 2) { second: $x; }', '/va.scss' => '$same: 1;', '/vb.scss' => '$same: 1;', '/ma.scss' => '@mixin same($x: 1) { first: $x; }', '/mb.scss' => '@mixin same($x: 2) { second: $x; }', '/left.scss' => '@forward "a";', '/right.scss' => '@forward "a";', '/meta.scss' => '@forward "sass:meta" show apply, load-css;', '/user.scss' => '@mixin apply($x) { user: $x; }', '/paint.scss' => '@mixin paint($x) { value: $x; }', '/combined.scss' => '@forward "under"; @forward "dash";', '/under.scss' => '@mixin some_name() { a: 1; }', '/dash.scss' => '@mixin some-name() { b: 1; }'],
            Style::EXPANDED,
            ModuleResolutionException::class,
            'Two forwarded modules both define a mixin named some-name.',
        ],
        'forward-conflicts-variable-prefix-show-expanded' => [
            '@use "sass:meta"; @use "sass:map"; @use "combined" as c; .a { a: c.$x-same; }',
            ['/a.scss' => '$same: 1; @mixin same($x: 1) { first: $x; }', '/b.scss' => '$same: 1; @mixin same($x: 2) { second: $x; }', '/va.scss' => '$same: 1;', '/vb.scss' => '$same: 1;', '/ma.scss' => '@mixin same($x: 1) { first: $x; }', '/mb.scss' => '@mixin same($x: 2) { second: $x; }', '/left.scss' => '@forward "a";', '/right.scss' => '@forward "a";', '/meta.scss' => '@forward "sass:meta" show apply, load-css;', '/user.scss' => '@mixin apply($x) { user: $x; }', '/paint.scss' => '@mixin paint($x) { value: $x; }', '/combined.scss' => '@forward "va" as x-* show $x-same; @forward "vb" as x-* hide $x-same;'],
            Style::EXPANDED,
            null,
            <<<'RESULT'
            .a {
              a: 1;
            }
            RESULT,
        ],
        'forward-conflicts-mixin-prefix-show-expanded' => [
            '@use "sass:meta"; @use "sass:map"; @use "combined" as c; .a { @include c.x-same(10); }',
            ['/a.scss' => '$same: 1; @mixin same($x: 1) { first: $x; }', '/b.scss' => '$same: 1; @mixin same($x: 2) { second: $x; }', '/va.scss' => '$same: 1;', '/vb.scss' => '$same: 1;', '/ma.scss' => '@mixin same($x: 1) { first: $x; }', '/mb.scss' => '@mixin same($x: 2) { second: $x; }', '/left.scss' => '@forward "a";', '/right.scss' => '@forward "a";', '/meta.scss' => '@forward "sass:meta" show apply, load-css;', '/user.scss' => '@mixin apply($x) { user: $x; }', '/paint.scss' => '@mixin paint($x) { value: $x; }', '/combined.scss' => '@forward "ma" as x-* show x-same; @forward "mb" as x-* hide x-same;'],
            Style::EXPANDED,
            null,
            <<<'RESULT'
            .a {
              first: 10;
            }
            RESULT,
        ],
        'forward-conflicts-same-names-filtered-separately-expanded' => [
            '@use "sass:meta"; @use "sass:map"; @use "combined" as c; .a { a: c.$same; @include c.same(11); }',
            ['/a.scss' => '$same: 1; @mixin same($x: 1) { first: $x; }', '/b.scss' => '$same: 1; @mixin same($x: 2) { second: $x; }', '/va.scss' => '$same: 1;', '/vb.scss' => '$same: 1;', '/ma.scss' => '@mixin same($x: 1) { first: $x; }', '/mb.scss' => '@mixin same($x: 2) { second: $x; }', '/left.scss' => '@forward "a";', '/right.scss' => '@forward "a";', '/meta.scss' => '@forward "sass:meta" show apply, load-css;', '/user.scss' => '@mixin apply($x) { user: $x; }', '/paint.scss' => '@mixin paint($x) { value: $x; }', '/combined.scss' => '@forward "a" show $same; @forward "b" show same;'],
            Style::EXPANDED,
            null,
            <<<'RESULT'
            .a {
              a: 1;
              second: 11;
            }
            RESULT,
        ],
        'forward-conflicts-private-not-conflicting-expanded' => [
            '@use "sass:meta"; @use "sass:map"; @use "combined" as c; .a { value: 1; }',
            ['/a.scss' => '$same: 1; @mixin same($x: 1) { first: $x; }', '/b.scss' => '$same: 1; @mixin same($x: 2) { second: $x; }', '/va.scss' => '$same: 1;', '/vb.scss' => '$same: 1;', '/ma.scss' => '@mixin same($x: 1) { first: $x; }', '/mb.scss' => '@mixin same($x: 2) { second: $x; }', '/left.scss' => '@forward "a";', '/right.scss' => '@forward "a";', '/meta.scss' => '@forward "sass:meta" show apply, load-css;', '/user.scss' => '@mixin apply($x) { user: $x; }', '/paint.scss' => '@mixin paint($x) { value: $x; }', '/combined.scss' => '@forward "private-a"; @forward "private-b";', '/private-a.scss' => '$_same: 1; @mixin _same() {}', '/private-b.scss' => '$_same: 2; @mixin _same() {}'],
            Style::EXPANDED,
            null,
            <<<'RESULT'
            .a {
              value: 1;
            }
            RESULT,
        ],
        'forward-conflicts-borrowed-not-reexported-expanded' => [
            '@use "sass:meta"; @use "sass:map"; @use "combined" as c; .a { value: c.$same; }',
            ['/a.scss' => '$same: 1; @mixin same($x: 1) { first: $x; }', '/b.scss' => '$same: 1; @mixin same($x: 2) { second: $x; }', '/va.scss' => '$same: 1;', '/vb.scss' => '$same: 1;', '/ma.scss' => '@mixin same($x: 1) { first: $x; }', '/mb.scss' => '@mixin same($x: 2) { second: $x; }', '/left.scss' => '@forward "a";', '/right.scss' => '@forward "a";', '/meta.scss' => '@forward "sass:meta" show apply, load-css;', '/user.scss' => '@mixin apply($x) { user: $x; }', '/paint.scss' => '@mixin paint($x) { value: $x; }', '/combined.scss' => '@forward "borrowed"; @forward "va";', '/borrowed.scss' => '@use "vb" as *;'],
            Style::EXPANDED,
            null,
            <<<'RESULT'
            .a {
              value: 1;
            }
            RESULT,
        ],
        'forward-conflicts-root-stays-lexically-hidden-expanded' => [
            '@forward "a"; .a { value: $same; }',
            ['/a.scss' => '$same: 1; @mixin same($x: 1) { first: $x; }', '/b.scss' => '$same: 1; @mixin same($x: 2) { second: $x; }', '/va.scss' => '$same: 1;', '/vb.scss' => '$same: 1;', '/ma.scss' => '@mixin same($x: 1) { first: $x; }', '/mb.scss' => '@mixin same($x: 2) { second: $x; }', '/left.scss' => '@forward "a";', '/right.scss' => '@forward "a";', '/meta.scss' => '@forward "sass:meta" show apply, load-css;', '/user.scss' => '@mixin apply($x) { user: $x; }', '/paint.scss' => '@mixin paint($x) { value: $x; }'],
            Style::EXPANDED,
            UndefinedSymbolException::class,
            'Undefined variable: $same',
        ],
        'forward-conflicts-legacy-conflict-expanded' => [
            '@use "sass:meta"; @use "sass:map"; @import "combined"; .a { value: 1; }',
            ['/a.scss' => '$same: 1; @mixin same($x: 1) { first: $x; }', '/b.scss' => '$same: 1; @mixin same($x: 2) { second: $x; }', '/va.scss' => '$same: 1;', '/vb.scss' => '$same: 1;', '/ma.scss' => '@mixin same($x: 1) { first: $x; }', '/mb.scss' => '@mixin same($x: 2) { second: $x; }', '/left.scss' => '@forward "a";', '/right.scss' => '@forward "a";', '/meta.scss' => '@forward "sass:meta" show apply, load-css;', '/user.scss' => '@mixin apply($x) { user: $x; }', '/paint.scss' => '@mixin paint($x) { value: $x; }', '/combined.scss' => '@forward "va"; @forward "vb";'],
            Style::EXPANDED,
            ModuleResolutionException::class,
            'Two forwarded modules both define a variable named $same.',
        ],
        'forward-conflicts-nested-legacy-config-none-expanded' => [
            'a { @import "config_wrapper"; @import "midstream"; }',
            ['/a.scss' => '$same: 1; @mixin same($x: 1) { first: $x; }', '/b.scss' => '$same: 1; @mixin same($x: 2) { second: $x; }', '/va.scss' => '$same: 1;', '/vb.scss' => '$same: 1;', '/ma.scss' => '@mixin same($x: 1) { first: $x; }', '/mb.scss' => '@mixin same($x: 2) { second: $x; }', '/left.scss' => '@forward "a";', '/right.scss' => '@forward "a";', '/meta.scss' => '@forward "sass:meta" show apply, load-css;', '/user.scss' => '@mixin apply($x) { user: $x; }', '/paint.scss' => '@mixin paint($x) { value: $x; }', '/config_wrapper.scss' => '@forward "config";', '/config.scss' => '$a: configured;', '/midstream.scss' => '@forward "upstream";', '/upstream.scss' => '$a: original !default; b { c: $a; }'],
            Style::EXPANDED,
            null,
            <<<'RESULT'
            a b {
              c: configured;
            }
            RESULT,
        ],
        'forward-conflicts-nested-legacy-config-global-expanded' => [
            '$a: shadowed; a { @import "config_wrapper"; @import "midstream"; }',
            ['/a.scss' => '$same: 1; @mixin same($x: 1) { first: $x; }', '/b.scss' => '$same: 1; @mixin same($x: 2) { second: $x; }', '/va.scss' => '$same: 1;', '/vb.scss' => '$same: 1;', '/ma.scss' => '@mixin same($x: 1) { first: $x; }', '/mb.scss' => '@mixin same($x: 2) { second: $x; }', '/left.scss' => '@forward "a";', '/right.scss' => '@forward "a";', '/meta.scss' => '@forward "sass:meta" show apply, load-css;', '/user.scss' => '@mixin apply($x) { user: $x; }', '/paint.scss' => '@mixin paint($x) { value: $x; }', '/config_wrapper.scss' => '@forward "config";', '/config.scss' => '$a: configured;', '/midstream.scss' => '@forward "upstream";', '/upstream.scss' => '$a: original !default; b { c: $a; }'],
            Style::EXPANDED,
            null,
            <<<'RESULT'
            a b {
              c: configured;
            }
            RESULT,
        ],
        'forward-conflicts-nested-legacy-config-local-expanded' => [
            'a { $a: shadowed; @import "config_wrapper"; @import "midstream"; }',
            ['/a.scss' => '$same: 1; @mixin same($x: 1) { first: $x; }', '/b.scss' => '$same: 1; @mixin same($x: 2) { second: $x; }', '/va.scss' => '$same: 1;', '/vb.scss' => '$same: 1;', '/ma.scss' => '@mixin same($x: 1) { first: $x; }', '/mb.scss' => '@mixin same($x: 2) { second: $x; }', '/left.scss' => '@forward "a";', '/right.scss' => '@forward "a";', '/meta.scss' => '@forward "sass:meta" show apply, load-css;', '/user.scss' => '@mixin apply($x) { user: $x; }', '/paint.scss' => '@mixin paint($x) { value: $x; }', '/config_wrapper.scss' => '@forward "config";', '/config.scss' => '$a: configured;', '/midstream.scss' => '@forward "upstream";', '/upstream.scss' => '$a: original !default; b { c: $a; }'],
            Style::EXPANDED,
            null,
            <<<'RESULT'
            a b {
              c: configured;
            }
            RESULT,
        ],
        'forward-conflicts-nested-same-file-conflict-expanded' => [
            '@use "sass:meta"; @use "sass:map"; a { @import "combined"; }',
            ['/a.scss' => '$same: 1; @mixin same($x: 1) { first: $x; }', '/b.scss' => '$same: 1; @mixin same($x: 2) { second: $x; }', '/va.scss' => '$same: 1;', '/vb.scss' => '$same: 1;', '/ma.scss' => '@mixin same($x: 1) { first: $x; }', '/mb.scss' => '@mixin same($x: 2) { second: $x; }', '/left.scss' => '@forward "a";', '/right.scss' => '@forward "a";', '/meta.scss' => '@forward "sass:meta" show apply, load-css;', '/user.scss' => '@mixin apply($x) { user: $x; }', '/paint.scss' => '@mixin paint($x) { value: $x; }', '/combined.scss' => '@forward "va"; @forward "vb";'],
            Style::EXPANDED,
            ModuleResolutionException::class,
            'Two forwarded modules both define a variable named $same.',
        ],
        'forward-conflicts-nested-context-restored-expanded' => [
            '@use "sass:meta"; @use "sass:map"; a { @import "combined"; }',
            ['/a.scss' => '$same: 1; @mixin same($x: 1) { first: $x; }', '/b.scss' => '$same: 1; @mixin same($x: 2) { second: $x; }', '/va.scss' => '$same: 1;', '/vb.scss' => '$same: 1;', '/ma.scss' => '@mixin same($x: 1) { first: $x; }', '/mb.scss' => '@mixin same($x: 2) { second: $x; }', '/left.scss' => '@forward "a";', '/right.scss' => '@forward "a";', '/meta.scss' => '@forward "sass:meta" show apply, load-css;', '/user.scss' => '@mixin apply($x) { user: $x; }', '/paint.scss' => '@mixin paint($x) { value: $x; }', '/combined.scss' => '@forward "va"; @import "inner"; @forward "vb";', '/inner.scss' => '@forward "va";'],
            Style::EXPANDED,
            CompilationSyntaxException::class,
            '@forward rules must be written before any other rules.',
        ],
        'forward-conflicts-nested-functions-replace-expanded' => [
            '@use "sass:meta"; @use "sass:map"; a { @import "first"; @import "second"; value: same(); }',
            ['/a.scss' => '$same: 1; @mixin same($x: 1) { first: $x; }', '/b.scss' => '$same: 1; @mixin same($x: 2) { second: $x; }', '/va.scss' => '$same: 1;', '/vb.scss' => '$same: 1;', '/ma.scss' => '@mixin same($x: 1) { first: $x; }', '/mb.scss' => '@mixin same($x: 2) { second: $x; }', '/left.scss' => '@forward "a";', '/right.scss' => '@forward "a";', '/meta.scss' => '@forward "sass:meta" show apply, load-css;', '/user.scss' => '@mixin apply($x) { user: $x; }', '/paint.scss' => '@mixin paint($x) { value: $x; }', '/first.scss' => '@forward "fa";', '/second.scss' => '@forward "fb";', '/fa.scss' => '@function same() { @return 1; }', '/fb.scss' => '@function same() { @return 2; }'],
            Style::EXPANDED,
            null,
            <<<'RESULT'
            a {
              value: 2;
            }
            RESULT,
        ],
        'forward-conflicts-nested-mixins-replace-expanded' => [
            '@use "sass:meta"; @use "sass:map"; a { @import "first"; @import "second"; @include same(); }',
            ['/a.scss' => '$same: 1; @mixin same($x: 1) { first: $x; }', '/b.scss' => '$same: 1; @mixin same($x: 2) { second: $x; }', '/va.scss' => '$same: 1;', '/vb.scss' => '$same: 1;', '/ma.scss' => '@mixin same($x: 1) { first: $x; }', '/mb.scss' => '@mixin same($x: 2) { second: $x; }', '/left.scss' => '@forward "a";', '/right.scss' => '@forward "a";', '/meta.scss' => '@forward "sass:meta" show apply, load-css;', '/user.scss' => '@mixin apply($x) { user: $x; }', '/paint.scss' => '@mixin paint($x) { value: $x; }', '/first.scss' => '@forward "ma";', '/second.scss' => '@forward "mb";'],
            Style::EXPANDED,
            null,
            <<<'RESULT'
            a {
              second: 2;
            }
            RESULT,
        ],
        'forward-conflicts-nested-module-context-expanded' => [
            '@use "sass:meta"; @use "sass:map"; a { @import "combined"; value: $same; }',
            ['/a.scss' => '$same: 1; @mixin same($x: 1) { first: $x; }', '/b.scss' => '$same: 1; @mixin same($x: 2) { second: $x; }', '/va.scss' => '$same: 1;', '/vb.scss' => '$same: 1;', '/ma.scss' => '@mixin same($x: 1) { first: $x; }', '/mb.scss' => '@mixin same($x: 2) { second: $x; }', '/left.scss' => '@forward "a";', '/right.scss' => '@forward "a";', '/meta.scss' => '@forward "sass:meta" show apply, load-css;', '/user.scss' => '@mixin apply($x) { user: $x; }', '/paint.scss' => '@mixin paint($x) { value: $x; }', '/combined.scss' => '@forward "va"; @forward "bridge" hide $same;', '/bridge.scss' => '@forward "vb";'],
            Style::EXPANDED,
            null,
            <<<'RESULT'
            a {
              value: 1;
            }
            RESULT,
        ],
        'forward-conflicts-variable-va-vb-root-unused-compressed' => [
            '@forward "va"; @forward "vb"; .a { value: 1; }',
            ['/a.scss' => '$same: 1; @mixin same($x: 1) { first: $x; }', '/b.scss' => '$same: 1; @mixin same($x: 2) { second: $x; }', '/va.scss' => '$same: 1;', '/vb.scss' => '$same: 1;', '/ma.scss' => '@mixin same($x: 1) { first: $x; }', '/mb.scss' => '@mixin same($x: 2) { second: $x; }', '/left.scss' => '@forward "a";', '/right.scss' => '@forward "a";', '/meta.scss' => '@forward "sass:meta" show apply, load-css;', '/user.scss' => '@mixin apply($x) { user: $x; }', '/paint.scss' => '@mixin paint($x) { value: $x; }'],
            Style::COMPRESSED,
            ModuleResolutionException::class,
            'Two forwarded modules both define a variable named $same.',
        ],
        'forward-conflicts-variable-va-vb-module-unused-compressed' => [
            '@use "sass:meta"; @use "sass:map"; @use "combined"; .a { value: 1; }',
            ['/a.scss' => '$same: 1; @mixin same($x: 1) { first: $x; }', '/b.scss' => '$same: 1; @mixin same($x: 2) { second: $x; }', '/va.scss' => '$same: 1;', '/vb.scss' => '$same: 1;', '/ma.scss' => '@mixin same($x: 1) { first: $x; }', '/mb.scss' => '@mixin same($x: 2) { second: $x; }', '/left.scss' => '@forward "a";', '/right.scss' => '@forward "a";', '/meta.scss' => '@forward "sass:meta" show apply, load-css;', '/user.scss' => '@mixin apply($x) { user: $x; }', '/paint.scss' => '@mixin paint($x) { value: $x; }', '/combined.scss' => '@forward "va"; @forward "vb"; '],
            Style::COMPRESSED,
            ModuleResolutionException::class,
            'Two forwarded modules both define a variable named $same.',
        ],
        'forward-conflicts-variable-va-vb-target-shadow-compressed' => [
            '@use "sass:meta"; @use "sass:map"; @use "combined"; .a { value: 1; }',
            ['/a.scss' => '$same: 1; @mixin same($x: 1) { first: $x; }', '/b.scss' => '$same: 1; @mixin same($x: 2) { second: $x; }', '/va.scss' => '$same: 1;', '/vb.scss' => '$same: 1;', '/ma.scss' => '@mixin same($x: 1) { first: $x; }', '/mb.scss' => '@mixin same($x: 2) { second: $x; }', '/left.scss' => '@forward "a";', '/right.scss' => '@forward "a";', '/meta.scss' => '@forward "sass:meta" show apply, load-css;', '/user.scss' => '@mixin apply($x) { user: $x; }', '/paint.scss' => '@mixin paint($x) { value: $x; }', '/combined.scss' => '$same: 3; @forward "va"; @forward "vb"; '],
            Style::COMPRESSED,
            ModuleResolutionException::class,
            'Two forwarded modules both define a variable named $same.',
        ],
        'forward-conflicts-variable-va-vb-prefix-compressed' => [
            '@use "sass:meta"; @use "sass:map"; @use "combined"; .a { value: 1; }',
            ['/a.scss' => '$same: 1; @mixin same($x: 1) { first: $x; }', '/b.scss' => '$same: 1; @mixin same($x: 2) { second: $x; }', '/va.scss' => '$same: 1;', '/vb.scss' => '$same: 1;', '/ma.scss' => '@mixin same($x: 1) { first: $x; }', '/mb.scss' => '@mixin same($x: 2) { second: $x; }', '/left.scss' => '@forward "a";', '/right.scss' => '@forward "a";', '/meta.scss' => '@forward "sass:meta" show apply, load-css;', '/user.scss' => '@mixin apply($x) { user: $x; }', '/paint.scss' => '@mixin paint($x) { value: $x; }', '/combined.scss' => '@forward "va" as x-*; @forward "vb" as x-*; '],
            Style::COMPRESSED,
            ModuleResolutionException::class,
            'Two forwarded modules both define a variable named $x-same.',
        ],
        'forward-conflicts-variable-va-vb-show-compressed' => [
            '@use "sass:meta"; @use "sass:map"; @use "combined"; .a { value: 1; }',
            ['/a.scss' => '$same: 1; @mixin same($x: 1) { first: $x; }', '/b.scss' => '$same: 1; @mixin same($x: 2) { second: $x; }', '/va.scss' => '$same: 1;', '/vb.scss' => '$same: 1;', '/ma.scss' => '@mixin same($x: 1) { first: $x; }', '/mb.scss' => '@mixin same($x: 2) { second: $x; }', '/left.scss' => '@forward "a";', '/right.scss' => '@forward "a";', '/meta.scss' => '@forward "sass:meta" show apply, load-css;', '/user.scss' => '@mixin apply($x) { user: $x; }', '/paint.scss' => '@mixin paint($x) { value: $x; }', '/combined.scss' => '@forward "va" show $same; @forward "vb" show $same; '],
            Style::COMPRESSED,
            ModuleResolutionException::class,
            'Two forwarded modules both define a variable named $same.',
        ],
        'forward-conflicts-variable-va-vb-hide-compressed' => [
            '@use "sass:meta"; @use "sass:map"; @use "combined"; .a { value: 1; }',
            ['/a.scss' => '$same: 1; @mixin same($x: 1) { first: $x; }', '/b.scss' => '$same: 1; @mixin same($x: 2) { second: $x; }', '/va.scss' => '$same: 1;', '/vb.scss' => '$same: 1;', '/ma.scss' => '@mixin same($x: 1) { first: $x; }', '/mb.scss' => '@mixin same($x: 2) { second: $x; }', '/left.scss' => '@forward "a";', '/right.scss' => '@forward "a";', '/meta.scss' => '@forward "sass:meta" show apply, load-css;', '/user.scss' => '@mixin apply($x) { user: $x; }', '/paint.scss' => '@mixin paint($x) { value: $x; }', '/combined.scss' => '@forward "va"; @forward "vb" hide $same;'],
            Style::COMPRESSED,
            null,
            '.a{value:1}',
        ],
        'forward-conflicts-variable-vb-va-root-unused-compressed' => [
            '@forward "vb"; @forward "va"; .a { value: 1; }',
            ['/a.scss' => '$same: 1; @mixin same($x: 1) { first: $x; }', '/b.scss' => '$same: 1; @mixin same($x: 2) { second: $x; }', '/va.scss' => '$same: 1;', '/vb.scss' => '$same: 1;', '/ma.scss' => '@mixin same($x: 1) { first: $x; }', '/mb.scss' => '@mixin same($x: 2) { second: $x; }', '/left.scss' => '@forward "a";', '/right.scss' => '@forward "a";', '/meta.scss' => '@forward "sass:meta" show apply, load-css;', '/user.scss' => '@mixin apply($x) { user: $x; }', '/paint.scss' => '@mixin paint($x) { value: $x; }'],
            Style::COMPRESSED,
            ModuleResolutionException::class,
            'Two forwarded modules both define a variable named $same.',
        ],
        'forward-conflicts-variable-vb-va-module-unused-compressed' => [
            '@use "sass:meta"; @use "sass:map"; @use "combined"; .a { value: 1; }',
            ['/a.scss' => '$same: 1; @mixin same($x: 1) { first: $x; }', '/b.scss' => '$same: 1; @mixin same($x: 2) { second: $x; }', '/va.scss' => '$same: 1;', '/vb.scss' => '$same: 1;', '/ma.scss' => '@mixin same($x: 1) { first: $x; }', '/mb.scss' => '@mixin same($x: 2) { second: $x; }', '/left.scss' => '@forward "a";', '/right.scss' => '@forward "a";', '/meta.scss' => '@forward "sass:meta" show apply, load-css;', '/user.scss' => '@mixin apply($x) { user: $x; }', '/paint.scss' => '@mixin paint($x) { value: $x; }', '/combined.scss' => '@forward "vb"; @forward "va"; '],
            Style::COMPRESSED,
            ModuleResolutionException::class,
            'Two forwarded modules both define a variable named $same.',
        ],
        'forward-conflicts-variable-vb-va-target-shadow-compressed' => [
            '@use "sass:meta"; @use "sass:map"; @use "combined"; .a { value: 1; }',
            ['/a.scss' => '$same: 1; @mixin same($x: 1) { first: $x; }', '/b.scss' => '$same: 1; @mixin same($x: 2) { second: $x; }', '/va.scss' => '$same: 1;', '/vb.scss' => '$same: 1;', '/ma.scss' => '@mixin same($x: 1) { first: $x; }', '/mb.scss' => '@mixin same($x: 2) { second: $x; }', '/left.scss' => '@forward "a";', '/right.scss' => '@forward "a";', '/meta.scss' => '@forward "sass:meta" show apply, load-css;', '/user.scss' => '@mixin apply($x) { user: $x; }', '/paint.scss' => '@mixin paint($x) { value: $x; }', '/combined.scss' => '$same: 3; @forward "vb"; @forward "va"; '],
            Style::COMPRESSED,
            ModuleResolutionException::class,
            'Two forwarded modules both define a variable named $same.',
        ],
        'forward-conflicts-variable-vb-va-prefix-compressed' => [
            '@use "sass:meta"; @use "sass:map"; @use "combined"; .a { value: 1; }',
            ['/a.scss' => '$same: 1; @mixin same($x: 1) { first: $x; }', '/b.scss' => '$same: 1; @mixin same($x: 2) { second: $x; }', '/va.scss' => '$same: 1;', '/vb.scss' => '$same: 1;', '/ma.scss' => '@mixin same($x: 1) { first: $x; }', '/mb.scss' => '@mixin same($x: 2) { second: $x; }', '/left.scss' => '@forward "a";', '/right.scss' => '@forward "a";', '/meta.scss' => '@forward "sass:meta" show apply, load-css;', '/user.scss' => '@mixin apply($x) { user: $x; }', '/paint.scss' => '@mixin paint($x) { value: $x; }', '/combined.scss' => '@forward "vb" as x-*; @forward "va" as x-*; '],
            Style::COMPRESSED,
            ModuleResolutionException::class,
            'Two forwarded modules both define a variable named $x-same.',
        ],
        'forward-conflicts-variable-vb-va-show-compressed' => [
            '@use "sass:meta"; @use "sass:map"; @use "combined"; .a { value: 1; }',
            ['/a.scss' => '$same: 1; @mixin same($x: 1) { first: $x; }', '/b.scss' => '$same: 1; @mixin same($x: 2) { second: $x; }', '/va.scss' => '$same: 1;', '/vb.scss' => '$same: 1;', '/ma.scss' => '@mixin same($x: 1) { first: $x; }', '/mb.scss' => '@mixin same($x: 2) { second: $x; }', '/left.scss' => '@forward "a";', '/right.scss' => '@forward "a";', '/meta.scss' => '@forward "sass:meta" show apply, load-css;', '/user.scss' => '@mixin apply($x) { user: $x; }', '/paint.scss' => '@mixin paint($x) { value: $x; }', '/combined.scss' => '@forward "vb" show $same; @forward "va" show $same; '],
            Style::COMPRESSED,
            ModuleResolutionException::class,
            'Two forwarded modules both define a variable named $same.',
        ],
        'forward-conflicts-variable-vb-va-hide-compressed' => [
            '@use "sass:meta"; @use "sass:map"; @use "combined"; .a { value: 1; }',
            ['/a.scss' => '$same: 1; @mixin same($x: 1) { first: $x; }', '/b.scss' => '$same: 1; @mixin same($x: 2) { second: $x; }', '/va.scss' => '$same: 1;', '/vb.scss' => '$same: 1;', '/ma.scss' => '@mixin same($x: 1) { first: $x; }', '/mb.scss' => '@mixin same($x: 2) { second: $x; }', '/left.scss' => '@forward "a";', '/right.scss' => '@forward "a";', '/meta.scss' => '@forward "sass:meta" show apply, load-css;', '/user.scss' => '@mixin apply($x) { user: $x; }', '/paint.scss' => '@mixin paint($x) { value: $x; }', '/combined.scss' => '@forward "vb"; @forward "va" hide $same;'],
            Style::COMPRESSED,
            null,
            '.a{value:1}',
        ],
        'forward-conflicts-mixin-ma-mb-root-unused-compressed' => [
            '@forward "ma"; @forward "mb"; .a { value: 1; }',
            ['/a.scss' => '$same: 1; @mixin same($x: 1) { first: $x; }', '/b.scss' => '$same: 1; @mixin same($x: 2) { second: $x; }', '/va.scss' => '$same: 1;', '/vb.scss' => '$same: 1;', '/ma.scss' => '@mixin same($x: 1) { first: $x; }', '/mb.scss' => '@mixin same($x: 2) { second: $x; }', '/left.scss' => '@forward "a";', '/right.scss' => '@forward "a";', '/meta.scss' => '@forward "sass:meta" show apply, load-css;', '/user.scss' => '@mixin apply($x) { user: $x; }', '/paint.scss' => '@mixin paint($x) { value: $x; }'],
            Style::COMPRESSED,
            ModuleResolutionException::class,
            'Two forwarded modules both define a mixin named same.',
        ],
        'forward-conflicts-mixin-ma-mb-module-unused-compressed' => [
            '@use "sass:meta"; @use "sass:map"; @use "combined"; .a { value: 1; }',
            ['/a.scss' => '$same: 1; @mixin same($x: 1) { first: $x; }', '/b.scss' => '$same: 1; @mixin same($x: 2) { second: $x; }', '/va.scss' => '$same: 1;', '/vb.scss' => '$same: 1;', '/ma.scss' => '@mixin same($x: 1) { first: $x; }', '/mb.scss' => '@mixin same($x: 2) { second: $x; }', '/left.scss' => '@forward "a";', '/right.scss' => '@forward "a";', '/meta.scss' => '@forward "sass:meta" show apply, load-css;', '/user.scss' => '@mixin apply($x) { user: $x; }', '/paint.scss' => '@mixin paint($x) { value: $x; }', '/combined.scss' => '@forward "ma"; @forward "mb"; '],
            Style::COMPRESSED,
            ModuleResolutionException::class,
            'Two forwarded modules both define a mixin named same.',
        ],
        'forward-conflicts-mixin-ma-mb-target-shadow-compressed' => [
            '@use "sass:meta"; @use "sass:map"; @use "combined"; .a { value: 1; }',
            ['/a.scss' => '$same: 1; @mixin same($x: 1) { first: $x; }', '/b.scss' => '$same: 1; @mixin same($x: 2) { second: $x; }', '/va.scss' => '$same: 1;', '/vb.scss' => '$same: 1;', '/ma.scss' => '@mixin same($x: 1) { first: $x; }', '/mb.scss' => '@mixin same($x: 2) { second: $x; }', '/left.scss' => '@forward "a";', '/right.scss' => '@forward "a";', '/meta.scss' => '@forward "sass:meta" show apply, load-css;', '/user.scss' => '@mixin apply($x) { user: $x; }', '/paint.scss' => '@mixin paint($x) { value: $x; }', '/combined.scss' => '@mixin same() { owned: 3; } @forward "ma"; @forward "mb"; '],
            Style::COMPRESSED,
            CompilationSyntaxException::class,
            '@forward rules must be written before any other rules.',
        ],
        'forward-conflicts-mixin-ma-mb-prefix-compressed' => [
            '@use "sass:meta"; @use "sass:map"; @use "combined"; .a { value: 1; }',
            ['/a.scss' => '$same: 1; @mixin same($x: 1) { first: $x; }', '/b.scss' => '$same: 1; @mixin same($x: 2) { second: $x; }', '/va.scss' => '$same: 1;', '/vb.scss' => '$same: 1;', '/ma.scss' => '@mixin same($x: 1) { first: $x; }', '/mb.scss' => '@mixin same($x: 2) { second: $x; }', '/left.scss' => '@forward "a";', '/right.scss' => '@forward "a";', '/meta.scss' => '@forward "sass:meta" show apply, load-css;', '/user.scss' => '@mixin apply($x) { user: $x; }', '/paint.scss' => '@mixin paint($x) { value: $x; }', '/combined.scss' => '@forward "ma" as x-*; @forward "mb" as x-*; '],
            Style::COMPRESSED,
            ModuleResolutionException::class,
            'Two forwarded modules both define a mixin named x-same.',
        ],
        'forward-conflicts-mixin-ma-mb-show-compressed' => [
            '@use "sass:meta"; @use "sass:map"; @use "combined"; .a { value: 1; }',
            ['/a.scss' => '$same: 1; @mixin same($x: 1) { first: $x; }', '/b.scss' => '$same: 1; @mixin same($x: 2) { second: $x; }', '/va.scss' => '$same: 1;', '/vb.scss' => '$same: 1;', '/ma.scss' => '@mixin same($x: 1) { first: $x; }', '/mb.scss' => '@mixin same($x: 2) { second: $x; }', '/left.scss' => '@forward "a";', '/right.scss' => '@forward "a";', '/meta.scss' => '@forward "sass:meta" show apply, load-css;', '/user.scss' => '@mixin apply($x) { user: $x; }', '/paint.scss' => '@mixin paint($x) { value: $x; }', '/combined.scss' => '@forward "ma" show same; @forward "mb" show same; '],
            Style::COMPRESSED,
            ModuleResolutionException::class,
            'Two forwarded modules both define a mixin named same.',
        ],
        'forward-conflicts-mixin-ma-mb-hide-compressed' => [
            '@use "sass:meta"; @use "sass:map"; @use "combined"; .a { value: 1; }',
            ['/a.scss' => '$same: 1; @mixin same($x: 1) { first: $x; }', '/b.scss' => '$same: 1; @mixin same($x: 2) { second: $x; }', '/va.scss' => '$same: 1;', '/vb.scss' => '$same: 1;', '/ma.scss' => '@mixin same($x: 1) { first: $x; }', '/mb.scss' => '@mixin same($x: 2) { second: $x; }', '/left.scss' => '@forward "a";', '/right.scss' => '@forward "a";', '/meta.scss' => '@forward "sass:meta" show apply, load-css;', '/user.scss' => '@mixin apply($x) { user: $x; }', '/paint.scss' => '@mixin paint($x) { value: $x; }', '/combined.scss' => '@forward "ma"; @forward "mb" hide same;'],
            Style::COMPRESSED,
            null,
            '.a{value:1}',
        ],
        'forward-conflicts-mixin-mb-ma-root-unused-compressed' => [
            '@forward "mb"; @forward "ma"; .a { value: 1; }',
            ['/a.scss' => '$same: 1; @mixin same($x: 1) { first: $x; }', '/b.scss' => '$same: 1; @mixin same($x: 2) { second: $x; }', '/va.scss' => '$same: 1;', '/vb.scss' => '$same: 1;', '/ma.scss' => '@mixin same($x: 1) { first: $x; }', '/mb.scss' => '@mixin same($x: 2) { second: $x; }', '/left.scss' => '@forward "a";', '/right.scss' => '@forward "a";', '/meta.scss' => '@forward "sass:meta" show apply, load-css;', '/user.scss' => '@mixin apply($x) { user: $x; }', '/paint.scss' => '@mixin paint($x) { value: $x; }'],
            Style::COMPRESSED,
            ModuleResolutionException::class,
            'Two forwarded modules both define a mixin named same.',
        ],
        'forward-conflicts-mixin-mb-ma-module-unused-compressed' => [
            '@use "sass:meta"; @use "sass:map"; @use "combined"; .a { value: 1; }',
            ['/a.scss' => '$same: 1; @mixin same($x: 1) { first: $x; }', '/b.scss' => '$same: 1; @mixin same($x: 2) { second: $x; }', '/va.scss' => '$same: 1;', '/vb.scss' => '$same: 1;', '/ma.scss' => '@mixin same($x: 1) { first: $x; }', '/mb.scss' => '@mixin same($x: 2) { second: $x; }', '/left.scss' => '@forward "a";', '/right.scss' => '@forward "a";', '/meta.scss' => '@forward "sass:meta" show apply, load-css;', '/user.scss' => '@mixin apply($x) { user: $x; }', '/paint.scss' => '@mixin paint($x) { value: $x; }', '/combined.scss' => '@forward "mb"; @forward "ma"; '],
            Style::COMPRESSED,
            ModuleResolutionException::class,
            'Two forwarded modules both define a mixin named same.',
        ],
        'forward-conflicts-mixin-mb-ma-target-shadow-compressed' => [
            '@use "sass:meta"; @use "sass:map"; @use "combined"; .a { value: 1; }',
            ['/a.scss' => '$same: 1; @mixin same($x: 1) { first: $x; }', '/b.scss' => '$same: 1; @mixin same($x: 2) { second: $x; }', '/va.scss' => '$same: 1;', '/vb.scss' => '$same: 1;', '/ma.scss' => '@mixin same($x: 1) { first: $x; }', '/mb.scss' => '@mixin same($x: 2) { second: $x; }', '/left.scss' => '@forward "a";', '/right.scss' => '@forward "a";', '/meta.scss' => '@forward "sass:meta" show apply, load-css;', '/user.scss' => '@mixin apply($x) { user: $x; }', '/paint.scss' => '@mixin paint($x) { value: $x; }', '/combined.scss' => '@mixin same() { owned: 3; } @forward "mb"; @forward "ma"; '],
            Style::COMPRESSED,
            CompilationSyntaxException::class,
            '@forward rules must be written before any other rules.',
        ],
        'forward-conflicts-mixin-mb-ma-prefix-compressed' => [
            '@use "sass:meta"; @use "sass:map"; @use "combined"; .a { value: 1; }',
            ['/a.scss' => '$same: 1; @mixin same($x: 1) { first: $x; }', '/b.scss' => '$same: 1; @mixin same($x: 2) { second: $x; }', '/va.scss' => '$same: 1;', '/vb.scss' => '$same: 1;', '/ma.scss' => '@mixin same($x: 1) { first: $x; }', '/mb.scss' => '@mixin same($x: 2) { second: $x; }', '/left.scss' => '@forward "a";', '/right.scss' => '@forward "a";', '/meta.scss' => '@forward "sass:meta" show apply, load-css;', '/user.scss' => '@mixin apply($x) { user: $x; }', '/paint.scss' => '@mixin paint($x) { value: $x; }', '/combined.scss' => '@forward "mb" as x-*; @forward "ma" as x-*; '],
            Style::COMPRESSED,
            ModuleResolutionException::class,
            'Two forwarded modules both define a mixin named x-same.',
        ],
        'forward-conflicts-mixin-mb-ma-show-compressed' => [
            '@use "sass:meta"; @use "sass:map"; @use "combined"; .a { value: 1; }',
            ['/a.scss' => '$same: 1; @mixin same($x: 1) { first: $x; }', '/b.scss' => '$same: 1; @mixin same($x: 2) { second: $x; }', '/va.scss' => '$same: 1;', '/vb.scss' => '$same: 1;', '/ma.scss' => '@mixin same($x: 1) { first: $x; }', '/mb.scss' => '@mixin same($x: 2) { second: $x; }', '/left.scss' => '@forward "a";', '/right.scss' => '@forward "a";', '/meta.scss' => '@forward "sass:meta" show apply, load-css;', '/user.scss' => '@mixin apply($x) { user: $x; }', '/paint.scss' => '@mixin paint($x) { value: $x; }', '/combined.scss' => '@forward "mb" show same; @forward "ma" show same; '],
            Style::COMPRESSED,
            ModuleResolutionException::class,
            'Two forwarded modules both define a mixin named same.',
        ],
        'forward-conflicts-mixin-mb-ma-hide-compressed' => [
            '@use "sass:meta"; @use "sass:map"; @use "combined"; .a { value: 1; }',
            ['/a.scss' => '$same: 1; @mixin same($x: 1) { first: $x; }', '/b.scss' => '$same: 1; @mixin same($x: 2) { second: $x; }', '/va.scss' => '$same: 1;', '/vb.scss' => '$same: 1;', '/ma.scss' => '@mixin same($x: 1) { first: $x; }', '/mb.scss' => '@mixin same($x: 2) { second: $x; }', '/left.scss' => '@forward "a";', '/right.scss' => '@forward "a";', '/meta.scss' => '@forward "sass:meta" show apply, load-css;', '/user.scss' => '@mixin apply($x) { user: $x; }', '/paint.scss' => '@mixin paint($x) { value: $x; }', '/combined.scss' => '@forward "mb"; @forward "ma" hide same;'],
            Style::COMPRESSED,
            null,
            '.a{value:1}',
        ],
        'forward-conflicts-same-origins-compressed' => [
            '@use "sass:meta"; @use "sass:map"; @use "combined" as c; .a { value: c.$same; @include c.same(4); }',
            ['/a.scss' => '$same: 1; @mixin same($x: 1) { first: $x; }', '/b.scss' => '$same: 1; @mixin same($x: 2) { second: $x; }', '/va.scss' => '$same: 1;', '/vb.scss' => '$same: 1;', '/ma.scss' => '@mixin same($x: 1) { first: $x; }', '/mb.scss' => '@mixin same($x: 2) { second: $x; }', '/left.scss' => '@forward "a";', '/right.scss' => '@forward "a";', '/meta.scss' => '@forward "sass:meta" show apply, load-css;', '/user.scss' => '@mixin apply($x) { user: $x; }', '/paint.scss' => '@mixin paint($x) { value: $x; }', '/combined.scss' => '@forward "left"; @forward "right";'],
            Style::COMPRESSED,
            null,
            '.a{value:1;first:4}',
        ],
        'forward-conflicts-same-variable-reassigned-compressed' => [
            '@use "sass:meta"; @use "sass:map"; @use "combined" as c; .a { value: c.$same; }',
            ['/a.scss' => '$same: 1; @mixin same($x: 1) { first: $x; }', '/b.scss' => '$same: 1; @mixin same($x: 2) { second: $x; }', '/va.scss' => '$same: 1;', '/vb.scss' => '$same: 1;', '/ma.scss' => '@mixin same($x: 1) { first: $x; }', '/mb.scss' => '@mixin same($x: 2) { second: $x; }', '/left.scss' => '@forward "a";', '/right.scss' => '@forward "a";', '/meta.scss' => '@forward "sass:meta" show apply, load-css;', '/user.scss' => '@mixin apply($x) { user: $x; }', '/paint.scss' => '@mixin paint($x) { value: $x; }', '/combined.scss' => '@forward "va"; @use "va"; va.$same: 5; @forward "va";'],
            Style::COMPRESSED,
            null,
            '.a{value:5}',
        ],
        'forward-conflicts-local-source-shadow-compressed' => [
            '@use "sass:meta"; @use "sass:map"; @use "combined"; .a { value: 1; }',
            ['/a.scss' => '$same: 1; @mixin same($x: 1) { first: $x; }', '/b.scss' => '$same: 1; @mixin same($x: 2) { second: $x; }', '/va.scss' => '$same: 1;', '/vb.scss' => '$same: 1;', '/ma.scss' => '@mixin same($x: 1) { first: $x; }', '/mb.scss' => '@mixin same($x: 2) { second: $x; }', '/left.scss' => '@forward "a";', '/right.scss' => '@forward "a";', '/meta.scss' => '@forward "sass:meta" show apply, load-css;', '/user.scss' => '@mixin apply($x) { user: $x; }', '/paint.scss' => '@mixin paint($x) { value: $x; }', '/combined.scss' => '@forward "va"; @forward "shadow";', '/shadow.scss' => '@forward "va"; $same: 6;'],
            Style::COMPRESSED,
            null,
            '.a{value:1}',
        ],
        'forward-conflicts-local-source-shadow-read-compressed' => [
            '@use "sass:meta"; @use "sass:map"; @use "combined" as c; @use "va"; .a { combined: c.$same; original: va.$same; }',
            ['/a.scss' => '$same: 1; @mixin same($x: 1) { first: $x; }', '/b.scss' => '$same: 1; @mixin same($x: 2) { second: $x; }', '/va.scss' => '$same: 1;', '/vb.scss' => '$same: 1;', '/ma.scss' => '@mixin same($x: 1) { first: $x; }', '/mb.scss' => '@mixin same($x: 2) { second: $x; }', '/left.scss' => '@forward "a";', '/right.scss' => '@forward "a";', '/meta.scss' => '@forward "sass:meta" show apply, load-css;', '/user.scss' => '@mixin apply($x) { user: $x; }', '/paint.scss' => '@mixin paint($x) { value: $x; }', '/combined.scss' => '@forward "va"; @forward "shadow";', '/shadow.scss' => '@forward "va"; $same: 6;'],
            Style::COMPRESSED,
            null,
            '.a{combined:6;original:1}',
        ],
        'forward-conflicts-local-mixin-source-shadow-compressed' => [
            '@use "sass:meta"; @use "sass:map"; @use "combined" as c; .a { @include c.same(); }',
            ['/a.scss' => '$same: 1; @mixin same($x: 1) { first: $x; }', '/b.scss' => '$same: 1; @mixin same($x: 2) { second: $x; }', '/va.scss' => '$same: 1;', '/vb.scss' => '$same: 1;', '/ma.scss' => '@mixin same($x: 1) { first: $x; }', '/mb.scss' => '@mixin same($x: 2) { second: $x; }', '/left.scss' => '@forward "a";', '/right.scss' => '@forward "a";', '/meta.scss' => '@forward "sass:meta" show apply, load-css;', '/user.scss' => '@mixin apply($x) { user: $x; }', '/paint.scss' => '@mixin paint($x) { value: $x; }', '/combined.scss' => '@forward "ma"; @forward "shadow";', '/shadow.scss' => '@forward "ma"; @mixin same($x: 3) { local: $x; }'],
            Style::COMPRESSED,
            ModuleResolutionException::class,
            'Two forwarded modules both define a mixin named same.',
        ],
        'forward-conflicts-local-mixin-target-later-compressed' => [
            '@use "sass:meta"; @use "sass:map"; @use "combined"; .a { value: 1; }',
            ['/a.scss' => '$same: 1; @mixin same($x: 1) { first: $x; }', '/b.scss' => '$same: 1; @mixin same($x: 2) { second: $x; }', '/va.scss' => '$same: 1;', '/vb.scss' => '$same: 1;', '/ma.scss' => '@mixin same($x: 1) { first: $x; }', '/mb.scss' => '@mixin same($x: 2) { second: $x; }', '/left.scss' => '@forward "a";', '/right.scss' => '@forward "a";', '/meta.scss' => '@forward "sass:meta" show apply, load-css;', '/user.scss' => '@mixin apply($x) { user: $x; }', '/paint.scss' => '@mixin paint($x) { value: $x; }', '/combined.scss' => '@forward "ma"; @forward "mb"; @mixin same() { local: 1; }'],
            Style::COMPRESSED,
            ModuleResolutionException::class,
            'Two forwarded modules both define a mixin named same.',
        ],
        'forward-conflicts-local-builtin-target-later-compressed' => [
            '@use "sass:meta"; @use "sass:map"; @use "combined"; .a { value: 1; }',
            ['/a.scss' => '$same: 1; @mixin same($x: 1) { first: $x; }', '/b.scss' => '$same: 1; @mixin same($x: 2) { second: $x; }', '/va.scss' => '$same: 1;', '/vb.scss' => '$same: 1;', '/ma.scss' => '@mixin same($x: 1) { first: $x; }', '/mb.scss' => '@mixin same($x: 2) { second: $x; }', '/left.scss' => '@forward "a";', '/right.scss' => '@forward "a";', '/meta.scss' => '@forward "sass:meta" show apply, load-css;', '/user.scss' => '@mixin apply($x) { user: $x; }', '/paint.scss' => '@mixin paint($x) { value: $x; }', '/combined.scss' => '@forward "meta"; @forward "user"; @mixin apply($x) { local: $x; }'],
            Style::COMPRESSED,
            ModuleResolutionException::class,
            'Two forwarded modules both define a mixin named apply.',
        ],
        'forward-conflicts-mixin-after-first-variable-namespace-compressed' => [
            '@use "sass:meta"; @use "sass:map"; @use "combined" as c; .a { var: c.$same; @include c.same(); }',
            ['/a.scss' => '$same: 1; @mixin same($x: 1) { first: $x; }', '/b.scss' => '$same: 1; @mixin same($x: 2) { second: $x; }', '/va.scss' => '$same: 1;', '/vb.scss' => '$same: 1;', '/ma.scss' => '@mixin same($x: 1) { first: $x; }', '/mb.scss' => '@mixin same($x: 2) { second: $x; }', '/left.scss' => '@forward "a";', '/right.scss' => '@forward "a";', '/meta.scss' => '@forward "sass:meta" show apply, load-css;', '/user.scss' => '@mixin apply($x) { user: $x; }', '/paint.scss' => '@mixin paint($x) { value: $x; }', '/combined.scss' => '@forward "ma"; $same: 12;'],
            Style::COMPRESSED,
            null,
            '.a{var:12;first:1}',
        ],
        'forward-conflicts-distinct-namespaces-compressed' => [
            '@use "sass:meta"; @use "sass:map"; @use "combined" as c; .a { value: c.$same; @include c.same(7); fn: c.same(); }',
            ['/a.scss' => '$same: 1; @mixin same($x: 1) { first: $x; }', '/b.scss' => '$same: 1; @mixin same($x: 2) { second: $x; }', '/va.scss' => '$same: 1;', '/vb.scss' => '$same: 1;', '/ma.scss' => '@mixin same($x: 1) { first: $x; }', '/mb.scss' => '@mixin same($x: 2) { second: $x; }', '/left.scss' => '@forward "a";', '/right.scss' => '@forward "a";', '/meta.scss' => '@forward "sass:meta" show apply, load-css;', '/user.scss' => '@mixin apply($x) { user: $x; }', '/paint.scss' => '@mixin paint($x) { value: $x; }', '/combined.scss' => '@forward "va"; @forward "ma"; @forward "fn";', '/fn.scss' => '@function same() { @return 8; }'],
            Style::COMPRESSED,
            null,
            '.a{value:1;first:7;fn:8}',
        ],
        'forward-conflicts-meta-user-unused-compressed' => [
            '@use "sass:meta"; @use "sass:map"; @use "combined"; .a { value: 1; }',
            ['/a.scss' => '$same: 1; @mixin same($x: 1) { first: $x; }', '/b.scss' => '$same: 1; @mixin same($x: 2) { second: $x; }', '/va.scss' => '$same: 1;', '/vb.scss' => '$same: 1;', '/ma.scss' => '@mixin same($x: 1) { first: $x; }', '/mb.scss' => '@mixin same($x: 2) { second: $x; }', '/left.scss' => '@forward "a";', '/right.scss' => '@forward "a";', '/meta.scss' => '@forward "sass:meta" show apply, load-css;', '/user.scss' => '@mixin apply($x) { user: $x; }', '/paint.scss' => '@mixin paint($x) { value: $x; }', '/combined.scss' => '@forward "meta"; @forward "user"; '],
            Style::COMPRESSED,
            ModuleResolutionException::class,
            'Two forwarded modules both define a mixin named apply.',
        ],
        'forward-conflicts-meta-user-root-compressed' => [
            '@forward "meta"; @forward "user"; .a { value: 1; }',
            ['/a.scss' => '$same: 1; @mixin same($x: 1) { first: $x; }', '/b.scss' => '$same: 1; @mixin same($x: 2) { second: $x; }', '/va.scss' => '$same: 1;', '/vb.scss' => '$same: 1;', '/ma.scss' => '@mixin same($x: 1) { first: $x; }', '/mb.scss' => '@mixin same($x: 2) { second: $x; }', '/left.scss' => '@forward "a";', '/right.scss' => '@forward "a";', '/meta.scss' => '@forward "sass:meta" show apply, load-css;', '/user.scss' => '@mixin apply($x) { user: $x; }', '/paint.scss' => '@mixin paint($x) { value: $x; }'],
            Style::COMPRESSED,
            ModuleResolutionException::class,
            'Two forwarded modules both define a mixin named apply.',
        ],
        'forward-conflicts-meta-user-shadow-compressed' => [
            '@use "sass:meta"; @use "sass:map"; @use "combined"; .a { value: 1; }',
            ['/a.scss' => '$same: 1; @mixin same($x: 1) { first: $x; }', '/b.scss' => '$same: 1; @mixin same($x: 2) { second: $x; }', '/va.scss' => '$same: 1;', '/vb.scss' => '$same: 1;', '/ma.scss' => '@mixin same($x: 1) { first: $x; }', '/mb.scss' => '@mixin same($x: 2) { second: $x; }', '/left.scss' => '@forward "a";', '/right.scss' => '@forward "a";', '/meta.scss' => '@forward "sass:meta" show apply, load-css;', '/user.scss' => '@mixin apply($x) { user: $x; }', '/paint.scss' => '@mixin paint($x) { value: $x; }', '/combined.scss' => '@mixin apply($x) { own: $x; } @forward "meta"; @forward "user"; '],
            Style::COMPRESSED,
            CompilationSyntaxException::class,
            '@forward rules must be written before any other rules.',
        ],
        'forward-conflicts-user-meta-unused-compressed' => [
            '@use "sass:meta"; @use "sass:map"; @use "combined"; .a { value: 1; }',
            ['/a.scss' => '$same: 1; @mixin same($x: 1) { first: $x; }', '/b.scss' => '$same: 1; @mixin same($x: 2) { second: $x; }', '/va.scss' => '$same: 1;', '/vb.scss' => '$same: 1;', '/ma.scss' => '@mixin same($x: 1) { first: $x; }', '/mb.scss' => '@mixin same($x: 2) { second: $x; }', '/left.scss' => '@forward "a";', '/right.scss' => '@forward "a";', '/meta.scss' => '@forward "sass:meta" show apply, load-css;', '/user.scss' => '@mixin apply($x) { user: $x; }', '/paint.scss' => '@mixin paint($x) { value: $x; }', '/combined.scss' => '@forward "user"; @forward "meta"; '],
            Style::COMPRESSED,
            ModuleResolutionException::class,
            'Two forwarded modules both define a mixin named apply.',
        ],
        'forward-conflicts-user-meta-root-compressed' => [
            '@forward "user"; @forward "meta"; .a { value: 1; }',
            ['/a.scss' => '$same: 1; @mixin same($x: 1) { first: $x; }', '/b.scss' => '$same: 1; @mixin same($x: 2) { second: $x; }', '/va.scss' => '$same: 1;', '/vb.scss' => '$same: 1;', '/ma.scss' => '@mixin same($x: 1) { first: $x; }', '/mb.scss' => '@mixin same($x: 2) { second: $x; }', '/left.scss' => '@forward "a";', '/right.scss' => '@forward "a";', '/meta.scss' => '@forward "sass:meta" show apply, load-css;', '/user.scss' => '@mixin apply($x) { user: $x; }', '/paint.scss' => '@mixin paint($x) { value: $x; }'],
            Style::COMPRESSED,
            ModuleResolutionException::class,
            'Two forwarded modules both define a mixin named apply.',
        ],
        'forward-conflicts-user-meta-shadow-compressed' => [
            '@use "sass:meta"; @use "sass:map"; @use "combined"; .a { value: 1; }',
            ['/a.scss' => '$same: 1; @mixin same($x: 1) { first: $x; }', '/b.scss' => '$same: 1; @mixin same($x: 2) { second: $x; }', '/va.scss' => '$same: 1;', '/vb.scss' => '$same: 1;', '/ma.scss' => '@mixin same($x: 1) { first: $x; }', '/mb.scss' => '@mixin same($x: 2) { second: $x; }', '/left.scss' => '@forward "a";', '/right.scss' => '@forward "a";', '/meta.scss' => '@forward "sass:meta" show apply, load-css;', '/user.scss' => '@mixin apply($x) { user: $x; }', '/paint.scss' => '@mixin paint($x) { value: $x; }', '/combined.scss' => '@mixin apply($x) { own: $x; } @forward "user"; @forward "meta"; '],
            Style::COMPRESSED,
            CompilationSyntaxException::class,
            '@forward rules must be written before any other rules.',
        ],
        'forward-conflicts-same-builtin-compressed' => [
            '@use "sass:meta"; @use "sass:map"; @use "combined" as c; @use "paint"; $p: meta.get-mixin("paint", $module: "paint"); .a { @include c.apply($p, 9); }',
            ['/a.scss' => '$same: 1; @mixin same($x: 1) { first: $x; }', '/b.scss' => '$same: 1; @mixin same($x: 2) { second: $x; }', '/va.scss' => '$same: 1;', '/vb.scss' => '$same: 1;', '/ma.scss' => '@mixin same($x: 1) { first: $x; }', '/mb.scss' => '@mixin same($x: 2) { second: $x; }', '/left.scss' => '@forward "a";', '/right.scss' => '@forward "a";', '/meta.scss' => '@forward "sass:meta" show apply, load-css;', '/user.scss' => '@mixin apply($x) { user: $x; }', '/paint.scss' => '@mixin paint($x) { value: $x; }', '/combined.scss' => '@forward "meta"; @forward "meta-again";', '/meta-again.scss' => '@forward "meta";'],
            Style::COMPRESSED,
            null,
            '.a{value:9}',
        ],
        'forward-conflicts-builtin-suffix-collision-compressed' => [
            '@use "sass:meta"; @use "sass:map"; @use "combined"; .a { value: 1; }',
            ['/a.scss' => '$same: 1; @mixin same($x: 1) { first: $x; }', '/b.scss' => '$same: 1; @mixin same($x: 2) { second: $x; }', '/va.scss' => '$same: 1;', '/vb.scss' => '$same: 1;', '/ma.scss' => '@mixin same($x: 1) { first: $x; }', '/mb.scss' => '@mixin same($x: 2) { second: $x; }', '/left.scss' => '@forward "a";', '/right.scss' => '@forward "a";', '/meta.scss' => '@forward "sass:meta" show apply, load-css;', '/user.scss' => '@mixin apply($x) { user: $x; }', '/paint.scss' => '@mixin paint($x) { value: $x; }', '/combined.scss' => '@forward "sass:meta" show load-css; @forward "sass:meta" as load-* show load-css;'],
            Style::COMPRESSED,
            ModuleResolutionException::class,
            'Two forwarded modules both define a mixin named load-css.',
        ],
        'forward-conflicts-normalized-variable-compressed' => [
            '@use "sass:meta"; @use "sass:map"; @use "combined"; .a { value: 1; }',
            ['/a.scss' => '$same: 1; @mixin same($x: 1) { first: $x; }', '/b.scss' => '$same: 1; @mixin same($x: 2) { second: $x; }', '/va.scss' => '$same: 1;', '/vb.scss' => '$same: 1;', '/ma.scss' => '@mixin same($x: 1) { first: $x; }', '/mb.scss' => '@mixin same($x: 2) { second: $x; }', '/left.scss' => '@forward "a";', '/right.scss' => '@forward "a";', '/meta.scss' => '@forward "sass:meta" show apply, load-css;', '/user.scss' => '@mixin apply($x) { user: $x; }', '/paint.scss' => '@mixin paint($x) { value: $x; }', '/combined.scss' => '@forward "under"; @forward "dash";', '/under.scss' => '$some_name: 1;', '/dash.scss' => '$some-name: 1;'],
            Style::COMPRESSED,
            ModuleResolutionException::class,
            'Two forwarded modules both define a variable named $some-name.',
        ],
        'forward-conflicts-normalized-mixin-compressed' => [
            '@use "sass:meta"; @use "sass:map"; @use "combined"; .a { value: 1; }',
            ['/a.scss' => '$same: 1; @mixin same($x: 1) { first: $x; }', '/b.scss' => '$same: 1; @mixin same($x: 2) { second: $x; }', '/va.scss' => '$same: 1;', '/vb.scss' => '$same: 1;', '/ma.scss' => '@mixin same($x: 1) { first: $x; }', '/mb.scss' => '@mixin same($x: 2) { second: $x; }', '/left.scss' => '@forward "a";', '/right.scss' => '@forward "a";', '/meta.scss' => '@forward "sass:meta" show apply, load-css;', '/user.scss' => '@mixin apply($x) { user: $x; }', '/paint.scss' => '@mixin paint($x) { value: $x; }', '/combined.scss' => '@forward "under"; @forward "dash";', '/under.scss' => '@mixin some_name() { a: 1; }', '/dash.scss' => '@mixin some-name() { b: 1; }'],
            Style::COMPRESSED,
            ModuleResolutionException::class,
            'Two forwarded modules both define a mixin named some-name.',
        ],
        'forward-conflicts-variable-prefix-show-compressed' => [
            '@use "sass:meta"; @use "sass:map"; @use "combined" as c; .a { a: c.$x-same; }',
            ['/a.scss' => '$same: 1; @mixin same($x: 1) { first: $x; }', '/b.scss' => '$same: 1; @mixin same($x: 2) { second: $x; }', '/va.scss' => '$same: 1;', '/vb.scss' => '$same: 1;', '/ma.scss' => '@mixin same($x: 1) { first: $x; }', '/mb.scss' => '@mixin same($x: 2) { second: $x; }', '/left.scss' => '@forward "a";', '/right.scss' => '@forward "a";', '/meta.scss' => '@forward "sass:meta" show apply, load-css;', '/user.scss' => '@mixin apply($x) { user: $x; }', '/paint.scss' => '@mixin paint($x) { value: $x; }', '/combined.scss' => '@forward "va" as x-* show $x-same; @forward "vb" as x-* hide $x-same;'],
            Style::COMPRESSED,
            null,
            '.a{a:1}',
        ],
        'forward-conflicts-mixin-prefix-show-compressed' => [
            '@use "sass:meta"; @use "sass:map"; @use "combined" as c; .a { @include c.x-same(10); }',
            ['/a.scss' => '$same: 1; @mixin same($x: 1) { first: $x; }', '/b.scss' => '$same: 1; @mixin same($x: 2) { second: $x; }', '/va.scss' => '$same: 1;', '/vb.scss' => '$same: 1;', '/ma.scss' => '@mixin same($x: 1) { first: $x; }', '/mb.scss' => '@mixin same($x: 2) { second: $x; }', '/left.scss' => '@forward "a";', '/right.scss' => '@forward "a";', '/meta.scss' => '@forward "sass:meta" show apply, load-css;', '/user.scss' => '@mixin apply($x) { user: $x; }', '/paint.scss' => '@mixin paint($x) { value: $x; }', '/combined.scss' => '@forward "ma" as x-* show x-same; @forward "mb" as x-* hide x-same;'],
            Style::COMPRESSED,
            null,
            '.a{first:10}',
        ],
        'forward-conflicts-same-names-filtered-separately-compressed' => [
            '@use "sass:meta"; @use "sass:map"; @use "combined" as c; .a { a: c.$same; @include c.same(11); }',
            ['/a.scss' => '$same: 1; @mixin same($x: 1) { first: $x; }', '/b.scss' => '$same: 1; @mixin same($x: 2) { second: $x; }', '/va.scss' => '$same: 1;', '/vb.scss' => '$same: 1;', '/ma.scss' => '@mixin same($x: 1) { first: $x; }', '/mb.scss' => '@mixin same($x: 2) { second: $x; }', '/left.scss' => '@forward "a";', '/right.scss' => '@forward "a";', '/meta.scss' => '@forward "sass:meta" show apply, load-css;', '/user.scss' => '@mixin apply($x) { user: $x; }', '/paint.scss' => '@mixin paint($x) { value: $x; }', '/combined.scss' => '@forward "a" show $same; @forward "b" show same;'],
            Style::COMPRESSED,
            null,
            '.a{a:1;second:11}',
        ],
        'forward-conflicts-private-not-conflicting-compressed' => [
            '@use "sass:meta"; @use "sass:map"; @use "combined" as c; .a { value: 1; }',
            ['/a.scss' => '$same: 1; @mixin same($x: 1) { first: $x; }', '/b.scss' => '$same: 1; @mixin same($x: 2) { second: $x; }', '/va.scss' => '$same: 1;', '/vb.scss' => '$same: 1;', '/ma.scss' => '@mixin same($x: 1) { first: $x; }', '/mb.scss' => '@mixin same($x: 2) { second: $x; }', '/left.scss' => '@forward "a";', '/right.scss' => '@forward "a";', '/meta.scss' => '@forward "sass:meta" show apply, load-css;', '/user.scss' => '@mixin apply($x) { user: $x; }', '/paint.scss' => '@mixin paint($x) { value: $x; }', '/combined.scss' => '@forward "private-a"; @forward "private-b";', '/private-a.scss' => '$_same: 1; @mixin _same() {}', '/private-b.scss' => '$_same: 2; @mixin _same() {}'],
            Style::COMPRESSED,
            null,
            '.a{value:1}',
        ],
        'forward-conflicts-borrowed-not-reexported-compressed' => [
            '@use "sass:meta"; @use "sass:map"; @use "combined" as c; .a { value: c.$same; }',
            ['/a.scss' => '$same: 1; @mixin same($x: 1) { first: $x; }', '/b.scss' => '$same: 1; @mixin same($x: 2) { second: $x; }', '/va.scss' => '$same: 1;', '/vb.scss' => '$same: 1;', '/ma.scss' => '@mixin same($x: 1) { first: $x; }', '/mb.scss' => '@mixin same($x: 2) { second: $x; }', '/left.scss' => '@forward "a";', '/right.scss' => '@forward "a";', '/meta.scss' => '@forward "sass:meta" show apply, load-css;', '/user.scss' => '@mixin apply($x) { user: $x; }', '/paint.scss' => '@mixin paint($x) { value: $x; }', '/combined.scss' => '@forward "borrowed"; @forward "va";', '/borrowed.scss' => '@use "vb" as *;'],
            Style::COMPRESSED,
            null,
            '.a{value:1}',
        ],
        'forward-conflicts-root-stays-lexically-hidden-compressed' => [
            '@forward "a"; .a { value: $same; }',
            ['/a.scss' => '$same: 1; @mixin same($x: 1) { first: $x; }', '/b.scss' => '$same: 1; @mixin same($x: 2) { second: $x; }', '/va.scss' => '$same: 1;', '/vb.scss' => '$same: 1;', '/ma.scss' => '@mixin same($x: 1) { first: $x; }', '/mb.scss' => '@mixin same($x: 2) { second: $x; }', '/left.scss' => '@forward "a";', '/right.scss' => '@forward "a";', '/meta.scss' => '@forward "sass:meta" show apply, load-css;', '/user.scss' => '@mixin apply($x) { user: $x; }', '/paint.scss' => '@mixin paint($x) { value: $x; }'],
            Style::COMPRESSED,
            UndefinedSymbolException::class,
            'Undefined variable: $same',
        ],
        'forward-conflicts-legacy-conflict-compressed' => [
            '@use "sass:meta"; @use "sass:map"; @import "combined"; .a { value: 1; }',
            ['/a.scss' => '$same: 1; @mixin same($x: 1) { first: $x; }', '/b.scss' => '$same: 1; @mixin same($x: 2) { second: $x; }', '/va.scss' => '$same: 1;', '/vb.scss' => '$same: 1;', '/ma.scss' => '@mixin same($x: 1) { first: $x; }', '/mb.scss' => '@mixin same($x: 2) { second: $x; }', '/left.scss' => '@forward "a";', '/right.scss' => '@forward "a";', '/meta.scss' => '@forward "sass:meta" show apply, load-css;', '/user.scss' => '@mixin apply($x) { user: $x; }', '/paint.scss' => '@mixin paint($x) { value: $x; }', '/combined.scss' => '@forward "va"; @forward "vb";'],
            Style::COMPRESSED,
            ModuleResolutionException::class,
            'Two forwarded modules both define a variable named $same.',
        ],
        'forward-conflicts-nested-legacy-config-none-compressed' => [
            'a { @import "config_wrapper"; @import "midstream"; }',
            ['/a.scss' => '$same: 1; @mixin same($x: 1) { first: $x; }', '/b.scss' => '$same: 1; @mixin same($x: 2) { second: $x; }', '/va.scss' => '$same: 1;', '/vb.scss' => '$same: 1;', '/ma.scss' => '@mixin same($x: 1) { first: $x; }', '/mb.scss' => '@mixin same($x: 2) { second: $x; }', '/left.scss' => '@forward "a";', '/right.scss' => '@forward "a";', '/meta.scss' => '@forward "sass:meta" show apply, load-css;', '/user.scss' => '@mixin apply($x) { user: $x; }', '/paint.scss' => '@mixin paint($x) { value: $x; }', '/config_wrapper.scss' => '@forward "config";', '/config.scss' => '$a: configured;', '/midstream.scss' => '@forward "upstream";', '/upstream.scss' => '$a: original !default; b { c: $a; }'],
            Style::COMPRESSED,
            null,
            'a b{c:configured}',
        ],
        'forward-conflicts-nested-legacy-config-global-compressed' => [
            '$a: shadowed; a { @import "config_wrapper"; @import "midstream"; }',
            ['/a.scss' => '$same: 1; @mixin same($x: 1) { first: $x; }', '/b.scss' => '$same: 1; @mixin same($x: 2) { second: $x; }', '/va.scss' => '$same: 1;', '/vb.scss' => '$same: 1;', '/ma.scss' => '@mixin same($x: 1) { first: $x; }', '/mb.scss' => '@mixin same($x: 2) { second: $x; }', '/left.scss' => '@forward "a";', '/right.scss' => '@forward "a";', '/meta.scss' => '@forward "sass:meta" show apply, load-css;', '/user.scss' => '@mixin apply($x) { user: $x; }', '/paint.scss' => '@mixin paint($x) { value: $x; }', '/config_wrapper.scss' => '@forward "config";', '/config.scss' => '$a: configured;', '/midstream.scss' => '@forward "upstream";', '/upstream.scss' => '$a: original !default; b { c: $a; }'],
            Style::COMPRESSED,
            null,
            'a b{c:configured}',
        ],
        'forward-conflicts-nested-legacy-config-local-compressed' => [
            'a { $a: shadowed; @import "config_wrapper"; @import "midstream"; }',
            ['/a.scss' => '$same: 1; @mixin same($x: 1) { first: $x; }', '/b.scss' => '$same: 1; @mixin same($x: 2) { second: $x; }', '/va.scss' => '$same: 1;', '/vb.scss' => '$same: 1;', '/ma.scss' => '@mixin same($x: 1) { first: $x; }', '/mb.scss' => '@mixin same($x: 2) { second: $x; }', '/left.scss' => '@forward "a";', '/right.scss' => '@forward "a";', '/meta.scss' => '@forward "sass:meta" show apply, load-css;', '/user.scss' => '@mixin apply($x) { user: $x; }', '/paint.scss' => '@mixin paint($x) { value: $x; }', '/config_wrapper.scss' => '@forward "config";', '/config.scss' => '$a: configured;', '/midstream.scss' => '@forward "upstream";', '/upstream.scss' => '$a: original !default; b { c: $a; }'],
            Style::COMPRESSED,
            null,
            'a b{c:configured}',
        ],
        'forward-conflicts-nested-same-file-conflict-compressed' => [
            '@use "sass:meta"; @use "sass:map"; a { @import "combined"; }',
            ['/a.scss' => '$same: 1; @mixin same($x: 1) { first: $x; }', '/b.scss' => '$same: 1; @mixin same($x: 2) { second: $x; }', '/va.scss' => '$same: 1;', '/vb.scss' => '$same: 1;', '/ma.scss' => '@mixin same($x: 1) { first: $x; }', '/mb.scss' => '@mixin same($x: 2) { second: $x; }', '/left.scss' => '@forward "a";', '/right.scss' => '@forward "a";', '/meta.scss' => '@forward "sass:meta" show apply, load-css;', '/user.scss' => '@mixin apply($x) { user: $x; }', '/paint.scss' => '@mixin paint($x) { value: $x; }', '/combined.scss' => '@forward "va"; @forward "vb";'],
            Style::COMPRESSED,
            ModuleResolutionException::class,
            'Two forwarded modules both define a variable named $same.',
        ],
        'forward-conflicts-nested-context-restored-compressed' => [
            '@use "sass:meta"; @use "sass:map"; a { @import "combined"; }',
            ['/a.scss' => '$same: 1; @mixin same($x: 1) { first: $x; }', '/b.scss' => '$same: 1; @mixin same($x: 2) { second: $x; }', '/va.scss' => '$same: 1;', '/vb.scss' => '$same: 1;', '/ma.scss' => '@mixin same($x: 1) { first: $x; }', '/mb.scss' => '@mixin same($x: 2) { second: $x; }', '/left.scss' => '@forward "a";', '/right.scss' => '@forward "a";', '/meta.scss' => '@forward "sass:meta" show apply, load-css;', '/user.scss' => '@mixin apply($x) { user: $x; }', '/paint.scss' => '@mixin paint($x) { value: $x; }', '/combined.scss' => '@forward "va"; @import "inner"; @forward "vb";', '/inner.scss' => '@forward "va";'],
            Style::COMPRESSED,
            CompilationSyntaxException::class,
            '@forward rules must be written before any other rules.',
        ],
        'forward-conflicts-nested-functions-replace-compressed' => [
            '@use "sass:meta"; @use "sass:map"; a { @import "first"; @import "second"; value: same(); }',
            ['/a.scss' => '$same: 1; @mixin same($x: 1) { first: $x; }', '/b.scss' => '$same: 1; @mixin same($x: 2) { second: $x; }', '/va.scss' => '$same: 1;', '/vb.scss' => '$same: 1;', '/ma.scss' => '@mixin same($x: 1) { first: $x; }', '/mb.scss' => '@mixin same($x: 2) { second: $x; }', '/left.scss' => '@forward "a";', '/right.scss' => '@forward "a";', '/meta.scss' => '@forward "sass:meta" show apply, load-css;', '/user.scss' => '@mixin apply($x) { user: $x; }', '/paint.scss' => '@mixin paint($x) { value: $x; }', '/first.scss' => '@forward "fa";', '/second.scss' => '@forward "fb";', '/fa.scss' => '@function same() { @return 1; }', '/fb.scss' => '@function same() { @return 2; }'],
            Style::COMPRESSED,
            null,
            'a{value:2}',
        ],
        'forward-conflicts-nested-mixins-replace-compressed' => [
            '@use "sass:meta"; @use "sass:map"; a { @import "first"; @import "second"; @include same(); }',
            ['/a.scss' => '$same: 1; @mixin same($x: 1) { first: $x; }', '/b.scss' => '$same: 1; @mixin same($x: 2) { second: $x; }', '/va.scss' => '$same: 1;', '/vb.scss' => '$same: 1;', '/ma.scss' => '@mixin same($x: 1) { first: $x; }', '/mb.scss' => '@mixin same($x: 2) { second: $x; }', '/left.scss' => '@forward "a";', '/right.scss' => '@forward "a";', '/meta.scss' => '@forward "sass:meta" show apply, load-css;', '/user.scss' => '@mixin apply($x) { user: $x; }', '/paint.scss' => '@mixin paint($x) { value: $x; }', '/first.scss' => '@forward "ma";', '/second.scss' => '@forward "mb";'],
            Style::COMPRESSED,
            null,
            'a{second:2}',
        ],
        'forward-conflicts-nested-module-context-compressed' => [
            '@use "sass:meta"; @use "sass:map"; a { @import "combined"; value: $same; }',
            ['/a.scss' => '$same: 1; @mixin same($x: 1) { first: $x; }', '/b.scss' => '$same: 1; @mixin same($x: 2) { second: $x; }', '/va.scss' => '$same: 1;', '/vb.scss' => '$same: 1;', '/ma.scss' => '@mixin same($x: 1) { first: $x; }', '/mb.scss' => '@mixin same($x: 2) { second: $x; }', '/left.scss' => '@forward "a";', '/right.scss' => '@forward "a";', '/meta.scss' => '@forward "sass:meta" show apply, load-css;', '/user.scss' => '@mixin apply($x) { user: $x; }', '/paint.scss' => '@mixin paint($x) { value: $x; }', '/combined.scss' => '@forward "va"; @forward "bridge" hide $same;', '/bridge.scss' => '@forward "vb";'],
            Style::COMPRESSED,
            null,
            'a{value:1}',
        ],
    ]);
});
