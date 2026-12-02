<?php

declare(strict_types=1);

use Bugo\SCSS\Compiler;
use Tests\Support\MemoryLoader;

describe('Sass Meta css Feature', function () {
    describe('direct module reference', function () {
        it(
            'emits the CSS twice for an @used module referenced via meta.get-module()',
            function () {
                $loader = new MemoryLoader([
                    '/_other.scss' => 'a {b: c}',
                ], '/');

                $compiler = new Compiler(loader: $loader);

                $scss = <<<'SCSS'
                @use "sass:meta";
                @use "other";
                @include meta.css(meta.get-module("other"));
                SCSS;

                // The module CSS is emitted once by @use and once by meta.css().
                $expected = /** @lang text */ <<<'CSS'
                a {
                  b: c;
                }

                a {
                  b: c;
                }
                CSS;

                expect($compiler->compileString($scss))->toEqualCss($expected);
            },
        );
    });

    describe('string module reference', function () {
        it('emits the CSS twice for an @used module referenced by name or path', function (
            string $module,
        ) {
            $loader = new MemoryLoader([
                '/_other.scss' => 'a {b: c}',
            ], '/');

            $compiler = new Compiler(loader: $loader);

            $scss = <<<SCSS
            @use "sass:meta";
            @use "other";
            @include meta.css("$module");
            SCSS;

            // The module CSS is emitted once by @use and once by meta.css().
            $expected = /** @lang text */ <<<'CSS'
            a {
              b: c;
            }

            a {
              b: c;
            }
            CSS;

            expect($compiler->compileString($scss))->toEqualCss($expected);
        })->with(['other', 'directory/_other.scss']);

        it('does not load a stylesheet when its name has not been registered', function () {
            $loader = new MemoryLoader([
                '/_other.scss' => 'a {b: c}',
            ], '/');

            $compiler = new Compiler(loader: $loader);
            $scss     = <<<'SCSS'
            @use "sass:meta";
            @include meta.css("other");
            SCSS;

            expect($compiler->compileString($scss))->toEqualCss('');
        });
    });

    describe('non-emitting arguments', function () {
        it(
            'emits nothing when the argument is neither a string nor a module value',
            function () {
                $scss = <<<'SCSS'
                @use "sass:meta";
                @include meta.css(1);
                SCSS;

                expect((new Compiler())->compileString($scss))->toEqualCss('');
            },
        );

        it('emits nothing for a built-in module without stored CSS', function () {
            $scss = <<<'SCSS'
            @use "sass:meta";
            @use "sass:color";
            @include meta.css(meta.get-module("color"));
            SCSS;

            expect((new Compiler())->compileString($scss))->toEqualCss('');
        });
    });
});
