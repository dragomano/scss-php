<?php

declare(strict_types=1);

use Bugo\SCSS\Compiler;
use Bugo\SCSS\CompilerOptions;
use Bugo\SCSS\Exceptions\SassErrorException;
use Bugo\SCSS\Exceptions\UndefinedSymbolException;
use Bugo\SCSS\Style;
use Tests\Support\MemoryLoader;

describe('Lazy default variable initialization', function () {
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
        'lazy-declarations-existing-number-expanded' => [
            '@use "sass:meta"; $count:0; @function next(){$count:$count + 1 !global;@return 8;} $value:7; $value:next() !default; .a{v:meta.inspect($value);count:$count;}',
            [],
            Style::EXPANDED,
            null,
            <<<'RESULT'
            .a {
              v: 7;
              count: 0;
            }
            RESULT,
        ],
        'lazy-declarations-existing-false-expanded' => [
            '@use "sass:meta"; $count:0; @function next(){$count:$count + 1 !global;@return 8;} $value:false; $value:next() !default; .a{v:meta.inspect($value);count:$count;}',
            [],
            Style::EXPANDED,
            null,
            <<<'RESULT'
            .a {
              v: false;
              count: 0;
            }
            RESULT,
        ],
        'lazy-declarations-existing-zero-expanded' => [
            '@use "sass:meta"; $count:0; @function next(){$count:$count + 1 !global;@return 8;} $value:0; $value:next() !default; .a{v:meta.inspect($value);count:$count;}',
            [],
            Style::EXPANDED,
            null,
            <<<'RESULT'
            .a {
              v: 0;
              count: 0;
            }
            RESULT,
        ],
        'lazy-declarations-existing-empty-string-expanded' => [
            '@use "sass:meta"; $count:0; @function next(){$count:$count + 1 !global;@return 8;} $value:""; $value:next() !default; .a{v:meta.inspect($value);count:$count;}',
            [],
            Style::EXPANDED,
            null,
            <<<'RESULT'
            .a {
              v: "";
              count: 0;
            }
            RESULT,
        ],
        'lazy-declarations-existing-empty-list-expanded' => [
            '@use "sass:meta"; $count:0; @function next(){$count:$count + 1 !global;@return 8;} $value:(); $value:next() !default; .a{v:meta.inspect($value);count:$count;}',
            [],
            Style::EXPANDED,
            null,
            <<<'RESULT'
            .a {
              v: ();
              count: 0;
            }
            RESULT,
        ],
        'lazy-declarations-existing-bracket-list-expanded' => [
            '@use "sass:meta"; $count:0; @function next(){$count:$count + 1 !global;@return 8;} $value:[]; $value:next() !default; .a{v:meta.inspect($value);count:$count;}',
            [],
            Style::EXPANDED,
            null,
            <<<'RESULT'
            .a {
              v: [];
              count: 0;
            }
            RESULT,
        ],
        'lazy-declarations-existing-map-expanded' => [
            '@use "sass:meta"; $count:0; @function next(){$count:$count + 1 !global;@return 8;} $value:(x:1); $value:next() !default; .a{v:meta.inspect($value);count:$count;}',
            [],
            Style::EXPANDED,
            null,
            <<<'RESULT'
            .a {
              v: (x: 1);
              count: 0;
            }
            RESULT,
        ],
        'lazy-declarations-existing-null-expanded' => [
            '@use "sass:meta"; $count:0; @function next(){$count:$count + 1 !global;@return 8;} $value:null; $value:next() !default; .a{v:meta.inspect($value);count:$count;}',
            [],
            Style::EXPANDED,
            null,
            <<<'RESULT'
            .a {
              v: 8;
              count: 1;
            }
            RESULT,
        ],
        'lazy-declarations-existing-error-expanded' => [
            '$value:7; @function fail(){@error "unwanted default";} $value:fail() !default; .a{v:$value;}',
            [],
            Style::EXPANDED,
            null,
            <<<'RESULT'
            .a {
              v: 7;
            }
            RESULT,
        ],
        'lazy-declarations-existing-undefined-expanded' => [
            '$value:7; $value:$missing !default; .a{v:$value;}',
            [],
            Style::EXPANDED,
            null,
            <<<'RESULT'
            .a {
              v: 7;
            }
            RESULT,
        ],
        'lazy-declarations-existing-parent-expanded' => [
            '$value:7; .a{$value:$missing !default;v:$value;}',
            [],
            Style::EXPANDED,
            null,
            <<<'RESULT'
            .a {
              v: 7;
            }
            RESULT,
        ],
        'lazy-declarations-missing-expanded' => [
            '$count:0; @function next(){$count:$count + 1 !global;@return 8;} $value:next() !default; .a{v:$value;count:$count;}',
            [],
            Style::EXPANDED,
            null,
            <<<'RESULT'
            .a {
              v: 8;
              count: 1;
            }
            RESULT,
        ],
        'lazy-declarations-null-error-expanded' => [
            '$value:null; @function fail(){@error "required default";} $value:fail() !default; .a{v:$value;}',
            [],
            Style::EXPANDED,
            SassErrorException::class,
            '@error: required default',
        ],
        'lazy-declarations-missing-error-expanded' => [
            '@function fail(){@error "required default";} $value:fail() !default; .a{v:$value;}',
            [],
            Style::EXPANDED,
            SassErrorException::class,
            '@error: required default',
        ],
        'lazy-declarations-ordinary-expanded' => [
            '$count:0; @function next(){$count:$count + 1 !global;@return 8;} $value:7; $value:next(); .a{v:$value;count:$count;}',
            [],
            Style::EXPANDED,
            null,
            <<<'RESULT'
            .a {
              v: 8;
              count: 1;
            }
            RESULT,
        ],
        'lazy-declarations-forwarded-global-expanded' => [
            '@use "wrap"; .a{v:wrap.$value;}',
            ['/wrap.scss' => '@forward "inner"; @mixin write{$value:$missing !global !default;} @include write;', '/inner.scss' => '$value:7;'],
            Style::EXPANDED,
            UndefinedSymbolException::class,
            'Undefined variable: $missing',
        ],
        'lazy-declarations-configured-number-expanded' => [
            '@use "m" with ($value:7); @use "sass:meta"; .a{v:meta.inspect(m.$value);}',
            ['/m.scss' => '@function fail(){@error "unwanted module default";} $value:fail() !default;'],
            Style::EXPANDED,
            null,
            <<<'RESULT'
            .a {
              v: 7;
            }
            RESULT,
        ],
        'lazy-declarations-configured-false-expanded' => [
            '@use "m" with ($value:false); @use "sass:meta"; .a{v:meta.inspect(m.$value);}',
            ['/m.scss' => '@function fail(){@error "unwanted module default";} $value:fail() !default;'],
            Style::EXPANDED,
            null,
            <<<'RESULT'
            .a {
              v: false;
            }
            RESULT,
        ],
        'lazy-declarations-configured-zero-expanded' => [
            '@use "m" with ($value:0); @use "sass:meta"; .a{v:meta.inspect(m.$value);}',
            ['/m.scss' => '@function fail(){@error "unwanted module default";} $value:fail() !default;'],
            Style::EXPANDED,
            null,
            <<<'RESULT'
            .a {
              v: 0;
            }
            RESULT,
        ],
        'lazy-declarations-configured-empty-expanded' => [
            '@use "m" with ($value:""); @use "sass:meta"; .a{v:meta.inspect(m.$value);}',
            ['/m.scss' => '@function fail(){@error "unwanted module default";} $value:fail() !default;'],
            Style::EXPANDED,
            null,
            <<<'RESULT'
            .a {
              v: "";
            }
            RESULT,
        ],
        'lazy-declarations-configured-null-expanded' => [
            '@use "m" with ($value:null); @use "sass:meta"; .a{v:meta.inspect(m.$value);}',
            ['/m.scss' => '@function fail(){@error "unwanted module default";} $value:fail() !default;'],
            Style::EXPANDED,
            SassErrorException::class,
            '@error: unwanted module default',
        ],
        'lazy-declarations-supports-local-expanded' => [
            '@supports(display:grid){$value:7;$value:$missing !default;.a{v:$value;}}',
            [],
            Style::EXPANDED,
            null,
            <<<'RESULT'
            @supports (display: grid) {
              .a {
                v: 7;
              }
            }
            RESULT,
        ],
        'lazy-declarations-supports-parent-expanded' => [
            '$value:7; @supports(display:grid){$value:$missing !default;.a{v:$value;}}',
            [],
            Style::EXPANDED,
            null,
            <<<'RESULT'
            @supports (display: grid) {
              .a {
                v: 7;
              }
            }
            RESULT,
        ],
        'lazy-declarations-supports-global-expanded' => [
            '$value:7; @supports(display:grid){$value:$missing !global !default;.a{v:$value;}}',
            [],
            Style::EXPANDED,
            null,
            <<<'RESULT'
            @supports (display: grid) {
              .a {
                v: 7;
              }
            }
            RESULT,
        ],
        'lazy-declarations-supports-false-expanded' => [
            '$value:false; @supports(display:grid){$value:$missing !default;.a{v:$value;}}',
            [],
            Style::EXPANDED,
            null,
            <<<'RESULT'
            @supports (display: grid) {
              .a {
                v: false;
              }
            }
            RESULT,
        ],
        'lazy-declarations-supports-null-expanded' => [
            '@supports(display:grid){$value:null;$value:8 !default;.a{v:$value;}}',
            [],
            Style::EXPANDED,
            null,
            <<<'RESULT'
            @supports (display: grid) {
              .a {
                v: 8;
              }
            }
            RESULT,
        ],
        'lazy-declarations-supports-required-expanded' => [
            '@supports(display:grid){$value:null;$value:$missing !default;.a{v:$value;}}',
            [],
            Style::EXPANDED,
            UndefinedSymbolException::class,
            'Undefined variable: $missing',
        ],
        'lazy-declarations-existing-number-compressed' => [
            '@use "sass:meta"; $count:0; @function next(){$count:$count + 1 !global;@return 8;} $value:7; $value:next() !default; .a{v:meta.inspect($value);count:$count;}',
            [],
            Style::COMPRESSED,
            null,
            '.a{v:7;count:0}',
        ],
        'lazy-declarations-existing-false-compressed' => [
            '@use "sass:meta"; $count:0; @function next(){$count:$count + 1 !global;@return 8;} $value:false; $value:next() !default; .a{v:meta.inspect($value);count:$count;}',
            [],
            Style::COMPRESSED,
            null,
            '.a{v:false;count:0}',
        ],
        'lazy-declarations-existing-zero-compressed' => [
            '@use "sass:meta"; $count:0; @function next(){$count:$count + 1 !global;@return 8;} $value:0; $value:next() !default; .a{v:meta.inspect($value);count:$count;}',
            [],
            Style::COMPRESSED,
            null,
            '.a{v:0;count:0}',
        ],
        'lazy-declarations-existing-empty-string-compressed' => [
            '@use "sass:meta"; $count:0; @function next(){$count:$count + 1 !global;@return 8;} $value:""; $value:next() !default; .a{v:meta.inspect($value);count:$count;}',
            [],
            Style::COMPRESSED,
            null,
            '.a{v:"";count:0}',
        ],
        'lazy-declarations-existing-empty-list-compressed' => [
            '@use "sass:meta"; $count:0; @function next(){$count:$count + 1 !global;@return 8;} $value:(); $value:next() !default; .a{v:meta.inspect($value);count:$count;}',
            [],
            Style::COMPRESSED,
            null,
            '.a{v:();count:0}',
        ],
        'lazy-declarations-existing-bracket-list-compressed' => [
            '@use "sass:meta"; $count:0; @function next(){$count:$count + 1 !global;@return 8;} $value:[]; $value:next() !default; .a{v:meta.inspect($value);count:$count;}',
            [],
            Style::COMPRESSED,
            null,
            '.a{v:[];count:0}',
        ],
        'lazy-declarations-existing-null-compressed' => [
            '@use "sass:meta"; $count:0; @function next(){$count:$count + 1 !global;@return 8;} $value:null; $value:next() !default; .a{v:meta.inspect($value);count:$count;}',
            [],
            Style::COMPRESSED,
            null,
            '.a{v:8;count:1}',
        ],
        'lazy-declarations-existing-error-compressed' => [
            '$value:7; @function fail(){@error "unwanted default";} $value:fail() !default; .a{v:$value;}',
            [],
            Style::COMPRESSED,
            null,
            '.a{v:7}',
        ],
        'lazy-declarations-existing-undefined-compressed' => [
            '$value:7; $value:$missing !default; .a{v:$value;}',
            [],
            Style::COMPRESSED,
            null,
            '.a{v:7}',
        ],
        'lazy-declarations-existing-parent-compressed' => [
            '$value:7; .a{$value:$missing !default;v:$value;}',
            [],
            Style::COMPRESSED,
            null,
            '.a{v:7}',
        ],
        'lazy-declarations-missing-compressed' => [
            '$count:0; @function next(){$count:$count + 1 !global;@return 8;} $value:next() !default; .a{v:$value;count:$count;}',
            [],
            Style::COMPRESSED,
            null,
            '.a{v:8;count:1}',
        ],
        'lazy-declarations-null-error-compressed' => [
            '$value:null; @function fail(){@error "required default";} $value:fail() !default; .a{v:$value;}',
            [],
            Style::COMPRESSED,
            SassErrorException::class,
            '@error: required default',
        ],
        'lazy-declarations-missing-error-compressed' => [
            '@function fail(){@error "required default";} $value:fail() !default; .a{v:$value;}',
            [],
            Style::COMPRESSED,
            SassErrorException::class,
            '@error: required default',
        ],
        'lazy-declarations-ordinary-compressed' => [
            '$count:0; @function next(){$count:$count + 1 !global;@return 8;} $value:7; $value:next(); .a{v:$value;count:$count;}',
            [],
            Style::COMPRESSED,
            null,
            '.a{v:8;count:1}',
        ],
        'lazy-declarations-forwarded-global-compressed' => [
            '@use "wrap"; .a{v:wrap.$value;}',
            ['/wrap.scss' => '@forward "inner"; @mixin write{$value:$missing !global !default;} @include write;', '/inner.scss' => '$value:7;'],
            Style::COMPRESSED,
            UndefinedSymbolException::class,
            'Undefined variable: $missing',
        ],
        'lazy-declarations-configured-number-compressed' => [
            '@use "m" with ($value:7); @use "sass:meta"; .a{v:meta.inspect(m.$value);}',
            ['/m.scss' => '@function fail(){@error "unwanted module default";} $value:fail() !default;'],
            Style::COMPRESSED,
            null,
            '.a{v:7}',
        ],
        'lazy-declarations-configured-false-compressed' => [
            '@use "m" with ($value:false); @use "sass:meta"; .a{v:meta.inspect(m.$value);}',
            ['/m.scss' => '@function fail(){@error "unwanted module default";} $value:fail() !default;'],
            Style::COMPRESSED,
            null,
            '.a{v:false}',
        ],
        'lazy-declarations-configured-zero-compressed' => [
            '@use "m" with ($value:0); @use "sass:meta"; .a{v:meta.inspect(m.$value);}',
            ['/m.scss' => '@function fail(){@error "unwanted module default";} $value:fail() !default;'],
            Style::COMPRESSED,
            null,
            '.a{v:0}',
        ],
        'lazy-declarations-configured-empty-compressed' => [
            '@use "m" with ($value:""); @use "sass:meta"; .a{v:meta.inspect(m.$value);}',
            ['/m.scss' => '@function fail(){@error "unwanted module default";} $value:fail() !default;'],
            Style::COMPRESSED,
            null,
            '.a{v:""}',
        ],
        'lazy-declarations-configured-null-compressed' => [
            '@use "m" with ($value:null); @use "sass:meta"; .a{v:meta.inspect(m.$value);}',
            ['/m.scss' => '@function fail(){@error "unwanted module default";} $value:fail() !default;'],
            Style::COMPRESSED,
            SassErrorException::class,
            '@error: unwanted module default',
        ],
        'lazy-declarations-supports-required-compressed' => [
            '@supports(display:grid){$value:null;$value:$missing !default;.a{v:$value;}}',
            [],
            Style::COMPRESSED,
            UndefinedSymbolException::class,
            'Undefined variable: $missing',
        ],
    ]);
});
