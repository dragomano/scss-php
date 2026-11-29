<?php

declare(strict_types=1);

use Bugo\SCSS\Compiler;
use Bugo\SCSS\CompilerOptions;
use Bugo\SCSS\Exceptions\ModuleResolutionException;
use Bugo\SCSS\Exceptions\UndefinedSymbolException;
use Bugo\SCSS\Style;
use Tests\Support\MemoryLoader;

describe('Module export access', function () {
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
        'module-exports-borrowed-variables-expanded' => [
            '@use "sass:meta";@use "sass:map";@use "wrapper";.a{v:map.has-key(meta.module-variables(wrapper),"borrowed");}',
            ['/base.scss' => '$borrowed:3;@function borrowed(){@return 7;}@mixin borrowed(){value:11;}', '/wrapper.scss' => '@use "base" as *;$owned:5;@function owned(){@return 13;}@mixin owned(){value:17;}$_secret:19;@function _secret(){@return 23;}@mixin _secret(){value:29;}'],
            Style::EXPANDED,
            null,
            <<<'RESULT'
            .a {
              v: false;
            }
            RESULT,
        ],
        'module-exports-borrowed-functions-expanded' => [
            '@use "sass:meta";@use "sass:map";@use "wrapper";.a{v:map.has-key(meta.module-functions(wrapper),"borrowed");}',
            ['/base.scss' => '$borrowed:3;@function borrowed(){@return 7;}@mixin borrowed(){value:11;}', '/wrapper.scss' => '@use "base" as *;$owned:5;@function owned(){@return 13;}@mixin owned(){value:17;}$_secret:19;@function _secret(){@return 23;}@mixin _secret(){value:29;}'],
            Style::EXPANDED,
            null,
            <<<'RESULT'
            .a {
              v: false;
            }
            RESULT,
        ],
        'module-exports-borrowed-mixins-expanded' => [
            '@use "sass:meta";@use "sass:map";@use "wrapper";.a{v:map.has-key(meta.module-mixins(wrapper),"borrowed");}',
            ['/base.scss' => '$borrowed:3;@function borrowed(){@return 7;}@mixin borrowed(){value:11;}', '/wrapper.scss' => '@use "base" as *;$owned:5;@function owned(){@return 13;}@mixin owned(){value:17;}$_secret:19;@function _secret(){@return 23;}@mixin _secret(){value:29;}'],
            Style::EXPANDED,
            null,
            <<<'RESULT'
            .a {
              v: false;
            }
            RESULT,
        ],
        'module-exports-borrowed-variable-exists-expanded' => [
            '@use "sass:meta";@use "sass:map";@use "wrapper";.a{v:meta.global-variable-exists("borrowed",$module:wrapper);}',
            ['/base.scss' => '$borrowed:3;@function borrowed(){@return 7;}@mixin borrowed(){value:11;}', '/wrapper.scss' => '@use "base" as *;$owned:5;@function owned(){@return 13;}@mixin owned(){value:17;}$_secret:19;@function _secret(){@return 23;}@mixin _secret(){value:29;}'],
            Style::EXPANDED,
            null,
            <<<'RESULT'
            .a {
              v: false;
            }
            RESULT,
        ],
        'module-exports-borrowed-function-exists-expanded' => [
            '@use "sass:meta";@use "sass:map";@use "wrapper";.a{v:meta.function-exists("borrowed",$module:wrapper);}',
            ['/base.scss' => '$borrowed:3;@function borrowed(){@return 7;}@mixin borrowed(){value:11;}', '/wrapper.scss' => '@use "base" as *;$owned:5;@function owned(){@return 13;}@mixin owned(){value:17;}$_secret:19;@function _secret(){@return 23;}@mixin _secret(){value:29;}'],
            Style::EXPANDED,
            null,
            <<<'RESULT'
            .a {
              v: false;
            }
            RESULT,
        ],
        'module-exports-borrowed-mixin-exists-expanded' => [
            '@use "sass:meta";@use "sass:map";@use "wrapper";.a{v:meta.mixin-exists("borrowed",$module:wrapper);}',
            ['/base.scss' => '$borrowed:3;@function borrowed(){@return 7;}@mixin borrowed(){value:11;}', '/wrapper.scss' => '@use "base" as *;$owned:5;@function owned(){@return 13;}@mixin owned(){value:17;}$_secret:19;@function _secret(){@return 23;}@mixin _secret(){value:29;}'],
            Style::EXPANDED,
            null,
            <<<'RESULT'
            .a {
              v: false;
            }
            RESULT,
        ],
        'module-exports-borrowed-variable-read-expanded' => [
            '@use "sass:meta";@use "sass:map";@use "wrapper";.a{v:wrapper.$borrowed;}',
            ['/base.scss' => '$borrowed:3;@function borrowed(){@return 7;}@mixin borrowed(){value:11;}', '/wrapper.scss' => '@use "base" as *;$owned:5;@function owned(){@return 13;}@mixin owned(){value:17;}$_secret:19;@function _secret(){@return 23;}@mixin _secret(){value:29;}'],
            Style::EXPANDED,
            UndefinedSymbolException::class,
            'Undefined variable $borrowed in module \'wrapper\'.',
        ],
        'module-exports-borrowed-function-call-expanded' => [
            '@use "sass:meta";@use "sass:map";@use "wrapper";.a{v:wrapper.borrowed();}',
            ['/base.scss' => '$borrowed:3;@function borrowed(){@return 7;}@mixin borrowed(){value:11;}', '/wrapper.scss' => '@use "base" as *;$owned:5;@function owned(){@return 13;}@mixin owned(){value:17;}$_secret:19;@function _secret(){@return 23;}@mixin _secret(){value:29;}'],
            Style::EXPANDED,
            UndefinedSymbolException::class,
            'Undefined function: wrapper.borrowed',
        ],
        'module-exports-borrowed-mixin-call-expanded' => [
            '@use "sass:meta";@use "sass:map";@use "wrapper";.a{@include wrapper.borrowed();}',
            ['/base.scss' => '$borrowed:3;@function borrowed(){@return 7;}@mixin borrowed(){value:11;}', '/wrapper.scss' => '@use "base" as *;$owned:5;@function owned(){@return 13;}@mixin owned(){value:17;}$_secret:19;@function _secret(){@return 23;}@mixin _secret(){value:29;}'],
            Style::EXPANDED,
            UndefinedSymbolException::class,
            'Undefined mixin: borrowed',
        ],
        'module-exports-borrowed-function-reference-expanded' => [
            '@use "sass:meta";@use "sass:map";@use "wrapper";$ref:meta.get-function("borrowed",$module:wrapper);.a{v:meta.call($ref);}',
            ['/base.scss' => '$borrowed:3;@function borrowed(){@return 7;}@mixin borrowed(){value:11;}', '/wrapper.scss' => '@use "base" as *;$owned:5;@function owned(){@return 13;}@mixin owned(){value:17;}$_secret:19;@function _secret(){@return 23;}@mixin _secret(){value:29;}'],
            Style::EXPANDED,
            ModuleResolutionException::class,
            'meta.get-function() could not find \'borrowed\' in module \'wrapper\'.',
        ],
        'module-exports-borrowed-mixin-reference-expanded' => [
            '@use "sass:meta";@use "sass:map";@use "wrapper";$ref:meta.get-mixin("borrowed",$module:wrapper);.a{@include meta.apply($ref);}',
            ['/base.scss' => '$borrowed:3;@function borrowed(){@return 7;}@mixin borrowed(){value:11;}', '/wrapper.scss' => '@use "base" as *;$owned:5;@function owned(){@return 13;}@mixin owned(){value:17;}$_secret:19;@function _secret(){@return 23;}@mixin _secret(){value:29;}'],
            Style::EXPANDED,
            ModuleResolutionException::class,
            'meta.get-mixin() could not find \'borrowed\' in module \'wrapper\'.',
        ],
        'module-exports-owned-variables-expanded' => [
            '@use "sass:meta";@use "sass:map";@use "wrapper";.a{v:map.has-key(meta.module-variables(wrapper),"owned");}',
            ['/base.scss' => '$borrowed:3;@function borrowed(){@return 7;}@mixin borrowed(){value:11;}', '/wrapper.scss' => '@use "base" as *;$owned:5;@function owned(){@return 13;}@mixin owned(){value:17;}$_secret:19;@function _secret(){@return 23;}@mixin _secret(){value:29;}'],
            Style::EXPANDED,
            null,
            <<<'RESULT'
            .a {
              v: true;
            }
            RESULT,
        ],
        'module-exports-owned-functions-expanded' => [
            '@use "sass:meta";@use "sass:map";@use "wrapper";.a{v:map.has-key(meta.module-functions(wrapper),"owned");}',
            ['/base.scss' => '$borrowed:3;@function borrowed(){@return 7;}@mixin borrowed(){value:11;}', '/wrapper.scss' => '@use "base" as *;$owned:5;@function owned(){@return 13;}@mixin owned(){value:17;}$_secret:19;@function _secret(){@return 23;}@mixin _secret(){value:29;}'],
            Style::EXPANDED,
            null,
            <<<'RESULT'
            .a {
              v: true;
            }
            RESULT,
        ],
        'module-exports-owned-mixins-expanded' => [
            '@use "sass:meta";@use "sass:map";@use "wrapper";.a{v:map.has-key(meta.module-mixins(wrapper),"owned");}',
            ['/base.scss' => '$borrowed:3;@function borrowed(){@return 7;}@mixin borrowed(){value:11;}', '/wrapper.scss' => '@use "base" as *;$owned:5;@function owned(){@return 13;}@mixin owned(){value:17;}$_secret:19;@function _secret(){@return 23;}@mixin _secret(){value:29;}'],
            Style::EXPANDED,
            null,
            <<<'RESULT'
            .a {
              v: true;
            }
            RESULT,
        ],
        'module-exports-owned-variable-exists-expanded' => [
            '@use "sass:meta";@use "sass:map";@use "wrapper";.a{v:meta.global-variable-exists("owned",$module:wrapper);}',
            ['/base.scss' => '$borrowed:3;@function borrowed(){@return 7;}@mixin borrowed(){value:11;}', '/wrapper.scss' => '@use "base" as *;$owned:5;@function owned(){@return 13;}@mixin owned(){value:17;}$_secret:19;@function _secret(){@return 23;}@mixin _secret(){value:29;}'],
            Style::EXPANDED,
            null,
            <<<'RESULT'
            .a {
              v: true;
            }
            RESULT,
        ],
        'module-exports-owned-function-exists-expanded' => [
            '@use "sass:meta";@use "sass:map";@use "wrapper";.a{v:meta.function-exists("owned",$module:wrapper);}',
            ['/base.scss' => '$borrowed:3;@function borrowed(){@return 7;}@mixin borrowed(){value:11;}', '/wrapper.scss' => '@use "base" as *;$owned:5;@function owned(){@return 13;}@mixin owned(){value:17;}$_secret:19;@function _secret(){@return 23;}@mixin _secret(){value:29;}'],
            Style::EXPANDED,
            null,
            <<<'RESULT'
            .a {
              v: true;
            }
            RESULT,
        ],
        'module-exports-owned-mixin-exists-expanded' => [
            '@use "sass:meta";@use "sass:map";@use "wrapper";.a{v:meta.mixin-exists("owned",$module:wrapper);}',
            ['/base.scss' => '$borrowed:3;@function borrowed(){@return 7;}@mixin borrowed(){value:11;}', '/wrapper.scss' => '@use "base" as *;$owned:5;@function owned(){@return 13;}@mixin owned(){value:17;}$_secret:19;@function _secret(){@return 23;}@mixin _secret(){value:29;}'],
            Style::EXPANDED,
            null,
            <<<'RESULT'
            .a {
              v: true;
            }
            RESULT,
        ],
        'module-exports-owned-variable-read-expanded' => [
            '@use "sass:meta";@use "sass:map";@use "wrapper";.a{v:wrapper.$owned;}',
            ['/base.scss' => '$borrowed:3;@function borrowed(){@return 7;}@mixin borrowed(){value:11;}', '/wrapper.scss' => '@use "base" as *;$owned:5;@function owned(){@return 13;}@mixin owned(){value:17;}$_secret:19;@function _secret(){@return 23;}@mixin _secret(){value:29;}'],
            Style::EXPANDED,
            null,
            <<<'RESULT'
            .a {
              v: 5;
            }
            RESULT,
        ],
        'module-exports-owned-function-call-expanded' => [
            '@use "sass:meta";@use "sass:map";@use "wrapper";.a{v:wrapper.owned();}',
            ['/base.scss' => '$borrowed:3;@function borrowed(){@return 7;}@mixin borrowed(){value:11;}', '/wrapper.scss' => '@use "base" as *;$owned:5;@function owned(){@return 13;}@mixin owned(){value:17;}$_secret:19;@function _secret(){@return 23;}@mixin _secret(){value:29;}'],
            Style::EXPANDED,
            null,
            <<<'RESULT'
            .a {
              v: 13;
            }
            RESULT,
        ],
        'module-exports-owned-mixin-call-expanded' => [
            '@use "sass:meta";@use "sass:map";@use "wrapper";.a{@include wrapper.owned();}',
            ['/base.scss' => '$borrowed:3;@function borrowed(){@return 7;}@mixin borrowed(){value:11;}', '/wrapper.scss' => '@use "base" as *;$owned:5;@function owned(){@return 13;}@mixin owned(){value:17;}$_secret:19;@function _secret(){@return 23;}@mixin _secret(){value:29;}'],
            Style::EXPANDED,
            null,
            <<<'RESULT'
            .a {
              value: 17;
            }
            RESULT,
        ],
        'module-exports-owned-function-reference-expanded' => [
            '@use "sass:meta";@use "sass:map";@use "wrapper";$ref:meta.get-function("owned",$module:wrapper);.a{v:meta.call($ref);}',
            ['/base.scss' => '$borrowed:3;@function borrowed(){@return 7;}@mixin borrowed(){value:11;}', '/wrapper.scss' => '@use "base" as *;$owned:5;@function owned(){@return 13;}@mixin owned(){value:17;}$_secret:19;@function _secret(){@return 23;}@mixin _secret(){value:29;}'],
            Style::EXPANDED,
            null,
            <<<'RESULT'
            .a {
              v: 13;
            }
            RESULT,
        ],
        'module-exports-owned-mixin-reference-expanded' => [
            '@use "sass:meta";@use "sass:map";@use "wrapper";$ref:meta.get-mixin("owned",$module:wrapper);.a{@include meta.apply($ref);}',
            ['/base.scss' => '$borrowed:3;@function borrowed(){@return 7;}@mixin borrowed(){value:11;}', '/wrapper.scss' => '@use "base" as *;$owned:5;@function owned(){@return 13;}@mixin owned(){value:17;}$_secret:19;@function _secret(){@return 23;}@mixin _secret(){value:29;}'],
            Style::EXPANDED,
            null,
            <<<'RESULT'
            .a {
              value: 17;
            }
            RESULT,
        ],
        'module-exports-_secret-variables-expanded' => [
            '@use "sass:meta";@use "sass:map";@use "wrapper";.a{v:map.has-key(meta.module-variables(wrapper),"_secret");}',
            ['/base.scss' => '$borrowed:3;@function borrowed(){@return 7;}@mixin borrowed(){value:11;}', '/wrapper.scss' => '@use "base" as *;$owned:5;@function owned(){@return 13;}@mixin owned(){value:17;}$_secret:19;@function _secret(){@return 23;}@mixin _secret(){value:29;}'],
            Style::EXPANDED,
            null,
            <<<'RESULT'
            .a {
              v: false;
            }
            RESULT,
        ],
        'module-exports-_secret-functions-expanded' => [
            '@use "sass:meta";@use "sass:map";@use "wrapper";.a{v:map.has-key(meta.module-functions(wrapper),"_secret");}',
            ['/base.scss' => '$borrowed:3;@function borrowed(){@return 7;}@mixin borrowed(){value:11;}', '/wrapper.scss' => '@use "base" as *;$owned:5;@function owned(){@return 13;}@mixin owned(){value:17;}$_secret:19;@function _secret(){@return 23;}@mixin _secret(){value:29;}'],
            Style::EXPANDED,
            null,
            <<<'RESULT'
            .a {
              v: false;
            }
            RESULT,
        ],
        'module-exports-_secret-mixins-expanded' => [
            '@use "sass:meta";@use "sass:map";@use "wrapper";.a{v:map.has-key(meta.module-mixins(wrapper),"_secret");}',
            ['/base.scss' => '$borrowed:3;@function borrowed(){@return 7;}@mixin borrowed(){value:11;}', '/wrapper.scss' => '@use "base" as *;$owned:5;@function owned(){@return 13;}@mixin owned(){value:17;}$_secret:19;@function _secret(){@return 23;}@mixin _secret(){value:29;}'],
            Style::EXPANDED,
            null,
            <<<'RESULT'
            .a {
              v: false;
            }
            RESULT,
        ],
        'module-exports-_secret-variable-exists-expanded' => [
            '@use "sass:meta";@use "sass:map";@use "wrapper";.a{v:meta.global-variable-exists("_secret",$module:wrapper);}',
            ['/base.scss' => '$borrowed:3;@function borrowed(){@return 7;}@mixin borrowed(){value:11;}', '/wrapper.scss' => '@use "base" as *;$owned:5;@function owned(){@return 13;}@mixin owned(){value:17;}$_secret:19;@function _secret(){@return 23;}@mixin _secret(){value:29;}'],
            Style::EXPANDED,
            null,
            <<<'RESULT'
            .a {
              v: false;
            }
            RESULT,
        ],
        'module-exports-_secret-function-exists-expanded' => [
            '@use "sass:meta";@use "sass:map";@use "wrapper";.a{v:meta.function-exists("_secret",$module:wrapper);}',
            ['/base.scss' => '$borrowed:3;@function borrowed(){@return 7;}@mixin borrowed(){value:11;}', '/wrapper.scss' => '@use "base" as *;$owned:5;@function owned(){@return 13;}@mixin owned(){value:17;}$_secret:19;@function _secret(){@return 23;}@mixin _secret(){value:29;}'],
            Style::EXPANDED,
            null,
            <<<'RESULT'
            .a {
              v: false;
            }
            RESULT,
        ],
        'module-exports-_secret-mixin-exists-expanded' => [
            '@use "sass:meta";@use "sass:map";@use "wrapper";.a{v:meta.mixin-exists("_secret",$module:wrapper);}',
            ['/base.scss' => '$borrowed:3;@function borrowed(){@return 7;}@mixin borrowed(){value:11;}', '/wrapper.scss' => '@use "base" as *;$owned:5;@function owned(){@return 13;}@mixin owned(){value:17;}$_secret:19;@function _secret(){@return 23;}@mixin _secret(){value:29;}'],
            Style::EXPANDED,
            null,
            <<<'RESULT'
            .a {
              v: false;
            }
            RESULT,
        ],
        'module-exports-_secret-variable-read-expanded' => [
            '@use "sass:meta";@use "sass:map";@use "wrapper";.a{v:wrapper.$_secret;}',
            ['/base.scss' => '$borrowed:3;@function borrowed(){@return 7;}@mixin borrowed(){value:11;}', '/wrapper.scss' => '@use "base" as *;$owned:5;@function owned(){@return 13;}@mixin owned(){value:17;}$_secret:19;@function _secret(){@return 23;}@mixin _secret(){value:29;}'],
            Style::EXPANDED,
            UndefinedSymbolException::class,
            'Undefined variable $_secret in module \'wrapper\'.',
        ],
        'module-exports-_secret-function-call-expanded' => [
            '@use "sass:meta";@use "sass:map";@use "wrapper";.a{v:wrapper._secret();}',
            ['/base.scss' => '$borrowed:3;@function borrowed(){@return 7;}@mixin borrowed(){value:11;}', '/wrapper.scss' => '@use "base" as *;$owned:5;@function owned(){@return 13;}@mixin owned(){value:17;}$_secret:19;@function _secret(){@return 23;}@mixin _secret(){value:29;}'],
            Style::EXPANDED,
            UndefinedSymbolException::class,
            'Undefined function: wrapper._secret',
        ],
        'module-exports-_secret-mixin-call-expanded' => [
            '@use "sass:meta";@use "sass:map";@use "wrapper";.a{@include wrapper._secret();}',
            ['/base.scss' => '$borrowed:3;@function borrowed(){@return 7;}@mixin borrowed(){value:11;}', '/wrapper.scss' => '@use "base" as *;$owned:5;@function owned(){@return 13;}@mixin owned(){value:17;}$_secret:19;@function _secret(){@return 23;}@mixin _secret(){value:29;}'],
            Style::EXPANDED,
            UndefinedSymbolException::class,
            'Undefined mixin: _secret',
        ],
        'module-exports-_secret-function-reference-expanded' => [
            '@use "sass:meta";@use "sass:map";@use "wrapper";$ref:meta.get-function("_secret",$module:wrapper);.a{v:meta.call($ref);}',
            ['/base.scss' => '$borrowed:3;@function borrowed(){@return 7;}@mixin borrowed(){value:11;}', '/wrapper.scss' => '@use "base" as *;$owned:5;@function owned(){@return 13;}@mixin owned(){value:17;}$_secret:19;@function _secret(){@return 23;}@mixin _secret(){value:29;}'],
            Style::EXPANDED,
            ModuleResolutionException::class,
            'meta.get-function() could not find \'_secret\' in module \'wrapper\'.',
        ],
        'module-exports-_secret-mixin-reference-expanded' => [
            '@use "sass:meta";@use "sass:map";@use "wrapper";$ref:meta.get-mixin("_secret",$module:wrapper);.a{@include meta.apply($ref);}',
            ['/base.scss' => '$borrowed:3;@function borrowed(){@return 7;}@mixin borrowed(){value:11;}', '/wrapper.scss' => '@use "base" as *;$owned:5;@function owned(){@return 13;}@mixin owned(){value:17;}$_secret:19;@function _secret(){@return 23;}@mixin _secret(){value:29;}'],
            Style::EXPANDED,
            ModuleResolutionException::class,
            'meta.get-mixin() could not find \'_secret\' in module \'wrapper\'.',
        ],
        'module-exports-absent-variables-expanded' => [
            '@use "sass:meta";@use "sass:map";@use "wrapper";.a{v:map.has-key(meta.module-variables(wrapper),"absent");}',
            ['/base.scss' => '$borrowed:3;@function borrowed(){@return 7;}@mixin borrowed(){value:11;}', '/wrapper.scss' => '@use "base" as *;$owned:5;@function owned(){@return 13;}@mixin owned(){value:17;}$_secret:19;@function _secret(){@return 23;}@mixin _secret(){value:29;}'],
            Style::EXPANDED,
            null,
            <<<'RESULT'
            .a {
              v: false;
            }
            RESULT,
        ],
        'module-exports-absent-functions-expanded' => [
            '@use "sass:meta";@use "sass:map";@use "wrapper";.a{v:map.has-key(meta.module-functions(wrapper),"absent");}',
            ['/base.scss' => '$borrowed:3;@function borrowed(){@return 7;}@mixin borrowed(){value:11;}', '/wrapper.scss' => '@use "base" as *;$owned:5;@function owned(){@return 13;}@mixin owned(){value:17;}$_secret:19;@function _secret(){@return 23;}@mixin _secret(){value:29;}'],
            Style::EXPANDED,
            null,
            <<<'RESULT'
            .a {
              v: false;
            }
            RESULT,
        ],
        'module-exports-absent-mixins-expanded' => [
            '@use "sass:meta";@use "sass:map";@use "wrapper";.a{v:map.has-key(meta.module-mixins(wrapper),"absent");}',
            ['/base.scss' => '$borrowed:3;@function borrowed(){@return 7;}@mixin borrowed(){value:11;}', '/wrapper.scss' => '@use "base" as *;$owned:5;@function owned(){@return 13;}@mixin owned(){value:17;}$_secret:19;@function _secret(){@return 23;}@mixin _secret(){value:29;}'],
            Style::EXPANDED,
            null,
            <<<'RESULT'
            .a {
              v: false;
            }
            RESULT,
        ],
        'module-exports-absent-variable-exists-expanded' => [
            '@use "sass:meta";@use "sass:map";@use "wrapper";.a{v:meta.global-variable-exists("absent",$module:wrapper);}',
            ['/base.scss' => '$borrowed:3;@function borrowed(){@return 7;}@mixin borrowed(){value:11;}', '/wrapper.scss' => '@use "base" as *;$owned:5;@function owned(){@return 13;}@mixin owned(){value:17;}$_secret:19;@function _secret(){@return 23;}@mixin _secret(){value:29;}'],
            Style::EXPANDED,
            null,
            <<<'RESULT'
            .a {
              v: false;
            }
            RESULT,
        ],
        'module-exports-absent-function-exists-expanded' => [
            '@use "sass:meta";@use "sass:map";@use "wrapper";.a{v:meta.function-exists("absent",$module:wrapper);}',
            ['/base.scss' => '$borrowed:3;@function borrowed(){@return 7;}@mixin borrowed(){value:11;}', '/wrapper.scss' => '@use "base" as *;$owned:5;@function owned(){@return 13;}@mixin owned(){value:17;}$_secret:19;@function _secret(){@return 23;}@mixin _secret(){value:29;}'],
            Style::EXPANDED,
            null,
            <<<'RESULT'
            .a {
              v: false;
            }
            RESULT,
        ],
        'module-exports-absent-mixin-exists-expanded' => [
            '@use "sass:meta";@use "sass:map";@use "wrapper";.a{v:meta.mixin-exists("absent",$module:wrapper);}',
            ['/base.scss' => '$borrowed:3;@function borrowed(){@return 7;}@mixin borrowed(){value:11;}', '/wrapper.scss' => '@use "base" as *;$owned:5;@function owned(){@return 13;}@mixin owned(){value:17;}$_secret:19;@function _secret(){@return 23;}@mixin _secret(){value:29;}'],
            Style::EXPANDED,
            null,
            <<<'RESULT'
            .a {
              v: false;
            }
            RESULT,
        ],
        'module-exports-absent-variable-read-expanded' => [
            '@use "sass:meta";@use "sass:map";@use "wrapper";.a{v:wrapper.$absent;}',
            ['/base.scss' => '$borrowed:3;@function borrowed(){@return 7;}@mixin borrowed(){value:11;}', '/wrapper.scss' => '@use "base" as *;$owned:5;@function owned(){@return 13;}@mixin owned(){value:17;}$_secret:19;@function _secret(){@return 23;}@mixin _secret(){value:29;}'],
            Style::EXPANDED,
            UndefinedSymbolException::class,
            'Undefined variable $absent in module \'wrapper\'.',
        ],
        'module-exports-absent-function-call-expanded' => [
            '@use "sass:meta";@use "sass:map";@use "wrapper";.a{v:wrapper.absent();}',
            ['/base.scss' => '$borrowed:3;@function borrowed(){@return 7;}@mixin borrowed(){value:11;}', '/wrapper.scss' => '@use "base" as *;$owned:5;@function owned(){@return 13;}@mixin owned(){value:17;}$_secret:19;@function _secret(){@return 23;}@mixin _secret(){value:29;}'],
            Style::EXPANDED,
            UndefinedSymbolException::class,
            'Undefined function: wrapper.absent',
        ],
        'module-exports-absent-mixin-call-expanded' => [
            '@use "sass:meta";@use "sass:map";@use "wrapper";.a{@include wrapper.absent();}',
            ['/base.scss' => '$borrowed:3;@function borrowed(){@return 7;}@mixin borrowed(){value:11;}', '/wrapper.scss' => '@use "base" as *;$owned:5;@function owned(){@return 13;}@mixin owned(){value:17;}$_secret:19;@function _secret(){@return 23;}@mixin _secret(){value:29;}'],
            Style::EXPANDED,
            UndefinedSymbolException::class,
            'Undefined mixin: absent',
        ],
        'module-exports-absent-function-reference-expanded' => [
            '@use "sass:meta";@use "sass:map";@use "wrapper";$ref:meta.get-function("absent",$module:wrapper);.a{v:meta.call($ref);}',
            ['/base.scss' => '$borrowed:3;@function borrowed(){@return 7;}@mixin borrowed(){value:11;}', '/wrapper.scss' => '@use "base" as *;$owned:5;@function owned(){@return 13;}@mixin owned(){value:17;}$_secret:19;@function _secret(){@return 23;}@mixin _secret(){value:29;}'],
            Style::EXPANDED,
            ModuleResolutionException::class,
            'meta.get-function() could not find \'absent\' in module \'wrapper\'.',
        ],
        'module-exports-absent-mixin-reference-expanded' => [
            '@use "sass:meta";@use "sass:map";@use "wrapper";$ref:meta.get-mixin("absent",$module:wrapper);.a{@include meta.apply($ref);}',
            ['/base.scss' => '$borrowed:3;@function borrowed(){@return 7;}@mixin borrowed(){value:11;}', '/wrapper.scss' => '@use "base" as *;$owned:5;@function owned(){@return 13;}@mixin owned(){value:17;}$_secret:19;@function _secret(){@return 23;}@mixin _secret(){value:29;}'],
            Style::EXPANDED,
            ModuleResolutionException::class,
            'meta.get-mixin() could not find \'absent\' in module \'wrapper\'.',
        ],
        'module-exports-lexical-use-expanded' => [
            '@use "wrapper";.a{v:wrapper.read();@include wrapper.emit();}',
            ['/base.scss' => '$borrowed:3;@function borrowed(){@return 7;}@mixin borrowed(){value:11;}', '/wrapper.scss' => '@use "base" as *;$owned:5;@function owned(){@return 13;}@mixin owned(){value:17;}$_secret:19;@function _secret(){@return 23;}@mixin _secret(){value:29;}@function read(){@return $borrowed + borrowed();}@mixin emit(){@include borrowed();}'],
            Style::EXPANDED,
            null,
            <<<'RESULT'
            .a {
              v: 10;
              value: 11;
            }
            RESULT,
        ],
        'module-exports-forwarded-expanded' => [
            '@use "wrapper";.a{v:wrapper.ui-owned();@include wrapper.ui-owned();}',
            ['/base.scss' => '$borrowed:3;@function borrowed(){@return 7;}@mixin borrowed(){value:11;}', '/wrapper.scss' => '@forward "origin" as ui-*;@use "base" as *;$owned:5;@function owned(){@return 13;}@mixin owned(){value:17;}$_secret:19;@function _secret(){@return 23;}@mixin _secret(){value:29;}', '/origin.scss' => '$owned:5;@function owned(){@return 13;}@mixin owned(){value:17;}'],
            Style::EXPANDED,
            null,
            <<<'RESULT'
            .a {
              v: 13;
              value: 17;
            }
            RESULT,
        ],
        'module-exports-write-imported-expanded' => [
            '@use "wrapper";wrapper.$borrowed:9;.a{v:wrapper.read();}',
            ['/base.scss' => '$borrowed:3;@function borrowed(){@return 7;}@mixin borrowed(){value:11;}', '/wrapper.scss' => '@use "base" as *;$owned:5;@function owned(){@return 13;}@mixin owned(){value:17;}$_secret:19;@function _secret(){@return 23;}@mixin _secret(){value:29;}@function read(){@return $borrowed;}'],
            Style::EXPANDED,
            UndefinedSymbolException::class,
            'Undefined variable $borrowed in module \'wrapper\'.',
        ],
        'module-exports-write-new-expanded' => [
            '@use "wrapper";wrapper.$new:9;.a{v:wrapper.$new;}',
            ['/base.scss' => '$borrowed:3;@function borrowed(){@return 7;}@mixin borrowed(){value:11;}', '/wrapper.scss' => '@use "base" as *;$owned:5;@function owned(){@return 13;}@mixin owned(){value:17;}$_secret:19;@function _secret(){@return 23;}@mixin _secret(){value:29;}@function read(){@return $borrowed;}'],
            Style::EXPANDED,
            UndefinedSymbolException::class,
            'Undefined variable $new in module \'wrapper\'.',
        ],
        'module-exports-write-forward-collision-expanded' => [
            '@use "wrapper";wrapper.$owned:9;.a{v:wrapper.$owned;}',
            ['/base.scss' => '$owned:41;@function owned(){@return 43;}@mixin owned(){value:47;}', '/wrapper.scss' => '@forward "origin";@use "base" as *;', '/origin.scss' => '$owned:5;@function owned(){@return 13;}@mixin owned(){value:17;}'],
            Style::EXPANDED,
            null,
            <<<'RESULT'
            .a {
              v: 9;
            }
            RESULT,
        ],
        'module-exports-imported-name-forwarded-expanded' => [
            '@use "wrapper";.a{v:wrapper.$owned;f:wrapper.owned();@include wrapper.owned();}',
            ['/base.scss' => '$owned:41;@function owned(){@return 43;}@mixin owned(){value:47;}', '/wrapper.scss' => '@forward "origin";@use "base" as *;', '/origin.scss' => '$owned:5;@function owned(){@return 13;}@mixin owned(){value:17;}'],
            Style::EXPANDED,
            null,
            <<<'RESULT'
            .a {
              v: 5;
              f: 13;
              value: 17;
            }
            RESULT,
        ],
        'module-exports-private-canonical-functions-expanded' => [
            '@use "sass:meta";@use "sass:map";@use "wrapper";.a{v:map.has-key(meta.module-functions(wrapper),"-secret");}',
            ['/wrapper.scss' => '@function _secret(){@return 1;}@mixin _secret(){v:2;}'],
            Style::EXPANDED,
            null,
            <<<'RESULT'
            .a {
              v: false;
            }
            RESULT,
        ],
        'module-exports-private-canonical-mixins-expanded' => [
            '@use "sass:meta";@use "sass:map";@use "wrapper";.a{v:map.has-key(meta.module-mixins(wrapper),"-secret");}',
            ['/wrapper.scss' => '@function _secret(){@return 1;}@mixin _secret(){v:2;}'],
            Style::EXPANDED,
            null,
            <<<'RESULT'
            .a {
              v: false;
            }
            RESULT,
        ],
        'module-exports-forward-builtin-valid-expanded' => [
            '@use "fw" as f;.a{v:f.s-index("abc","b");}',
            ['/fw.scss' => '@forward "sass:string" as s-*;'],
            Style::EXPANDED,
            null,
            <<<'RESULT'
            .a {
              v: 2;
            }
            RESULT,
        ],
        'module-exports-forward-builtin-missing-expanded' => [
            '@use "fw" as f;.a{v:f.rgb(1,2,3);}',
            ['/fw.scss' => '@forward "sass:string" as s-*;'],
            Style::EXPANDED,
            UndefinedSymbolException::class,
            'Undefined function: f.rgb',
        ],
        'module-exports-forward-builtin-empty-expanded' => [
            '@use "fw" as f;.a{v:f.s-("abc");}',
            ['/fw.scss' => '@forward "sass:string" as s-*;'],
            Style::EXPANDED,
            UndefinedSymbolException::class,
            'Undefined function: f.s-',
        ],
        'module-exports-forward-builtin-css-expanded' => [
            '@use "fw" as f;.a{v:f.c-rgb(var(--r),0,0);}',
            ['/fw.scss' => '@forward "sass:color" as c-*;'],
            Style::EXPANDED,
            UndefinedSymbolException::class,
            'Undefined function: f.c-rgb',
        ],
        'module-exports-forward-bare-function-expanded' => [
            '@forward "origin";.a{v:owned();}',
            ['/origin.scss' => '@function owned(){@return 7;}'],
            Style::EXPANDED,
            null,
            <<<'RESULT'
            .a {
              v: owned();
            }
            RESULT,
        ],
        'module-exports-forward-bare-mixin-expanded' => [
            '@forward "origin";.a{@include owned();}',
            ['/origin.scss' => '@mixin owned(){v:7;}'],
            Style::EXPANDED,
            UndefinedSymbolException::class,
            'Undefined mixin: owned',
        ],
        'module-exports-forward-star-callables-expanded' => [
            '@use "middle" as *;.a{v:owned();@include owned();}',
            ['/origin.scss' => '@function owned(){@return 7;}@mixin owned(){v:11;}', '/middle.scss' => '@forward "origin";'],
            Style::EXPANDED,
            null,
            <<<'RESULT'
            .a {
              v: 7;
              v: 11;
            }
            RESULT,
        ],
        'module-exports-legacy-private-import-expanded' => [
            '@import "base";.a{v:read();secret:$_secret;@include emit();}',
            ['/base.scss' => '$_secret:3;@function _helper(){@return 7;}@mixin _emit(){v:11;}@function read(){@return _helper();}@mixin emit(){@include _emit();}'],
            Style::EXPANDED,
            null,
            <<<'RESULT'
            .a {
              v: 7;
              secret: 3;
              v: 11;
            }
            RESULT,
        ],
        'module-exports-borrowed-variables-compressed' => [
            '@use "sass:meta";@use "sass:map";@use "wrapper";.a{v:map.has-key(meta.module-variables(wrapper),"borrowed");}',
            ['/base.scss' => '$borrowed:3;@function borrowed(){@return 7;}@mixin borrowed(){value:11;}', '/wrapper.scss' => '@use "base" as *;$owned:5;@function owned(){@return 13;}@mixin owned(){value:17;}$_secret:19;@function _secret(){@return 23;}@mixin _secret(){value:29;}'],
            Style::COMPRESSED,
            null,
            '.a{v:false}',
        ],
        'module-exports-borrowed-functions-compressed' => [
            '@use "sass:meta";@use "sass:map";@use "wrapper";.a{v:map.has-key(meta.module-functions(wrapper),"borrowed");}',
            ['/base.scss' => '$borrowed:3;@function borrowed(){@return 7;}@mixin borrowed(){value:11;}', '/wrapper.scss' => '@use "base" as *;$owned:5;@function owned(){@return 13;}@mixin owned(){value:17;}$_secret:19;@function _secret(){@return 23;}@mixin _secret(){value:29;}'],
            Style::COMPRESSED,
            null,
            '.a{v:false}',
        ],
        'module-exports-borrowed-mixins-compressed' => [
            '@use "sass:meta";@use "sass:map";@use "wrapper";.a{v:map.has-key(meta.module-mixins(wrapper),"borrowed");}',
            ['/base.scss' => '$borrowed:3;@function borrowed(){@return 7;}@mixin borrowed(){value:11;}', '/wrapper.scss' => '@use "base" as *;$owned:5;@function owned(){@return 13;}@mixin owned(){value:17;}$_secret:19;@function _secret(){@return 23;}@mixin _secret(){value:29;}'],
            Style::COMPRESSED,
            null,
            '.a{v:false}',
        ],
        'module-exports-borrowed-variable-exists-compressed' => [
            '@use "sass:meta";@use "sass:map";@use "wrapper";.a{v:meta.global-variable-exists("borrowed",$module:wrapper);}',
            ['/base.scss' => '$borrowed:3;@function borrowed(){@return 7;}@mixin borrowed(){value:11;}', '/wrapper.scss' => '@use "base" as *;$owned:5;@function owned(){@return 13;}@mixin owned(){value:17;}$_secret:19;@function _secret(){@return 23;}@mixin _secret(){value:29;}'],
            Style::COMPRESSED,
            null,
            '.a{v:false}',
        ],
        'module-exports-borrowed-function-exists-compressed' => [
            '@use "sass:meta";@use "sass:map";@use "wrapper";.a{v:meta.function-exists("borrowed",$module:wrapper);}',
            ['/base.scss' => '$borrowed:3;@function borrowed(){@return 7;}@mixin borrowed(){value:11;}', '/wrapper.scss' => '@use "base" as *;$owned:5;@function owned(){@return 13;}@mixin owned(){value:17;}$_secret:19;@function _secret(){@return 23;}@mixin _secret(){value:29;}'],
            Style::COMPRESSED,
            null,
            '.a{v:false}',
        ],
        'module-exports-borrowed-mixin-exists-compressed' => [
            '@use "sass:meta";@use "sass:map";@use "wrapper";.a{v:meta.mixin-exists("borrowed",$module:wrapper);}',
            ['/base.scss' => '$borrowed:3;@function borrowed(){@return 7;}@mixin borrowed(){value:11;}', '/wrapper.scss' => '@use "base" as *;$owned:5;@function owned(){@return 13;}@mixin owned(){value:17;}$_secret:19;@function _secret(){@return 23;}@mixin _secret(){value:29;}'],
            Style::COMPRESSED,
            null,
            '.a{v:false}',
        ],
        'module-exports-borrowed-variable-read-compressed' => [
            '@use "sass:meta";@use "sass:map";@use "wrapper";.a{v:wrapper.$borrowed;}',
            ['/base.scss' => '$borrowed:3;@function borrowed(){@return 7;}@mixin borrowed(){value:11;}', '/wrapper.scss' => '@use "base" as *;$owned:5;@function owned(){@return 13;}@mixin owned(){value:17;}$_secret:19;@function _secret(){@return 23;}@mixin _secret(){value:29;}'],
            Style::COMPRESSED,
            UndefinedSymbolException::class,
            'Undefined variable $borrowed in module \'wrapper\'.',
        ],
        'module-exports-borrowed-function-call-compressed' => [
            '@use "sass:meta";@use "sass:map";@use "wrapper";.a{v:wrapper.borrowed();}',
            ['/base.scss' => '$borrowed:3;@function borrowed(){@return 7;}@mixin borrowed(){value:11;}', '/wrapper.scss' => '@use "base" as *;$owned:5;@function owned(){@return 13;}@mixin owned(){value:17;}$_secret:19;@function _secret(){@return 23;}@mixin _secret(){value:29;}'],
            Style::COMPRESSED,
            UndefinedSymbolException::class,
            'Undefined function: wrapper.borrowed',
        ],
        'module-exports-borrowed-mixin-call-compressed' => [
            '@use "sass:meta";@use "sass:map";@use "wrapper";.a{@include wrapper.borrowed();}',
            ['/base.scss' => '$borrowed:3;@function borrowed(){@return 7;}@mixin borrowed(){value:11;}', '/wrapper.scss' => '@use "base" as *;$owned:5;@function owned(){@return 13;}@mixin owned(){value:17;}$_secret:19;@function _secret(){@return 23;}@mixin _secret(){value:29;}'],
            Style::COMPRESSED,
            UndefinedSymbolException::class,
            'Undefined mixin: borrowed',
        ],
        'module-exports-borrowed-function-reference-compressed' => [
            '@use "sass:meta";@use "sass:map";@use "wrapper";$ref:meta.get-function("borrowed",$module:wrapper);.a{v:meta.call($ref);}',
            ['/base.scss' => '$borrowed:3;@function borrowed(){@return 7;}@mixin borrowed(){value:11;}', '/wrapper.scss' => '@use "base" as *;$owned:5;@function owned(){@return 13;}@mixin owned(){value:17;}$_secret:19;@function _secret(){@return 23;}@mixin _secret(){value:29;}'],
            Style::COMPRESSED,
            ModuleResolutionException::class,
            'meta.get-function() could not find \'borrowed\' in module \'wrapper\'.',
        ],
        'module-exports-borrowed-mixin-reference-compressed' => [
            '@use "sass:meta";@use "sass:map";@use "wrapper";$ref:meta.get-mixin("borrowed",$module:wrapper);.a{@include meta.apply($ref);}',
            ['/base.scss' => '$borrowed:3;@function borrowed(){@return 7;}@mixin borrowed(){value:11;}', '/wrapper.scss' => '@use "base" as *;$owned:5;@function owned(){@return 13;}@mixin owned(){value:17;}$_secret:19;@function _secret(){@return 23;}@mixin _secret(){value:29;}'],
            Style::COMPRESSED,
            ModuleResolutionException::class,
            'meta.get-mixin() could not find \'borrowed\' in module \'wrapper\'.',
        ],
        'module-exports-owned-variables-compressed' => [
            '@use "sass:meta";@use "sass:map";@use "wrapper";.a{v:map.has-key(meta.module-variables(wrapper),"owned");}',
            ['/base.scss' => '$borrowed:3;@function borrowed(){@return 7;}@mixin borrowed(){value:11;}', '/wrapper.scss' => '@use "base" as *;$owned:5;@function owned(){@return 13;}@mixin owned(){value:17;}$_secret:19;@function _secret(){@return 23;}@mixin _secret(){value:29;}'],
            Style::COMPRESSED,
            null,
            '.a{v:true}',
        ],
        'module-exports-owned-functions-compressed' => [
            '@use "sass:meta";@use "sass:map";@use "wrapper";.a{v:map.has-key(meta.module-functions(wrapper),"owned");}',
            ['/base.scss' => '$borrowed:3;@function borrowed(){@return 7;}@mixin borrowed(){value:11;}', '/wrapper.scss' => '@use "base" as *;$owned:5;@function owned(){@return 13;}@mixin owned(){value:17;}$_secret:19;@function _secret(){@return 23;}@mixin _secret(){value:29;}'],
            Style::COMPRESSED,
            null,
            '.a{v:true}',
        ],
        'module-exports-owned-mixins-compressed' => [
            '@use "sass:meta";@use "sass:map";@use "wrapper";.a{v:map.has-key(meta.module-mixins(wrapper),"owned");}',
            ['/base.scss' => '$borrowed:3;@function borrowed(){@return 7;}@mixin borrowed(){value:11;}', '/wrapper.scss' => '@use "base" as *;$owned:5;@function owned(){@return 13;}@mixin owned(){value:17;}$_secret:19;@function _secret(){@return 23;}@mixin _secret(){value:29;}'],
            Style::COMPRESSED,
            null,
            '.a{v:true}',
        ],
        'module-exports-owned-variable-exists-compressed' => [
            '@use "sass:meta";@use "sass:map";@use "wrapper";.a{v:meta.global-variable-exists("owned",$module:wrapper);}',
            ['/base.scss' => '$borrowed:3;@function borrowed(){@return 7;}@mixin borrowed(){value:11;}', '/wrapper.scss' => '@use "base" as *;$owned:5;@function owned(){@return 13;}@mixin owned(){value:17;}$_secret:19;@function _secret(){@return 23;}@mixin _secret(){value:29;}'],
            Style::COMPRESSED,
            null,
            '.a{v:true}',
        ],
        'module-exports-owned-function-exists-compressed' => [
            '@use "sass:meta";@use "sass:map";@use "wrapper";.a{v:meta.function-exists("owned",$module:wrapper);}',
            ['/base.scss' => '$borrowed:3;@function borrowed(){@return 7;}@mixin borrowed(){value:11;}', '/wrapper.scss' => '@use "base" as *;$owned:5;@function owned(){@return 13;}@mixin owned(){value:17;}$_secret:19;@function _secret(){@return 23;}@mixin _secret(){value:29;}'],
            Style::COMPRESSED,
            null,
            '.a{v:true}',
        ],
        'module-exports-owned-mixin-exists-compressed' => [
            '@use "sass:meta";@use "sass:map";@use "wrapper";.a{v:meta.mixin-exists("owned",$module:wrapper);}',
            ['/base.scss' => '$borrowed:3;@function borrowed(){@return 7;}@mixin borrowed(){value:11;}', '/wrapper.scss' => '@use "base" as *;$owned:5;@function owned(){@return 13;}@mixin owned(){value:17;}$_secret:19;@function _secret(){@return 23;}@mixin _secret(){value:29;}'],
            Style::COMPRESSED,
            null,
            '.a{v:true}',
        ],
        'module-exports-owned-variable-read-compressed' => [
            '@use "sass:meta";@use "sass:map";@use "wrapper";.a{v:wrapper.$owned;}',
            ['/base.scss' => '$borrowed:3;@function borrowed(){@return 7;}@mixin borrowed(){value:11;}', '/wrapper.scss' => '@use "base" as *;$owned:5;@function owned(){@return 13;}@mixin owned(){value:17;}$_secret:19;@function _secret(){@return 23;}@mixin _secret(){value:29;}'],
            Style::COMPRESSED,
            null,
            '.a{v:5}',
        ],
        'module-exports-owned-function-call-compressed' => [
            '@use "sass:meta";@use "sass:map";@use "wrapper";.a{v:wrapper.owned();}',
            ['/base.scss' => '$borrowed:3;@function borrowed(){@return 7;}@mixin borrowed(){value:11;}', '/wrapper.scss' => '@use "base" as *;$owned:5;@function owned(){@return 13;}@mixin owned(){value:17;}$_secret:19;@function _secret(){@return 23;}@mixin _secret(){value:29;}'],
            Style::COMPRESSED,
            null,
            '.a{v:13}',
        ],
        'module-exports-owned-mixin-call-compressed' => [
            '@use "sass:meta";@use "sass:map";@use "wrapper";.a{@include wrapper.owned();}',
            ['/base.scss' => '$borrowed:3;@function borrowed(){@return 7;}@mixin borrowed(){value:11;}', '/wrapper.scss' => '@use "base" as *;$owned:5;@function owned(){@return 13;}@mixin owned(){value:17;}$_secret:19;@function _secret(){@return 23;}@mixin _secret(){value:29;}'],
            Style::COMPRESSED,
            null,
            '.a{value:17}',
        ],
        'module-exports-owned-function-reference-compressed' => [
            '@use "sass:meta";@use "sass:map";@use "wrapper";$ref:meta.get-function("owned",$module:wrapper);.a{v:meta.call($ref);}',
            ['/base.scss' => '$borrowed:3;@function borrowed(){@return 7;}@mixin borrowed(){value:11;}', '/wrapper.scss' => '@use "base" as *;$owned:5;@function owned(){@return 13;}@mixin owned(){value:17;}$_secret:19;@function _secret(){@return 23;}@mixin _secret(){value:29;}'],
            Style::COMPRESSED,
            null,
            '.a{v:13}',
        ],
        'module-exports-owned-mixin-reference-compressed' => [
            '@use "sass:meta";@use "sass:map";@use "wrapper";$ref:meta.get-mixin("owned",$module:wrapper);.a{@include meta.apply($ref);}',
            ['/base.scss' => '$borrowed:3;@function borrowed(){@return 7;}@mixin borrowed(){value:11;}', '/wrapper.scss' => '@use "base" as *;$owned:5;@function owned(){@return 13;}@mixin owned(){value:17;}$_secret:19;@function _secret(){@return 23;}@mixin _secret(){value:29;}'],
            Style::COMPRESSED,
            null,
            '.a{value:17}',
        ],
        'module-exports-_secret-variables-compressed' => [
            '@use "sass:meta";@use "sass:map";@use "wrapper";.a{v:map.has-key(meta.module-variables(wrapper),"_secret");}',
            ['/base.scss' => '$borrowed:3;@function borrowed(){@return 7;}@mixin borrowed(){value:11;}', '/wrapper.scss' => '@use "base" as *;$owned:5;@function owned(){@return 13;}@mixin owned(){value:17;}$_secret:19;@function _secret(){@return 23;}@mixin _secret(){value:29;}'],
            Style::COMPRESSED,
            null,
            '.a{v:false}',
        ],
        'module-exports-_secret-functions-compressed' => [
            '@use "sass:meta";@use "sass:map";@use "wrapper";.a{v:map.has-key(meta.module-functions(wrapper),"_secret");}',
            ['/base.scss' => '$borrowed:3;@function borrowed(){@return 7;}@mixin borrowed(){value:11;}', '/wrapper.scss' => '@use "base" as *;$owned:5;@function owned(){@return 13;}@mixin owned(){value:17;}$_secret:19;@function _secret(){@return 23;}@mixin _secret(){value:29;}'],
            Style::COMPRESSED,
            null,
            '.a{v:false}',
        ],
        'module-exports-_secret-mixins-compressed' => [
            '@use "sass:meta";@use "sass:map";@use "wrapper";.a{v:map.has-key(meta.module-mixins(wrapper),"_secret");}',
            ['/base.scss' => '$borrowed:3;@function borrowed(){@return 7;}@mixin borrowed(){value:11;}', '/wrapper.scss' => '@use "base" as *;$owned:5;@function owned(){@return 13;}@mixin owned(){value:17;}$_secret:19;@function _secret(){@return 23;}@mixin _secret(){value:29;}'],
            Style::COMPRESSED,
            null,
            '.a{v:false}',
        ],
        'module-exports-_secret-variable-exists-compressed' => [
            '@use "sass:meta";@use "sass:map";@use "wrapper";.a{v:meta.global-variable-exists("_secret",$module:wrapper);}',
            ['/base.scss' => '$borrowed:3;@function borrowed(){@return 7;}@mixin borrowed(){value:11;}', '/wrapper.scss' => '@use "base" as *;$owned:5;@function owned(){@return 13;}@mixin owned(){value:17;}$_secret:19;@function _secret(){@return 23;}@mixin _secret(){value:29;}'],
            Style::COMPRESSED,
            null,
            '.a{v:false}',
        ],
        'module-exports-_secret-function-exists-compressed' => [
            '@use "sass:meta";@use "sass:map";@use "wrapper";.a{v:meta.function-exists("_secret",$module:wrapper);}',
            ['/base.scss' => '$borrowed:3;@function borrowed(){@return 7;}@mixin borrowed(){value:11;}', '/wrapper.scss' => '@use "base" as *;$owned:5;@function owned(){@return 13;}@mixin owned(){value:17;}$_secret:19;@function _secret(){@return 23;}@mixin _secret(){value:29;}'],
            Style::COMPRESSED,
            null,
            '.a{v:false}',
        ],
        'module-exports-_secret-mixin-exists-compressed' => [
            '@use "sass:meta";@use "sass:map";@use "wrapper";.a{v:meta.mixin-exists("_secret",$module:wrapper);}',
            ['/base.scss' => '$borrowed:3;@function borrowed(){@return 7;}@mixin borrowed(){value:11;}', '/wrapper.scss' => '@use "base" as *;$owned:5;@function owned(){@return 13;}@mixin owned(){value:17;}$_secret:19;@function _secret(){@return 23;}@mixin _secret(){value:29;}'],
            Style::COMPRESSED,
            null,
            '.a{v:false}',
        ],
        'module-exports-_secret-variable-read-compressed' => [
            '@use "sass:meta";@use "sass:map";@use "wrapper";.a{v:wrapper.$_secret;}',
            ['/base.scss' => '$borrowed:3;@function borrowed(){@return 7;}@mixin borrowed(){value:11;}', '/wrapper.scss' => '@use "base" as *;$owned:5;@function owned(){@return 13;}@mixin owned(){value:17;}$_secret:19;@function _secret(){@return 23;}@mixin _secret(){value:29;}'],
            Style::COMPRESSED,
            UndefinedSymbolException::class,
            'Undefined variable $_secret in module \'wrapper\'.',
        ],
        'module-exports-_secret-function-call-compressed' => [
            '@use "sass:meta";@use "sass:map";@use "wrapper";.a{v:wrapper._secret();}',
            ['/base.scss' => '$borrowed:3;@function borrowed(){@return 7;}@mixin borrowed(){value:11;}', '/wrapper.scss' => '@use "base" as *;$owned:5;@function owned(){@return 13;}@mixin owned(){value:17;}$_secret:19;@function _secret(){@return 23;}@mixin _secret(){value:29;}'],
            Style::COMPRESSED,
            UndefinedSymbolException::class,
            'Undefined function: wrapper._secret',
        ],
        'module-exports-_secret-mixin-call-compressed' => [
            '@use "sass:meta";@use "sass:map";@use "wrapper";.a{@include wrapper._secret();}',
            ['/base.scss' => '$borrowed:3;@function borrowed(){@return 7;}@mixin borrowed(){value:11;}', '/wrapper.scss' => '@use "base" as *;$owned:5;@function owned(){@return 13;}@mixin owned(){value:17;}$_secret:19;@function _secret(){@return 23;}@mixin _secret(){value:29;}'],
            Style::COMPRESSED,
            UndefinedSymbolException::class,
            'Undefined mixin: _secret',
        ],
        'module-exports-_secret-function-reference-compressed' => [
            '@use "sass:meta";@use "sass:map";@use "wrapper";$ref:meta.get-function("_secret",$module:wrapper);.a{v:meta.call($ref);}',
            ['/base.scss' => '$borrowed:3;@function borrowed(){@return 7;}@mixin borrowed(){value:11;}', '/wrapper.scss' => '@use "base" as *;$owned:5;@function owned(){@return 13;}@mixin owned(){value:17;}$_secret:19;@function _secret(){@return 23;}@mixin _secret(){value:29;}'],
            Style::COMPRESSED,
            ModuleResolutionException::class,
            'meta.get-function() could not find \'_secret\' in module \'wrapper\'.',
        ],
        'module-exports-_secret-mixin-reference-compressed' => [
            '@use "sass:meta";@use "sass:map";@use "wrapper";$ref:meta.get-mixin("_secret",$module:wrapper);.a{@include meta.apply($ref);}',
            ['/base.scss' => '$borrowed:3;@function borrowed(){@return 7;}@mixin borrowed(){value:11;}', '/wrapper.scss' => '@use "base" as *;$owned:5;@function owned(){@return 13;}@mixin owned(){value:17;}$_secret:19;@function _secret(){@return 23;}@mixin _secret(){value:29;}'],
            Style::COMPRESSED,
            ModuleResolutionException::class,
            'meta.get-mixin() could not find \'_secret\' in module \'wrapper\'.',
        ],
        'module-exports-absent-variables-compressed' => [
            '@use "sass:meta";@use "sass:map";@use "wrapper";.a{v:map.has-key(meta.module-variables(wrapper),"absent");}',
            ['/base.scss' => '$borrowed:3;@function borrowed(){@return 7;}@mixin borrowed(){value:11;}', '/wrapper.scss' => '@use "base" as *;$owned:5;@function owned(){@return 13;}@mixin owned(){value:17;}$_secret:19;@function _secret(){@return 23;}@mixin _secret(){value:29;}'],
            Style::COMPRESSED,
            null,
            '.a{v:false}',
        ],
        'module-exports-absent-functions-compressed' => [
            '@use "sass:meta";@use "sass:map";@use "wrapper";.a{v:map.has-key(meta.module-functions(wrapper),"absent");}',
            ['/base.scss' => '$borrowed:3;@function borrowed(){@return 7;}@mixin borrowed(){value:11;}', '/wrapper.scss' => '@use "base" as *;$owned:5;@function owned(){@return 13;}@mixin owned(){value:17;}$_secret:19;@function _secret(){@return 23;}@mixin _secret(){value:29;}'],
            Style::COMPRESSED,
            null,
            '.a{v:false}',
        ],
        'module-exports-absent-mixins-compressed' => [
            '@use "sass:meta";@use "sass:map";@use "wrapper";.a{v:map.has-key(meta.module-mixins(wrapper),"absent");}',
            ['/base.scss' => '$borrowed:3;@function borrowed(){@return 7;}@mixin borrowed(){value:11;}', '/wrapper.scss' => '@use "base" as *;$owned:5;@function owned(){@return 13;}@mixin owned(){value:17;}$_secret:19;@function _secret(){@return 23;}@mixin _secret(){value:29;}'],
            Style::COMPRESSED,
            null,
            '.a{v:false}',
        ],
        'module-exports-absent-variable-exists-compressed' => [
            '@use "sass:meta";@use "sass:map";@use "wrapper";.a{v:meta.global-variable-exists("absent",$module:wrapper);}',
            ['/base.scss' => '$borrowed:3;@function borrowed(){@return 7;}@mixin borrowed(){value:11;}', '/wrapper.scss' => '@use "base" as *;$owned:5;@function owned(){@return 13;}@mixin owned(){value:17;}$_secret:19;@function _secret(){@return 23;}@mixin _secret(){value:29;}'],
            Style::COMPRESSED,
            null,
            '.a{v:false}',
        ],
        'module-exports-absent-function-exists-compressed' => [
            '@use "sass:meta";@use "sass:map";@use "wrapper";.a{v:meta.function-exists("absent",$module:wrapper);}',
            ['/base.scss' => '$borrowed:3;@function borrowed(){@return 7;}@mixin borrowed(){value:11;}', '/wrapper.scss' => '@use "base" as *;$owned:5;@function owned(){@return 13;}@mixin owned(){value:17;}$_secret:19;@function _secret(){@return 23;}@mixin _secret(){value:29;}'],
            Style::COMPRESSED,
            null,
            '.a{v:false}',
        ],
        'module-exports-absent-mixin-exists-compressed' => [
            '@use "sass:meta";@use "sass:map";@use "wrapper";.a{v:meta.mixin-exists("absent",$module:wrapper);}',
            ['/base.scss' => '$borrowed:3;@function borrowed(){@return 7;}@mixin borrowed(){value:11;}', '/wrapper.scss' => '@use "base" as *;$owned:5;@function owned(){@return 13;}@mixin owned(){value:17;}$_secret:19;@function _secret(){@return 23;}@mixin _secret(){value:29;}'],
            Style::COMPRESSED,
            null,
            '.a{v:false}',
        ],
        'module-exports-absent-variable-read-compressed' => [
            '@use "sass:meta";@use "sass:map";@use "wrapper";.a{v:wrapper.$absent;}',
            ['/base.scss' => '$borrowed:3;@function borrowed(){@return 7;}@mixin borrowed(){value:11;}', '/wrapper.scss' => '@use "base" as *;$owned:5;@function owned(){@return 13;}@mixin owned(){value:17;}$_secret:19;@function _secret(){@return 23;}@mixin _secret(){value:29;}'],
            Style::COMPRESSED,
            UndefinedSymbolException::class,
            'Undefined variable $absent in module \'wrapper\'.',
        ],
        'module-exports-absent-function-call-compressed' => [
            '@use "sass:meta";@use "sass:map";@use "wrapper";.a{v:wrapper.absent();}',
            ['/base.scss' => '$borrowed:3;@function borrowed(){@return 7;}@mixin borrowed(){value:11;}', '/wrapper.scss' => '@use "base" as *;$owned:5;@function owned(){@return 13;}@mixin owned(){value:17;}$_secret:19;@function _secret(){@return 23;}@mixin _secret(){value:29;}'],
            Style::COMPRESSED,
            UndefinedSymbolException::class,
            'Undefined function: wrapper.absent',
        ],
        'module-exports-absent-mixin-call-compressed' => [
            '@use "sass:meta";@use "sass:map";@use "wrapper";.a{@include wrapper.absent();}',
            ['/base.scss' => '$borrowed:3;@function borrowed(){@return 7;}@mixin borrowed(){value:11;}', '/wrapper.scss' => '@use "base" as *;$owned:5;@function owned(){@return 13;}@mixin owned(){value:17;}$_secret:19;@function _secret(){@return 23;}@mixin _secret(){value:29;}'],
            Style::COMPRESSED,
            UndefinedSymbolException::class,
            'Undefined mixin: absent',
        ],
        'module-exports-absent-function-reference-compressed' => [
            '@use "sass:meta";@use "sass:map";@use "wrapper";$ref:meta.get-function("absent",$module:wrapper);.a{v:meta.call($ref);}',
            ['/base.scss' => '$borrowed:3;@function borrowed(){@return 7;}@mixin borrowed(){value:11;}', '/wrapper.scss' => '@use "base" as *;$owned:5;@function owned(){@return 13;}@mixin owned(){value:17;}$_secret:19;@function _secret(){@return 23;}@mixin _secret(){value:29;}'],
            Style::COMPRESSED,
            ModuleResolutionException::class,
            'meta.get-function() could not find \'absent\' in module \'wrapper\'.',
        ],
        'module-exports-absent-mixin-reference-compressed' => [
            '@use "sass:meta";@use "sass:map";@use "wrapper";$ref:meta.get-mixin("absent",$module:wrapper);.a{@include meta.apply($ref);}',
            ['/base.scss' => '$borrowed:3;@function borrowed(){@return 7;}@mixin borrowed(){value:11;}', '/wrapper.scss' => '@use "base" as *;$owned:5;@function owned(){@return 13;}@mixin owned(){value:17;}$_secret:19;@function _secret(){@return 23;}@mixin _secret(){value:29;}'],
            Style::COMPRESSED,
            ModuleResolutionException::class,
            'meta.get-mixin() could not find \'absent\' in module \'wrapper\'.',
        ],
        'module-exports-lexical-use-compressed' => [
            '@use "wrapper";.a{v:wrapper.read();@include wrapper.emit();}',
            ['/base.scss' => '$borrowed:3;@function borrowed(){@return 7;}@mixin borrowed(){value:11;}', '/wrapper.scss' => '@use "base" as *;$owned:5;@function owned(){@return 13;}@mixin owned(){value:17;}$_secret:19;@function _secret(){@return 23;}@mixin _secret(){value:29;}@function read(){@return $borrowed + borrowed();}@mixin emit(){@include borrowed();}'],
            Style::COMPRESSED,
            null,
            '.a{v:10;value:11}',
        ],
        'module-exports-forwarded-compressed' => [
            '@use "wrapper";.a{v:wrapper.ui-owned();@include wrapper.ui-owned();}',
            ['/base.scss' => '$borrowed:3;@function borrowed(){@return 7;}@mixin borrowed(){value:11;}', '/wrapper.scss' => '@forward "origin" as ui-*;@use "base" as *;$owned:5;@function owned(){@return 13;}@mixin owned(){value:17;}$_secret:19;@function _secret(){@return 23;}@mixin _secret(){value:29;}', '/origin.scss' => '$owned:5;@function owned(){@return 13;}@mixin owned(){value:17;}'],
            Style::COMPRESSED,
            null,
            '.a{v:13;value:17}',
        ],
        'module-exports-write-imported-compressed' => [
            '@use "wrapper";wrapper.$borrowed:9;.a{v:wrapper.read();}',
            ['/base.scss' => '$borrowed:3;@function borrowed(){@return 7;}@mixin borrowed(){value:11;}', '/wrapper.scss' => '@use "base" as *;$owned:5;@function owned(){@return 13;}@mixin owned(){value:17;}$_secret:19;@function _secret(){@return 23;}@mixin _secret(){value:29;}@function read(){@return $borrowed;}'],
            Style::COMPRESSED,
            UndefinedSymbolException::class,
            'Undefined variable $borrowed in module \'wrapper\'.',
        ],
        'module-exports-write-new-compressed' => [
            '@use "wrapper";wrapper.$new:9;.a{v:wrapper.$new;}',
            ['/base.scss' => '$borrowed:3;@function borrowed(){@return 7;}@mixin borrowed(){value:11;}', '/wrapper.scss' => '@use "base" as *;$owned:5;@function owned(){@return 13;}@mixin owned(){value:17;}$_secret:19;@function _secret(){@return 23;}@mixin _secret(){value:29;}@function read(){@return $borrowed;}'],
            Style::COMPRESSED,
            UndefinedSymbolException::class,
            'Undefined variable $new in module \'wrapper\'.',
        ],
        'module-exports-write-forward-collision-compressed' => [
            '@use "wrapper";wrapper.$owned:9;.a{v:wrapper.$owned;}',
            ['/base.scss' => '$owned:41;@function owned(){@return 43;}@mixin owned(){value:47;}', '/wrapper.scss' => '@forward "origin";@use "base" as *;', '/origin.scss' => '$owned:5;@function owned(){@return 13;}@mixin owned(){value:17;}'],
            Style::COMPRESSED,
            null,
            '.a{v:9}',
        ],
        'module-exports-imported-name-forwarded-compressed' => [
            '@use "wrapper";.a{v:wrapper.$owned;f:wrapper.owned();@include wrapper.owned();}',
            ['/base.scss' => '$owned:41;@function owned(){@return 43;}@mixin owned(){value:47;}', '/wrapper.scss' => '@forward "origin";@use "base" as *;', '/origin.scss' => '$owned:5;@function owned(){@return 13;}@mixin owned(){value:17;}'],
            Style::COMPRESSED,
            null,
            '.a{v:5;f:13;value:17}',
        ],
        'module-exports-private-canonical-functions-compressed' => [
            '@use "sass:meta";@use "sass:map";@use "wrapper";.a{v:map.has-key(meta.module-functions(wrapper),"-secret");}',
            ['/wrapper.scss' => '@function _secret(){@return 1;}@mixin _secret(){v:2;}'],
            Style::COMPRESSED,
            null,
            '.a{v:false}',
        ],
        'module-exports-private-canonical-mixins-compressed' => [
            '@use "sass:meta";@use "sass:map";@use "wrapper";.a{v:map.has-key(meta.module-mixins(wrapper),"-secret");}',
            ['/wrapper.scss' => '@function _secret(){@return 1;}@mixin _secret(){v:2;}'],
            Style::COMPRESSED,
            null,
            '.a{v:false}',
        ],
        'module-exports-forward-builtin-valid-compressed' => [
            '@use "fw" as f;.a{v:f.s-index("abc","b");}',
            ['/fw.scss' => '@forward "sass:string" as s-*;'],
            Style::COMPRESSED,
            null,
            '.a{v:2}',
        ],
        'module-exports-forward-builtin-missing-compressed' => [
            '@use "fw" as f;.a{v:f.rgb(1,2,3);}',
            ['/fw.scss' => '@forward "sass:string" as s-*;'],
            Style::COMPRESSED,
            UndefinedSymbolException::class,
            'Undefined function: f.rgb',
        ],
        'module-exports-forward-builtin-empty-compressed' => [
            '@use "fw" as f;.a{v:f.s-("abc");}',
            ['/fw.scss' => '@forward "sass:string" as s-*;'],
            Style::COMPRESSED,
            UndefinedSymbolException::class,
            'Undefined function: f.s-',
        ],
        'module-exports-forward-builtin-css-compressed' => [
            '@use "fw" as f;.a{v:f.c-rgb(var(--r),0,0);}',
            ['/fw.scss' => '@forward "sass:color" as c-*;'],
            Style::COMPRESSED,
            UndefinedSymbolException::class,
            'Undefined function: f.c-rgb',
        ],
        'module-exports-forward-bare-function-compressed' => [
            '@forward "origin";.a{v:owned();}',
            ['/origin.scss' => '@function owned(){@return 7;}'],
            Style::COMPRESSED,
            null,
            '.a{v:owned()}',
        ],
        'module-exports-forward-bare-mixin-compressed' => [
            '@forward "origin";.a{@include owned();}',
            ['/origin.scss' => '@mixin owned(){v:7;}'],
            Style::COMPRESSED,
            UndefinedSymbolException::class,
            'Undefined mixin: owned',
        ],
    ]);
});
