<?php

declare(strict_types=1);

use Bugo\SCSS\Compiler;

describe('CSS prelude whitespace', function () {
    it('collapses tabs and spaces in a statement prelude', function () {
        expect((new Compiler())->compileString("@custom \t alpha   beta ;"))
            ->toEqualCss('@custom alpha beta;');
    });

    it('normalizes plain and interpolated directive preludes', function (string $source) {
        expect((new Compiler())->compileString($source))->toEqualCss(/** @lang text */ <<<'CSS'
        @custom alpha beta {
          .a {
            color: red;
          }
        }
        CSS);
    })->with([
        'plain' => ["@custom \t alpha   beta { .a { color: red; } }"],
        'interpolated' => ["@#{\"custom\"} \t alpha   beta { .a { color: red; } }"],
    ]);

    it('normalizes keyframes preludes', function () {
        expect(
            (new Compiler())->compileString("@keyframes \t animation  { to { opacity: 1; } }"),
        )
            ->toEqualCss(/** @lang text */ <<<'CSS'
            @keyframes animation {
              to {
                opacity: 1;
              }
            }
            CSS);
    });

    it('collapses supports negation whitespace including newlines', function (string $source) {
        expect((new Compiler())->compileString($source))->toEqualCss(/** @lang text */ <<<'CSS'
        @supports not (display: grid) {
          .a {
            color: red;
          }
        }
        CSS);
    })->with([
        'tabs' => ["@supports \t not \t (display: grid) { .a { color: red; } }"],
        'newline' => ["@supports not\n (display: grid) { .a { color: red; } }"],
    ]);

    it('preserves the layout of a multiline directive prelude', function () {
        expect((new Compiler())->compileString("@custom alpha\n  beta ;"))
            ->toEqualCss("@custom alpha\n  beta;");
    });
});
