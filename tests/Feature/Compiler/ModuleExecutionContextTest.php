<?php

declare(strict_types=1);

use Bugo\SCSS\Compiler;
use Tests\Support\MemoryLoader;

describe('Module execution context', function () {
    it(
        'preserves module globals and Sass variables with the former metadata name',
        function () {
            $module = <<<'SCSS'
            $tone: red;
            $__module_global_target: module-value;
            @mixin inner {
              $tone: blue !global;
            }
            @mixin outer {
              marker: $__module_global_target;
              @include inner;
              @content;
            }
            SCSS;

            $source = <<<'SCSS'
            @use 'theme';
            $tone: caller-tone;
            $__module_global_target: caller-value;
            .test {
              @include theme.outer {
                content-marker: $__module_global_target;
              }
              module-tone: theme.$tone;
              caller-tone: $tone;
              caller-marker: $__module_global_target;
            }
            SCSS;

            $expected = /** @lang text */ <<<'CSS'
            .test {
              marker: module-value;
              content-marker: caller-value;
              module-tone: blue;
              caller-tone: caller-tone;
              caller-marker: caller-value;
            }
            CSS;

            $compiler = new Compiler(loader: new MemoryLoader(['/_theme.scss' => $module]));

            expect($compiler->compileString($source))->toEqualCss($expected)
                ->and($compiler->compileString($source))->toEqualCss($expected);
        },
    );

    it(
        'hides module global targets from variable introspection in mixins and content',
        function () {
            $module = <<<'SCSS'
            @use 'sass:meta';
            @mixin shell {
              mixin-metadata: meta.variable-exists('__module_global_target');
              @content;
            }
            SCSS;

            $source = <<<'SCSS'
            @use 'sass:meta';
            @use 'theme';
            .test {
              @include theme.shell {
                content-metadata: meta.variable-exists('__module_global_target');
              }
            }
            SCSS;

            $expected = /** @lang text */ <<<'CSS'
            .test {
              mixin-metadata: false;
              content-metadata: false;
            }
            CSS;

            $compiler = new Compiler(loader: new MemoryLoader(['/_theme.scss' => $module]));

            expect($compiler->compileString($source))->toEqualCss($expected);
        },
    );
});
