<?php

declare(strict_types=1);

use Bugo\SCSS\Compiler;
use Bugo\SCSS\Exceptions\SassErrorException;

describe('Content execution context', function () {
    it(
        'updates captured private variables and keeps normalized using parameters local',
        function () {
            $source = <<<'SCSS'
            @mixin shell { @content(argument); }
            .test {
              $__value: initial;
              $_parameter_name: caller;
              @include shell using ($_parameter-name) {
                $__value: updated;
                parameter: $_parameter_name;
                $_parameter_name: local;
              }
              after: $__value;
              parameter-after: $_parameter_name;
            }
            SCSS;

            $expected = /** @lang text */ <<<'CSS'
            .test {
              parameter: argument;
              after: updated;
              parameter-after: caller;
            }
            CSS;

            expect((new Compiler())->compileString($source))->toEqualCss($expected);
        },
    );

    it(
        'preserves Sass variables with former metadata names and binds using parameters',
        function () {
            $source = <<<'SCSS'
            @use 'sass:meta';
            $__meta_content_exists: caller-exists;
            $__meta_content_block: caller-body;
            $__meta_content_arguments: caller-arguments;
            $__meta_content_scope: caller-scope;

            @mixin shell {
              passed: meta.content-exists();
              mixin-values: $__meta_content_exists $__meta_content_block $__meta_content_arguments $__meta_content_scope;
              @content(argument-exists);
            }

            .test {
              @include shell using ($__meta_content_exists) {
                content-values: $__meta_content_exists $__meta_content_block $__meta_content_arguments $__meta_content_scope;
              }
              after: $__meta_content_exists;
            }
            SCSS;

            $expected = /** @lang text */ <<<'CSS'
            .test {
              passed: true;
              mixin-values: caller-exists caller-body caller-arguments caller-scope;
              content-values: argument-exists caller-body caller-arguments caller-scope;
              after: caller-exists;
            }
            CSS;

            expect((new Compiler())->compileString($source))->toEqualCss($expected);
        },
    );

    it('hides content bindings from Sass variable introspection', function () {
        $source = <<<'SCSS'
        @use 'sass:meta';

        @mixin shell {
          exists: meta.variable-exists('__meta_content_exists');
          body: meta.variable-exists('__meta_content_block');
          arguments: meta.variable-exists('__meta_content_arguments');
          scope: meta.variable-exists('__meta_content_scope');
          @content;
        }

        .test {
          @include shell {
            caller-body: meta.variable-exists('__meta_content_block');
          }
        }
        SCSS;

        $expected = /** @lang text */ <<<'CSS'
        .test {
          exists: false;
          body: false;
          arguments: false;
          scope: false;
          caller-body: false;
        }
        CSS;

        expect((new Compiler())->compileString($source))->toEqualCss($expected);
    });

    it(
        'distinguishes absent and empty content while masking enclosing mixin content',
        function () {
            $source = <<<'SCSS'
            @use 'sass:meta';

            @mixin inner {
              nested: meta.content-exists();
              @content;
            }

            @mixin outer {
              before: meta.content-exists();
              @include inner;
              @include inner {}
              @content;
              after: meta.content-exists();
            }

            .test {
              @include outer {
                color: red;
              }
            }
            SCSS;

            $expected = /** @lang text */ <<<'CSS'
            .test {
              before: true;
              nested: false;
              nested: true;
              color: red;
              after: true;
            }
            CSS;

            expect((new Compiler())->compileString($source))->toEqualCss($expected);
        },
    );

    it(
        'forwards content through nested using clauses with the original caller scope',
        function () {
            $source = <<<'SCSS'
            $tone: red;

            @mixin inner($value) {
              @content($value);
            }

            @mixin outer {
              $tone: hidden;
              @include inner(blue) using ($value) {
                @content($value);
              }
            }

            .test {
              @include outer using ($value) {
                color: $tone;
                forwarded: $value;
              }
            }
            SCSS;

            $expected = /** @lang text */ <<<'CSS'
            .test {
              color: red;
              forwarded: blue;
            }
            CSS;

            expect((new Compiler())->compileString($source))->toEqualCss($expected);
        },
    );

    it('passes content and caller variables through meta.apply', function () {
        $source = <<<'SCSS'
        @use 'sass:meta';
        $tone: red;

        @mixin shell {
          @content(blue);
        }

        .test {
          @include meta.apply(meta.get-mixin('shell')) using ($value) {
            color: $tone;
            argument: $value;
          }
        }
        SCSS;

        $expected = /** @lang text */ <<<'CSS'
        .test {
          color: red;
          argument: blue;
        }
        CSS;

        expect((new Compiler())->compileString($source))->toEqualCss($expected);
    });

    it('isolates content after an exception and on the next compilation', function () {
        $compiler = new Compiler();
        $failing = <<<'SCSS'
        @mixin shell { @content; }
        .test { @include shell { @error 'content failure'; } }
        SCSS;

        expect(fn() => $compiler->compileString($failing))
            ->toThrow(SassErrorException::class, 'content failure');

        $source = <<<'SCSS'
        @use 'sass:meta';
        @mixin shell {
          passed: meta.content-exists();
          @content;
        }
        .test { @include shell; }
        SCSS;

        $expected = /** @lang text */ <<<'CSS'
        .test {
          passed: false;
        }
        CSS;

        expect($compiler->compileString($source))->toEqualCss($expected);
    });
});
