<?php

declare(strict_types=1);

use Bugo\SCSS\Compiler;
use Bugo\SCSS\CompilerOptions;
use Bugo\SCSS\Exceptions\InvalidCssValueException;
use Bugo\SCSS\Exceptions\ModuleResolutionException;
use Bugo\SCSS\Style;

describe('Literal function reference lookup', function () {
    it(
        'distinguishes string names from explicit module references',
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
        'math-alias-string-expanded' => [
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
        'math-canonical-string-expanded' => [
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
        'color-alias-string-expanded' => [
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
        'math-alias-unquoted-expanded' => [
            /** @lang text */
            <<<'SCSS'
            @use "sass:meta"; @use "sass:string"; @use "sass:math"; @use "sass:math" as m; @use "sass:color" as c; $result: meta.call(string.unquote("m.abs"), -2); a { type: meta.type-of($result); value: $result; }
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
        'math-alias-no-arguments-expanded' => [
            /** @lang text */
            <<<'SCSS'
            @use "sass:meta"; @use "sass:string"; @use "sass:math"; @use "sass:math" as m; @use "sass:color" as c; $result: meta.call("m.abs"); a { type: meta.type-of($result); value: $result; }
            SCSS,
            Style::EXPANDED,
            null,
            InvalidCssValueException::class,
        ],
        'math-alias-null-expanded' => [
            /** @lang text */
            <<<'SCSS'
            @use "sass:meta"; @use "sass:string"; @use "sass:math"; @use "sass:math" as m; @use "sass:color" as c; $result: meta.call("m.abs", null); a { type: meta.type-of($result); value: $result; }
            SCSS,
            Style::EXPANDED,
            <<<'CSS'
            a {
              type: string;
              value: m.abs();
            }
            CSS,
            null,
        ],
        'math-alias-keyword-expanded' => [
            /** @lang text */
            <<<'SCSS'
            @use "sass:meta"; @use "sass:string"; @use "sass:math"; @use "sass:math" as m; @use "sass:color" as c; $result: meta.call("m.abs", $number: -2); a { type: meta.type-of($result); value: $result; }
            SCSS,
            Style::EXPANDED,
            null,
            InvalidCssValueException::class,
        ],
        'math-alias-empty-list-expanded' => [
            /** @lang text */
            <<<'SCSS'
            @use "sass:meta"; @use "sass:string"; @use "sass:math"; @use "sass:math" as m; @use "sass:color" as c; $result: meta.call("m.abs", ()); a { type: meta.type-of($result); value: $result; }
            SCSS,
            Style::EXPANDED,
            <<<'CSS'
            a {
              type: string;
              value: m.abs();
            }
            CSS,
            null,
        ],
        'math-alias-multiple-expanded' => [
            /** @lang text */
            <<<'SCSS'
            @use "sass:meta"; @use "sass:string"; @use "sass:math"; @use "sass:math" as m; @use "sass:color" as c; $result: meta.call("m.abs", 1px, 2px); a { type: meta.type-of($result); value: $result; }
            SCSS,
            Style::EXPANDED,
            <<<'CSS'
            a {
              type: string;
              value: m.abs(1px, 2px);
            }
            CSS,
            null,
        ],
        'math-alias-qualified-member-expanded' => [
            /** @lang text */
            <<<'SCSS'
            @use "sass:meta"; @use "sass:string"; @use "sass:math"; @use "sass:math" as m; @use "sass:color" as c; $result: meta.call("m.abs.extra", -2); a { type: meta.type-of($result); value: $result; }
            SCSS,
            Style::EXPANDED,
            <<<'CSS'
            a {
              type: string;
              value: m.abs.extra(-2);
            }
            CSS,
            null,
        ],
        'math-alias-case-expanded' => [
            /** @lang text */
            <<<'SCSS'
            @use "sass:meta"; @use "sass:string"; @use "sass:math"; @use "sass:math" as m; @use "sass:color" as c; $result: meta.call("M.ABS", -2); a { type: meta.type-of($result); value: $result; }
            SCSS,
            Style::EXPANDED,
            <<<'CSS'
            a {
              type: string;
              value: M.ABS(-2);
            }
            CSS,
            null,
        ],
        'math-alias-underscore-expanded' => [
            /** @lang text */
            <<<'SCSS'
            @use "sass:meta"; @use "sass:string"; @use "sass:math"; @use "sass:math" as m; @use "sass:color" as c; $result: meta.call("m.a_bs", -2); a { type: meta.type-of($result); value: $result; }
            SCSS,
            Style::EXPANDED,
            <<<'CSS'
            a {
              type: string;
              value: m.a_bs(-2);
            }
            CSS,
            null,
        ],
        'math-alias-spread-expanded' => [
            /** @lang text */
            <<<'SCSS'
            @use "sass:meta"; @use "sass:string"; @use "sass:math"; @use "sass:math" as m; @use "sass:color" as c; $result: meta.call("m.abs", (-2, 3)...); a { type: meta.type-of($result); value: $result; }
            SCSS,
            Style::EXPANDED,
            <<<'CSS'
            a {
              type: string;
              value: m.abs(-2, 3);
            }
            CSS,
            null,
        ],
        'math-alias-known-result-expanded' => [
            /** @lang text */
            <<<'SCSS'
            @use "sass:meta"; @use "sass:string"; @use "sass:math"; @use "sass:math" as m; @use "sass:color" as c; $result: meta.call("m.abs", math.abs(-2)); a { type: meta.type-of($result); value: $result; }
            SCSS,
            Style::EXPANDED,
            <<<'CSS'
            a {
              type: string;
              value: m.abs(2);
            }
            CSS,
            null,
        ],
        'math-direct-expanded' => [
            /** @lang text */
            <<<'SCSS'
            @use "sass:meta"; @use "sass:string"; @use "sass:math"; @use "sass:math" as m; @use "sass:color" as c; $result: m.abs(-2); a { type: meta.type-of($result); value: $result; }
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
        'math-reference-expanded' => [
            /** @lang text */
            <<<'SCSS'
            @use "sass:meta"; @use "sass:string"; @use "sass:math"; @use "sass:math" as m; @use "sass:color" as c; $result: meta.call(meta.get-function("abs", $module:"m"), -2); a { type: meta.type-of($result); value: $result; }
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
        'math-reference-keyword-expanded' => [
            /** @lang text */
            <<<'SCSS'
            @use "sass:meta"; @use "sass:string"; @use "sass:math"; @use "sass:math" as m; @use "sass:color" as c; $result: meta.call(meta.get-function("abs", $module:"m"), $number: -2); a { type: meta.type-of($result); value: $result; }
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
        'math-explicit-css-expanded' => [
            /** @lang text */
            <<<'SCSS'
            @use "sass:meta"; @use "sass:string"; @use "sass:math"; @use "sass:math" as m; @use "sass:color" as c; $result: meta.call(meta.get-function("m.abs", $css:true), -2); a { type: meta.type-of($result); value: $result; }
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
        'math-unqualified-expanded' => [
            /** @lang text */
            <<<'SCSS'
            @use "sass:meta"; @use "sass:string"; @use "sass:math"; @use "sass:math" as m; @use "sass:color" as c; $result: meta.call("abs", -2); a { type: meta.type-of($result); value: $result; }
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
        'rgb-uppercase-expanded' => [
            /** @lang text */
            <<<'SCSS'
            @use "sass:meta"; @use "sass:string"; @use "sass:math"; @use "sass:math" as m; @use "sass:color" as c; $result: meta.call("RGB", 1, 2, 3); a { type: meta.type-of($result); value: $result; }
            SCSS,
            Style::EXPANDED,
            <<<'CSS'
            a {
              type: string;
              value: RGB(1, 2, 3);
            }
            CSS,
            null,
        ],
        'rgb-normal-expanded' => [
            /** @lang text */
            <<<'SCSS'
            @use "sass:meta"; @use "sass:string"; @use "sass:math"; @use "sass:math" as m; @use "sass:color" as c; $result: meta.call("rgb", 1, 2, 3); a { type: meta.type-of($result); value: $result; }
            SCSS,
            Style::EXPANDED,
            <<<'CSS'
            a {
              type: color;
              value: rgb(1, 2, 3);
            }
            CSS,
            null,
        ],
        'math-string-get-function-expanded' => [
            /** @lang text */
            <<<'SCSS'
            @use "sass:meta"; @use "sass:string"; @use "sass:math"; @use "sass:math" as m; @use "sass:color" as c; $result: meta.get-function("m.abs"); a { type: meta.type-of($result); value: $result; }
            SCSS,
            Style::EXPANDED,
            null,
            ModuleResolutionException::class,
        ],
        'math-string-function-exists-expanded' => [
            /** @lang text */
            <<<'SCSS'
            @use "sass:meta"; @use "sass:string"; @use "sass:math"; @use "sass:math" as m; @use "sass:color" as c; $result: meta.function-exists("m.abs"); a { type: meta.type-of($result); value: $result; }
            SCSS,
            Style::EXPANDED,
            <<<'CSS'
            a {
              type: bool;
              value: false;
            }
            CSS,
            null,
        ],
        'lexical-before-qualified-expanded' => [
            /** @lang text */
            <<<'SCSS'
            @use "sass:meta"; @use "sass:string"; @use "sass:math"; @use "sass:math" as m; @use "sass:color" as c; @function abs($value) { @return $value + 9; } $result: meta.call("m.abs", -2); a { type: meta.type-of($result); value: $result; }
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
        'imported-star-expanded' => [
            /** @lang text */
            <<<'SCSS'
            @use "sass:meta"; @use "sass:string"; @use "sass:math"; @use "sass:math" as m; @use "sass:color" as c; @use "sass:math" as *; $result: meta.call("abs", -2); a { type: meta.type-of($result); value: $result; }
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
        'math-alias-string-compressed' => [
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
        'math-canonical-string-compressed' => [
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
        'color-alias-string-compressed' => [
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
        'math-alias-unquoted-compressed' => [
            /** @lang text */
            <<<'SCSS'
            @use "sass:meta"; @use "sass:string"; @use "sass:math"; @use "sass:math" as m; @use "sass:color" as c; $result: meta.call(string.unquote("m.abs"), -2); a { type: meta.type-of($result); value: $result; }
            SCSS,
            Style::COMPRESSED,
            <<<'CSS'
            a{type:string;value:m.abs(-2)}
            CSS,
            null,
        ],
        'math-alias-no-arguments-compressed' => [
            /** @lang text */
            <<<'SCSS'
            @use "sass:meta"; @use "sass:string"; @use "sass:math"; @use "sass:math" as m; @use "sass:color" as c; $result: meta.call("m.abs"); a { type: meta.type-of($result); value: $result; }
            SCSS,
            Style::COMPRESSED,
            null,
            InvalidCssValueException::class,
        ],
        'math-alias-null-compressed' => [
            /** @lang text */
            <<<'SCSS'
            @use "sass:meta"; @use "sass:string"; @use "sass:math"; @use "sass:math" as m; @use "sass:color" as c; $result: meta.call("m.abs", null); a { type: meta.type-of($result); value: $result; }
            SCSS,
            Style::COMPRESSED,
            <<<'CSS'
            a{type:string;value:m.abs()}
            CSS,
            null,
        ],
        'math-alias-keyword-compressed' => [
            /** @lang text */
            <<<'SCSS'
            @use "sass:meta"; @use "sass:string"; @use "sass:math"; @use "sass:math" as m; @use "sass:color" as c; $result: meta.call("m.abs", $number: -2); a { type: meta.type-of($result); value: $result; }
            SCSS,
            Style::COMPRESSED,
            null,
            InvalidCssValueException::class,
        ],
        'math-alias-empty-list-compressed' => [
            /** @lang text */
            <<<'SCSS'
            @use "sass:meta"; @use "sass:string"; @use "sass:math"; @use "sass:math" as m; @use "sass:color" as c; $result: meta.call("m.abs", ()); a { type: meta.type-of($result); value: $result; }
            SCSS,
            Style::COMPRESSED,
            <<<'CSS'
            a{type:string;value:m.abs()}
            CSS,
            null,
        ],
        'math-alias-qualified-member-compressed' => [
            /** @lang text */
            <<<'SCSS'
            @use "sass:meta"; @use "sass:string"; @use "sass:math"; @use "sass:math" as m; @use "sass:color" as c; $result: meta.call("m.abs.extra", -2); a { type: meta.type-of($result); value: $result; }
            SCSS,
            Style::COMPRESSED,
            <<<'CSS'
            a{type:string;value:m.abs.extra(-2)}
            CSS,
            null,
        ],
        'math-alias-case-compressed' => [
            /** @lang text */
            <<<'SCSS'
            @use "sass:meta"; @use "sass:string"; @use "sass:math"; @use "sass:math" as m; @use "sass:color" as c; $result: meta.call("M.ABS", -2); a { type: meta.type-of($result); value: $result; }
            SCSS,
            Style::COMPRESSED,
            <<<'CSS'
            a{type:string;value:M.ABS(-2)}
            CSS,
            null,
        ],
        'math-alias-underscore-compressed' => [
            /** @lang text */
            <<<'SCSS'
            @use "sass:meta"; @use "sass:string"; @use "sass:math"; @use "sass:math" as m; @use "sass:color" as c; $result: meta.call("m.a_bs", -2); a { type: meta.type-of($result); value: $result; }
            SCSS,
            Style::COMPRESSED,
            <<<'CSS'
            a{type:string;value:m.a_bs(-2)}
            CSS,
            null,
        ],
        'math-alias-known-result-compressed' => [
            /** @lang text */
            <<<'SCSS'
            @use "sass:meta"; @use "sass:string"; @use "sass:math"; @use "sass:math" as m; @use "sass:color" as c; $result: meta.call("m.abs", math.abs(-2)); a { type: meta.type-of($result); value: $result; }
            SCSS,
            Style::COMPRESSED,
            <<<'CSS'
            a{type:string;value:m.abs(2)}
            CSS,
            null,
        ],
        'math-direct-compressed' => [
            /** @lang text */
            <<<'SCSS'
            @use "sass:meta"; @use "sass:string"; @use "sass:math"; @use "sass:math" as m; @use "sass:color" as c; $result: m.abs(-2); a { type: meta.type-of($result); value: $result; }
            SCSS,
            Style::COMPRESSED,
            <<<'CSS'
            a{type:number;value:2}
            CSS,
            null,
        ],
        'math-reference-compressed' => [
            /** @lang text */
            <<<'SCSS'
            @use "sass:meta"; @use "sass:string"; @use "sass:math"; @use "sass:math" as m; @use "sass:color" as c; $result: meta.call(meta.get-function("abs", $module:"m"), -2); a { type: meta.type-of($result); value: $result; }
            SCSS,
            Style::COMPRESSED,
            <<<'CSS'
            a{type:number;value:2}
            CSS,
            null,
        ],
        'math-reference-keyword-compressed' => [
            /** @lang text */
            <<<'SCSS'
            @use "sass:meta"; @use "sass:string"; @use "sass:math"; @use "sass:math" as m; @use "sass:color" as c; $result: meta.call(meta.get-function("abs", $module:"m"), $number: -2); a { type: meta.type-of($result); value: $result; }
            SCSS,
            Style::COMPRESSED,
            <<<'CSS'
            a{type:number;value:2}
            CSS,
            null,
        ],
        'math-explicit-css-compressed' => [
            /** @lang text */
            <<<'SCSS'
            @use "sass:meta"; @use "sass:string"; @use "sass:math"; @use "sass:math" as m; @use "sass:color" as c; $result: meta.call(meta.get-function("m.abs", $css:true), -2); a { type: meta.type-of($result); value: $result; }
            SCSS,
            Style::COMPRESSED,
            <<<'CSS'
            a{type:string;value:m.abs(-2)}
            CSS,
            null,
        ],
        'math-unqualified-compressed' => [
            /** @lang text */
            <<<'SCSS'
            @use "sass:meta"; @use "sass:string"; @use "sass:math"; @use "sass:math" as m; @use "sass:color" as c; $result: meta.call("abs", -2); a { type: meta.type-of($result); value: $result; }
            SCSS,
            Style::COMPRESSED,
            <<<'CSS'
            a{type:number;value:2}
            CSS,
            null,
        ],
        'rgb-normal-compressed' => [
            /** @lang text */
            <<<'SCSS'
            @use "sass:meta"; @use "sass:string"; @use "sass:math"; @use "sass:math" as m; @use "sass:color" as c; $result: meta.call("rgb", 1, 2, 3); a { type: meta.type-of($result); value: $result; }
            SCSS,
            Style::COMPRESSED,
            <<<'CSS'
            a{type:color;value:#010203}
            CSS,
            null,
        ],
        'math-string-get-function-compressed' => [
            /** @lang text */
            <<<'SCSS'
            @use "sass:meta"; @use "sass:string"; @use "sass:math"; @use "sass:math" as m; @use "sass:color" as c; $result: meta.get-function("m.abs"); a { type: meta.type-of($result); value: $result; }
            SCSS,
            Style::COMPRESSED,
            null,
            ModuleResolutionException::class,
        ],
        'math-string-function-exists-compressed' => [
            /** @lang text */
            <<<'SCSS'
            @use "sass:meta"; @use "sass:string"; @use "sass:math"; @use "sass:math" as m; @use "sass:color" as c; $result: meta.function-exists("m.abs"); a { type: meta.type-of($result); value: $result; }
            SCSS,
            Style::COMPRESSED,
            <<<'CSS'
            a{type:bool;value:false}
            CSS,
            null,
        ],
        'lexical-before-qualified-compressed' => [
            /** @lang text */
            <<<'SCSS'
            @use "sass:meta"; @use "sass:string"; @use "sass:math"; @use "sass:math" as m; @use "sass:color" as c; @function abs($value) { @return $value + 9; } $result: meta.call("m.abs", -2); a { type: meta.type-of($result); value: $result; }
            SCSS,
            Style::COMPRESSED,
            <<<'CSS'
            a{type:string;value:m.abs(-2)}
            CSS,
            null,
        ],
        'imported-star-compressed' => [
            /** @lang text */
            <<<'SCSS'
            @use "sass:meta"; @use "sass:string"; @use "sass:math"; @use "sass:math" as m; @use "sass:color" as c; @use "sass:math" as *; $result: meta.call("abs", -2); a { type: meta.type-of($result); value: $result; }
            SCSS,
            Style::COMPRESSED,
            <<<'CSS'
            a{type:number;value:2}
            CSS,
            null,
        ],
        'math-uppercase-expanded' => [
            /** @lang text */
            <<<'SCSS'
            @use "sass:meta"; @use "sass:string"; @use "sass:math"; @use "sass:math" as m; @use "sass:color" as c; $result: meta.call("ABS", -2); a { type: meta.type-of($result); value: $result; }
            SCSS,
            Style::EXPANDED,
            <<<'CSS'
            a {
              type: string;
              value: ABS(-2);
            }
            CSS,
            null,
        ],
        'math-uppercase-compressed' => [
            /** @lang text */
            <<<'SCSS'
            @use "sass:meta"; @use "sass:string"; @use "sass:math"; @use "sass:math" as m; @use "sass:color" as c; $result: meta.call("ABS", -2); a { type: meta.type-of($result); value: $result; }
            SCSS,
            Style::COMPRESSED,
            <<<'CSS'
            a{type:string;value:ABS(-2)}
            CSS,
            null,
        ],
    ]);
});
