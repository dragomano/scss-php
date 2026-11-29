<?php

declare(strict_types=1);

use Bugo\SCSS\Compiler;
use Bugo\SCSS\Exceptions\SassErrorException;

describe('Rule execution state', function () {
    it(
        'keeps Sass variables with former flag names intact across nested includes and content',
        function () {
            $source = <<<'SCSS'
            $__flow_control_declaration_guard: stored-guard;
            $__parent_rule_has_rendered_children: stored-parent;
            $__include_block_was_split: stored-split;
            @mixin inner {
              @if true { guard: $__flow_control_declaration_guard; }
            }
            @mixin outer {
              @include inner;
              @media screen { padding: 2px; }
              @content;
            }
            .box {
              before: $__parent_rule_has_rendered_children;
              @include outer { content: $__include_block_was_split; }
              after: $__parent_rule_has_rendered_children;
              split: $__include_block_was_split;
            }
            SCSS;

            $expected = /** @lang text */ <<<'CSS'
            .box {
              before: stored-parent;
              guard: stored-guard;
            }
            @media screen {
              .box {
                padding: 2px;
              }
            }
            .box {
              content: stored-split;
              after: stored-parent;
              split: stored-split;
            }
            CSS;

            expect((new Compiler())->compileString($source))->toEqualCss($expected);
        },
    );

    it('does not expose execution flags through meta.variable-exists', function () {
        $source = <<<'SCSS'
        @use 'sass:meta';
        @mixin mixed { .child { color: blue; } }
        .box {
          @if true {
            flow: meta.variable-exists('__flow_control_declaration_guard');
          }
          @include mixed;
          parent: meta.variable-exists('__parent_rule_has_rendered_children');
          split: meta.variable-exists('__include_block_was_split');
        }
        SCSS;

        $expected = /** @lang text */ <<<'CSS'
        .box {
          flow: false;
        }
        .box .child {
          color: blue;
        }
        .box {
          parent: false;
          split: false;
        }
        CSS;

        expect((new Compiler())->compileString($source))->toEqualCss($expected);
    });

    it(
        'keeps the declaration guard active when Sass assigns a variable with its former name',
        function () {
            $source = <<<'SCSS'
            @if true {
              $__flow_control_declaration_guard: false;
              color: red;
            }
            SCSS;

            expect(fn() => (new Compiler())->compileString($source))
                ->toThrow(SassErrorException::class, 'Expected identifier.');
        },
    );
});
