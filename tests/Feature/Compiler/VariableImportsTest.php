<?php

declare(strict_types=1);

use Bugo\SCSS\Compiler;
use Bugo\SCSS\CompilerOptions;
use Bugo\SCSS\Exceptions\CannotModifyBuiltInVariableException;
use Bugo\SCSS\Exceptions\ModuleResolutionException;
use Bugo\SCSS\Exceptions\UndefinedSymbolException;
use Bugo\SCSS\Style;
use Tests\Support\MemoryLoader;

describe('Variable imports', function () {
    it('resolves imported variable identities and assignment rules', function (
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
        'prefixed null export remains live after star import' => [
            '@use "sass:meta"; @use "brand" as *; @use "inner"; .before { value: meta.inspect($brand-value); hidden: meta.variable-exists("brand-hidden"); } inner.$value: 5; .after { value: $brand-value; }',
            ['/brand.scss' => '@forward "inner" as brand-*;', '/inner.scss' => '$value: null; $_hidden: 7;'],
            Style::EXPANDED,
            null,
            <<<'RESULT'
            .before {
              value: null;
              hidden: false;
            }

            .after {
              value: 5;
            }
            RESULT,
        ],
        'variable-imports-a-b-unused-expanded' => [
            '@use "sass:meta"; @use "a" as *; @use "b" as *;.a { value: 2; }',
            ['/a.scss' => '$value: 1;', '/b.scss' => '$value: 1;', '/left.scss' => '@forward "a";', '/right.scss' => '@forward "a";', '/math.scss' => '@forward "sass:math" show $pi;'],
            Style::EXPANDED,
            null,
            <<<'RESULT'
            .a {
              value: 2;
            }
            RESULT,
        ],
        'variable-imports-a-b-read-expanded' => [
            '@use "sass:meta"; @use "a" as *; @use "b" as *;.a { value: $value; }',
            ['/a.scss' => '$value: 1;', '/b.scss' => '$value: 1;', '/left.scss' => '@forward "a";', '/right.scss' => '@forward "a";', '/math.scss' => '@forward "sass:math" show $pi;'],
            Style::EXPANDED,
            ModuleResolutionException::class,
            'Variable \'value\' is available from multiple global modules.',
        ],
        'variable-imports-a-b-exists-expanded' => [
            '@use "sass:meta"; @use "a" as *; @use "b" as *;.a { value: meta.variable-exists("value"); }',
            ['/a.scss' => '$value: 1;', '/b.scss' => '$value: 1;', '/left.scss' => '@forward "a";', '/right.scss' => '@forward "a";', '/math.scss' => '@forward "sass:math" show $pi;'],
            Style::EXPANDED,
            ModuleResolutionException::class,
            'Variable \'value\' is available from multiple global modules.',
        ],
        'variable-imports-a-b-global-exists-expanded' => [
            '@use "sass:meta"; @use "a" as *; @use "b" as *;.a { value: meta.global-variable-exists("value"); }',
            ['/a.scss' => '$value: 1;', '/b.scss' => '$value: 1;', '/left.scss' => '@forward "a";', '/right.scss' => '@forward "a";', '/math.scss' => '@forward "sass:math" show $pi;'],
            Style::EXPANDED,
            ModuleResolutionException::class,
            'Variable \'value\' is available from multiple global modules.',
        ],
        'variable-imports-a-b-write-expanded' => [
            '@use "sass:meta"; @use "a" as *; @use "b" as *;$value: 2;',
            ['/a.scss' => '$value: 1;', '/b.scss' => '$value: 1;', '/left.scss' => '@forward "a";', '/right.scss' => '@forward "a";', '/math.scss' => '@forward "sass:math" show $pi;'],
            Style::EXPANDED,
            ModuleResolutionException::class,
            'Variable \'value\' is available from multiple global modules.',
        ],
        'variable-imports-a-b-write-missing-expanded' => [
            '@use "sass:meta"; @use "a" as *; @use "b" as *;$value: $missing;',
            ['/a.scss' => '$value: 1;', '/b.scss' => '$value: 1;', '/left.scss' => '@forward "a";', '/right.scss' => '@forward "a";', '/math.scss' => '@forward "sass:math" show $pi;'],
            Style::EXPANDED,
            UndefinedSymbolException::class,
            'Undefined variable: $missing',
        ],
        'variable-imports-a-b-default-expanded' => [
            '@use "sass:meta"; @use "a" as *; @use "b" as *;$value: 2 !default;',
            ['/a.scss' => '$value: 1;', '/b.scss' => '$value: 1;', '/left.scss' => '@forward "a";', '/right.scss' => '@forward "a";', '/math.scss' => '@forward "sass:math" show $pi;'],
            Style::EXPANDED,
            ModuleResolutionException::class,
            'Variable \'value\' is available from multiple global modules.',
        ],
        'variable-imports-a-b-default-missing-expanded' => [
            '@use "sass:meta"; @use "a" as *; @use "b" as *;$value: $missing !default;',
            ['/a.scss' => '$value: 1;', '/b.scss' => '$value: 1;', '/left.scss' => '@forward "a";', '/right.scss' => '@forward "a";', '/math.scss' => '@forward "sass:math" show $pi;'],
            Style::EXPANDED,
            ModuleResolutionException::class,
            'Variable \'value\' is available from multiple global modules.',
        ],
        'variable-imports-a-b-global-expanded' => [
            '@use "sass:meta"; @use "a" as *; @use "b" as *;$value: 2 !global;',
            ['/a.scss' => '$value: 1;', '/b.scss' => '$value: 1;', '/left.scss' => '@forward "a";', '/right.scss' => '@forward "a";', '/math.scss' => '@forward "sass:math" show $pi;'],
            Style::EXPANDED,
            ModuleResolutionException::class,
            'Variable \'value\' is available from multiple global modules.',
        ],
        'variable-imports-b-a-unused-expanded' => [
            '@use "sass:meta"; @use "b" as *; @use "a" as *;.a { value: 2; }',
            ['/a.scss' => '$value: 1;', '/b.scss' => '$value: 1;', '/left.scss' => '@forward "a";', '/right.scss' => '@forward "a";', '/math.scss' => '@forward "sass:math" show $pi;'],
            Style::EXPANDED,
            null,
            <<<'RESULT'
            .a {
              value: 2;
            }
            RESULT,
        ],
        'variable-imports-b-a-read-expanded' => [
            '@use "sass:meta"; @use "b" as *; @use "a" as *;.a { value: $value; }',
            ['/a.scss' => '$value: 1;', '/b.scss' => '$value: 1;', '/left.scss' => '@forward "a";', '/right.scss' => '@forward "a";', '/math.scss' => '@forward "sass:math" show $pi;'],
            Style::EXPANDED,
            ModuleResolutionException::class,
            'Variable \'value\' is available from multiple global modules.',
        ],
        'variable-imports-b-a-exists-expanded' => [
            '@use "sass:meta"; @use "b" as *; @use "a" as *;.a { value: meta.variable-exists("value"); }',
            ['/a.scss' => '$value: 1;', '/b.scss' => '$value: 1;', '/left.scss' => '@forward "a";', '/right.scss' => '@forward "a";', '/math.scss' => '@forward "sass:math" show $pi;'],
            Style::EXPANDED,
            ModuleResolutionException::class,
            'Variable \'value\' is available from multiple global modules.',
        ],
        'variable-imports-b-a-global-exists-expanded' => [
            '@use "sass:meta"; @use "b" as *; @use "a" as *;.a { value: meta.global-variable-exists("value"); }',
            ['/a.scss' => '$value: 1;', '/b.scss' => '$value: 1;', '/left.scss' => '@forward "a";', '/right.scss' => '@forward "a";', '/math.scss' => '@forward "sass:math" show $pi;'],
            Style::EXPANDED,
            ModuleResolutionException::class,
            'Variable \'value\' is available from multiple global modules.',
        ],
        'variable-imports-b-a-write-expanded' => [
            '@use "sass:meta"; @use "b" as *; @use "a" as *;$value: 2;',
            ['/a.scss' => '$value: 1;', '/b.scss' => '$value: 1;', '/left.scss' => '@forward "a";', '/right.scss' => '@forward "a";', '/math.scss' => '@forward "sass:math" show $pi;'],
            Style::EXPANDED,
            ModuleResolutionException::class,
            'Variable \'value\' is available from multiple global modules.',
        ],
        'variable-imports-b-a-write-missing-expanded' => [
            '@use "sass:meta"; @use "b" as *; @use "a" as *;$value: $missing;',
            ['/a.scss' => '$value: 1;', '/b.scss' => '$value: 1;', '/left.scss' => '@forward "a";', '/right.scss' => '@forward "a";', '/math.scss' => '@forward "sass:math" show $pi;'],
            Style::EXPANDED,
            UndefinedSymbolException::class,
            'Undefined variable: $missing',
        ],
        'variable-imports-b-a-default-expanded' => [
            '@use "sass:meta"; @use "b" as *; @use "a" as *;$value: 2 !default;',
            ['/a.scss' => '$value: 1;', '/b.scss' => '$value: 1;', '/left.scss' => '@forward "a";', '/right.scss' => '@forward "a";', '/math.scss' => '@forward "sass:math" show $pi;'],
            Style::EXPANDED,
            ModuleResolutionException::class,
            'Variable \'value\' is available from multiple global modules.',
        ],
        'variable-imports-b-a-default-missing-expanded' => [
            '@use "sass:meta"; @use "b" as *; @use "a" as *;$value: $missing !default;',
            ['/a.scss' => '$value: 1;', '/b.scss' => '$value: 1;', '/left.scss' => '@forward "a";', '/right.scss' => '@forward "a";', '/math.scss' => '@forward "sass:math" show $pi;'],
            Style::EXPANDED,
            ModuleResolutionException::class,
            'Variable \'value\' is available from multiple global modules.',
        ],
        'variable-imports-b-a-global-expanded' => [
            '@use "sass:meta"; @use "b" as *; @use "a" as *;$value: 2 !global;',
            ['/a.scss' => '$value: 1;', '/b.scss' => '$value: 1;', '/left.scss' => '@forward "a";', '/right.scss' => '@forward "a";', '/math.scss' => '@forward "sass:math" show $pi;'],
            Style::EXPANDED,
            ModuleResolutionException::class,
            'Variable \'value\' is available from multiple global modules.',
        ],
        'variable-imports-owned-before-expanded' => [
            '$value: 3; @use "a" as *; .a { value: $value; }',
            ['/a.scss' => '$value: 1;', '/b.scss' => '$value: 1;', '/left.scss' => '@forward "a";', '/right.scss' => '@forward "a";', '/math.scss' => '@forward "sass:math" show $pi;'],
            Style::EXPANDED,
            ModuleResolutionException::class,
            'This module and the new module both define a variable named "$value".',
        ],
        'variable-imports-owned-before-unused-expanded' => [
            '$value: 3; @use "a" as *; .a { value: 1; }',
            ['/a.scss' => '$value: 1;', '/b.scss' => '$value: 1;', '/left.scss' => '@forward "a";', '/right.scss' => '@forward "a";', '/math.scss' => '@forward "sass:math" show $pi;'],
            Style::EXPANDED,
            ModuleResolutionException::class,
            'This module and the new module both define a variable named "$value".',
        ],
        'variable-imports-owned-null-before-expanded' => [
            '$value: null; @use "a" as *; .a { value: 1; }',
            ['/a.scss' => '$value: 1;', '/b.scss' => '$value: 1;', '/left.scss' => '@forward "a";', '/right.scss' => '@forward "a";', '/math.scss' => '@forward "sass:math" show $pi;'],
            Style::EXPANDED,
            ModuleResolutionException::class,
            'This module and the new module both define a variable named "$value".',
        ],
        'variable-imports-owned-before-two-expanded' => [
            '$value: 3; @use "a" as *; @use "b" as *; .a { value: $value; }',
            ['/a.scss' => '$value: 1;', '/b.scss' => '$value: 1;', '/left.scss' => '@forward "a";', '/right.scss' => '@forward "a";', '/math.scss' => '@forward "sass:math" show $pi;'],
            Style::EXPANDED,
            ModuleResolutionException::class,
            'This module and the new module both define a variable named "$value".',
        ],
        'variable-imports-owned-after-two-expanded' => [
            '@use "a" as *; @use "b" as *; $value: 3; .a { value: $value; }',
            ['/a.scss' => '$value: 1;', '/b.scss' => '$value: 1;', '/left.scss' => '@forward "a";', '/right.scss' => '@forward "a";', '/math.scss' => '@forward "sass:math" show $pi;'],
            Style::EXPANDED,
            ModuleResolutionException::class,
            'Variable \'value\' is available from multiple global modules.',
        ],
        'variable-imports-same-origin-expanded' => [
            '@use "left" as *; @use "right" as *; .a { value: $value; }',
            ['/a.scss' => '$value: 1;', '/b.scss' => '$value: 1;', '/left.scss' => '@forward "a";', '/right.scss' => '@forward "a";', '/math.scss' => '@forward "sass:math" show $pi;'],
            Style::EXPANDED,
            null,
            <<<'RESULT'
            .a {
              value: 1;
            }
            RESULT,
        ],
        'variable-imports-same-origin-mutated-expanded' => [
            '@use "a"; @use "left" as *; a.$value: 4; @use "right" as *; .a { bare: $value; named: a.$value; }',
            ['/a.scss' => '$value: 1;', '/b.scss' => '$value: 1;', '/left.scss' => '@forward "a";', '/right.scss' => '@forward "a";', '/math.scss' => '@forward "sass:math" show $pi;'],
            Style::EXPANDED,
            null,
            <<<'RESULT'
            .a {
              bare: 4;
              named: 4;
            }
            RESULT,
        ],
        'variable-imports-qualified-update-expanded' => [
            '@use "a"; @use "a" as *; a.$value: 4; .a { bare: $value; named: a.$value; }',
            ['/a.scss' => '$value: 1;', '/b.scss' => '$value: 1;', '/left.scss' => '@forward "a";', '/right.scss' => '@forward "a";', '/math.scss' => '@forward "sass:math" show $pi;'],
            Style::EXPANDED,
            null,
            <<<'RESULT'
            .a {
              bare: 4;
              named: 4;
            }
            RESULT,
        ],
        'variable-imports-bare-update-expanded' => [
            '@use "a"; @use "a" as *; $value: 4; .a { bare: $value; named: a.$value; }',
            ['/a.scss' => '$value: 1;', '/b.scss' => '$value: 1;', '/left.scss' => '@forward "a";', '/right.scss' => '@forward "a";', '/math.scss' => '@forward "sass:math" show $pi;'],
            Style::EXPANDED,
            null,
            <<<'RESULT'
            .a {
              bare: 4;
              named: 4;
            }
            RESULT,
        ],
        'variable-imports-nested-local-expanded' => [
            '@use "a"; @use "a" as *; .a { $value: 4; bare: $value; named: a.$value; } .b { value: $value; }',
            ['/a.scss' => '$value: 1;', '/b.scss' => '$value: 1;', '/left.scss' => '@forward "a";', '/right.scss' => '@forward "a";', '/math.scss' => '@forward "sass:math" show $pi;'],
            Style::EXPANDED,
            null,
            <<<'RESULT'
            .a {
              bare: 4;
              named: 1;
            }
            
            .b {
              value: 1;
            }
            RESULT,
        ],
        'variable-imports-nested-flow-expanded' => [
            '@use "a"; @use "a" as *; @if true { $value: 4; } .a { bare: $value; named: a.$value; }',
            ['/a.scss' => '$value: 1;', '/b.scss' => '$value: 1;', '/left.scss' => '@forward "a";', '/right.scss' => '@forward "a";', '/math.scss' => '@forward "sass:math" show $pi;'],
            Style::EXPANDED,
            null,
            <<<'RESULT'
            .a {
              bare: 1;
              named: 1;
            }
            RESULT,
        ],
        'variable-imports-nested-global-expanded' => [
            '@use "a"; @use "a" as *; .a { $value: 4 !global; bare: $value; named: a.$value; }',
            ['/a.scss' => '$value: 1;', '/b.scss' => '$value: 1;', '/left.scss' => '@forward "a";', '/right.scss' => '@forward "a";', '/math.scss' => '@forward "sass:math" show $pi;'],
            Style::EXPANDED,
            null,
            <<<'RESULT'
            .a {
              bare: 4;
              named: 4;
            }
            RESULT,
        ],
        'variable-imports-nested-shadow-ambiguous-expanded' => [
            '@use "a" as *; @use "b" as *; .a { $value: 4; value: $value; }',
            ['/a.scss' => '$value: 1;', '/b.scss' => '$value: 1;', '/left.scss' => '@forward "a";', '/right.scss' => '@forward "a";', '/math.scss' => '@forward "sass:math" show $pi;'],
            Style::EXPANDED,
            null,
            <<<'RESULT'
            .a {
              value: 4;
            }
            RESULT,
        ],
        'variable-imports-nested-global-ambiguous-expanded' => [
            '@use "a" as *; @use "b" as *; .a { $value: 4 !global; }',
            ['/a.scss' => '$value: 1;', '/b.scss' => '$value: 1;', '/left.scss' => '@forward "a";', '/right.scss' => '@forward "a";', '/math.scss' => '@forward "sass:math" show $pi;'],
            Style::EXPANDED,
            ModuleResolutionException::class,
            'Variable \'value\' is available from multiple global modules.',
        ],
        'variable-imports-default-null-expanded' => [
            '@use "a"; @use "a" as *; $value: 4 !default; .a { bare: $value; named: a.$value; }',
            ['/a.scss' => '$value: null;', '/b.scss' => '$value: 1;', '/left.scss' => '@forward "a";', '/right.scss' => '@forward "a";', '/math.scss' => '@forward "sass:math" show $pi;'],
            Style::EXPANDED,
            null,
            <<<'RESULT'
            .a {
              bare: 4;
              named: 4;
            }
            RESULT,
        ],
        'variable-imports-namespaces-expanded' => [
            '@use "a" as *; @use "callables" as *; .a { value: $value; fn: value(); @include value(); }',
            ['/a.scss' => '$value: 1;', '/b.scss' => '$value: 1;', '/left.scss' => '@forward "a";', '/right.scss' => '@forward "a";', '/math.scss' => '@forward "sass:math" show $pi;', '/callables.scss' => '@function value() { @return 2; } @mixin value() { mixin: 3; }'],
            Style::EXPANDED,
            null,
            <<<'RESULT'
            .a {
              value: 1;
              fn: 2;
              mixin: 3;
            }
            RESULT,
        ],
        'variable-imports-normalized-conflict-expanded' => [
            '@use "a" as *; @use "b" as *; .a { value: $some_name; }',
            ['/a.scss' => '$some_name: 1;', '/b.scss' => '$some-name: 2;', '/left.scss' => '@forward "a";', '/right.scss' => '@forward "a";', '/math.scss' => '@forward "sass:math" show $pi;'],
            Style::EXPANDED,
            ModuleResolutionException::class,
            'Variable \'some-name\' is available from multiple global modules.',
        ],
        'variable-imports-private-not-imported-expanded' => [
            '@use "sass:meta"; @use "a" as *; .a { value: meta.variable-exists("_value"); }',
            ['/a.scss' => '$_value: 1;', '/b.scss' => '$value: 1;', '/left.scss' => '@forward "a";', '/right.scss' => '@forward "a";', '/math.scss' => '@forward "sass:math" show $pi;'],
            Style::EXPANDED,
            null,
            <<<'RESULT'
            .a {
              value: false;
            }
            RESULT,
        ],
        'variable-imports-exists-expanded' => [
            '@use "sass:meta"; @use "a" as *; .a { local: meta.variable-exists("value"); global: meta.global-variable-exists("value"); }',
            ['/a.scss' => '$value: 1;', '/b.scss' => '$value: 1;', '/left.scss' => '@forward "a";', '/right.scss' => '@forward "a";', '/math.scss' => '@forward "sass:math" show $pi;'],
            Style::EXPANDED,
            null,
            <<<'RESULT'
            .a {
              local: true;
              global: true;
            }
            RESULT,
        ],
        'variable-imports-exists-source-line-expanded' => [
            '@use "sass:meta"; @use "a" as *; .a { local: meta.variable-exists("value"); global: meta.global-variable-exists("value"); }',
            ['/a.scss' => '


$value: 1;', '/b.scss' => '$value: 1;', '/left.scss' => '@forward "a";', '/right.scss' => '@forward "a";', '/math.scss' => '@forward "sass:math" show $pi;'],
            Style::EXPANDED,
            null,
            <<<'RESULT'
            .a {
              local: true;
              global: true;
            }
            RESULT,
        ],
        'variable-imports-global-write-missing-expanded' => [
            '@use "a" as *; @use "b" as *; $value: $missing !global;',
            ['/a.scss' => '$value: 1;', '/b.scss' => '$value: 1;', '/left.scss' => '@forward "a";', '/right.scss' => '@forward "a";', '/math.scss' => '@forward "sass:math" show $pi;'],
            Style::EXPANDED,
            UndefinedSymbolException::class,
            'Undefined variable: $missing',
        ],
        'variable-imports-prescan-global-slot-expanded' => [
            '@use "a" as *; @mixin unused() { $value: 2 !global; } .a { value: $value; }',
            ['/a.scss' => '$value: 1;', '/b.scss' => '$value: 1;', '/left.scss' => '@forward "a";', '/right.scss' => '@forward "a";', '/math.scss' => '@forward "sass:math" show $pi;'],
            Style::EXPANDED,
            null,
            <<<'RESULT'
            .a {
              value: 1;
            }
            RESULT,
        ],
        'variable-imports-not-reexported-expanded' => [
            '@use "sass:meta"; @use "wrapper"; .a { value: meta.module-variables("wrapper") == (); }',
            ['/a.scss' => '$value: 1;', '/b.scss' => '$value: 1;', '/left.scss' => '@forward "a";', '/right.scss' => '@forward "a";', '/math.scss' => '@forward "sass:math" show $pi;', '/wrapper.scss' => '@use "a" as *; @use "b" as *;'],
            Style::EXPANDED,
            null,
            <<<'RESULT'
            .a {
              value: true;
            }
            RESULT,
        ],
        'variable-imports-legacy-replacement-expanded' => [
            '@use "a" as *; @import "legacy"; .a { value: $value; }',
            ['/a.scss' => '$value: 1;', '/b.scss' => '$value: 1;', '/left.scss' => '@forward "a";', '/right.scss' => '@forward "a";', '/math.scss' => '@forward "sass:math" show $pi;', '/legacy.scss' => '$value: 7;'],
            Style::EXPANDED,
            null,
            <<<'RESULT'
            .a {
              value: 7;
            }
            RESULT,
        ],
        'variable-imports-legacy-after-ambiguity-expanded' => [
            '@use "a" as *; @use "b" as *; @import "legacy"; .a { value: $value; }',
            ['/a.scss' => '$value: 1;', '/b.scss' => '$value: 1;', '/left.scss' => '@forward "a";', '/right.scss' => '@forward "a";', '/math.scss' => '@forward "sass:math" show $pi;', '/legacy.scss' => '$value: 7;'],
            Style::EXPANDED,
            ModuleResolutionException::class,
            'Variable \'value\' is available from multiple global modules.',
        ],
        'variable-imports-legacy-update-origin-expanded' => [
            '@use "a"; @use "a" as *; @import "legacy"; .a { bare: $value; named: a.$value; }',
            ['/a.scss' => '$value: 1;', '/b.scss' => '$value: 1;', '/left.scss' => '@forward "a";', '/right.scss' => '@forward "a";', '/math.scss' => '@forward "sass:math" show $pi;', '/legacy.scss' => '$value: 7;'],
            Style::EXPANDED,
            null,
            <<<'RESULT'
            .a {
              bare: 7;
              named: 7;
            }
            RESULT,
        ],
        'variable-imports-legacy-read-borrowed-expanded' => [
            '@use "a" as *; @import "legacy";',
            ['/a.scss' => '$value: 1;', '/b.scss' => '$value: 1;', '/left.scss' => '@forward "a";', '/right.scss' => '@forward "a";', '/math.scss' => '@forward "sass:math" show $pi;', '/legacy.scss' => '.a { value: $value; }'],
            Style::EXPANDED,
            null,
            <<<'RESULT'
            .a {
              value: 1;
            }
            RESULT,
        ],
        'variable-imports-legacy-global-update-expanded' => [
            '@import "legacy"; $value: 7 !global; .a { value: $value; }',
            ['/a.scss' => '$value: 1;', '/b.scss' => '$value: 1;', '/left.scss' => '@forward "a";', '/right.scss' => '@forward "a";', '/math.scss' => '@forward "sass:math" show $pi;', '/legacy.scss' => '$value: 1;'],
            Style::EXPANDED,
            null,
            <<<'RESULT'
            .a {
              value: 7;
            }
            RESULT,
        ],
        'variable-imports-math-read-expanded' => [
            '@use "math" as *; .a { value: $pi; }',
            ['/a.scss' => '$value: 1;', '/b.scss' => '$value: 1;', '/left.scss' => '@forward "a";', '/right.scss' => '@forward "a";', '/math.scss' => '@forward "sass:math" show $pi;'],
            Style::EXPANDED,
            null,
            <<<'RESULT'
            .a {
              value: 3.1415926536;
            }
            RESULT,
        ],
        'variable-imports-math-write-expanded' => [
            '@use "math" as *; $pi: 2;',
            ['/a.scss' => '$value: 1;', '/b.scss' => '$value: 1;', '/left.scss' => '@forward "a";', '/right.scss' => '@forward "a";', '/math.scss' => '@forward "sass:math" show $pi;'],
            Style::EXPANDED,
            CannotModifyBuiltInVariableException::class,
            'Cannot modify built-in variable.',
        ],
        'variable-imports-math-global-expanded' => [
            '@use "math" as *; $pi: 2 !global;',
            ['/a.scss' => '$value: 1;', '/b.scss' => '$value: 1;', '/left.scss' => '@forward "a";', '/right.scss' => '@forward "a";', '/math.scss' => '@forward "sass:math" show $pi;'],
            Style::EXPANDED,
            CannotModifyBuiltInVariableException::class,
            'Cannot modify built-in variable.',
        ],
        'variable-imports-math-default-expanded' => [
            '@use "math" as *; $pi: $missing !default; .a { value: $pi; }',
            ['/a.scss' => '$value: 1;', '/b.scss' => '$value: 1;', '/left.scss' => '@forward "a";', '/right.scss' => '@forward "a";', '/math.scss' => '@forward "sass:math" show $pi;'],
            Style::EXPANDED,
            null,
            <<<'RESULT'
            .a {
              value: 3.1415926536;
            }
            RESULT,
        ],
        'variable-imports-math-write-missing-expanded' => [
            '@use "math" as *; $pi: $missing;',
            ['/a.scss' => '$value: 1;', '/b.scss' => '$value: 1;', '/left.scss' => '@forward "a";', '/right.scss' => '@forward "a";', '/math.scss' => '@forward "sass:math" show $pi;'],
            Style::EXPANDED,
            UndefinedSymbolException::class,
            'Undefined variable: $missing',
        ],
        'variable-imports-math-nested-local-expanded' => [
            '@use "math" as *; .a { $pi: 2; value: $pi; }',
            ['/a.scss' => '$value: 1;', '/b.scss' => '$value: 1;', '/left.scss' => '@forward "a";', '/right.scss' => '@forward "a";', '/math.scss' => '@forward "sass:math" show $pi;'],
            Style::EXPANDED,
            null,
            <<<'RESULT'
            .a {
              value: 2;
            }
            RESULT,
        ],
        'variable-imports-math-nested-global-expanded' => [
            '@use "math" as *; .a { $pi: 2 !global; }',
            ['/a.scss' => '$value: 1;', '/b.scss' => '$value: 1;', '/left.scss' => '@forward "a";', '/right.scss' => '@forward "a";', '/math.scss' => '@forward "sass:math" show $pi;'],
            Style::EXPANDED,
            CannotModifyBuiltInVariableException::class,
            'Cannot modify built-in variable.',
        ],
        'variable-imports-direct-math-read-expanded' => [
            '@use "sass:math" as *; .a { value: $pi; }',
            ['/a.scss' => '$value: 1;', '/b.scss' => '$value: 1;', '/left.scss' => '@forward "a";', '/right.scss' => '@forward "a";', '/math.scss' => '@forward "sass:math" show $pi;'],
            Style::EXPANDED,
            null,
            <<<'RESULT'
            .a {
              value: 3.1415926536;
            }
            RESULT,
        ],
        'variable-imports-direct-math-write-expanded' => [
            '@use "sass:math" as *; $pi: 2;',
            ['/a.scss' => '$value: 1;', '/b.scss' => '$value: 1;', '/left.scss' => '@forward "a";', '/right.scss' => '@forward "a";', '/math.scss' => '@forward "sass:math" show $pi;'],
            Style::EXPANDED,
            CannotModifyBuiltInVariableException::class,
            'Cannot modify built-in variable.',
        ],
        'variable-imports-direct-math-global-expanded' => [
            '@use "sass:math" as *; $pi: 2 !global;',
            ['/a.scss' => '$value: 1;', '/b.scss' => '$value: 1;', '/left.scss' => '@forward "a";', '/right.scss' => '@forward "a";', '/math.scss' => '@forward "sass:math" show $pi;'],
            Style::EXPANDED,
            CannotModifyBuiltInVariableException::class,
            'Cannot modify built-in variable.',
        ],
        'variable-imports-direct-math-default-expanded' => [
            '@use "sass:math" as *; $pi: $missing !default; .a { value: $pi; }',
            ['/a.scss' => '$value: 1;', '/b.scss' => '$value: 1;', '/left.scss' => '@forward "a";', '/right.scss' => '@forward "a";', '/math.scss' => '@forward "sass:math" show $pi;'],
            Style::EXPANDED,
            null,
            <<<'RESULT'
            .a {
              value: 3.1415926536;
            }
            RESULT,
        ],
        'variable-imports-direct-math-write-missing-expanded' => [
            '@use "sass:math" as *; $pi: $missing;',
            ['/a.scss' => '$value: 1;', '/b.scss' => '$value: 1;', '/left.scss' => '@forward "a";', '/right.scss' => '@forward "a";', '/math.scss' => '@forward "sass:math" show $pi;'],
            Style::EXPANDED,
            UndefinedSymbolException::class,
            'Undefined variable: $missing',
        ],
        'variable-imports-direct-math-nested-local-expanded' => [
            '@use "sass:math" as *; .a { $pi: 2; value: $pi; }',
            ['/a.scss' => '$value: 1;', '/b.scss' => '$value: 1;', '/left.scss' => '@forward "a";', '/right.scss' => '@forward "a";', '/math.scss' => '@forward "sass:math" show $pi;'],
            Style::EXPANDED,
            null,
            <<<'RESULT'
            .a {
              value: 2;
            }
            RESULT,
        ],
        'variable-imports-direct-math-nested-global-expanded' => [
            '@use "sass:math" as *; .a { $pi: 2 !global; }',
            ['/a.scss' => '$value: 1;', '/b.scss' => '$value: 1;', '/left.scss' => '@forward "a";', '/right.scss' => '@forward "a";', '/math.scss' => '@forward "sass:math" show $pi;'],
            Style::EXPANDED,
            CannotModifyBuiltInVariableException::class,
            'Cannot modify built-in variable.',
        ],
        'variable-imports-builtin-user-conflict-unused-expanded' => [
            '@use "sass:math" as *; @use "pi" as *; .a { value: 1; }',
            ['/a.scss' => '$value: 1;', '/b.scss' => '$value: 1;', '/left.scss' => '@forward "a";', '/right.scss' => '@forward "a";', '/math.scss' => '@forward "sass:math" show $pi;', '/pi.scss' => '$pi: 3;'],
            Style::EXPANDED,
            null,
            <<<'RESULT'
            .a {
              value: 1;
            }
            RESULT,
        ],
        'variable-imports-builtin-user-conflict-read-expanded' => [
            '@use "sass:math" as *; @use "pi" as *; .a { value: $pi; }',
            ['/a.scss' => '$value: 1;', '/b.scss' => '$value: 1;', '/left.scss' => '@forward "a";', '/right.scss' => '@forward "a";', '/math.scss' => '@forward "sass:math" show $pi;', '/pi.scss' => '$pi: 3;'],
            Style::EXPANDED,
            ModuleResolutionException::class,
            'Variable \'pi\' is available from multiple global modules.',
        ],
        'variable-imports-builtin-same-origin-expanded' => [
            '@use "sass:math" as *; @use "math" as *; .a { value: $pi; }',
            ['/a.scss' => '$value: 1;', '/b.scss' => '$value: 1;', '/left.scss' => '@forward "a";', '/right.scss' => '@forward "a";', '/math.scss' => '@forward "sass:math" show $pi;'],
            Style::EXPANDED,
            null,
            <<<'RESULT'
            .a {
              value: 3.1415926536;
            }
            RESULT,
        ],
        'variable-imports-a-b-unused-compressed' => [
            '@use "sass:meta"; @use "a" as *; @use "b" as *;.a { value: 2; }',
            ['/a.scss' => '$value: 1;', '/b.scss' => '$value: 1;', '/left.scss' => '@forward "a";', '/right.scss' => '@forward "a";', '/math.scss' => '@forward "sass:math" show $pi;'],
            Style::COMPRESSED,
            null,
            '.a{value:2}',
        ],
        'variable-imports-a-b-read-compressed' => [
            '@use "sass:meta"; @use "a" as *; @use "b" as *;.a { value: $value; }',
            ['/a.scss' => '$value: 1;', '/b.scss' => '$value: 1;', '/left.scss' => '@forward "a";', '/right.scss' => '@forward "a";', '/math.scss' => '@forward "sass:math" show $pi;'],
            Style::COMPRESSED,
            ModuleResolutionException::class,
            'Variable \'value\' is available from multiple global modules.',
        ],
        'variable-imports-a-b-exists-compressed' => [
            '@use "sass:meta"; @use "a" as *; @use "b" as *;.a { value: meta.variable-exists("value"); }',
            ['/a.scss' => '$value: 1;', '/b.scss' => '$value: 1;', '/left.scss' => '@forward "a";', '/right.scss' => '@forward "a";', '/math.scss' => '@forward "sass:math" show $pi;'],
            Style::COMPRESSED,
            ModuleResolutionException::class,
            'Variable \'value\' is available from multiple global modules.',
        ],
        'variable-imports-a-b-global-exists-compressed' => [
            '@use "sass:meta"; @use "a" as *; @use "b" as *;.a { value: meta.global-variable-exists("value"); }',
            ['/a.scss' => '$value: 1;', '/b.scss' => '$value: 1;', '/left.scss' => '@forward "a";', '/right.scss' => '@forward "a";', '/math.scss' => '@forward "sass:math" show $pi;'],
            Style::COMPRESSED,
            ModuleResolutionException::class,
            'Variable \'value\' is available from multiple global modules.',
        ],
        'variable-imports-a-b-write-compressed' => [
            '@use "sass:meta"; @use "a" as *; @use "b" as *;$value: 2;',
            ['/a.scss' => '$value: 1;', '/b.scss' => '$value: 1;', '/left.scss' => '@forward "a";', '/right.scss' => '@forward "a";', '/math.scss' => '@forward "sass:math" show $pi;'],
            Style::COMPRESSED,
            ModuleResolutionException::class,
            'Variable \'value\' is available from multiple global modules.',
        ],
        'variable-imports-a-b-write-missing-compressed' => [
            '@use "sass:meta"; @use "a" as *; @use "b" as *;$value: $missing;',
            ['/a.scss' => '$value: 1;', '/b.scss' => '$value: 1;', '/left.scss' => '@forward "a";', '/right.scss' => '@forward "a";', '/math.scss' => '@forward "sass:math" show $pi;'],
            Style::COMPRESSED,
            UndefinedSymbolException::class,
            'Undefined variable: $missing',
        ],
        'variable-imports-a-b-default-compressed' => [
            '@use "sass:meta"; @use "a" as *; @use "b" as *;$value: 2 !default;',
            ['/a.scss' => '$value: 1;', '/b.scss' => '$value: 1;', '/left.scss' => '@forward "a";', '/right.scss' => '@forward "a";', '/math.scss' => '@forward "sass:math" show $pi;'],
            Style::COMPRESSED,
            ModuleResolutionException::class,
            'Variable \'value\' is available from multiple global modules.',
        ],
        'variable-imports-a-b-default-missing-compressed' => [
            '@use "sass:meta"; @use "a" as *; @use "b" as *;$value: $missing !default;',
            ['/a.scss' => '$value: 1;', '/b.scss' => '$value: 1;', '/left.scss' => '@forward "a";', '/right.scss' => '@forward "a";', '/math.scss' => '@forward "sass:math" show $pi;'],
            Style::COMPRESSED,
            ModuleResolutionException::class,
            'Variable \'value\' is available from multiple global modules.',
        ],
        'variable-imports-a-b-global-compressed' => [
            '@use "sass:meta"; @use "a" as *; @use "b" as *;$value: 2 !global;',
            ['/a.scss' => '$value: 1;', '/b.scss' => '$value: 1;', '/left.scss' => '@forward "a";', '/right.scss' => '@forward "a";', '/math.scss' => '@forward "sass:math" show $pi;'],
            Style::COMPRESSED,
            ModuleResolutionException::class,
            'Variable \'value\' is available from multiple global modules.',
        ],
        'variable-imports-b-a-unused-compressed' => [
            '@use "sass:meta"; @use "b" as *; @use "a" as *;.a { value: 2; }',
            ['/a.scss' => '$value: 1;', '/b.scss' => '$value: 1;', '/left.scss' => '@forward "a";', '/right.scss' => '@forward "a";', '/math.scss' => '@forward "sass:math" show $pi;'],
            Style::COMPRESSED,
            null,
            '.a{value:2}',
        ],
        'variable-imports-b-a-read-compressed' => [
            '@use "sass:meta"; @use "b" as *; @use "a" as *;.a { value: $value; }',
            ['/a.scss' => '$value: 1;', '/b.scss' => '$value: 1;', '/left.scss' => '@forward "a";', '/right.scss' => '@forward "a";', '/math.scss' => '@forward "sass:math" show $pi;'],
            Style::COMPRESSED,
            ModuleResolutionException::class,
            'Variable \'value\' is available from multiple global modules.',
        ],
        'variable-imports-b-a-exists-compressed' => [
            '@use "sass:meta"; @use "b" as *; @use "a" as *;.a { value: meta.variable-exists("value"); }',
            ['/a.scss' => '$value: 1;', '/b.scss' => '$value: 1;', '/left.scss' => '@forward "a";', '/right.scss' => '@forward "a";', '/math.scss' => '@forward "sass:math" show $pi;'],
            Style::COMPRESSED,
            ModuleResolutionException::class,
            'Variable \'value\' is available from multiple global modules.',
        ],
        'variable-imports-b-a-global-exists-compressed' => [
            '@use "sass:meta"; @use "b" as *; @use "a" as *;.a { value: meta.global-variable-exists("value"); }',
            ['/a.scss' => '$value: 1;', '/b.scss' => '$value: 1;', '/left.scss' => '@forward "a";', '/right.scss' => '@forward "a";', '/math.scss' => '@forward "sass:math" show $pi;'],
            Style::COMPRESSED,
            ModuleResolutionException::class,
            'Variable \'value\' is available from multiple global modules.',
        ],
        'variable-imports-b-a-write-compressed' => [
            '@use "sass:meta"; @use "b" as *; @use "a" as *;$value: 2;',
            ['/a.scss' => '$value: 1;', '/b.scss' => '$value: 1;', '/left.scss' => '@forward "a";', '/right.scss' => '@forward "a";', '/math.scss' => '@forward "sass:math" show $pi;'],
            Style::COMPRESSED,
            ModuleResolutionException::class,
            'Variable \'value\' is available from multiple global modules.',
        ],
        'variable-imports-b-a-write-missing-compressed' => [
            '@use "sass:meta"; @use "b" as *; @use "a" as *;$value: $missing;',
            ['/a.scss' => '$value: 1;', '/b.scss' => '$value: 1;', '/left.scss' => '@forward "a";', '/right.scss' => '@forward "a";', '/math.scss' => '@forward "sass:math" show $pi;'],
            Style::COMPRESSED,
            UndefinedSymbolException::class,
            'Undefined variable: $missing',
        ],
        'variable-imports-b-a-default-compressed' => [
            '@use "sass:meta"; @use "b" as *; @use "a" as *;$value: 2 !default;',
            ['/a.scss' => '$value: 1;', '/b.scss' => '$value: 1;', '/left.scss' => '@forward "a";', '/right.scss' => '@forward "a";', '/math.scss' => '@forward "sass:math" show $pi;'],
            Style::COMPRESSED,
            ModuleResolutionException::class,
            'Variable \'value\' is available from multiple global modules.',
        ],
        'variable-imports-b-a-default-missing-compressed' => [
            '@use "sass:meta"; @use "b" as *; @use "a" as *;$value: $missing !default;',
            ['/a.scss' => '$value: 1;', '/b.scss' => '$value: 1;', '/left.scss' => '@forward "a";', '/right.scss' => '@forward "a";', '/math.scss' => '@forward "sass:math" show $pi;'],
            Style::COMPRESSED,
            ModuleResolutionException::class,
            'Variable \'value\' is available from multiple global modules.',
        ],
        'variable-imports-b-a-global-compressed' => [
            '@use "sass:meta"; @use "b" as *; @use "a" as *;$value: 2 !global;',
            ['/a.scss' => '$value: 1;', '/b.scss' => '$value: 1;', '/left.scss' => '@forward "a";', '/right.scss' => '@forward "a";', '/math.scss' => '@forward "sass:math" show $pi;'],
            Style::COMPRESSED,
            ModuleResolutionException::class,
            'Variable \'value\' is available from multiple global modules.',
        ],
        'variable-imports-owned-before-compressed' => [
            '$value: 3; @use "a" as *; .a { value: $value; }',
            ['/a.scss' => '$value: 1;', '/b.scss' => '$value: 1;', '/left.scss' => '@forward "a";', '/right.scss' => '@forward "a";', '/math.scss' => '@forward "sass:math" show $pi;'],
            Style::COMPRESSED,
            ModuleResolutionException::class,
            'This module and the new module both define a variable named "$value".',
        ],
        'variable-imports-owned-before-unused-compressed' => [
            '$value: 3; @use "a" as *; .a { value: 1; }',
            ['/a.scss' => '$value: 1;', '/b.scss' => '$value: 1;', '/left.scss' => '@forward "a";', '/right.scss' => '@forward "a";', '/math.scss' => '@forward "sass:math" show $pi;'],
            Style::COMPRESSED,
            ModuleResolutionException::class,
            'This module and the new module both define a variable named "$value".',
        ],
        'variable-imports-owned-null-before-compressed' => [
            '$value: null; @use "a" as *; .a { value: 1; }',
            ['/a.scss' => '$value: 1;', '/b.scss' => '$value: 1;', '/left.scss' => '@forward "a";', '/right.scss' => '@forward "a";', '/math.scss' => '@forward "sass:math" show $pi;'],
            Style::COMPRESSED,
            ModuleResolutionException::class,
            'This module and the new module both define a variable named "$value".',
        ],
        'variable-imports-owned-before-two-compressed' => [
            '$value: 3; @use "a" as *; @use "b" as *; .a { value: $value; }',
            ['/a.scss' => '$value: 1;', '/b.scss' => '$value: 1;', '/left.scss' => '@forward "a";', '/right.scss' => '@forward "a";', '/math.scss' => '@forward "sass:math" show $pi;'],
            Style::COMPRESSED,
            ModuleResolutionException::class,
            'This module and the new module both define a variable named "$value".',
        ],
        'variable-imports-owned-after-two-compressed' => [
            '@use "a" as *; @use "b" as *; $value: 3; .a { value: $value; }',
            ['/a.scss' => '$value: 1;', '/b.scss' => '$value: 1;', '/left.scss' => '@forward "a";', '/right.scss' => '@forward "a";', '/math.scss' => '@forward "sass:math" show $pi;'],
            Style::COMPRESSED,
            ModuleResolutionException::class,
            'Variable \'value\' is available from multiple global modules.',
        ],
        'variable-imports-same-origin-compressed' => [
            '@use "left" as *; @use "right" as *; .a { value: $value; }',
            ['/a.scss' => '$value: 1;', '/b.scss' => '$value: 1;', '/left.scss' => '@forward "a";', '/right.scss' => '@forward "a";', '/math.scss' => '@forward "sass:math" show $pi;'],
            Style::COMPRESSED,
            null,
            '.a{value:1}',
        ],
        'variable-imports-same-origin-mutated-compressed' => [
            '@use "a"; @use "left" as *; a.$value: 4; @use "right" as *; .a { bare: $value; named: a.$value; }',
            ['/a.scss' => '$value: 1;', '/b.scss' => '$value: 1;', '/left.scss' => '@forward "a";', '/right.scss' => '@forward "a";', '/math.scss' => '@forward "sass:math" show $pi;'],
            Style::COMPRESSED,
            null,
            '.a{bare:4;named:4}',
        ],
        'variable-imports-qualified-update-compressed' => [
            '@use "a"; @use "a" as *; a.$value: 4; .a { bare: $value; named: a.$value; }',
            ['/a.scss' => '$value: 1;', '/b.scss' => '$value: 1;', '/left.scss' => '@forward "a";', '/right.scss' => '@forward "a";', '/math.scss' => '@forward "sass:math" show $pi;'],
            Style::COMPRESSED,
            null,
            '.a{bare:4;named:4}',
        ],
        'variable-imports-bare-update-compressed' => [
            '@use "a"; @use "a" as *; $value: 4; .a { bare: $value; named: a.$value; }',
            ['/a.scss' => '$value: 1;', '/b.scss' => '$value: 1;', '/left.scss' => '@forward "a";', '/right.scss' => '@forward "a";', '/math.scss' => '@forward "sass:math" show $pi;'],
            Style::COMPRESSED,
            null,
            '.a{bare:4;named:4}',
        ],
        'variable-imports-nested-local-compressed' => [
            '@use "a"; @use "a" as *; .a { $value: 4; bare: $value; named: a.$value; } .b { value: $value; }',
            ['/a.scss' => '$value: 1;', '/b.scss' => '$value: 1;', '/left.scss' => '@forward "a";', '/right.scss' => '@forward "a";', '/math.scss' => '@forward "sass:math" show $pi;'],
            Style::COMPRESSED,
            null,
            '.a{bare:4;named:1}.b{value:1}',
        ],
        'variable-imports-nested-flow-compressed' => [
            '@use "a"; @use "a" as *; @if true { $value: 4; } .a { bare: $value; named: a.$value; }',
            ['/a.scss' => '$value: 1;', '/b.scss' => '$value: 1;', '/left.scss' => '@forward "a";', '/right.scss' => '@forward "a";', '/math.scss' => '@forward "sass:math" show $pi;'],
            Style::COMPRESSED,
            null,
            '.a{bare:1;named:1}',
        ],
        'variable-imports-nested-global-compressed' => [
            '@use "a"; @use "a" as *; .a { $value: 4 !global; bare: $value; named: a.$value; }',
            ['/a.scss' => '$value: 1;', '/b.scss' => '$value: 1;', '/left.scss' => '@forward "a";', '/right.scss' => '@forward "a";', '/math.scss' => '@forward "sass:math" show $pi;'],
            Style::COMPRESSED,
            null,
            '.a{bare:4;named:4}',
        ],
        'variable-imports-nested-shadow-ambiguous-compressed' => [
            '@use "a" as *; @use "b" as *; .a { $value: 4; value: $value; }',
            ['/a.scss' => '$value: 1;', '/b.scss' => '$value: 1;', '/left.scss' => '@forward "a";', '/right.scss' => '@forward "a";', '/math.scss' => '@forward "sass:math" show $pi;'],
            Style::COMPRESSED,
            null,
            '.a{value:4}',
        ],
        'variable-imports-nested-global-ambiguous-compressed' => [
            '@use "a" as *; @use "b" as *; .a { $value: 4 !global; }',
            ['/a.scss' => '$value: 1;', '/b.scss' => '$value: 1;', '/left.scss' => '@forward "a";', '/right.scss' => '@forward "a";', '/math.scss' => '@forward "sass:math" show $pi;'],
            Style::COMPRESSED,
            ModuleResolutionException::class,
            'Variable \'value\' is available from multiple global modules.',
        ],
        'variable-imports-default-null-compressed' => [
            '@use "a"; @use "a" as *; $value: 4 !default; .a { bare: $value; named: a.$value; }',
            ['/a.scss' => '$value: null;', '/b.scss' => '$value: 1;', '/left.scss' => '@forward "a";', '/right.scss' => '@forward "a";', '/math.scss' => '@forward "sass:math" show $pi;'],
            Style::COMPRESSED,
            null,
            '.a{bare:4;named:4}',
        ],
        'variable-imports-namespaces-compressed' => [
            '@use "a" as *; @use "callables" as *; .a { value: $value; fn: value(); @include value(); }',
            ['/a.scss' => '$value: 1;', '/b.scss' => '$value: 1;', '/left.scss' => '@forward "a";', '/right.scss' => '@forward "a";', '/math.scss' => '@forward "sass:math" show $pi;', '/callables.scss' => '@function value() { @return 2; } @mixin value() { mixin: 3; }'],
            Style::COMPRESSED,
            null,
            '.a{value:1;fn:2;mixin:3}',
        ],
        'variable-imports-normalized-conflict-compressed' => [
            '@use "a" as *; @use "b" as *; .a { value: $some_name; }',
            ['/a.scss' => '$some_name: 1;', '/b.scss' => '$some-name: 2;', '/left.scss' => '@forward "a";', '/right.scss' => '@forward "a";', '/math.scss' => '@forward "sass:math" show $pi;'],
            Style::COMPRESSED,
            ModuleResolutionException::class,
            'Variable \'some-name\' is available from multiple global modules.',
        ],
        'variable-imports-private-not-imported-compressed' => [
            '@use "sass:meta"; @use "a" as *; .a { value: meta.variable-exists("_value"); }',
            ['/a.scss' => '$_value: 1;', '/b.scss' => '$value: 1;', '/left.scss' => '@forward "a";', '/right.scss' => '@forward "a";', '/math.scss' => '@forward "sass:math" show $pi;'],
            Style::COMPRESSED,
            null,
            '.a{value:false}',
        ],
        'variable-imports-exists-compressed' => [
            '@use "sass:meta"; @use "a" as *; .a { local: meta.variable-exists("value"); global: meta.global-variable-exists("value"); }',
            ['/a.scss' => '$value: 1;', '/b.scss' => '$value: 1;', '/left.scss' => '@forward "a";', '/right.scss' => '@forward "a";', '/math.scss' => '@forward "sass:math" show $pi;'],
            Style::COMPRESSED,
            null,
            '.a{local:true;global:true}',
        ],
        'variable-imports-exists-source-line-compressed' => [
            '@use "sass:meta"; @use "a" as *; .a { local: meta.variable-exists("value"); global: meta.global-variable-exists("value"); }',
            ['/a.scss' => '


$value: 1;', '/b.scss' => '$value: 1;', '/left.scss' => '@forward "a";', '/right.scss' => '@forward "a";', '/math.scss' => '@forward "sass:math" show $pi;'],
            Style::COMPRESSED,
            null,
            '.a{local:true;global:true}',
        ],
        'variable-imports-global-write-missing-compressed' => [
            '@use "a" as *; @use "b" as *; $value: $missing !global;',
            ['/a.scss' => '$value: 1;', '/b.scss' => '$value: 1;', '/left.scss' => '@forward "a";', '/right.scss' => '@forward "a";', '/math.scss' => '@forward "sass:math" show $pi;'],
            Style::COMPRESSED,
            UndefinedSymbolException::class,
            'Undefined variable: $missing',
        ],
        'variable-imports-prescan-global-slot-compressed' => [
            '@use "a" as *; @mixin unused() { $value: 2 !global; } .a { value: $value; }',
            ['/a.scss' => '$value: 1;', '/b.scss' => '$value: 1;', '/left.scss' => '@forward "a";', '/right.scss' => '@forward "a";', '/math.scss' => '@forward "sass:math" show $pi;'],
            Style::COMPRESSED,
            null,
            '.a{value:1}',
        ],
        'variable-imports-not-reexported-compressed' => [
            '@use "sass:meta"; @use "wrapper"; .a { value: meta.module-variables("wrapper") == (); }',
            ['/a.scss' => '$value: 1;', '/b.scss' => '$value: 1;', '/left.scss' => '@forward "a";', '/right.scss' => '@forward "a";', '/math.scss' => '@forward "sass:math" show $pi;', '/wrapper.scss' => '@use "a" as *; @use "b" as *;'],
            Style::COMPRESSED,
            null,
            '.a{value:true}',
        ],
        'variable-imports-legacy-replacement-compressed' => [
            '@use "a" as *; @import "legacy"; .a { value: $value; }',
            ['/a.scss' => '$value: 1;', '/b.scss' => '$value: 1;', '/left.scss' => '@forward "a";', '/right.scss' => '@forward "a";', '/math.scss' => '@forward "sass:math" show $pi;', '/legacy.scss' => '$value: 7;'],
            Style::COMPRESSED,
            null,
            '.a{value:7}',
        ],
        'variable-imports-legacy-after-ambiguity-compressed' => [
            '@use "a" as *; @use "b" as *; @import "legacy"; .a { value: $value; }',
            ['/a.scss' => '$value: 1;', '/b.scss' => '$value: 1;', '/left.scss' => '@forward "a";', '/right.scss' => '@forward "a";', '/math.scss' => '@forward "sass:math" show $pi;', '/legacy.scss' => '$value: 7;'],
            Style::COMPRESSED,
            ModuleResolutionException::class,
            'Variable \'value\' is available from multiple global modules.',
        ],
        'variable-imports-legacy-update-origin-compressed' => [
            '@use "a"; @use "a" as *; @import "legacy"; .a { bare: $value; named: a.$value; }',
            ['/a.scss' => '$value: 1;', '/b.scss' => '$value: 1;', '/left.scss' => '@forward "a";', '/right.scss' => '@forward "a";', '/math.scss' => '@forward "sass:math" show $pi;', '/legacy.scss' => '$value: 7;'],
            Style::COMPRESSED,
            null,
            '.a{bare:7;named:7}',
        ],
        'variable-imports-legacy-read-borrowed-compressed' => [
            '@use "a" as *; @import "legacy";',
            ['/a.scss' => '$value: 1;', '/b.scss' => '$value: 1;', '/left.scss' => '@forward "a";', '/right.scss' => '@forward "a";', '/math.scss' => '@forward "sass:math" show $pi;', '/legacy.scss' => '.a { value: $value; }'],
            Style::COMPRESSED,
            null,
            '.a{value:1}',
        ],
        'variable-imports-legacy-global-update-compressed' => [
            '@import "legacy"; $value: 7 !global; .a { value: $value; }',
            ['/a.scss' => '$value: 1;', '/b.scss' => '$value: 1;', '/left.scss' => '@forward "a";', '/right.scss' => '@forward "a";', '/math.scss' => '@forward "sass:math" show $pi;', '/legacy.scss' => '$value: 1;'],
            Style::COMPRESSED,
            null,
            '.a{value:7}',
        ],
        'variable-imports-math-read-compressed' => [
            '@use "math" as *; .a { value: $pi; }',
            ['/a.scss' => '$value: 1;', '/b.scss' => '$value: 1;', '/left.scss' => '@forward "a";', '/right.scss' => '@forward "a";', '/math.scss' => '@forward "sass:math" show $pi;'],
            Style::COMPRESSED,
            null,
            '.a{value:3.1415926536}',
        ],
        'variable-imports-math-write-compressed' => [
            '@use "math" as *; $pi: 2;',
            ['/a.scss' => '$value: 1;', '/b.scss' => '$value: 1;', '/left.scss' => '@forward "a";', '/right.scss' => '@forward "a";', '/math.scss' => '@forward "sass:math" show $pi;'],
            Style::COMPRESSED,
            CannotModifyBuiltInVariableException::class,
            'Cannot modify built-in variable.',
        ],
        'variable-imports-math-global-compressed' => [
            '@use "math" as *; $pi: 2 !global;',
            ['/a.scss' => '$value: 1;', '/b.scss' => '$value: 1;', '/left.scss' => '@forward "a";', '/right.scss' => '@forward "a";', '/math.scss' => '@forward "sass:math" show $pi;'],
            Style::COMPRESSED,
            CannotModifyBuiltInVariableException::class,
            'Cannot modify built-in variable.',
        ],
        'variable-imports-math-default-compressed' => [
            '@use "math" as *; $pi: $missing !default; .a { value: $pi; }',
            ['/a.scss' => '$value: 1;', '/b.scss' => '$value: 1;', '/left.scss' => '@forward "a";', '/right.scss' => '@forward "a";', '/math.scss' => '@forward "sass:math" show $pi;'],
            Style::COMPRESSED,
            null,
            '.a{value:3.1415926536}',
        ],
        'variable-imports-math-write-missing-compressed' => [
            '@use "math" as *; $pi: $missing;',
            ['/a.scss' => '$value: 1;', '/b.scss' => '$value: 1;', '/left.scss' => '@forward "a";', '/right.scss' => '@forward "a";', '/math.scss' => '@forward "sass:math" show $pi;'],
            Style::COMPRESSED,
            UndefinedSymbolException::class,
            'Undefined variable: $missing',
        ],
        'variable-imports-math-nested-local-compressed' => [
            '@use "math" as *; .a { $pi: 2; value: $pi; }',
            ['/a.scss' => '$value: 1;', '/b.scss' => '$value: 1;', '/left.scss' => '@forward "a";', '/right.scss' => '@forward "a";', '/math.scss' => '@forward "sass:math" show $pi;'],
            Style::COMPRESSED,
            null,
            '.a{value:2}',
        ],
        'variable-imports-math-nested-global-compressed' => [
            '@use "math" as *; .a { $pi: 2 !global; }',
            ['/a.scss' => '$value: 1;', '/b.scss' => '$value: 1;', '/left.scss' => '@forward "a";', '/right.scss' => '@forward "a";', '/math.scss' => '@forward "sass:math" show $pi;'],
            Style::COMPRESSED,
            CannotModifyBuiltInVariableException::class,
            'Cannot modify built-in variable.',
        ],
        'variable-imports-direct-math-read-compressed' => [
            '@use "sass:math" as *; .a { value: $pi; }',
            ['/a.scss' => '$value: 1;', '/b.scss' => '$value: 1;', '/left.scss' => '@forward "a";', '/right.scss' => '@forward "a";', '/math.scss' => '@forward "sass:math" show $pi;'],
            Style::COMPRESSED,
            null,
            '.a{value:3.1415926536}',
        ],
        'variable-imports-direct-math-write-compressed' => [
            '@use "sass:math" as *; $pi: 2;',
            ['/a.scss' => '$value: 1;', '/b.scss' => '$value: 1;', '/left.scss' => '@forward "a";', '/right.scss' => '@forward "a";', '/math.scss' => '@forward "sass:math" show $pi;'],
            Style::COMPRESSED,
            CannotModifyBuiltInVariableException::class,
            'Cannot modify built-in variable.',
        ],
        'variable-imports-direct-math-global-compressed' => [
            '@use "sass:math" as *; $pi: 2 !global;',
            ['/a.scss' => '$value: 1;', '/b.scss' => '$value: 1;', '/left.scss' => '@forward "a";', '/right.scss' => '@forward "a";', '/math.scss' => '@forward "sass:math" show $pi;'],
            Style::COMPRESSED,
            CannotModifyBuiltInVariableException::class,
            'Cannot modify built-in variable.',
        ],
        'variable-imports-direct-math-default-compressed' => [
            '@use "sass:math" as *; $pi: $missing !default; .a { value: $pi; }',
            ['/a.scss' => '$value: 1;', '/b.scss' => '$value: 1;', '/left.scss' => '@forward "a";', '/right.scss' => '@forward "a";', '/math.scss' => '@forward "sass:math" show $pi;'],
            Style::COMPRESSED,
            null,
            '.a{value:3.1415926536}',
        ],
        'variable-imports-direct-math-write-missing-compressed' => [
            '@use "sass:math" as *; $pi: $missing;',
            ['/a.scss' => '$value: 1;', '/b.scss' => '$value: 1;', '/left.scss' => '@forward "a";', '/right.scss' => '@forward "a";', '/math.scss' => '@forward "sass:math" show $pi;'],
            Style::COMPRESSED,
            UndefinedSymbolException::class,
            'Undefined variable: $missing',
        ],
        'variable-imports-direct-math-nested-local-compressed' => [
            '@use "sass:math" as *; .a { $pi: 2; value: $pi; }',
            ['/a.scss' => '$value: 1;', '/b.scss' => '$value: 1;', '/left.scss' => '@forward "a";', '/right.scss' => '@forward "a";', '/math.scss' => '@forward "sass:math" show $pi;'],
            Style::COMPRESSED,
            null,
            '.a{value:2}',
        ],
        'variable-imports-direct-math-nested-global-compressed' => [
            '@use "sass:math" as *; .a { $pi: 2 !global; }',
            ['/a.scss' => '$value: 1;', '/b.scss' => '$value: 1;', '/left.scss' => '@forward "a";', '/right.scss' => '@forward "a";', '/math.scss' => '@forward "sass:math" show $pi;'],
            Style::COMPRESSED,
            CannotModifyBuiltInVariableException::class,
            'Cannot modify built-in variable.',
        ],
        'variable-imports-builtin-user-conflict-unused-compressed' => [
            '@use "sass:math" as *; @use "pi" as *; .a { value: 1; }',
            ['/a.scss' => '$value: 1;', '/b.scss' => '$value: 1;', '/left.scss' => '@forward "a";', '/right.scss' => '@forward "a";', '/math.scss' => '@forward "sass:math" show $pi;', '/pi.scss' => '$pi: 3;'],
            Style::COMPRESSED,
            null,
            '.a{value:1}',
        ],
        'variable-imports-builtin-user-conflict-read-compressed' => [
            '@use "sass:math" as *; @use "pi" as *; .a { value: $pi; }',
            ['/a.scss' => '$value: 1;', '/b.scss' => '$value: 1;', '/left.scss' => '@forward "a";', '/right.scss' => '@forward "a";', '/math.scss' => '@forward "sass:math" show $pi;', '/pi.scss' => '$pi: 3;'],
            Style::COMPRESSED,
            ModuleResolutionException::class,
            'Variable \'pi\' is available from multiple global modules.',
        ],
        'variable-imports-builtin-same-origin-compressed' => [
            '@use "sass:math" as *; @use "math" as *; .a { value: $pi; }',
            ['/a.scss' => '$value: 1;', '/b.scss' => '$value: 1;', '/left.scss' => '@forward "a";', '/right.scss' => '@forward "a";', '/math.scss' => '@forward "sass:math" show $pi;'],
            Style::COMPRESSED,
            null,
            '.a{value:3.1415926536}',
        ],
    ]);
});
