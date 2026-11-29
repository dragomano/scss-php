<?php

declare(strict_types=1);

use Bugo\SCSS\Compiler;
use Bugo\SCSS\CompilerOptions;
use Bugo\SCSS\Exceptions\UndefinedSymbolException;
use Bugo\SCSS\Style;
use Tests\Support\MemoryLoader;

describe('Module member origins', function () {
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
        'module-member-origins-variable-variable-expanded' => [
            '@use "sass:meta";@use "sass:map";@use "wrapper";.audit{v:map.has-key(meta.module-variables(wrapper),shared);f:meta.function-exists(shared,$module:wrapper);m:meta.mixin-exists(shared,$module:wrapper);}.own{v:wrapper.$shared;}',
            ['/base.scss' => '$shared:3;', '/middle.scss' => '@use "base" as *;$shared:3;', '/wrapper.scss' => '@forward "middle";'],
            Style::EXPANDED,
            UndefinedSymbolException::class,
            'Undefined variable $shared in module \'wrapper\'.',
        ],
        'module-member-origins-variable-function-expanded' => [
            '@use "sass:meta";@use "sass:map";@use "wrapper";.audit{v:map.has-key(meta.module-variables(wrapper),shared);f:meta.function-exists(shared,$module:wrapper);m:meta.mixin-exists(shared,$module:wrapper);}.own{v:wrapper.shared();}',
            ['/base.scss' => '$shared:3;', '/middle.scss' => '@use "base" as *;@function shared(){@return 7;}', '/wrapper.scss' => '@forward "middle";'],
            Style::EXPANDED,
            null,
            <<<'RESULT'
            .audit {
              v: false;
              f: true;
              m: false;
            }
            
            .own {
              v: 7;
            }
            RESULT,
        ],
        'module-member-origins-variable-mixin-expanded' => [
            '@use "sass:meta";@use "sass:map";@use "wrapper";.audit{v:map.has-key(meta.module-variables(wrapper),shared);f:meta.function-exists(shared,$module:wrapper);m:meta.mixin-exists(shared,$module:wrapper);}.own{@include wrapper.shared();}',
            ['/base.scss' => '$shared:3;', '/middle.scss' => '@use "base" as *;@mixin shared(){value:11;}', '/wrapper.scss' => '@forward "middle";'],
            Style::EXPANDED,
            null,
            <<<'RESULT'
            .audit {
              v: false;
              f: false;
              m: true;
            }
            
            .own {
              value: 11;
            }
            RESULT,
        ],
        'module-member-origins-function-variable-expanded' => [
            '@use "sass:meta";@use "sass:map";@use "wrapper";.audit{v:map.has-key(meta.module-variables(wrapper),shared);f:meta.function-exists(shared,$module:wrapper);m:meta.mixin-exists(shared,$module:wrapper);}.own{v:wrapper.$shared;}',
            ['/base.scss' => '@function shared(){@return 7;}', '/middle.scss' => '@use "base" as *;$shared:3;', '/wrapper.scss' => '@forward "middle";'],
            Style::EXPANDED,
            null,
            <<<'RESULT'
            .audit {
              v: true;
              f: false;
              m: false;
            }
            
            .own {
              v: 3;
            }
            RESULT,
        ],
        'module-member-origins-function-function-expanded' => [
            '@use "sass:meta";@use "sass:map";@use "wrapper";.audit{v:map.has-key(meta.module-variables(wrapper),shared);f:meta.function-exists(shared,$module:wrapper);m:meta.mixin-exists(shared,$module:wrapper);}.own{v:wrapper.shared();}',
            ['/base.scss' => '@function shared(){@return 7;}', '/middle.scss' => '@use "base" as *;@function shared(){@return 7;}', '/wrapper.scss' => '@forward "middle";'],
            Style::EXPANDED,
            null,
            <<<'RESULT'
            .audit {
              v: false;
              f: true;
              m: false;
            }
            
            .own {
              v: 7;
            }
            RESULT,
        ],
        'module-member-origins-function-mixin-expanded' => [
            '@use "sass:meta";@use "sass:map";@use "wrapper";.audit{v:map.has-key(meta.module-variables(wrapper),shared);f:meta.function-exists(shared,$module:wrapper);m:meta.mixin-exists(shared,$module:wrapper);}.own{@include wrapper.shared();}',
            ['/base.scss' => '@function shared(){@return 7;}', '/middle.scss' => '@use "base" as *;@mixin shared(){value:11;}', '/wrapper.scss' => '@forward "middle";'],
            Style::EXPANDED,
            null,
            <<<'RESULT'
            .audit {
              v: false;
              f: false;
              m: true;
            }
            
            .own {
              value: 11;
            }
            RESULT,
        ],
        'module-member-origins-mixin-variable-expanded' => [
            '@use "sass:meta";@use "sass:map";@use "wrapper";.audit{v:map.has-key(meta.module-variables(wrapper),shared);f:meta.function-exists(shared,$module:wrapper);m:meta.mixin-exists(shared,$module:wrapper);}.own{v:wrapper.$shared;}',
            ['/base.scss' => '@mixin shared(){value:11;}', '/middle.scss' => '@use "base" as *;$shared:3;', '/wrapper.scss' => '@forward "middle";'],
            Style::EXPANDED,
            null,
            <<<'RESULT'
            .audit {
              v: true;
              f: false;
              m: false;
            }
            
            .own {
              v: 3;
            }
            RESULT,
        ],
        'module-member-origins-mixin-function-expanded' => [
            '@use "sass:meta";@use "sass:map";@use "wrapper";.audit{v:map.has-key(meta.module-variables(wrapper),shared);f:meta.function-exists(shared,$module:wrapper);m:meta.mixin-exists(shared,$module:wrapper);}.own{v:wrapper.shared();}',
            ['/base.scss' => '@mixin shared(){value:11;}', '/middle.scss' => '@use "base" as *;@function shared(){@return 7;}', '/wrapper.scss' => '@forward "middle";'],
            Style::EXPANDED,
            null,
            <<<'RESULT'
            .audit {
              v: false;
              f: true;
              m: false;
            }
            
            .own {
              v: 7;
            }
            RESULT,
        ],
        'module-member-origins-mixin-mixin-expanded' => [
            '@use "sass:meta";@use "sass:map";@use "wrapper";.audit{v:map.has-key(meta.module-variables(wrapper),shared);f:meta.function-exists(shared,$module:wrapper);m:meta.mixin-exists(shared,$module:wrapper);}.own{@include wrapper.shared();}',
            ['/base.scss' => '@mixin shared(){value:11;}', '/middle.scss' => '@use "base" as *;@mixin shared(){value:11;}', '/wrapper.scss' => '@forward "middle";'],
            Style::EXPANDED,
            null,
            <<<'RESULT'
            .audit {
              v: false;
              f: false;
              m: true;
            }
            
            .own {
              value: 11;
            }
            RESULT,
        ],
        'module-member-origins-override-function-plain-all-expanded' => [
            '@use "wrapper";.own{v:wrapper.shared();}',
            ['/base.scss' => '@function shared(){@return 1;}', '/middle.scss' => '@use "base" as *;@function shared(){@return 7;}', '/wrapper.scss' => '@forward "middle";'],
            Style::EXPANDED,
            null,
            <<<'RESULT'
            .own {
              v: 7;
            }
            RESULT,
        ],
        'module-member-origins-override-function-plain-show-expanded' => [
            '@use "wrapper";.own{v:wrapper.shared();}',
            ['/base.scss' => '@function shared(){@return 1;}', '/middle.scss' => '@use "base" as *;@function shared(){@return 7;}', '/wrapper.scss' => '@forward "middle" show shared;'],
            Style::EXPANDED,
            null,
            <<<'RESULT'
            .own {
              v: 7;
            }
            RESULT,
        ],
        'module-member-origins-override-function-plain-hide-expanded' => [
            '@use "wrapper";.own{v:wrapper.shared();}',
            ['/base.scss' => '@function shared(){@return 1;}', '/middle.scss' => '@use "base" as *;@function shared(){@return 7;}', '/wrapper.scss' => '@forward "middle" hide absent;'],
            Style::EXPANDED,
            null,
            <<<'RESULT'
            .own {
              v: 7;
            }
            RESULT,
        ],
        'module-member-origins-override-function-prefixed-all-expanded' => [
            '@use "wrapper";.own{v:wrapper.brand-shared();}',
            ['/base.scss' => '@function shared(){@return 1;}', '/middle.scss' => '@use "base" as *;@function shared(){@return 7;}', '/wrapper.scss' => '@forward "middle" as brand-*;'],
            Style::EXPANDED,
            null,
            <<<'RESULT'
            .own {
              v: 7;
            }
            RESULT,
        ],
        'module-member-origins-override-function-prefixed-show-expanded' => [
            '@use "wrapper";.own{v:wrapper.brand-shared();}',
            ['/base.scss' => '@function shared(){@return 1;}', '/middle.scss' => '@use "base" as *;@function shared(){@return 7;}', '/wrapper.scss' => '@forward "middle" as brand-* show brand-shared;'],
            Style::EXPANDED,
            null,
            <<<'RESULT'
            .own {
              v: 7;
            }
            RESULT,
        ],
        'module-member-origins-override-function-prefixed-hide-expanded' => [
            '@use "wrapper";.own{v:wrapper.brand-shared();}',
            ['/base.scss' => '@function shared(){@return 1;}', '/middle.scss' => '@use "base" as *;@function shared(){@return 7;}', '/wrapper.scss' => '@forward "middle" as brand-* hide absent;'],
            Style::EXPANDED,
            null,
            <<<'RESULT'
            .own {
              v: 7;
            }
            RESULT,
        ],
        'module-member-origins-override-mixin-plain-all-expanded' => [
            '@use "wrapper";.own{@include wrapper.shared();}',
            ['/base.scss' => '@mixin shared(){value:1;}', '/middle.scss' => '@use "base" as *;@mixin shared(){value:11;}', '/wrapper.scss' => '@forward "middle";'],
            Style::EXPANDED,
            null,
            <<<'RESULT'
            .own {
              value: 11;
            }
            RESULT,
        ],
        'module-member-origins-override-mixin-plain-show-expanded' => [
            '@use "wrapper";.own{@include wrapper.shared();}',
            ['/base.scss' => '@mixin shared(){value:1;}', '/middle.scss' => '@use "base" as *;@mixin shared(){value:11;}', '/wrapper.scss' => '@forward "middle" show shared;'],
            Style::EXPANDED,
            null,
            <<<'RESULT'
            .own {
              value: 11;
            }
            RESULT,
        ],
        'module-member-origins-override-mixin-plain-hide-expanded' => [
            '@use "wrapper";.own{@include wrapper.shared();}',
            ['/base.scss' => '@mixin shared(){value:1;}', '/middle.scss' => '@use "base" as *;@mixin shared(){value:11;}', '/wrapper.scss' => '@forward "middle" hide absent;'],
            Style::EXPANDED,
            null,
            <<<'RESULT'
            .own {
              value: 11;
            }
            RESULT,
        ],
        'module-member-origins-override-mixin-prefixed-all-expanded' => [
            '@use "wrapper";.own{@include wrapper.brand-shared();}',
            ['/base.scss' => '@mixin shared(){value:1;}', '/middle.scss' => '@use "base" as *;@mixin shared(){value:11;}', '/wrapper.scss' => '@forward "middle" as brand-*;'],
            Style::EXPANDED,
            null,
            <<<'RESULT'
            .own {
              value: 11;
            }
            RESULT,
        ],
        'module-member-origins-override-mixin-prefixed-show-expanded' => [
            '@use "wrapper";.own{@include wrapper.brand-shared();}',
            ['/base.scss' => '@mixin shared(){value:1;}', '/middle.scss' => '@use "base" as *;@mixin shared(){value:11;}', '/wrapper.scss' => '@forward "middle" as brand-* show brand-shared;'],
            Style::EXPANDED,
            null,
            <<<'RESULT'
            .own {
              value: 11;
            }
            RESULT,
        ],
        'module-member-origins-override-mixin-prefixed-hide-expanded' => [
            '@use "wrapper";.own{@include wrapper.brand-shared();}',
            ['/base.scss' => '@mixin shared(){value:1;}', '/middle.scss' => '@use "base" as *;@mixin shared(){value:11;}', '/wrapper.scss' => '@forward "middle" as brand-* hide absent;'],
            Style::EXPANDED,
            null,
            <<<'RESULT'
            .own {
              value: 11;
            }
            RESULT,
        ],
        'module-member-origins-variable-variable-compressed' => [
            '@use "sass:meta";@use "sass:map";@use "wrapper";.audit{v:map.has-key(meta.module-variables(wrapper),shared);f:meta.function-exists(shared,$module:wrapper);m:meta.mixin-exists(shared,$module:wrapper);}.own{v:wrapper.$shared;}',
            ['/base.scss' => '$shared:3;', '/middle.scss' => '@use "base" as *;$shared:3;', '/wrapper.scss' => '@forward "middle";'],
            Style::COMPRESSED,
            UndefinedSymbolException::class,
            'Undefined variable $shared in module \'wrapper\'.',
        ],
        'module-member-origins-variable-function-compressed' => [
            '@use "sass:meta";@use "sass:map";@use "wrapper";.audit{v:map.has-key(meta.module-variables(wrapper),shared);f:meta.function-exists(shared,$module:wrapper);m:meta.mixin-exists(shared,$module:wrapper);}.own{v:wrapper.shared();}',
            ['/base.scss' => '$shared:3;', '/middle.scss' => '@use "base" as *;@function shared(){@return 7;}', '/wrapper.scss' => '@forward "middle";'],
            Style::COMPRESSED,
            null,
            '.audit{v:false;f:true;m:false}.own{v:7}',
        ],
        'module-member-origins-variable-mixin-compressed' => [
            '@use "sass:meta";@use "sass:map";@use "wrapper";.audit{v:map.has-key(meta.module-variables(wrapper),shared);f:meta.function-exists(shared,$module:wrapper);m:meta.mixin-exists(shared,$module:wrapper);}.own{@include wrapper.shared();}',
            ['/base.scss' => '$shared:3;', '/middle.scss' => '@use "base" as *;@mixin shared(){value:11;}', '/wrapper.scss' => '@forward "middle";'],
            Style::COMPRESSED,
            null,
            '.audit{v:false;f:false;m:true}.own{value:11}',
        ],
        'module-member-origins-function-variable-compressed' => [
            '@use "sass:meta";@use "sass:map";@use "wrapper";.audit{v:map.has-key(meta.module-variables(wrapper),shared);f:meta.function-exists(shared,$module:wrapper);m:meta.mixin-exists(shared,$module:wrapper);}.own{v:wrapper.$shared;}',
            ['/base.scss' => '@function shared(){@return 7;}', '/middle.scss' => '@use "base" as *;$shared:3;', '/wrapper.scss' => '@forward "middle";'],
            Style::COMPRESSED,
            null,
            '.audit{v:true;f:false;m:false}.own{v:3}',
        ],
        'module-member-origins-function-function-compressed' => [
            '@use "sass:meta";@use "sass:map";@use "wrapper";.audit{v:map.has-key(meta.module-variables(wrapper),shared);f:meta.function-exists(shared,$module:wrapper);m:meta.mixin-exists(shared,$module:wrapper);}.own{v:wrapper.shared();}',
            ['/base.scss' => '@function shared(){@return 7;}', '/middle.scss' => '@use "base" as *;@function shared(){@return 7;}', '/wrapper.scss' => '@forward "middle";'],
            Style::COMPRESSED,
            null,
            '.audit{v:false;f:true;m:false}.own{v:7}',
        ],
        'module-member-origins-function-mixin-compressed' => [
            '@use "sass:meta";@use "sass:map";@use "wrapper";.audit{v:map.has-key(meta.module-variables(wrapper),shared);f:meta.function-exists(shared,$module:wrapper);m:meta.mixin-exists(shared,$module:wrapper);}.own{@include wrapper.shared();}',
            ['/base.scss' => '@function shared(){@return 7;}', '/middle.scss' => '@use "base" as *;@mixin shared(){value:11;}', '/wrapper.scss' => '@forward "middle";'],
            Style::COMPRESSED,
            null,
            '.audit{v:false;f:false;m:true}.own{value:11}',
        ],
        'module-member-origins-mixin-variable-compressed' => [
            '@use "sass:meta";@use "sass:map";@use "wrapper";.audit{v:map.has-key(meta.module-variables(wrapper),shared);f:meta.function-exists(shared,$module:wrapper);m:meta.mixin-exists(shared,$module:wrapper);}.own{v:wrapper.$shared;}',
            ['/base.scss' => '@mixin shared(){value:11;}', '/middle.scss' => '@use "base" as *;$shared:3;', '/wrapper.scss' => '@forward "middle";'],
            Style::COMPRESSED,
            null,
            '.audit{v:true;f:false;m:false}.own{v:3}',
        ],
        'module-member-origins-mixin-function-compressed' => [
            '@use "sass:meta";@use "sass:map";@use "wrapper";.audit{v:map.has-key(meta.module-variables(wrapper),shared);f:meta.function-exists(shared,$module:wrapper);m:meta.mixin-exists(shared,$module:wrapper);}.own{v:wrapper.shared();}',
            ['/base.scss' => '@mixin shared(){value:11;}', '/middle.scss' => '@use "base" as *;@function shared(){@return 7;}', '/wrapper.scss' => '@forward "middle";'],
            Style::COMPRESSED,
            null,
            '.audit{v:false;f:true;m:false}.own{v:7}',
        ],
        'module-member-origins-mixin-mixin-compressed' => [
            '@use "sass:meta";@use "sass:map";@use "wrapper";.audit{v:map.has-key(meta.module-variables(wrapper),shared);f:meta.function-exists(shared,$module:wrapper);m:meta.mixin-exists(shared,$module:wrapper);}.own{@include wrapper.shared();}',
            ['/base.scss' => '@mixin shared(){value:11;}', '/middle.scss' => '@use "base" as *;@mixin shared(){value:11;}', '/wrapper.scss' => '@forward "middle";'],
            Style::COMPRESSED,
            null,
            '.audit{v:false;f:false;m:true}.own{value:11}',
        ],
        'module-member-origins-override-function-plain-all-compressed' => [
            '@use "wrapper";.own{v:wrapper.shared();}',
            ['/base.scss' => '@function shared(){@return 1;}', '/middle.scss' => '@use "base" as *;@function shared(){@return 7;}', '/wrapper.scss' => '@forward "middle";'],
            Style::COMPRESSED,
            null,
            '.own{v:7}',
        ],
        'module-member-origins-override-function-plain-show-compressed' => [
            '@use "wrapper";.own{v:wrapper.shared();}',
            ['/base.scss' => '@function shared(){@return 1;}', '/middle.scss' => '@use "base" as *;@function shared(){@return 7;}', '/wrapper.scss' => '@forward "middle" show shared;'],
            Style::COMPRESSED,
            null,
            '.own{v:7}',
        ],
        'module-member-origins-override-function-plain-hide-compressed' => [
            '@use "wrapper";.own{v:wrapper.shared();}',
            ['/base.scss' => '@function shared(){@return 1;}', '/middle.scss' => '@use "base" as *;@function shared(){@return 7;}', '/wrapper.scss' => '@forward "middle" hide absent;'],
            Style::COMPRESSED,
            null,
            '.own{v:7}',
        ],
        'module-member-origins-override-function-prefixed-all-compressed' => [
            '@use "wrapper";.own{v:wrapper.brand-shared();}',
            ['/base.scss' => '@function shared(){@return 1;}', '/middle.scss' => '@use "base" as *;@function shared(){@return 7;}', '/wrapper.scss' => '@forward "middle" as brand-*;'],
            Style::COMPRESSED,
            null,
            '.own{v:7}',
        ],
        'module-member-origins-override-function-prefixed-show-compressed' => [
            '@use "wrapper";.own{v:wrapper.brand-shared();}',
            ['/base.scss' => '@function shared(){@return 1;}', '/middle.scss' => '@use "base" as *;@function shared(){@return 7;}', '/wrapper.scss' => '@forward "middle" as brand-* show brand-shared;'],
            Style::COMPRESSED,
            null,
            '.own{v:7}',
        ],
        'module-member-origins-override-function-prefixed-hide-compressed' => [
            '@use "wrapper";.own{v:wrapper.brand-shared();}',
            ['/base.scss' => '@function shared(){@return 1;}', '/middle.scss' => '@use "base" as *;@function shared(){@return 7;}', '/wrapper.scss' => '@forward "middle" as brand-* hide absent;'],
            Style::COMPRESSED,
            null,
            '.own{v:7}',
        ],
        'module-member-origins-override-mixin-plain-all-compressed' => [
            '@use "wrapper";.own{@include wrapper.shared();}',
            ['/base.scss' => '@mixin shared(){value:1;}', '/middle.scss' => '@use "base" as *;@mixin shared(){value:11;}', '/wrapper.scss' => '@forward "middle";'],
            Style::COMPRESSED,
            null,
            '.own{value:11}',
        ],
        'module-member-origins-override-mixin-plain-show-compressed' => [
            '@use "wrapper";.own{@include wrapper.shared();}',
            ['/base.scss' => '@mixin shared(){value:1;}', '/middle.scss' => '@use "base" as *;@mixin shared(){value:11;}', '/wrapper.scss' => '@forward "middle" show shared;'],
            Style::COMPRESSED,
            null,
            '.own{value:11}',
        ],
        'module-member-origins-override-mixin-plain-hide-compressed' => [
            '@use "wrapper";.own{@include wrapper.shared();}',
            ['/base.scss' => '@mixin shared(){value:1;}', '/middle.scss' => '@use "base" as *;@mixin shared(){value:11;}', '/wrapper.scss' => '@forward "middle" hide absent;'],
            Style::COMPRESSED,
            null,
            '.own{value:11}',
        ],
        'module-member-origins-override-mixin-prefixed-all-compressed' => [
            '@use "wrapper";.own{@include wrapper.brand-shared();}',
            ['/base.scss' => '@mixin shared(){value:1;}', '/middle.scss' => '@use "base" as *;@mixin shared(){value:11;}', '/wrapper.scss' => '@forward "middle" as brand-*;'],
            Style::COMPRESSED,
            null,
            '.own{value:11}',
        ],
        'module-member-origins-override-mixin-prefixed-show-compressed' => [
            '@use "wrapper";.own{@include wrapper.brand-shared();}',
            ['/base.scss' => '@mixin shared(){value:1;}', '/middle.scss' => '@use "base" as *;@mixin shared(){value:11;}', '/wrapper.scss' => '@forward "middle" as brand-* show brand-shared;'],
            Style::COMPRESSED,
            null,
            '.own{value:11}',
        ],
        'module-member-origins-override-mixin-prefixed-hide-compressed' => [
            '@use "wrapper";.own{@include wrapper.brand-shared();}',
            ['/base.scss' => '@mixin shared(){value:1;}', '/middle.scss' => '@use "base" as *;@mixin shared(){value:11;}', '/wrapper.scss' => '@forward "middle" as brand-* hide absent;'],
            Style::COMPRESSED,
            null,
            '.own{value:11}',
        ],
    ]);
});
