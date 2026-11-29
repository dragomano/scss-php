<?php

declare(strict_types=1);

use Bugo\SCSS\Compiler;
use Bugo\SCSS\CompilerOptions;
use Bugo\SCSS\Exceptions\InvalidCssValueException;
use Bugo\SCSS\Style;

describe('CSS reference rest arguments', function () {
    it(
        'preserves omission and literal list items through meta call',
        function (string $source, Style $style, ?string $expectedCss) {
            $compiler = new Compiler(new CompilerOptions(style: $style));

            if ($expectedCss === null) {
                expect(fn() => $compiler->compileString($source))->toThrow(
                    InvalidCssValueException::class,
                );

                return;
            }

            expect($compiler->compileString($source))->toEqualCss($expectedCss);
        },
    )->with([
        'null-only-expanded' => [
            /** @lang text */
            <<<'SCSS'
            @use "sass:meta"; @use "sass:string"; $value: null; $values: (null, false, ()); a { v: meta.call(meta.get-function("custom", $css: true), null); }
            SCSS,
            Style::EXPANDED,
            <<<'CSS'
            a {
              v: custom();
            }
            CSS,
        ],
        'null-and-false-expanded' => [
            /** @lang text */
            <<<'SCSS'
            @use "sass:meta"; @use "sass:string"; $value: null; $values: (null, false, ()); a { v: meta.call(meta.get-function("custom", $css: true), null, false); }
            SCSS,
            Style::EXPANDED,
            <<<'CSS'
            a {
              v: custom(false);
            }
            CSS,
        ],
        'false-and-null-expanded' => [
            /** @lang text */
            <<<'SCSS'
            @use "sass:meta"; @use "sass:string"; $value: null; $values: (null, false, ()); a { v: meta.call(meta.get-function("custom", $css: true), false, null); }
            SCSS,
            Style::EXPANDED,
            <<<'CSS'
            a {
              v: custom(false);
            }
            CSS,
        ],
        'null-middle-expanded' => [
            /** @lang text */
            <<<'SCSS'
            @use "sass:meta"; @use "sass:string"; $value: null; $values: (null, false, ()); a { v: meta.call(meta.get-function("custom", $css: true), 1, null, 2); }
            SCSS,
            Style::EXPANDED,
            <<<'CSS'
            a {
              v: custom(1, 2);
            }
            CSS,
        ],
        'empty-only-expanded' => [
            /** @lang text */
            <<<'SCSS'
            @use "sass:meta"; @use "sass:string"; $value: null; $values: (null, false, ()); a { v: meta.call(meta.get-function("custom", $css: true), ()); }
            SCSS,
            Style::EXPANDED,
            <<<'CSS'
            a {
              v: custom();
            }
            CSS,
        ],
        'empty-middle-expanded' => [
            /** @lang text */
            <<<'SCSS'
            @use "sass:meta"; @use "sass:string"; $value: null; $values: (null, false, ()); a { v: meta.call(meta.get-function("custom", $css: true), 1, (), 2); }
            SCSS,
            Style::EXPANDED,
            <<<'CSS'
            a {
              v: custom(1, 2);
            }
            CSS,
        ],
        'empty-list-only-expanded' => [
            /** @lang text */
            <<<'SCSS'
            @use "sass:meta"; @use "sass:string"; $value: null; $values: (null, false, ()); a { v: meta.call(meta.get-function("custom", $css: true), (null,)); }
            SCSS,
            Style::EXPANDED,
            <<<'CSS'
            a {
              v: custom();
            }
            CSS,
        ],
        'empty-space-list-expanded' => [
            /** @lang text */
            <<<'SCSS'
            @use "sass:meta"; @use "sass:string"; $value: null; $values: (null, false, ()); a { v: meta.call(meta.get-function("custom", $css: true), (null null)); }
            SCSS,
            Style::EXPANDED,
            <<<'CSS'
            a {
              v: custom();
            }
            CSS,
        ],
        'bracketed-empty-expanded' => [
            /** @lang text */
            <<<'SCSS'
            @use "sass:meta"; @use "sass:string"; $value: null; $values: (null, false, ()); a { v: meta.call(meta.get-function("custom", $css: true), []); }
            SCSS,
            Style::EXPANDED,
            <<<'CSS'
            a {
              v: custom([]);
            }
            CSS,
        ],
        'bracketed-nulls-expanded' => [
            /** @lang text */
            <<<'SCSS'
            @use "sass:meta"; @use "sass:string"; $value: null; $values: (null, false, ()); a { v: meta.call(meta.get-function("custom", $css: true), [null, null]); }
            SCSS,
            Style::EXPANDED,
            <<<'CSS'
            a {
              v: custom([]);
            }
            CSS,
        ],
        'bracketed-mixed-expanded' => [
            /** @lang text */
            <<<'SCSS'
            @use "sass:meta"; @use "sass:string"; $value: null; $values: (null, false, ()); a { v: meta.call(meta.get-function("custom", $css: true), [null, false, ()]); }
            SCSS,
            Style::EXPANDED,
            <<<'CSS'
            a {
              v: custom([false]);
            }
            CSS,
        ],
        'quoted-empty-expanded' => [
            /** @lang text */
            <<<'SCSS'
            @use "sass:meta"; @use "sass:string"; $value: null; $values: (null, false, ()); a { v: meta.call(meta.get-function("custom", $css: true), ""); }
            SCSS,
            Style::EXPANDED,
            <<<'CSS'
            a {
              v: custom("");
            }
            CSS,
        ],
        'unquoted-empty-expanded' => [
            /** @lang text */
            <<<'SCSS'
            @use "sass:meta"; @use "sass:string"; $value: null; $values: (null, false, ()); a { v: meta.call(meta.get-function("custom", $css: true), string.unquote("")); }
            SCSS,
            Style::EXPANDED,
            <<<'CSS'
            a {
              v: custom();
            }
            CSS,
        ],
        'empty-middle-string-expanded' => [
            /** @lang text */
            <<<'SCSS'
            @use "sass:meta"; @use "sass:string"; $value: null; $values: (null, false, ()); a { v: meta.call(meta.get-function("custom", $css: true), 1, string.unquote(""), 2); }
            SCSS,
            Style::EXPANDED,
            <<<'CSS'
            a {
              v: custom(1, 2);
            }
            CSS,
        ],
        'quoted-null-expanded' => [
            /** @lang text */
            <<<'SCSS'
            @use "sass:meta"; @use "sass:string"; $value: null; $values: (null, false, ()); a { v: meta.call(meta.get-function("custom", $css: true), "null"); }
            SCSS,
            Style::EXPANDED,
            <<<'CSS'
            a {
              v: custom("null");
            }
            CSS,
        ],
        'unquoted-null-expanded' => [
            /** @lang text */
            <<<'SCSS'
            @use "sass:meta"; @use "sass:string"; $value: null; $values: (null, false, ()); a { v: meta.call(meta.get-function("custom", $css: true), string.unquote("null")); }
            SCSS,
            Style::EXPANDED,
            <<<'CSS'
            a {
              v: custom(null);
            }
            CSS,
        ],
        'list-literal-null-expanded' => [
            /** @lang text */
            <<<'SCSS'
            @use "sass:meta"; @use "sass:string"; $value: null; $values: (null, false, ()); a { v: meta.call(meta.get-function("custom", $css: true), (string.unquote("null"), false)); }
            SCSS,
            Style::EXPANDED,
            <<<'CSS'
            a {
              v: custom(null, false);
            }
            CSS,
        ],
        'space-literal-null-expanded' => [
            /** @lang text */
            <<<'SCSS'
            @use "sass:meta"; @use "sass:string"; $value: null; $values: (null, false, ()); a { v: meta.call(meta.get-function("custom", $css: true), (string.unquote("null") false)); }
            SCSS,
            Style::EXPANDED,
            <<<'CSS'
            a {
              v: custom(null false);
            }
            CSS,
        ],
        'null-nested-expanded' => [
            /** @lang text */
            <<<'SCSS'
            @use "sass:meta"; @use "sass:string"; $value: null; $values: (null, false, ()); a { v: meta.call(meta.get-function("custom", $css: true), ((null, (null, false)), null)); }
            SCSS,
            Style::EXPANDED,
            <<<'CSS'
            a {
              v: custom(false);
            }
            CSS,
        ],
        'bracketed-nesting-expanded' => [
            /** @lang text */
            <<<'SCSS'
            @use "sass:meta"; @use "sass:string"; $value: null; $values: (null, false, ()); a { v: meta.call(meta.get-function("custom", $css: true), [[null], [(), false]]); }
            SCSS,
            Style::EXPANDED,
            <<<'CSS'
            a {
              v: custom([[], [false]]);
            }
            CSS,
        ],
        'false-zero-empty-expanded' => [
            /** @lang text */
            <<<'SCSS'
            @use "sass:meta"; @use "sass:string"; $value: null; $values: (null, false, ()); a { v: meta.call(meta.get-function("custom", $css: true), false, 0, "", string.unquote("")); }
            SCSS,
            Style::EXPANDED,
            <<<'CSS'
            a {
              v: custom(false, 0, "");
            }
            CSS,
        ],
        'string-parentheses-expanded' => [
            /** @lang text */
            <<<'SCSS'
            @use "sass:meta"; @use "sass:string"; $value: null; $values: (null, false, ()); a { v: meta.call(meta.get-function("custom", $css: true), string.unquote("()")); }
            SCSS,
            Style::EXPANDED,
            <<<'CSS'
            a {
              v: custom(());
            }
            CSS,
        ],
        'string-brackets-expanded' => [
            /** @lang text */
            <<<'SCSS'
            @use "sass:meta"; @use "sass:string"; $value: null; $values: (null, false, ()); a { v: meta.call(meta.get-function("custom", $css: true), string.unquote("[]")); }
            SCSS,
            Style::EXPANDED,
            <<<'CSS'
            a {
              v: custom([]);
            }
            CSS,
        ],
        'null-spread-expanded' => [
            /** @lang text */
            <<<'SCSS'
            @use "sass:meta"; @use "sass:string"; $value: null; $values: (null, false, ()); a { v: meta.call(meta.get-function("custom", $css: true), (null, false, (), 0)...); }
            SCSS,
            Style::EXPANDED,
            <<<'CSS'
            a {
              v: custom(false, 0);
            }
            CSS,
        ],
        'quoted-interpolation-expanded' => [
            /** @lang text */
            <<<'SCSS'
            @use "sass:meta"; @use "sass:string"; $value: null; $values: (null, false, ()); a { v: meta.call(meta.get-function("custom", $css: true), "#{literal}"); }
            SCSS,
            Style::EXPANDED,
            <<<'CSS'
            a {
              v: custom("literal");
            }
            CSS,
        ],
        'slash-list-expanded' => [
            /** @lang text */
            <<<'SCSS'
            @use "sass:meta"; @use "sass:string"; $value: null; $values: (null, false, ()); a { v: meta.call(meta.get-function("custom", $css: true), (1 / 2)); }
            SCSS,
            Style::EXPANDED,
            <<<'CSS'
            a {
              v: custom(0.5);
            }
            CSS,
        ],
        'slash-space-list-expanded' => [
            /** @lang text */
            <<<'SCSS'
            @use "sass:meta"; @use "sass:string"; $value: null; $values: (null, false, ()); a { v: meta.call(meta.get-function("custom", $css: true), (a / b)); }
            SCSS,
            Style::EXPANDED,
            <<<'CSS'
            a {
              v: custom(a/b);
            }
            CSS,
        ],
        'nested-css-null-expanded' => [
            /** @lang text */
            <<<'SCSS'
            @use "sass:meta"; @use "sass:string"; $value: null; $values: (null, false, ()); a { v: meta.call(meta.get-function("custom", $css: true), inner(null, false)); }
            SCSS,
            Style::EXPANDED,
            <<<'CSS'
            a {
              v: custom(inner(, false));
            }
            CSS,
        ],
        'nested-css-string-null-expanded' => [
            /** @lang text */
            <<<'SCSS'
            @use "sass:meta"; @use "sass:string"; $value: null; $values: (null, false, ()); a { v: meta.call(meta.get-function("custom", $css: true), inner(string.unquote("null"), false)); }
            SCSS,
            Style::EXPANDED,
            <<<'CSS'
            a {
              v: custom(inner(null, false));
            }
            CSS,
        ],
        'variable-null-expanded' => [
            /** @lang text */
            <<<'SCSS'
            @use "sass:meta"; @use "sass:string"; $value: null; $values: (null, false, ()); a { v: meta.call(meta.get-function("custom", $css: true), $value); }
            SCSS,
            Style::EXPANDED,
            <<<'CSS'
            a {
              v: custom();
            }
            CSS,
        ],
        'variable-list-expanded' => [
            /** @lang text */
            <<<'SCSS'
            @use "sass:meta"; @use "sass:string"; $value: null; $values: (null, false, ()); a { v: meta.call(meta.get-function("custom", $css: true), $values); }
            SCSS,
            Style::EXPANDED,
            <<<'CSS'
            a {
              v: custom(false);
            }
            CSS,
        ],
        'null-only-compressed' => [
            /** @lang text */
            <<<'SCSS'
            @use "sass:meta"; @use "sass:string"; $value: null; $values: (null, false, ()); a { v: meta.call(meta.get-function("custom", $css: true), null); }
            SCSS,
            Style::COMPRESSED,
            <<<'CSS'
            a{v:custom()}
            CSS,
        ],
        'null-and-false-compressed' => [
            /** @lang text */
            <<<'SCSS'
            @use "sass:meta"; @use "sass:string"; $value: null; $values: (null, false, ()); a { v: meta.call(meta.get-function("custom", $css: true), null, false); }
            SCSS,
            Style::COMPRESSED,
            <<<'CSS'
            a{v:custom(false)}
            CSS,
        ],
        'false-and-null-compressed' => [
            /** @lang text */
            <<<'SCSS'
            @use "sass:meta"; @use "sass:string"; $value: null; $values: (null, false, ()); a { v: meta.call(meta.get-function("custom", $css: true), false, null); }
            SCSS,
            Style::COMPRESSED,
            <<<'CSS'
            a{v:custom(false)}
            CSS,
        ],
        'empty-only-compressed' => [
            /** @lang text */
            <<<'SCSS'
            @use "sass:meta"; @use "sass:string"; $value: null; $values: (null, false, ()); a { v: meta.call(meta.get-function("custom", $css: true), ()); }
            SCSS,
            Style::COMPRESSED,
            <<<'CSS'
            a{v:custom()}
            CSS,
        ],
        'empty-list-only-compressed' => [
            /** @lang text */
            <<<'SCSS'
            @use "sass:meta"; @use "sass:string"; $value: null; $values: (null, false, ()); a { v: meta.call(meta.get-function("custom", $css: true), (null,)); }
            SCSS,
            Style::COMPRESSED,
            <<<'CSS'
            a{v:custom()}
            CSS,
        ],
        'empty-space-list-compressed' => [
            /** @lang text */
            <<<'SCSS'
            @use "sass:meta"; @use "sass:string"; $value: null; $values: (null, false, ()); a { v: meta.call(meta.get-function("custom", $css: true), (null null)); }
            SCSS,
            Style::COMPRESSED,
            <<<'CSS'
            a{v:custom()}
            CSS,
        ],
        'bracketed-empty-compressed' => [
            /** @lang text */
            <<<'SCSS'
            @use "sass:meta"; @use "sass:string"; $value: null; $values: (null, false, ()); a { v: meta.call(meta.get-function("custom", $css: true), []); }
            SCSS,
            Style::COMPRESSED,
            <<<'CSS'
            a{v:custom([])}
            CSS,
        ],
        'bracketed-nulls-compressed' => [
            /** @lang text */
            <<<'SCSS'
            @use "sass:meta"; @use "sass:string"; $value: null; $values: (null, false, ()); a { v: meta.call(meta.get-function("custom", $css: true), [null, null]); }
            SCSS,
            Style::COMPRESSED,
            <<<'CSS'
            a{v:custom([])}
            CSS,
        ],
        'bracketed-mixed-compressed' => [
            /** @lang text */
            <<<'SCSS'
            @use "sass:meta"; @use "sass:string"; $value: null; $values: (null, false, ()); a { v: meta.call(meta.get-function("custom", $css: true), [null, false, ()]); }
            SCSS,
            Style::COMPRESSED,
            <<<'CSS'
            a{v:custom([false])}
            CSS,
        ],
        'quoted-empty-compressed' => [
            /** @lang text */
            <<<'SCSS'
            @use "sass:meta"; @use "sass:string"; $value: null; $values: (null, false, ()); a { v: meta.call(meta.get-function("custom", $css: true), ""); }
            SCSS,
            Style::COMPRESSED,
            <<<'CSS'
            a{v:custom("")}
            CSS,
        ],
        'unquoted-empty-compressed' => [
            /** @lang text */
            <<<'SCSS'
            @use "sass:meta"; @use "sass:string"; $value: null; $values: (null, false, ()); a { v: meta.call(meta.get-function("custom", $css: true), string.unquote("")); }
            SCSS,
            Style::COMPRESSED,
            <<<'CSS'
            a{v:custom()}
            CSS,
        ],
        'quoted-null-compressed' => [
            /** @lang text */
            <<<'SCSS'
            @use "sass:meta"; @use "sass:string"; $value: null; $values: (null, false, ()); a { v: meta.call(meta.get-function("custom", $css: true), "null"); }
            SCSS,
            Style::COMPRESSED,
            <<<'CSS'
            a{v:custom("null")}
            CSS,
        ],
        'unquoted-null-compressed' => [
            /** @lang text */
            <<<'SCSS'
            @use "sass:meta"; @use "sass:string"; $value: null; $values: (null, false, ()); a { v: meta.call(meta.get-function("custom", $css: true), string.unquote("null")); }
            SCSS,
            Style::COMPRESSED,
            <<<'CSS'
            a{v:custom(null)}
            CSS,
        ],
        'space-literal-null-compressed' => [
            /** @lang text */
            <<<'SCSS'
            @use "sass:meta"; @use "sass:string"; $value: null; $values: (null, false, ()); a { v: meta.call(meta.get-function("custom", $css: true), (string.unquote("null") false)); }
            SCSS,
            Style::COMPRESSED,
            <<<'CSS'
            a{v:custom(null false)}
            CSS,
        ],
        'null-nested-compressed' => [
            /** @lang text */
            <<<'SCSS'
            @use "sass:meta"; @use "sass:string"; $value: null; $values: (null, false, ()); a { v: meta.call(meta.get-function("custom", $css: true), ((null, (null, false)), null)); }
            SCSS,
            Style::COMPRESSED,
            <<<'CSS'
            a{v:custom(false)}
            CSS,
        ],
        'string-parentheses-compressed' => [
            /** @lang text */
            <<<'SCSS'
            @use "sass:meta"; @use "sass:string"; $value: null; $values: (null, false, ()); a { v: meta.call(meta.get-function("custom", $css: true), string.unquote("()")); }
            SCSS,
            Style::COMPRESSED,
            <<<'CSS'
            a{v:custom(())}
            CSS,
        ],
        'string-brackets-compressed' => [
            /** @lang text */
            <<<'SCSS'
            @use "sass:meta"; @use "sass:string"; $value: null; $values: (null, false, ()); a { v: meta.call(meta.get-function("custom", $css: true), string.unquote("[]")); }
            SCSS,
            Style::COMPRESSED,
            <<<'CSS'
            a{v:custom([])}
            CSS,
        ],
        'quoted-interpolation-compressed' => [
            /** @lang text */
            <<<'SCSS'
            @use "sass:meta"; @use "sass:string"; $value: null; $values: (null, false, ()); a { v: meta.call(meta.get-function("custom", $css: true), "#{literal}"); }
            SCSS,
            Style::COMPRESSED,
            <<<'CSS'
            a{v:custom("literal")}
            CSS,
        ],
        'slash-list-compressed' => [
            /** @lang text */
            <<<'SCSS'
            @use "sass:meta"; @use "sass:string"; $value: null; $values: (null, false, ()); a { v: meta.call(meta.get-function("custom", $css: true), (1 / 2)); }
            SCSS,
            Style::COMPRESSED,
            <<<'CSS'
            a{v:custom(0.5)}
            CSS,
        ],
        'slash-space-list-compressed' => [
            /** @lang text */
            <<<'SCSS'
            @use "sass:meta"; @use "sass:string"; $value: null; $values: (null, false, ()); a { v: meta.call(meta.get-function("custom", $css: true), (a / b)); }
            SCSS,
            Style::COMPRESSED,
            <<<'CSS'
            a{v:custom(a/b)}
            CSS,
        ],
        'variable-null-compressed' => [
            /** @lang text */
            <<<'SCSS'
            @use "sass:meta"; @use "sass:string"; $value: null; $values: (null, false, ()); a { v: meta.call(meta.get-function("custom", $css: true), $value); }
            SCSS,
            Style::COMPRESSED,
            <<<'CSS'
            a{v:custom()}
            CSS,
        ],
        'variable-list-compressed' => [
            /** @lang text */
            <<<'SCSS'
            @use "sass:meta"; @use "sass:string"; $value: null; $values: (null, false, ()); a { v: meta.call(meta.get-function("custom", $css: true), $values); }
            SCSS,
            Style::COMPRESSED,
            <<<'CSS'
            a{v:custom(false)}
            CSS,
        ],
        'empty-spread-expanded' => [
            /** @lang text */
            <<<'SCSS'
            @use "sass:meta"; @use "sass:string"; $value: null; $values: (null, false, ()); a { v: meta.call(meta.get-function("custom", $css: true), ()...); }
            SCSS,
            Style::EXPANDED,
            null,
        ],
        'empty-spread-compressed' => [
            /** @lang text */
            <<<'SCSS'
            @use "sass:meta"; @use "sass:string"; $value: null; $values: (null, false, ()); a { v: meta.call(meta.get-function("custom", $css: true), ()...); }
            SCSS,
            Style::COMPRESSED,
            null,
        ],
    ]);
});
