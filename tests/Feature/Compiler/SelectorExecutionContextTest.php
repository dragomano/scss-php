<?php

declare(strict_types=1);

use Bugo\SCSS\Compiler;

describe('Selector execution context', function () {
    it(
        'preserves Sass variables while selectors and directives cross mixin and content scopes',
        function () {
            $source = <<<'SCSS'
            $__parent_selector: stored-selector;
            $__at_rule_stack: stored-stack;
            $__at_root_without_rule: stored-at-root;
            @function current-parent() { @return &; }
            @mixin inner { @content; }
            @mixin outer { @include inner { @content; } }
            .box {
              @include outer {
                @supports (display: grid) {
                  @media screen {
                    &.active {
                      parent: current-parent();
                      selector: $__parent_selector;
                      stack: $__at_rule_stack;
                      at-root: $__at_root_without_rule;
                    }
                  }
                }
              }
            }
            SCSS;

            $expected = /** @lang text */ <<<'CSS'
            @supports (display: grid) {
              @media screen {
                .box.active {
                  parent: .box.active;
                  selector: stored-selector;
                  stack: stored-stack;
                  at-root: stored-at-root;
                }
              }
            }
            CSS;

            expect((new Compiler())->compileString($source))->toEqualCss($expected);
        },
    );

    it(
        'does not expose selectors, directive stacks or at-root markers through Sass meta',
        function () {
            $source = <<<'SCSS'
            @use 'sass:meta';
            @mixin report { @content; }
            .box {
              @media screen {
                @include report {
                  parent: meta.variable-exists('__parent_selector');
                  stack: meta.variable-exists('__at_rule_stack');
                  @at-root (without: all) {
                    .root { at-root: meta.variable-exists('__at_root_without_rule'); }
                  }
                }
              }
            }
            SCSS;

            $expected = /** @lang text */ <<<'CSS'
            @media screen {
              .box {
                parent: false;
                stack: false;
              }
            }
            .root {
              at-root: false;
            }
            CSS;

            expect((new Compiler())->compileString($source))->toEqualCss($expected);
        },
    );

    it('preserves user at-root variables through mixin and content rendering', function () {
        $source = <<<'SCSS'
        $__at_root_context: stored-context;
        $__at_root_strip_parent: stored-strip;
        @mixin leaves {
          .standalone {
            context: $__at_root_context;
            strip: $__at_root_strip_parent;
          }
          &.suffix { color: red; }
        }
        @mixin relay { @at-root (without: all) { @content; } }
        .outer {
          @at-root (without: all) { @include leaves; }
        }
        .content-owner {
          @include relay {
            .content {
              context: $__at_root_context;
              strip: $__at_root_strip_parent;
            }
          }
        }
        SCSS;

        $expected = /** @lang text */ <<<'CSS'
        .standalone {
          context: stored-context;
          strip: stored-strip;
        }
        .outer.suffix {
          color: red;
        }

        .content {
          context: stored-context;
          strip: stored-strip;
        }
        CSS;

        expect((new Compiler())->compileString($source))->toEqualCss($expected);
    });

    it('does not expose at-root execution flags through Sass meta', function () {
        $source = <<<'SCSS'
        @use 'sass:meta';
        @mixin report {
          @at-root (without: all) {
            .mixin {
              context: meta.variable-exists('__at_root_context');
              strip: meta.variable-exists('__at_root_strip_parent');
            }
            @content;
          }
        }
        .outer {
          @include report {
            .content {
              context: meta.variable-exists('__at_root_context');
              strip: meta.variable-exists('__at_root_strip_parent');
            }
          }
        }
        SCSS;

        $expected = /** @lang text */ <<<'CSS'
        .mixin {
          context: false;
          strip: false;
        }

        .content {
          context: false;
          strip: false;
        }
        CSS;

        expect((new Compiler())->compileString($source))->toEqualCss($expected);
    });
});
