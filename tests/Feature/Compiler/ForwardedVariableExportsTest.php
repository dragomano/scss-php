<?php

declare(strict_types=1);

use Bugo\SCSS\Compiler;
use Bugo\SCSS\CompilerOptions;
use Bugo\SCSS\Exceptions\UndefinedSymbolException;
use Bugo\SCSS\Style;
use Tests\Support\MemoryLoader;

describe('Forwarded module variable exports', function () {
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
        'forwarded-variable-exports-lexical-read-expanded' => [
            '@use "wrap"; .outer{v:wrap.$value;}',
            ['/wrap.scss' => '@forward "inner"; .a{v:$value;}', '/inner.scss' => '$value:7;'],
            Style::EXPANDED,
            UndefinedSymbolException::class,
            'Undefined variable: $value',
        ],
        'forwarded-variable-exports-lexical-query-expanded' => [
            '@use "wrap"; .outer{v:wrap.$value;}',
            ['/wrap.scss' => '@forward "inner"; @use "sass:meta"; .a{v:meta.variable-exists("value");g:meta.global-variable-exists("value");}', '/inner.scss' => '$value:7;'],
            Style::EXPANDED,
            null,
            <<<'RESULT'
            .a {
              v: false;
              g: false;
            }
            
            .outer {
              v: 7;
            }
            RESULT,
        ],
        'forwarded-variable-exports-local-default-expanded' => [
            '@use "wrap"; .outer{v:wrap.$value;}',
            ['/wrap.scss' => '@forward "inner"; $value:3 !default; .a{v:$value;}', '/inner.scss' => '$value:7;'],
            Style::EXPANDED,
            null,
            <<<'RESULT'
            .a {
              v: 3;
            }
            
            .outer {
              v: 3;
            }
            RESULT,
        ],
        'forwarded-variable-exports-local-write-expanded' => [
            '@use "wrap"; .outer{v:wrap.$value;}',
            ['/wrap.scss' => '@forward "inner"; $value:3; .a{v:$value;}', '/inner.scss' => '$value:7;'],
            Style::EXPANDED,
            null,
            <<<'RESULT'
            .a {
              v: 3;
            }
            
            .outer {
              v: 3;
            }
            RESULT,
        ],
        'forwarded-variable-exports-callable-default-expanded' => [
            '@use "wrap"; .outer{v:wrap.$value;}',
            ['/wrap.scss' => '@forward "inner"; @mixin write{$value:$missing !global !default;} @include write;', '/inner.scss' => '$value:7;'],
            Style::EXPANDED,
            UndefinedSymbolException::class,
            'Undefined variable: $missing',
        ],
        'forwarded-variable-exports-callable-write-expanded' => [
            '@use "wrap"; .outer{v:wrap.$value;}',
            ['/wrap.scss' => '@forward "inner"; @mixin write{$value:3 !global;} @include write;', '/inner.scss' => '$value:7;'],
            Style::EXPANDED,
            null,
            <<<'RESULT'
            .outer {
              v: 3;
            }
            RESULT,
        ],
        'forwarded-variable-exports-local-function-expanded' => [
            '@use "wrap"; .outer{v:wrap.$value;}',
            ['/wrap.scss' => '@forward "inner"; @function read(){@return $value;} .a{v:read();}', '/inner.scss' => '$value:7;'],
            Style::EXPANDED,
            UndefinedSymbolException::class,
            'Undefined variable: $value',
        ],
        'forwarded-variable-exports-namespace-expanded' => [
            '@use "wrap"; .a{v:wrap.$value;}',
            ['/wrap.scss' => '@forward "inner";', '/inner.scss' => '$value:7;'],
            Style::EXPANDED,
            null,
            <<<'RESULT'
            .a {
              v: 7;
            }
            RESULT,
        ],
        'forwarded-variable-exports-namespace-write-expanded' => [
            '@use "wrap"; wrap.$value:9; @use "inner"; .a{v:wrap.$value;i:inner.$value;}',
            ['/wrap.scss' => '@forward "inner";', '/inner.scss' => '$value:7;'],
            Style::EXPANDED,
            null,
            <<<'RESULT'
            .a {
              v: 9;
              i: 9;
            }
            RESULT,
        ],
        'forwarded-variable-exports-live-origin-expanded' => [
            '@use "wrap"; @use "inner"; inner.$value:9; .a{v:wrap.$value;}',
            ['/wrap.scss' => '@forward "inner";', '/inner.scss' => '$value:7;'],
            Style::EXPANDED,
            null,
            <<<'RESULT'
            .a {
              v: 9;
            }
            RESULT,
        ],
        'forwarded-variable-exports-star-import-expanded' => [
            '@use "wrap" as *; .a{v:$value;}',
            ['/wrap.scss' => '@forward "inner";', '/inner.scss' => '$value:7;'],
            Style::EXPANDED,
            null,
            <<<'RESULT'
            .a {
              v: 7;
            }
            RESULT,
        ],
        'forwarded-variable-exports-star-write-expanded' => [
            '@use "wrap" as *; @use "inner"; $value:9; .a{v:$value;i:inner.$value;}',
            ['/wrap.scss' => '@forward "inner";', '/inner.scss' => '$value:7;'],
            Style::EXPANDED,
            null,
            <<<'RESULT'
            .a {
              v: 9;
              i: 9;
            }
            RESULT,
        ],
        'forwarded-variable-exports-module-vars-expanded' => [
            '@use "wrap"; @use "sass:meta"; .a{v:meta.inspect(meta.module-variables("wrap"));}',
            ['/wrap.scss' => '@forward "inner";', '/inner.scss' => '$value:7;'],
            Style::EXPANDED,
            null,
            <<<'RESULT'
            .a {
              v: ("value": 7);
            }
            RESULT,
        ],
        'forwarded-variable-exports-module-queries-expanded' => [
            '@use "wrap"; @use "sass:meta"; .a{v:meta.global-variable-exists("value", "wrap");}',
            ['/wrap.scss' => '@forward "inner";', '/inner.scss' => '$value:7;'],
            Style::EXPANDED,
            null,
            <<<'RESULT'
            .a {
              v: true;
            }
            RESULT,
        ],
        'forwarded-variable-exports-null-expanded' => [
            '@use "wrap"; @use "sass:meta"; .a{v:meta.inspect(wrap.$value);}',
            ['/wrap.scss' => '@forward "inner";', '/inner.scss' => '$value:null;'],
            Style::EXPANDED,
            null,
            <<<'RESULT'
            .a {
              v: null;
            }
            RESULT,
        ],
        'forwarded-variable-exports-false-expanded' => [
            '@use "wrap"; @use "sass:meta"; .a{v:meta.inspect(wrap.$value);}',
            ['/wrap.scss' => '@forward "inner";', '/inner.scss' => '$value:false;'],
            Style::EXPANDED,
            null,
            <<<'RESULT'
            .a {
              v: false;
            }
            RESULT,
        ],
        'forwarded-variable-exports-zero-expanded' => [
            '@use "wrap"; @use "sass:meta"; .a{v:meta.inspect(wrap.$value);}',
            ['/wrap.scss' => '@forward "inner";', '/inner.scss' => '$value:0;'],
            Style::EXPANDED,
            null,
            <<<'RESULT'
            .a {
              v: 0;
            }
            RESULT,
        ],
        'forwarded-variable-exports-empty-expanded' => [
            '@use "wrap"; @use "sass:meta"; .a{v:meta.inspect(wrap.$value);}',
            ['/wrap.scss' => '@forward "inner";', '/inner.scss' => '$value:"";'],
            Style::EXPANDED,
            null,
            <<<'RESULT'
            .a {
              v: "";
            }
            RESULT,
        ],
        'forwarded-variable-exports-prefix-chain-expanded' => [
            '@use "outer"; @use "inner"; inner.$size:9; .a{v:outer.$brand-ui-size;}',
            ['/outer.scss' => '@forward "middle" as brand-*;', '/middle.scss' => '@forward "inner" as ui-*;', '/inner.scss' => '$size:7;'],
            Style::EXPANDED,
            null,
            <<<'RESULT'
            .a {
              v: 9;
            }
            RESULT,
        ],
        'forwarded-variable-exports-prefix-write-expanded' => [
            '@use "outer"; outer.$brand-ui-size:9; @use "inner"; .a{v:inner.$size;}',
            ['/outer.scss' => '@forward "middle" as brand-*;', '/middle.scss' => '@forward "inner" as ui-*;', '/inner.scss' => '$size:7;'],
            Style::EXPANDED,
            null,
            <<<'RESULT'
            .a {
              v: 9;
            }
            RESULT,
        ],
        'forwarded-variable-exports-visibility-expanded' => [
            '@use "wrap"; @use "sass:meta"; .a{v:meta.inspect(meta.module-variables("wrap"));}',
            ['/wrap.scss' => '@forward "inner" show $keep;', '/inner.scss' => '$keep:7;$skip:8;'],
            Style::EXPANDED,
            null,
            <<<'RESULT'
            .a {
              v: ("keep": 7);
            }
            RESULT,
        ],
        'forwarded-variable-exports-import-copy-expanded' => [
            '@import "wrap"; .a{v:$value;}',
            ['/wrap.scss' => '@forward "inner";', '/inner.scss' => '$value:7;'],
            Style::EXPANDED,
            null,
            <<<'RESULT'
            .a {
              v: 7;
            }
            RESULT,
        ],
        'forwarded-variable-exports-configured-expanded' => [
            '@use "wrap" with ($value:9); .a{v:wrap.$value;}',
            ['/wrap.scss' => '@forward "inner";', '/inner.scss' => '$value:7 !default;'],
            Style::EXPANDED,
            null,
            <<<'RESULT'
            .a {
              v: 9;
            }
            RESULT,
        ],
        'forwarded-variable-exports-forward-before-local-expanded' => [
            '@use "wrap"; @use "sass:meta"; .a{v:meta.inspect(meta.module-variables("wrap"));}',
            ['/wrap.scss' => '@forward "inner"; $own:3;', '/inner.scss' => '$value:7;'],
            Style::EXPANDED,
            null,
            <<<'RESULT'
            .a {
              v: ("value": 7, "own": 3);
            }
            RESULT,
        ],
        'forwarded-variable-exports-local-before-forward-expanded' => [
            '@use "wrap"; @use "sass:meta"; .a{v:meta.inspect(meta.module-variables("wrap"));}',
            ['/wrap.scss' => '$own:3; @forward "inner";', '/inner.scss' => '$value:7;'],
            Style::EXPANDED,
            null,
            <<<'RESULT'
            .a {
              v: ("value": 7, "own": 3);
            }
            RESULT,
        ],
        'forwarded-variable-exports-shadow-assignment-expanded' => [
            '@use "wrap"; wrap.$value:9; .a{local:wrap.local();up:wrap.upstream();v:wrap.$value;}',
            ['/wrap.scss' => '@forward "inner"; $value:3; @function local(){@return $value;}', '/inner.scss' => '$value:7; @function upstream(){@return $value;}'],
            Style::EXPANDED,
            null,
            <<<'RESULT'
            .a {
              local: 3;
              up: 9;
              v: 3;
            }
            RESULT,
        ],
        'forwarded-variable-exports-cached-star-single-expanded' => [
            '@use "index" with ($a:8,$b:9);',
            ['/index.scss' => '@forward "a/a";  @forward "b/b";', '/a/a.scss' => '@forward "vars"; @use "vars" as *; .a{v:$a;}', '/a/vars.scss' => '$a:1 !default;', '/b/b.scss' => '@forward "vars"; @use "vars" as *; .b{v:$b;}', '/b/vars.scss' => '$b:2 !default;'],
            Style::EXPANDED,
            null,
            <<<'RESULT'
            .a {
              v: 8;
            }
            
            .b {
              v: 9;
            }
            RESULT,
        ],
        'forwarded-variable-exports-cached-star-repeated-expanded' => [
            '@use "index" with ($a:8,$b:9);',
            ['/index.scss' => '@forward "a/a"; @forward "a/again"; @forward "b/b";', '/a/a.scss' => '@forward "vars"; @use "vars" as *; .a{v:$a;}', '/a/vars.scss' => '$a:1 !default;', '/b/b.scss' => '@forward "vars"; @use "vars" as *; .b{v:$b;}', '/a/again.scss' => '@forward "vars"; @use "vars" as *; .again{v:$a;}', '/b/vars.scss' => '$b:2 !default;'],
            Style::EXPANDED,
            null,
            <<<'RESULT'
            .a {
              v: 8;
            }
            
            .again {
              v: 8;
            }
            
            .b {
              v: 9;
            }
            RESULT,
        ],
        'forwarded-variable-exports-lexical-read-compressed' => [
            '@use "wrap"; .outer{v:wrap.$value;}',
            ['/wrap.scss' => '@forward "inner"; .a{v:$value;}', '/inner.scss' => '$value:7;'],
            Style::COMPRESSED,
            UndefinedSymbolException::class,
            'Undefined variable: $value',
        ],
        'forwarded-variable-exports-lexical-query-compressed' => [
            '@use "wrap"; .outer{v:wrap.$value;}',
            ['/wrap.scss' => '@forward "inner"; @use "sass:meta"; .a{v:meta.variable-exists("value");g:meta.global-variable-exists("value");}', '/inner.scss' => '$value:7;'],
            Style::COMPRESSED,
            null,
            '.a{v:false;g:false}.outer{v:7}',
        ],
        'forwarded-variable-exports-local-default-compressed' => [
            '@use "wrap"; .outer{v:wrap.$value;}',
            ['/wrap.scss' => '@forward "inner"; $value:3 !default; .a{v:$value;}', '/inner.scss' => '$value:7;'],
            Style::COMPRESSED,
            null,
            '.a{v:3}.outer{v:3}',
        ],
        'forwarded-variable-exports-local-write-compressed' => [
            '@use "wrap"; .outer{v:wrap.$value;}',
            ['/wrap.scss' => '@forward "inner"; $value:3; .a{v:$value;}', '/inner.scss' => '$value:7;'],
            Style::COMPRESSED,
            null,
            '.a{v:3}.outer{v:3}',
        ],
        'forwarded-variable-exports-callable-default-compressed' => [
            '@use "wrap"; .outer{v:wrap.$value;}',
            ['/wrap.scss' => '@forward "inner"; @mixin write{$value:$missing !global !default;} @include write;', '/inner.scss' => '$value:7;'],
            Style::COMPRESSED,
            UndefinedSymbolException::class,
            'Undefined variable: $missing',
        ],
        'forwarded-variable-exports-callable-write-compressed' => [
            '@use "wrap"; .outer{v:wrap.$value;}',
            ['/wrap.scss' => '@forward "inner"; @mixin write{$value:3 !global;} @include write;', '/inner.scss' => '$value:7;'],
            Style::COMPRESSED,
            null,
            '.outer{v:3}',
        ],
        'forwarded-variable-exports-local-function-compressed' => [
            '@use "wrap"; .outer{v:wrap.$value;}',
            ['/wrap.scss' => '@forward "inner"; @function read(){@return $value;} .a{v:read();}', '/inner.scss' => '$value:7;'],
            Style::COMPRESSED,
            UndefinedSymbolException::class,
            'Undefined variable: $value',
        ],
        'forwarded-variable-exports-namespace-compressed' => [
            '@use "wrap"; .a{v:wrap.$value;}',
            ['/wrap.scss' => '@forward "inner";', '/inner.scss' => '$value:7;'],
            Style::COMPRESSED,
            null,
            '.a{v:7}',
        ],
        'forwarded-variable-exports-namespace-write-compressed' => [
            '@use "wrap"; wrap.$value:9; @use "inner"; .a{v:wrap.$value;i:inner.$value;}',
            ['/wrap.scss' => '@forward "inner";', '/inner.scss' => '$value:7;'],
            Style::COMPRESSED,
            null,
            '.a{v:9;i:9}',
        ],
        'forwarded-variable-exports-live-origin-compressed' => [
            '@use "wrap"; @use "inner"; inner.$value:9; .a{v:wrap.$value;}',
            ['/wrap.scss' => '@forward "inner";', '/inner.scss' => '$value:7;'],
            Style::COMPRESSED,
            null,
            '.a{v:9}',
        ],
        'forwarded-variable-exports-star-import-compressed' => [
            '@use "wrap" as *; .a{v:$value;}',
            ['/wrap.scss' => '@forward "inner";', '/inner.scss' => '$value:7;'],
            Style::COMPRESSED,
            null,
            '.a{v:7}',
        ],
        'forwarded-variable-exports-star-write-compressed' => [
            '@use "wrap" as *; @use "inner"; $value:9; .a{v:$value;i:inner.$value;}',
            ['/wrap.scss' => '@forward "inner";', '/inner.scss' => '$value:7;'],
            Style::COMPRESSED,
            null,
            '.a{v:9;i:9}',
        ],
        'forwarded-variable-exports-module-queries-compressed' => [
            '@use "wrap"; @use "sass:meta"; .a{v:meta.global-variable-exists("value", "wrap");}',
            ['/wrap.scss' => '@forward "inner";', '/inner.scss' => '$value:7;'],
            Style::COMPRESSED,
            null,
            '.a{v:true}',
        ],
        'forwarded-variable-exports-null-compressed' => [
            '@use "wrap"; @use "sass:meta"; .a{v:meta.inspect(wrap.$value);}',
            ['/wrap.scss' => '@forward "inner";', '/inner.scss' => '$value:null;'],
            Style::COMPRESSED,
            null,
            '.a{v:null}',
        ],
        'forwarded-variable-exports-false-compressed' => [
            '@use "wrap"; @use "sass:meta"; .a{v:meta.inspect(wrap.$value);}',
            ['/wrap.scss' => '@forward "inner";', '/inner.scss' => '$value:false;'],
            Style::COMPRESSED,
            null,
            '.a{v:false}',
        ],
        'forwarded-variable-exports-zero-compressed' => [
            '@use "wrap"; @use "sass:meta"; .a{v:meta.inspect(wrap.$value);}',
            ['/wrap.scss' => '@forward "inner";', '/inner.scss' => '$value:0;'],
            Style::COMPRESSED,
            null,
            '.a{v:0}',
        ],
        'forwarded-variable-exports-empty-compressed' => [
            '@use "wrap"; @use "sass:meta"; .a{v:meta.inspect(wrap.$value);}',
            ['/wrap.scss' => '@forward "inner";', '/inner.scss' => '$value:"";'],
            Style::COMPRESSED,
            null,
            '.a{v:""}',
        ],
        'forwarded-variable-exports-prefix-chain-compressed' => [
            '@use "outer"; @use "inner"; inner.$size:9; .a{v:outer.$brand-ui-size;}',
            ['/outer.scss' => '@forward "middle" as brand-*;', '/middle.scss' => '@forward "inner" as ui-*;', '/inner.scss' => '$size:7;'],
            Style::COMPRESSED,
            null,
            '.a{v:9}',
        ],
        'forwarded-variable-exports-prefix-write-compressed' => [
            '@use "outer"; outer.$brand-ui-size:9; @use "inner"; .a{v:inner.$size;}',
            ['/outer.scss' => '@forward "middle" as brand-*;', '/middle.scss' => '@forward "inner" as ui-*;', '/inner.scss' => '$size:7;'],
            Style::COMPRESSED,
            null,
            '.a{v:9}',
        ],
        'forwarded-variable-exports-import-copy-compressed' => [
            '@import "wrap"; .a{v:$value;}',
            ['/wrap.scss' => '@forward "inner";', '/inner.scss' => '$value:7;'],
            Style::COMPRESSED,
            null,
            '.a{v:7}',
        ],
        'forwarded-variable-exports-configured-compressed' => [
            '@use "wrap" with ($value:9); .a{v:wrap.$value;}',
            ['/wrap.scss' => '@forward "inner";', '/inner.scss' => '$value:7 !default;'],
            Style::COMPRESSED,
            null,
            '.a{v:9}',
        ],
        'forwarded-variable-exports-shadow-assignment-compressed' => [
            '@use "wrap"; wrap.$value:9; .a{local:wrap.local();up:wrap.upstream();v:wrap.$value;}',
            ['/wrap.scss' => '@forward "inner"; $value:3; @function local(){@return $value;}', '/inner.scss' => '$value:7; @function upstream(){@return $value;}'],
            Style::COMPRESSED,
            null,
            '.a{local:3;up:9;v:3}',
        ],
        'forwarded-variable-exports-cached-star-single-compressed' => [
            '@use "index" with ($a:8,$b:9);',
            ['/index.scss' => '@forward "a/a";  @forward "b/b";', '/a/a.scss' => '@forward "vars"; @use "vars" as *; .a{v:$a;}', '/a/vars.scss' => '$a:1 !default;', '/b/b.scss' => '@forward "vars"; @use "vars" as *; .b{v:$b;}', '/b/vars.scss' => '$b:2 !default;'],
            Style::COMPRESSED,
            null,
            '.a{v:8}.b{v:9}',
        ],
        'forwarded-variable-exports-cached-star-repeated-compressed' => [
            '@use "index" with ($a:8,$b:9);',
            ['/index.scss' => '@forward "a/a"; @forward "a/again"; @forward "b/b";', '/a/a.scss' => '@forward "vars"; @use "vars" as *; .a{v:$a;}', '/a/vars.scss' => '$a:1 !default;', '/b/b.scss' => '@forward "vars"; @use "vars" as *; .b{v:$b;}', '/a/again.scss' => '@forward "vars"; @use "vars" as *; .again{v:$a;}', '/b/vars.scss' => '$b:2 !default;'],
            Style::COMPRESSED,
            null,
            '.a{v:8}.again{v:8}.b{v:9}',
        ],
    ]);
});
