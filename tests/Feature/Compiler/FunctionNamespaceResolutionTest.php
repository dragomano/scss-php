<?php

declare(strict_types=1);

use Bugo\SCSS\Compiler;
use Bugo\SCSS\CompilerOptions;
use Bugo\SCSS\Exceptions\UndefinedSymbolException;
use Bugo\SCSS\Style;
use Tests\Support\MemoryLoader;

describe('Function namespace resolution', function () {
    it('preserves declaration effects, errors and compiler reuse', function (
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
        'function-namespace-user-expanded' => [
            '@use "wrapper";.a{v:wrapper.read();}',
            ['/lib.scss' => '$value:3;@function read(){@return $value;}', '/wrapper.scss' => '@forward "lib";', '/loaders.scss' => '@function load(){@return 9;}', '/forwarded.scss' => '@forward "sass:string" as s-*;'],
            Style::EXPANDED,
            null,
            <<<'RESULT'
            .a {
              v: 3;
            }
            RESULT,
        ],
        'function-namespace-missing-before-argument-expanded' => [
            '@use "wrapper";.a{v:wrapper.missing($undefined);}',
            ['/lib.scss' => '$value:3;@function read(){@return $value;}', '/wrapper.scss' => '@forward "lib";', '/loaders.scss' => '@function load(){@return 9;}', '/forwarded.scss' => '@forward "sass:string" as s-*;'],
            Style::EXPANDED,
            UndefinedSymbolException::class,
            'Undefined function: wrapper.missing',
        ],
        'function-namespace-builtin-expanded' => [
            '@use "sass:math" as n;.a{v:n.abs(-3);}',
            ['/lib.scss' => '$value:3;@function read(){@return $value;}', '/wrapper.scss' => '@forward "lib";', '/loaders.scss' => '@function load(){@return 9;}', '/forwarded.scss' => '@forward "sass:string" as s-*;'],
            Style::EXPANDED,
            null,
            <<<'RESULT'
            .a {
              v: 3;
            }
            RESULT,
        ],
        'function-namespace-meta-load-expanded' => [
            '@use "sass:meta" as m;$module:m.load("lib");.a{v:m.type-of($module);}',
            ['/lib.scss' => '$value:3;@function read(){@return $value;}', '/wrapper.scss' => '@forward "lib";', '/loaders.scss' => '@function load(){@return 9;}', '/forwarded.scss' => '@forward "sass:string" as s-*;'],
            Style::EXPANDED,
            null,
            <<<'RESULT'
            .a {
              v: module;
            }
            RESULT,
        ],
        'function-namespace-user-load-expanded' => [
            '@use "loaders" as m;.a{v:m.load();}',
            ['/lib.scss' => '$value:3;@function read(){@return $value;}', '/wrapper.scss' => '@forward "lib";', '/loaders.scss' => '@function load(){@return 9;}', '/forwarded.scss' => '@forward "sass:string" as s-*;'],
            Style::EXPANDED,
            null,
            <<<'RESULT'
            .a {
              v: 9;
            }
            RESULT,
        ],
        'function-namespace-bare-load-expanded' => [
            '@function load(){@return 7;}.a{v:load();}',
            ['/lib.scss' => '$value:3;@function read(){@return $value;}', '/wrapper.scss' => '@forward "lib";', '/loaders.scss' => '@function load(){@return 9;}', '/forwarded.scss' => '@forward "sass:string" as s-*;'],
            Style::EXPANDED,
            null,
            <<<'RESULT'
            .a {
              v: 7;
            }
            RESULT,
        ],
        'function-namespace-forwarded-builtin-expanded' => [
            '@use "forwarded" as f;.a{v:f.s-index("abc","b");}',
            ['/lib.scss' => '$value:3;@function read(){@return $value;}', '/wrapper.scss' => '@forward "lib";', '/loaders.scss' => '@function load(){@return 9;}', '/forwarded.scss' => '@forward "sass:string" as s-*;'],
            Style::EXPANDED,
            null,
            <<<'RESULT'
            .a {
              v: 2;
            }
            RESULT,
        ],
        'function-namespace-forwarded-miss-expanded' => [
            '@use "forwarded" as f;.a{v:f.other($undefined);}',
            ['/lib.scss' => '$value:3;@function read(){@return $value;}', '/wrapper.scss' => '@forward "lib";', '/loaders.scss' => '@function load(){@return 9;}', '/forwarded.scss' => '@forward "sass:string" as s-*;'],
            Style::EXPANDED,
            UndefinedSymbolException::class,
            'Undefined function: f.other',
        ],
        'function-namespace-user-compressed' => [
            '@use "wrapper";.a{v:wrapper.read();}',
            ['/lib.scss' => '$value:3;@function read(){@return $value;}', '/wrapper.scss' => '@forward "lib";', '/loaders.scss' => '@function load(){@return 9;}', '/forwarded.scss' => '@forward "sass:string" as s-*;'],
            Style::COMPRESSED,
            null,
            '.a{v:3}',
        ],
        'function-namespace-missing-before-argument-compressed' => [
            '@use "wrapper";.a{v:wrapper.missing($undefined);}',
            ['/lib.scss' => '$value:3;@function read(){@return $value;}', '/wrapper.scss' => '@forward "lib";', '/loaders.scss' => '@function load(){@return 9;}', '/forwarded.scss' => '@forward "sass:string" as s-*;'],
            Style::COMPRESSED,
            UndefinedSymbolException::class,
            'Undefined function: wrapper.missing',
        ],
        'function-namespace-builtin-compressed' => [
            '@use "sass:math" as n;.a{v:n.abs(-3);}',
            ['/lib.scss' => '$value:3;@function read(){@return $value;}', '/wrapper.scss' => '@forward "lib";', '/loaders.scss' => '@function load(){@return 9;}', '/forwarded.scss' => '@forward "sass:string" as s-*;'],
            Style::COMPRESSED,
            null,
            '.a{v:3}',
        ],
        'function-namespace-meta-load-compressed' => [
            '@use "sass:meta" as m;$module:m.load("lib");.a{v:m.type-of($module);}',
            ['/lib.scss' => '$value:3;@function read(){@return $value;}', '/wrapper.scss' => '@forward "lib";', '/loaders.scss' => '@function load(){@return 9;}', '/forwarded.scss' => '@forward "sass:string" as s-*;'],
            Style::COMPRESSED,
            null,
            '.a{v:module}',
        ],
        'function-namespace-user-load-compressed' => [
            '@use "loaders" as m;.a{v:m.load();}',
            ['/lib.scss' => '$value:3;@function read(){@return $value;}', '/wrapper.scss' => '@forward "lib";', '/loaders.scss' => '@function load(){@return 9;}', '/forwarded.scss' => '@forward "sass:string" as s-*;'],
            Style::COMPRESSED,
            null,
            '.a{v:9}',
        ],
        'function-namespace-bare-load-compressed' => [
            '@function load(){@return 7;}.a{v:load();}',
            ['/lib.scss' => '$value:3;@function read(){@return $value;}', '/wrapper.scss' => '@forward "lib";', '/loaders.scss' => '@function load(){@return 9;}', '/forwarded.scss' => '@forward "sass:string" as s-*;'],
            Style::COMPRESSED,
            null,
            '.a{v:7}',
        ],
        'function-namespace-forwarded-builtin-compressed' => [
            '@use "forwarded" as f;.a{v:f.s-index("abc","b");}',
            ['/lib.scss' => '$value:3;@function read(){@return $value;}', '/wrapper.scss' => '@forward "lib";', '/loaders.scss' => '@function load(){@return 9;}', '/forwarded.scss' => '@forward "sass:string" as s-*;'],
            Style::COMPRESSED,
            null,
            '.a{v:2}',
        ],
        'function-namespace-forwarded-miss-compressed' => [
            '@use "forwarded" as f;.a{v:f.other($undefined);}',
            ['/lib.scss' => '$value:3;@function read(){@return $value;}', '/wrapper.scss' => '@forward "lib";', '/loaders.scss' => '@function load(){@return 9;}', '/forwarded.scss' => '@forward "sass:string" as s-*;'],
            Style::COMPRESSED,
            UndefinedSymbolException::class,
            'Undefined function: f.other',
        ],
    ]);
});
