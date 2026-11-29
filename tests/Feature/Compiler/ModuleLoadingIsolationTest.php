<?php

declare(strict_types=1);

use Bugo\SCSS\Compiler;
use Bugo\SCSS\Exceptions\SassErrorException;
use Tests\Support\MemoryLoader;

describe('Module loading isolation', function () {
    it(
        'loads paths relative to the meta call inside a module callable',
        function (string $include) {
            $compiler = new Compiler(loader: new MemoryLoader([
                '/_theme.scss'         => '.root { color: red; }',
                '/module/_theme.scss'  => '.module { color: blue; }',
                '/module/_loader.scss' => <<<'SCSS'
                @use 'sass:meta';

                @mixin css($url) {
                  @include meta.load-css($url);
                }

                @function reference($url) {
                  @return meta.load($url);
                }
                SCSS,
            ]));

            $source = '@use "sass:meta"; @use "module/loader"; ' . $include;

            expect($compiler->compileString($source))->toEqualCss(/** @lang text */ <<<'CSS'
            .module {
              color: blue;
            }
            CSS);
        },
    )->with([
        'load-css in mixin' => '@include loader.css("theme");',
        'load in function' => '@include meta.css(loader.reference("theme"));',
    ]);

    it('uses default load paths for a root mixin invoked by an import', function () {
        $compiler = new Compiler(loader: new MemoryLoader([
            '/_theme.scss'         => '.root { color: red; }',
            '/module/_theme.scss'  => '.module { color: blue; }',
            '/module/_caller.scss' => '@include load-theme();',
        ]));

        $source = <<<'SCSS'
        @use 'sass:meta';

        @mixin load-theme() {
          @include meta.load-css('theme');
        }

        @import 'module/caller';
        SCSS;

        expect($compiler->compileString($source))->toEqualCss(/** @lang text */ <<<'CSS'
        .root {
          color: red;
        }
        CSS);
    });

    it(
        'supports nested meta loads across alternating compilers and repeated runs',
        function (string $include) {
            $outer  = '@use "sass:meta"; @use "sass:map"; $inner: meta.load("inner"); .outer { size: map.get(meta.module-variables($inner), "size"); }';
            $first  = new Compiler(loader: new MemoryLoader([
                '/_outer.scss' => $outer,
                '/_inner.scss' => '$size: 4px;',
            ]));
            $second = new Compiler(loader: new MemoryLoader([
                '/_outer.scss' => $outer,
                '/_inner.scss' => '$size: 9px;',
            ]));
            $source = '@use "sass:meta"; ' . $include;

            $firstCss = /** @lang text */ <<<'CSS'
            .outer {
              size: 4px;
            }
            CSS;
            $secondCss = /** @lang text */ <<<'CSS'
            .outer {
              size: 9px;
            }
            CSS;

            expect($first->compileString($source))->toEqualCss($firstCss)
                ->and($second->compileString($source))->toEqualCss($secondCss)
                ->and($first->compileString($source))->toEqualCss($firstCss);
        },
    )->with([
        'reference CSS' => '@include meta.css(meta.load("outer"));',
        'direct CSS'    => '@include meta.load-css("outer");',
    ]);

    it(
        'can compile after a nested module body raises an error',
        function (string $loadOuter, string $loadReady) {
            $compiler = new Compiler(loader: new MemoryLoader([
                '/_outer.scss'  => '@use "sass:meta"; $inner: meta.load("broken");',
                '/_broken.scss' => '@error "broken module";',
                '/_ready.scss'  => '.ready { size: 2px; }',
            ]));

            expect(fn() => $compiler->compileString('@use "sass:meta"; ' . $loadOuter))
                ->toThrow(SassErrorException::class, 'broken module');
            $expected = /** @lang text */ <<<'CSS'
            .ready {
              size: 2px;
            }
            CSS;

            expect($compiler->compileString('@use "sass:meta"; ' . $loadReady))
                ->toEqualCss($expected);
        },
    )->with([
        'reference CSS' => [
            '$outer: meta.load("outer");',
            '@include meta.css(meta.load("ready"));',
        ],
        'direct CSS'    => [
            '@include meta.load-css("outer");',
            '@include meta.load-css("ready");',
        ],
    ]);
});
