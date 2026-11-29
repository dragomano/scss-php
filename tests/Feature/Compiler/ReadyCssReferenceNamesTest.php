<?php

declare(strict_types=1);

use Bugo\SCSS\Compiler;
use Bugo\SCSS\CompilerOptions;
use Bugo\SCSS\Exceptions\InvalidCssValueException;
use Bugo\SCSS\Style;

describe('Ready CSS reference names', function () {
    it(
        'preserves callable names and native results',
        function (
            string $source,
            Style $style,
            ?string $expectedCss,
            ?string $expectedException,
        ) {
            $compiler = new Compiler(new CompilerOptions(style: $style));

            if ($expectedException !== null) {
                expect(fn() => $compiler->compileString($source))->toThrow($expectedException);

                return;
            }

            expect($compiler->compileString($source))->toEqualCss($expectedCss);
        },
    )->with([
        'unknown-qualified-expanded' => [
            /** @lang text */
            <<<'SCSS'
            @use "sass:meta"; @use "sass:string"; @use "sass:math"; @use "sass:math" as m; @use "sass:color" as c; $result: meta.call("theme.opaque", 1px); a { type: meta.type-of($result); value: $result; }
            SCSS,
            Style::EXPANDED,
            <<<'CSS'
            a {
              type: string;
              value: theme.opaque(1px);
            }
            CSS,
            null,
        ],
        'unknown-qualified-unquoted-expanded' => [
            /** @lang text */
            <<<'SCSS'
            @use "sass:meta"; @use "sass:string"; @use "sass:math"; @use "sass:math" as m; @use "sass:color" as c; $result: meta.call(string.unquote("theme.opaque"), 1px); a { type: meta.type-of($result); value: $result; }
            SCSS,
            Style::EXPANDED,
            <<<'CSS'
            a {
              type: string;
              value: theme.opaque(1px);
            }
            CSS,
            null,
        ],
        'unknown-multiple-dots-expanded' => [
            /** @lang text */
            <<<'SCSS'
            @use "sass:meta"; @use "sass:string"; @use "sass:math"; @use "sass:math" as m; @use "sass:color" as c; $result: meta.call("theme.part.opaque", 1px); a { type: meta.type-of($result); value: $result; }
            SCSS,
            Style::EXPANDED,
            <<<'CSS'
            a {
              type: string;
              value: theme.part.opaque(1px);
            }
            CSS,
            null,
        ],
        'unknown-colon-expanded' => [
            /** @lang text */
            <<<'SCSS'
            @use "sass:meta"; @use "sass:string"; @use "sass:math"; @use "sass:math" as m; @use "sass:color" as c; $result: meta.call("scheme:theme.opaque", 1px); a { type: meta.type-of($result); value: $result; }
            SCSS,
            Style::EXPANDED,
            <<<'CSS'
            a {
              type: string;
              value: scheme:theme.opaque(1px);
            }
            CSS,
            null,
        ],
        'unknown-parentheses-expanded' => [
            /** @lang text */
            <<<'SCSS'
            @use "sass:meta"; @use "sass:string"; @use "sass:math"; @use "sass:math" as m; @use "sass:color" as c; $result: meta.call("opaque(inner.name)", 1px); a { type: meta.type-of($result); value: $result; }
            SCSS,
            Style::EXPANDED,
            <<<'CSS'
            a {
              type: string;
              value: opaque(inner.name)(1px);
            }
            CSS,
            null,
        ],
        'unknown-case-expanded' => [
            /** @lang text */
            <<<'SCSS'
            @use "sass:meta"; @use "sass:string"; @use "sass:math"; @use "sass:math" as m; @use "sass:color" as c; $result: meta.call("THEME.OPAQUE_name", 1px); a { type: meta.type-of($result); value: $result; }
            SCSS,
            Style::EXPANDED,
            <<<'CSS'
            a {
              type: string;
              value: THEME.OPAQUE_name(1px);
            }
            CSS,
            null,
        ],
        'unknown-underscore-expanded' => [
            /** @lang text */
            <<<'SCSS'
            @use "sass:meta"; @use "sass:string"; @use "sass:math"; @use "sass:math" as m; @use "sass:color" as c; $result: meta.call("theme.opaque_name", 1px); a { type: meta.type-of($result); value: $result; }
            SCSS,
            Style::EXPANDED,
            <<<'CSS'
            a {
              type: string;
              value: theme.opaque_name(1px);
            }
            CSS,
            null,
        ],
        'unknown-null-expanded' => [
            /** @lang text */
            <<<'SCSS'
            @use "sass:meta"; @use "sass:string"; @use "sass:math"; @use "sass:math" as m; @use "sass:color" as c; $result: meta.call("theme.opaque", null); a { type: meta.type-of($result); value: $result; }
            SCSS,
            Style::EXPANDED,
            <<<'CSS'
            a {
              type: string;
              value: theme.opaque();
            }
            CSS,
            null,
        ],
        'unknown-empty-value-expanded' => [
            /** @lang text */
            <<<'SCSS'
            @use "sass:meta"; @use "sass:string"; @use "sass:math"; @use "sass:math" as m; @use "sass:color" as c; $result: meta.call("theme.opaque", ()); a { type: meta.type-of($result); value: $result; }
            SCSS,
            Style::EXPANDED,
            <<<'CSS'
            a {
              type: string;
              value: theme.opaque();
            }
            CSS,
            null,
        ],
        'unknown-zero-expanded' => [
            /** @lang text */
            <<<'SCSS'
            @use "sass:meta"; @use "sass:string"; @use "sass:math"; @use "sass:math" as m; @use "sass:color" as c; $result: meta.call("theme.opaque"); a { type: meta.type-of($result); value: $result; }
            SCSS,
            Style::EXPANDED,
            null,
            InvalidCssValueException::class,
        ],
        'unknown-keyword-expanded' => [
            /** @lang text */
            <<<'SCSS'
            @use "sass:meta"; @use "sass:string"; @use "sass:math"; @use "sass:math" as m; @use "sass:color" as c; $result: meta.call("theme.opaque", $value: false); a { type: meta.type-of($result); value: $result; }
            SCSS,
            Style::EXPANDED,
            null,
            InvalidCssValueException::class,
        ],
        'known-alias-missing-expanded' => [
            /** @lang text */
            <<<'SCSS'
            @use "sass:meta"; @use "sass:string"; @use "sass:math"; @use "sass:math" as m; @use "sass:color" as c; $result: meta.call("m.opaque", 1px); a { type: meta.type-of($result); value: $result; }
            SCSS,
            Style::EXPANDED,
            <<<'CSS'
            a {
              type: string;
              value: m.opaque(1px);
            }
            CSS,
            null,
        ],
        'known-canonical-missing-expanded' => [
            /** @lang text */
            <<<'SCSS'
            @use "sass:meta"; @use "sass:string"; @use "sass:math"; @use "sass:math" as m; @use "sass:color" as c; $result: meta.call("math.opaque", 1px); a { type: meta.type-of($result); value: $result; }
            SCSS,
            Style::EXPANDED,
            <<<'CSS'
            a {
              type: string;
              value: math.opaque(1px);
            }
            CSS,
            null,
        ],
        'known-color-alias-string-expanded' => [
            /** @lang text */
            <<<'SCSS'
            @use "sass:meta"; @use "sass:string"; @use "sass:math"; @use "sass:math" as m; @use "sass:color" as c; $result: meta.call("c.grayscale", .5); a { type: meta.type-of($result); value: $result; }
            SCSS,
            Style::EXPANDED,
            <<<'CSS'
            a {
              type: string;
              value: c.grayscale(0.5);
            }
            CSS,
            null,
        ],
        'bound-math-reference-expanded' => [
            /** @lang text */
            <<<'SCSS'
            @use "sass:meta"; @use "sass:string"; @use "sass:math"; @use "sass:math" as m; @use "sass:color" as c; $result: meta.call(meta.get-function("abs", $module: "m"), -2); a { type: meta.type-of($result); value: $result; }
            SCSS,
            Style::EXPANDED,
            <<<'CSS'
            a {
              type: number;
              value: 2;
            }
            CSS,
            null,
        ],
        'explicit-css-known-alias-expanded' => [
            /** @lang text */
            <<<'SCSS'
            @use "sass:meta"; @use "sass:string"; @use "sass:math"; @use "sass:math" as m; @use "sass:color" as c; $result: meta.call(meta.get-function("m.abs", $css: true), -2); a { type: meta.type-of($result); value: $result; }
            SCSS,
            Style::EXPANDED,
            <<<'CSS'
            a {
              type: string;
              value: m.abs(-2);
            }
            CSS,
            null,
        ],
        'explicit-css-qualified-expanded' => [
            /** @lang text */
            <<<'SCSS'
            @use "sass:meta"; @use "sass:string"; @use "sass:math"; @use "sass:math" as m; @use "sass:color" as c; $result: meta.call(meta.get-function("theme.opaque", $css: true), 1px); a { type: meta.type-of($result); value: $result; }
            SCSS,
            Style::EXPANDED,
            <<<'CSS'
            a {
              type: string;
              value: theme.opaque(1px);
            }
            CSS,
            null,
        ],
        'global-rgb-deferred-expanded' => [
            /** @lang text */
            <<<'SCSS'
            @use "sass:meta"; @use "sass:string"; @use "sass:math"; @use "sass:math" as m; @use "sass:color" as c; $result: meta.call("rgb", string.unquote("var(--channels)")); a { type: meta.type-of($result); value: $result; }
            SCSS,
            Style::EXPANDED,
            <<<'CSS'
            a {
              type: string;
              value: rgb(var(--channels));
            }
            CSS,
            null,
        ],
        'global-rgb-numeric-expanded' => [
            /** @lang text */
            <<<'SCSS'
            @use "sass:meta"; @use "sass:string"; @use "sass:math"; @use "sass:math" as m; @use "sass:color" as c; $result: meta.call("rgb", 255, 0, 0); a { type: meta.type-of($result); value: $result; }
            SCSS,
            Style::EXPANDED,
            <<<'CSS'
            a {
              type: color;
              value: rgb(255, 0, 0);
            }
            CSS,
            null,
        ],
        'lexical-function-expanded' => [
            /** @lang text */
            <<<'SCSS'
            @use "sass:meta"; @use "sass:string"; @use "sass:math"; @use "sass:math" as m; @use "sass:color" as c; @function opaque-name($value) { @return $value + 1; } $result: meta.call("opaque_name", 3); a { type: meta.type-of($result); value: $result; }
            SCSS,
            Style::EXPANDED,
            <<<'CSS'
            a {
              type: number;
              value: 4;
            }
            CSS,
            null,
        ],
        'escaped-dot-function-expanded' => [
            /** @lang text */
            <<<'SCSS'
            @use "sass:meta"; @use "sass:string"; @use "sass:math"; @use "sass:math" as m; @use "sass:color" as c; @function escaped\.fn($value) { @return $value + 1; } $result: meta.call("escaped.fn", 3); a { type: meta.type-of($result); value: $result; }
            SCSS,
            Style::EXPANDED,
            <<<'CSS'
            a {
              type: string;
              value: escaped.fn(3);
            }
            CSS,
            null,
        ],
        'unknown-quoted-payload-expanded' => [
            /** @lang text */
            <<<'SCSS'
            @use "sass:meta"; @use "sass:string"; @use "sass:math"; @use "sass:math" as m; @use "sass:color" as c; $result: meta.call("theme.opaque", "#{literal}"); a { type: meta.type-of($result); value: $result; }
            SCSS,
            Style::EXPANDED,
            <<<'CSS'
            a {
              type: string;
              value: theme.opaque("literal");
            }
            CSS,
            null,
        ],
        'unknown-qualified-compressed' => [
            /** @lang text */
            <<<'SCSS'
            @use "sass:meta"; @use "sass:string"; @use "sass:math"; @use "sass:math" as m; @use "sass:color" as c; $result: meta.call("theme.opaque", 1px); a { type: meta.type-of($result); value: $result; }
            SCSS,
            Style::COMPRESSED,
            <<<'CSS'
            a{type:string;value:theme.opaque(1px)}
            CSS,
            null,
        ],
        'unknown-qualified-unquoted-compressed' => [
            /** @lang text */
            <<<'SCSS'
            @use "sass:meta"; @use "sass:string"; @use "sass:math"; @use "sass:math" as m; @use "sass:color" as c; $result: meta.call(string.unquote("theme.opaque"), 1px); a { type: meta.type-of($result); value: $result; }
            SCSS,
            Style::COMPRESSED,
            <<<'CSS'
            a{type:string;value:theme.opaque(1px)}
            CSS,
            null,
        ],
        'unknown-multiple-dots-compressed' => [
            /** @lang text */
            <<<'SCSS'
            @use "sass:meta"; @use "sass:string"; @use "sass:math"; @use "sass:math" as m; @use "sass:color" as c; $result: meta.call("theme.part.opaque", 1px); a { type: meta.type-of($result); value: $result; }
            SCSS,
            Style::COMPRESSED,
            <<<'CSS'
            a{type:string;value:theme.part.opaque(1px)}
            CSS,
            null,
        ],
        'unknown-colon-compressed' => [
            /** @lang text */
            <<<'SCSS'
            @use "sass:meta"; @use "sass:string"; @use "sass:math"; @use "sass:math" as m; @use "sass:color" as c; $result: meta.call("scheme:theme.opaque", 1px); a { type: meta.type-of($result); value: $result; }
            SCSS,
            Style::COMPRESSED,
            <<<'CSS'
            a{type:string;value:scheme:theme.opaque(1px)}
            CSS,
            null,
        ],
        'unknown-parentheses-compressed' => [
            /** @lang text */
            <<<'SCSS'
            @use "sass:meta"; @use "sass:string"; @use "sass:math"; @use "sass:math" as m; @use "sass:color" as c; $result: meta.call("opaque(inner.name)", 1px); a { type: meta.type-of($result); value: $result; }
            SCSS,
            Style::COMPRESSED,
            <<<'CSS'
            a{type:string;value:opaque(inner.name)(1px)}
            CSS,
            null,
        ],
        'unknown-case-compressed' => [
            /** @lang text */
            <<<'SCSS'
            @use "sass:meta"; @use "sass:string"; @use "sass:math"; @use "sass:math" as m; @use "sass:color" as c; $result: meta.call("THEME.OPAQUE_name", 1px); a { type: meta.type-of($result); value: $result; }
            SCSS,
            Style::COMPRESSED,
            <<<'CSS'
            a{type:string;value:THEME.OPAQUE_name(1px)}
            CSS,
            null,
        ],
        'unknown-underscore-compressed' => [
            /** @lang text */
            <<<'SCSS'
            @use "sass:meta"; @use "sass:string"; @use "sass:math"; @use "sass:math" as m; @use "sass:color" as c; $result: meta.call("theme.opaque_name", 1px); a { type: meta.type-of($result); value: $result; }
            SCSS,
            Style::COMPRESSED,
            <<<'CSS'
            a{type:string;value:theme.opaque_name(1px)}
            CSS,
            null,
        ],
        'unknown-null-compressed' => [
            /** @lang text */
            <<<'SCSS'
            @use "sass:meta"; @use "sass:string"; @use "sass:math"; @use "sass:math" as m; @use "sass:color" as c; $result: meta.call("theme.opaque", null); a { type: meta.type-of($result); value: $result; }
            SCSS,
            Style::COMPRESSED,
            <<<'CSS'
            a{type:string;value:theme.opaque()}
            CSS,
            null,
        ],
        'unknown-empty-value-compressed' => [
            /** @lang text */
            <<<'SCSS'
            @use "sass:meta"; @use "sass:string"; @use "sass:math"; @use "sass:math" as m; @use "sass:color" as c; $result: meta.call("theme.opaque", ()); a { type: meta.type-of($result); value: $result; }
            SCSS,
            Style::COMPRESSED,
            <<<'CSS'
            a{type:string;value:theme.opaque()}
            CSS,
            null,
        ],
        'unknown-zero-compressed' => [
            /** @lang text */
            <<<'SCSS'
            @use "sass:meta"; @use "sass:string"; @use "sass:math"; @use "sass:math" as m; @use "sass:color" as c; $result: meta.call("theme.opaque"); a { type: meta.type-of($result); value: $result; }
            SCSS,
            Style::COMPRESSED,
            null,
            InvalidCssValueException::class,
        ],
        'unknown-keyword-compressed' => [
            /** @lang text */
            <<<'SCSS'
            @use "sass:meta"; @use "sass:string"; @use "sass:math"; @use "sass:math" as m; @use "sass:color" as c; $result: meta.call("theme.opaque", $value: false); a { type: meta.type-of($result); value: $result; }
            SCSS,
            Style::COMPRESSED,
            null,
            InvalidCssValueException::class,
        ],
        'known-alias-missing-compressed' => [
            /** @lang text */
            <<<'SCSS'
            @use "sass:meta"; @use "sass:string"; @use "sass:math"; @use "sass:math" as m; @use "sass:color" as c; $result: meta.call("m.opaque", 1px); a { type: meta.type-of($result); value: $result; }
            SCSS,
            Style::COMPRESSED,
            <<<'CSS'
            a{type:string;value:m.opaque(1px)}
            CSS,
            null,
        ],
        'known-canonical-missing-compressed' => [
            /** @lang text */
            <<<'SCSS'
            @use "sass:meta"; @use "sass:string"; @use "sass:math"; @use "sass:math" as m; @use "sass:color" as c; $result: meta.call("math.opaque", 1px); a { type: meta.type-of($result); value: $result; }
            SCSS,
            Style::COMPRESSED,
            <<<'CSS'
            a{type:string;value:math.opaque(1px)}
            CSS,
            null,
        ],
        'known-color-alias-string-compressed' => [
            /** @lang text */
            <<<'SCSS'
            @use "sass:meta"; @use "sass:string"; @use "sass:math"; @use "sass:math" as m; @use "sass:color" as c; $result: meta.call("c.grayscale", .5); a { type: meta.type-of($result); value: $result; }
            SCSS,
            Style::COMPRESSED,
            <<<'CSS'
            a{type:string;value:c.grayscale(0.5)}
            CSS,
            null,
        ],
        'bound-math-reference-compressed' => [
            /** @lang text */
            <<<'SCSS'
            @use "sass:meta"; @use "sass:string"; @use "sass:math"; @use "sass:math" as m; @use "sass:color" as c; $result: meta.call(meta.get-function("abs", $module: "m"), -2); a { type: meta.type-of($result); value: $result; }
            SCSS,
            Style::COMPRESSED,
            <<<'CSS'
            a{type:number;value:2}
            CSS,
            null,
        ],
        'explicit-css-known-alias-compressed' => [
            /** @lang text */
            <<<'SCSS'
            @use "sass:meta"; @use "sass:string"; @use "sass:math"; @use "sass:math" as m; @use "sass:color" as c; $result: meta.call(meta.get-function("m.abs", $css: true), -2); a { type: meta.type-of($result); value: $result; }
            SCSS,
            Style::COMPRESSED,
            <<<'CSS'
            a{type:string;value:m.abs(-2)}
            CSS,
            null,
        ],
        'explicit-css-qualified-compressed' => [
            /** @lang text */
            <<<'SCSS'
            @use "sass:meta"; @use "sass:string"; @use "sass:math"; @use "sass:math" as m; @use "sass:color" as c; $result: meta.call(meta.get-function("theme.opaque", $css: true), 1px); a { type: meta.type-of($result); value: $result; }
            SCSS,
            Style::COMPRESSED,
            <<<'CSS'
            a{type:string;value:theme.opaque(1px)}
            CSS,
            null,
        ],
        'global-rgb-deferred-compressed' => [
            /** @lang text */
            <<<'SCSS'
            @use "sass:meta"; @use "sass:string"; @use "sass:math"; @use "sass:math" as m; @use "sass:color" as c; $result: meta.call("rgb", string.unquote("var(--channels)")); a { type: meta.type-of($result); value: $result; }
            SCSS,
            Style::COMPRESSED,
            <<<'CSS'
            a{type:string;value:rgb(var(--channels))}
            CSS,
            null,
        ],
        'lexical-function-compressed' => [
            /** @lang text */
            <<<'SCSS'
            @use "sass:meta"; @use "sass:string"; @use "sass:math"; @use "sass:math" as m; @use "sass:color" as c; @function opaque-name($value) { @return $value + 1; } $result: meta.call("opaque_name", 3); a { type: meta.type-of($result); value: $result; }
            SCSS,
            Style::COMPRESSED,
            <<<'CSS'
            a{type:number;value:4}
            CSS,
            null,
        ],
        'escaped-dot-function-compressed' => [
            /** @lang text */
            <<<'SCSS'
            @use "sass:meta"; @use "sass:string"; @use "sass:math"; @use "sass:math" as m; @use "sass:color" as c; @function escaped\.fn($value) { @return $value + 1; } $result: meta.call("escaped.fn", 3); a { type: meta.type-of($result); value: $result; }
            SCSS,
            Style::COMPRESSED,
            <<<'CSS'
            a{type:string;value:escaped.fn(3)}
            CSS,
            null,
        ],
        'unknown-quoted-payload-compressed' => [
            /** @lang text */
            <<<'SCSS'
            @use "sass:meta"; @use "sass:string"; @use "sass:math"; @use "sass:math" as m; @use "sass:color" as c; $result: meta.call("theme.opaque", "#{literal}"); a { type: meta.type-of($result); value: $result; }
            SCSS,
            Style::COMPRESSED,
            <<<'CSS'
            a{type:string;value:theme.opaque("literal")}
            CSS,
            null,
        ],
        'known-alias-string-expanded' => [
            /** @lang text */
            <<<'SCSS'
            @use "sass:meta"; @use "sass:string"; @use "sass:math"; @use "sass:math" as m; @use "sass:color" as c; $result: meta.call("m.abs", -2); a { type: meta.type-of($result); value: $result; }
            SCSS,
            Style::EXPANDED,
            <<<'CSS'
            a {
              type: string;
              value: m.abs(-2);
            }
            CSS,
            null,
        ],
        'known-canonical-string-expanded' => [
            /** @lang text */
            <<<'SCSS'
            @use "sass:meta"; @use "sass:string"; @use "sass:math"; @use "sass:math" as m; @use "sass:color" as c; $result: meta.call("math.abs", -2); a { type: meta.type-of($result); value: $result; }
            SCSS,
            Style::EXPANDED,
            <<<'CSS'
            a {
              type: string;
              value: math.abs(-2);
            }
            CSS,
            null,
        ],
        'known-alias-string-compressed' => [
            /** @lang text */
            <<<'SCSS'
            @use "sass:meta"; @use "sass:string"; @use "sass:math"; @use "sass:math" as m; @use "sass:color" as c; $result: meta.call("m.abs", -2); a { type: meta.type-of($result); value: $result; }
            SCSS,
            Style::COMPRESSED,
            <<<'CSS'
            a{type:string;value:m.abs(-2)}
            CSS,
            null,
        ],
        'known-canonical-string-compressed' => [
            /** @lang text */
            <<<'SCSS'
            @use "sass:meta"; @use "sass:string"; @use "sass:math"; @use "sass:math" as m; @use "sass:color" as c; $result: meta.call("math.abs", -2); a { type: meta.type-of($result); value: $result; }
            SCSS,
            Style::COMPRESSED,
            <<<'CSS'
            a{type:string;value:math.abs(-2)}
            CSS,
            null,
        ],
    ]);
});
