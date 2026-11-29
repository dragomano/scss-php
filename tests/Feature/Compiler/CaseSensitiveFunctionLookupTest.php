<?php

declare(strict_types=1);

use Bugo\SCSS\Compiler;
use Bugo\SCSS\CompilerOptions;
use Bugo\SCSS\Exceptions\InvalidCssValueException;
use Bugo\SCSS\Exceptions\ModuleResolutionException;
use Bugo\SCSS\Style;

describe('Case-sensitive function reference lookup', function () {
    it(
        'keeps global string names case-sensitive and preserves bound results',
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
        'abs-lower-expanded' => [
            /** @lang text */
            <<<'SCSS'
            @use "sass:meta"; @use "sass:string"; @use "sass:math"; $result: meta.call("abs", -2); a { type: meta.type-of($result); value: $result; }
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
        'abs-upper-expanded' => [
            /** @lang text */
            <<<'SCSS'
            @use "sass:meta"; @use "sass:string"; @use "sass:math"; $result: meta.call("ABS", -2); a { type: meta.type-of($result); value: $result; }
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
        'abs-mixed-expanded' => [
            /** @lang text */
            <<<'SCSS'
            @use "sass:meta"; @use "sass:string"; @use "sass:math"; $result: meta.call("Abs", -2); a { type: meta.type-of($result); value: $result; }
            SCSS,
            Style::EXPANDED,
            <<<'CSS'
            a {
              type: string;
              value: Abs(-2);
            }
            CSS,
            null,
        ],
        'abs-unquoted-expanded' => [
            /** @lang text */
            <<<'SCSS'
            @use "sass:meta"; @use "sass:string"; @use "sass:math"; $result: meta.call(string.unquote("ABS"), -2); a { type: meta.type-of($result); value: $result; }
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
        'abs-null-expanded' => [
            /** @lang text */
            <<<'SCSS'
            @use "sass:meta"; @use "sass:string"; @use "sass:math"; $result: meta.call("ABS", null); a { type: meta.type-of($result); value: $result; }
            SCSS,
            Style::EXPANDED,
            <<<'CSS'
            a {
              type: string;
              value: ABS();
            }
            CSS,
            null,
        ],
        'abs-empty-expanded' => [
            /** @lang text */
            <<<'SCSS'
            @use "sass:meta"; @use "sass:string"; @use "sass:math"; $result: meta.call("ABS", ()); a { type: meta.type-of($result); value: $result; }
            SCSS,
            Style::EXPANDED,
            <<<'CSS'
            a {
              type: string;
              value: ABS();
            }
            CSS,
            null,
        ],
        'abs-no-arguments-expanded' => [
            /** @lang text */
            <<<'SCSS'
            @use "sass:meta"; @use "sass:string"; @use "sass:math"; $result: meta.call("ABS"); a { type: meta.type-of($result); value: $result; }
            SCSS,
            Style::EXPANDED,
            null,
            InvalidCssValueException::class,
        ],
        'abs-keyword-expanded' => [
            /** @lang text */
            <<<'SCSS'
            @use "sass:meta"; @use "sass:string"; @use "sass:math"; $result: meta.call("ABS", $number: -2); a { type: meta.type-of($result); value: $result; }
            SCSS,
            Style::EXPANDED,
            null,
            InvalidCssValueException::class,
        ],
        'abs-spread-expanded' => [
            /** @lang text */
            <<<'SCSS'
            @use "sass:meta"; @use "sass:string"; @use "sass:math"; $result: meta.call("ABS", (-2, 3)...); a { type: meta.type-of($result); value: $result; }
            SCSS,
            Style::EXPANDED,
            <<<'CSS'
            a {
              type: string;
              value: ABS(-2, 3);
            }
            CSS,
            null,
        ],
        'abs-multiple-expanded' => [
            /** @lang text */
            <<<'SCSS'
            @use "sass:meta"; @use "sass:string"; @use "sass:math"; $result: meta.call("ABS", -2, 3); a { type: meta.type-of($result); value: $result; }
            SCSS,
            Style::EXPANDED,
            <<<'CSS'
            a {
              type: string;
              value: ABS(-2, 3);
            }
            CSS,
            null,
        ],
        'round-upper-expanded' => [
            /** @lang text */
            <<<'SCSS'
            @use "sass:meta"; @use "sass:string"; @use "sass:math"; $result: meta.call("ROUND", 1.3); a { type: meta.type-of($result); value: $result; }
            SCSS,
            Style::EXPANDED,
            <<<'CSS'
            a {
              type: string;
              value: ROUND(1.3);
            }
            CSS,
            null,
        ],
        'string-upper-expanded' => [
            /** @lang text */
            <<<'SCSS'
            @use "sass:meta"; @use "sass:string"; @use "sass:math"; $result: meta.call("STR_LENGTH", "value"); a { type: meta.type-of($result); value: $result; }
            SCSS,
            Style::EXPANDED,
            <<<'CSS'
            a {
              type: string;
              value: STR_LENGTH("value");
            }
            CSS,
            null,
        ],
        'string-underscore-expanded' => [
            /** @lang text */
            <<<'SCSS'
            @use "sass:meta"; @use "sass:string"; @use "sass:math"; $result: meta.call("str_length", "value"); a { type: meta.type-of($result); value: $result; }
            SCSS,
            Style::EXPANDED,
            <<<'CSS'
            a {
              type: number;
              value: 5;
            }
            CSS,
            null,
        ],
        'string-hyphen-expanded' => [
            /** @lang text */
            <<<'SCSS'
            @use "sass:meta"; @use "sass:string"; @use "sass:math"; $result: meta.call("str-length", "value"); a { type: meta.type-of($result); value: $result; }
            SCSS,
            Style::EXPANDED,
            <<<'CSS'
            a {
              type: number;
              value: 5;
            }
            CSS,
            null,
        ],
        'map-upper-expanded' => [
            /** @lang text */
            <<<'SCSS'
            @use "sass:meta"; @use "sass:string"; @use "sass:math"; $result: meta.call("MAP_GET", (a: 1), a); a { type: meta.type-of($result); value: $result; }
            SCSS,
            Style::EXPANDED,
            null,
            InvalidCssValueException::class,
        ],
        'list-upper-expanded' => [
            /** @lang text */
            <<<'SCSS'
            @use "sass:meta"; @use "sass:string"; @use "sass:math"; $result: meta.call("LENGTH", (1, 2)); a { type: meta.type-of($result); value: $result; }
            SCSS,
            Style::EXPANDED,
            <<<'CSS'
            a {
              type: string;
              value: LENGTH(1, 2);
            }
            CSS,
            null,
        ],
        'rgb-upper-expanded' => [
            /** @lang text */
            <<<'SCSS'
            @use "sass:meta"; @use "sass:string"; @use "sass:math"; $result: meta.call("RGB", 1, 2, 3); a { type: meta.type-of($result); value: $result; }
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
        'rgb-lower-expanded' => [
            /** @lang text */
            <<<'SCSS'
            @use "sass:meta"; @use "sass:string"; @use "sass:math"; $result: meta.call("rgb", 1, 2, 3); a { type: meta.type-of($result); value: $result; }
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
        'saved-lower-expanded' => [
            /** @lang text */
            <<<'SCSS'
            @use "sass:meta"; @use "sass:string"; @use "sass:math"; $result: meta.call(meta.get-function("abs"), -2); a { type: meta.type-of($result); value: $result; }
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
        'saved-upper-expanded' => [
            /** @lang text */
            <<<'SCSS'
            @use "sass:meta"; @use "sass:string"; @use "sass:math"; $result: meta.call(meta.get-function("ABS"), -2); a { type: meta.type-of($result); value: $result; }
            SCSS,
            Style::EXPANDED,
            null,
            ModuleResolutionException::class,
        ],
        'explicit-css-expanded' => [
            /** @lang text */
            <<<'SCSS'
            @use "sass:meta"; @use "sass:string"; @use "sass:math"; $result: meta.call(meta.get-function("ABS", $css: true), -2); a { type: meta.type-of($result); value: $result; }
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
        'module-reference-expanded' => [
            /** @lang text */
            <<<'SCSS'
            @use "sass:meta"; @use "sass:string"; @use "sass:math"; $result: meta.call(meta.get-function("abs", $module:"math"), -2); a { type: meta.type-of($result); value: $result; }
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
        'lexical-upper-expanded' => [
            /** @lang text */
            <<<'SCSS'
            @use "sass:meta"; @use "sass:string"; @use "sass:math"; @function ABS($value) { @return $value + 9; } $result: meta.call("ABS", -2); a { type: meta.type-of($result); value: $result; }
            SCSS,
            Style::EXPANDED,
            <<<'CSS'
            a {
              type: number;
              value: 7;
            }
            CSS,
            null,
        ],
        'lexical-lower-expanded' => [
            /** @lang text */
            <<<'SCSS'
            @use "sass:meta"; @use "sass:string"; @use "sass:math"; @function ABS($value) { @return $value + 9; } $result: meta.call("abs", -2); a { type: meta.type-of($result); value: $result; }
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
        'star-lower-expanded' => [
            /** @lang text */
            <<<'SCSS'
            @use "sass:meta"; @use "sass:string"; @use "sass:math"; @use "sass:math" as *; $result: meta.call("abs", -2); a { type: meta.type-of($result); value: $result; }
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
        'star-upper-expanded' => [
            /** @lang text */
            <<<'SCSS'
            @use "sass:meta"; @use "sass:string"; @use "sass:math"; @use "sass:math" as *; $result: meta.call("ABS", -2); a { type: meta.type-of($result); value: $result; }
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
        'direct-upper-expanded' => [
            /** @lang text */
            <<<'SCSS'
            @use "sass:meta"; @use "sass:string"; @use "sass:math"; $result: ABS(-2); a { type: meta.type-of($result); value: $result; }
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
        'direct-lower-expanded' => [
            /** @lang text */
            <<<'SCSS'
            @use "sass:meta"; @use "sass:string"; @use "sass:math"; $result: abs(-2); a { type: meta.type-of($result); value: $result; }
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
        'abs-lower-compressed' => [
            /** @lang text */
            <<<'SCSS'
            @use "sass:meta"; @use "sass:string"; @use "sass:math"; $result: meta.call("abs", -2); a { type: meta.type-of($result); value: $result; }
            SCSS,
            Style::COMPRESSED,
            <<<'CSS'
            a{type:number;value:2}
            CSS,
            null,
        ],
        'abs-upper-compressed' => [
            /** @lang text */
            <<<'SCSS'
            @use "sass:meta"; @use "sass:string"; @use "sass:math"; $result: meta.call("ABS", -2); a { type: meta.type-of($result); value: $result; }
            SCSS,
            Style::COMPRESSED,
            <<<'CSS'
            a{type:string;value:ABS(-2)}
            CSS,
            null,
        ],
        'abs-mixed-compressed' => [
            /** @lang text */
            <<<'SCSS'
            @use "sass:meta"; @use "sass:string"; @use "sass:math"; $result: meta.call("Abs", -2); a { type: meta.type-of($result); value: $result; }
            SCSS,
            Style::COMPRESSED,
            <<<'CSS'
            a{type:string;value:Abs(-2)}
            CSS,
            null,
        ],
        'abs-unquoted-compressed' => [
            /** @lang text */
            <<<'SCSS'
            @use "sass:meta"; @use "sass:string"; @use "sass:math"; $result: meta.call(string.unquote("ABS"), -2); a { type: meta.type-of($result); value: $result; }
            SCSS,
            Style::COMPRESSED,
            <<<'CSS'
            a{type:string;value:ABS(-2)}
            CSS,
            null,
        ],
        'abs-null-compressed' => [
            /** @lang text */
            <<<'SCSS'
            @use "sass:meta"; @use "sass:string"; @use "sass:math"; $result: meta.call("ABS", null); a { type: meta.type-of($result); value: $result; }
            SCSS,
            Style::COMPRESSED,
            <<<'CSS'
            a{type:string;value:ABS()}
            CSS,
            null,
        ],
        'abs-empty-compressed' => [
            /** @lang text */
            <<<'SCSS'
            @use "sass:meta"; @use "sass:string"; @use "sass:math"; $result: meta.call("ABS", ()); a { type: meta.type-of($result); value: $result; }
            SCSS,
            Style::COMPRESSED,
            <<<'CSS'
            a{type:string;value:ABS()}
            CSS,
            null,
        ],
        'abs-no-arguments-compressed' => [
            /** @lang text */
            <<<'SCSS'
            @use "sass:meta"; @use "sass:string"; @use "sass:math"; $result: meta.call("ABS"); a { type: meta.type-of($result); value: $result; }
            SCSS,
            Style::COMPRESSED,
            null,
            InvalidCssValueException::class,
        ],
        'abs-keyword-compressed' => [
            /** @lang text */
            <<<'SCSS'
            @use "sass:meta"; @use "sass:string"; @use "sass:math"; $result: meta.call("ABS", $number: -2); a { type: meta.type-of($result); value: $result; }
            SCSS,
            Style::COMPRESSED,
            null,
            InvalidCssValueException::class,
        ],
        'round-upper-compressed' => [
            /** @lang text */
            <<<'SCSS'
            @use "sass:meta"; @use "sass:string"; @use "sass:math"; $result: meta.call("ROUND", 1.3); a { type: meta.type-of($result); value: $result; }
            SCSS,
            Style::COMPRESSED,
            <<<'CSS'
            a{type:string;value:ROUND(1.3)}
            CSS,
            null,
        ],
        'string-upper-compressed' => [
            /** @lang text */
            <<<'SCSS'
            @use "sass:meta"; @use "sass:string"; @use "sass:math"; $result: meta.call("STR_LENGTH", "value"); a { type: meta.type-of($result); value: $result; }
            SCSS,
            Style::COMPRESSED,
            <<<'CSS'
            a{type:string;value:STR_LENGTH("value")}
            CSS,
            null,
        ],
        'string-underscore-compressed' => [
            /** @lang text */
            <<<'SCSS'
            @use "sass:meta"; @use "sass:string"; @use "sass:math"; $result: meta.call("str_length", "value"); a { type: meta.type-of($result); value: $result; }
            SCSS,
            Style::COMPRESSED,
            <<<'CSS'
            a{type:number;value:5}
            CSS,
            null,
        ],
        'string-hyphen-compressed' => [
            /** @lang text */
            <<<'SCSS'
            @use "sass:meta"; @use "sass:string"; @use "sass:math"; $result: meta.call("str-length", "value"); a { type: meta.type-of($result); value: $result; }
            SCSS,
            Style::COMPRESSED,
            <<<'CSS'
            a{type:number;value:5}
            CSS,
            null,
        ],
        'map-upper-compressed' => [
            /** @lang text */
            <<<'SCSS'
            @use "sass:meta"; @use "sass:string"; @use "sass:math"; $result: meta.call("MAP_GET", (a: 1), a); a { type: meta.type-of($result); value: $result; }
            SCSS,
            Style::COMPRESSED,
            null,
            InvalidCssValueException::class,
        ],
        'rgb-lower-compressed' => [
            /** @lang text */
            <<<'SCSS'
            @use "sass:meta"; @use "sass:string"; @use "sass:math"; $result: meta.call("rgb", 1, 2, 3); a { type: meta.type-of($result); value: $result; }
            SCSS,
            Style::COMPRESSED,
            <<<'CSS'
            a{type:color;value:#010203}
            CSS,
            null,
        ],
        'saved-lower-compressed' => [
            /** @lang text */
            <<<'SCSS'
            @use "sass:meta"; @use "sass:string"; @use "sass:math"; $result: meta.call(meta.get-function("abs"), -2); a { type: meta.type-of($result); value: $result; }
            SCSS,
            Style::COMPRESSED,
            <<<'CSS'
            a{type:number;value:2}
            CSS,
            null,
        ],
        'saved-upper-compressed' => [
            /** @lang text */
            <<<'SCSS'
            @use "sass:meta"; @use "sass:string"; @use "sass:math"; $result: meta.call(meta.get-function("ABS"), -2); a { type: meta.type-of($result); value: $result; }
            SCSS,
            Style::COMPRESSED,
            null,
            ModuleResolutionException::class,
        ],
        'explicit-css-compressed' => [
            /** @lang text */
            <<<'SCSS'
            @use "sass:meta"; @use "sass:string"; @use "sass:math"; $result: meta.call(meta.get-function("ABS", $css: true), -2); a { type: meta.type-of($result); value: $result; }
            SCSS,
            Style::COMPRESSED,
            <<<'CSS'
            a{type:string;value:ABS(-2)}
            CSS,
            null,
        ],
        'module-reference-compressed' => [
            /** @lang text */
            <<<'SCSS'
            @use "sass:meta"; @use "sass:string"; @use "sass:math"; $result: meta.call(meta.get-function("abs", $module:"math"), -2); a { type: meta.type-of($result); value: $result; }
            SCSS,
            Style::COMPRESSED,
            <<<'CSS'
            a{type:number;value:2}
            CSS,
            null,
        ],
        'lexical-upper-compressed' => [
            /** @lang text */
            <<<'SCSS'
            @use "sass:meta"; @use "sass:string"; @use "sass:math"; @function ABS($value) { @return $value + 9; } $result: meta.call("ABS", -2); a { type: meta.type-of($result); value: $result; }
            SCSS,
            Style::COMPRESSED,
            <<<'CSS'
            a{type:number;value:7}
            CSS,
            null,
        ],
        'lexical-lower-compressed' => [
            /** @lang text */
            <<<'SCSS'
            @use "sass:meta"; @use "sass:string"; @use "sass:math"; @function ABS($value) { @return $value + 9; } $result: meta.call("abs", -2); a { type: meta.type-of($result); value: $result; }
            SCSS,
            Style::COMPRESSED,
            <<<'CSS'
            a{type:number;value:2}
            CSS,
            null,
        ],
        'star-lower-compressed' => [
            /** @lang text */
            <<<'SCSS'
            @use "sass:meta"; @use "sass:string"; @use "sass:math"; @use "sass:math" as *; $result: meta.call("abs", -2); a { type: meta.type-of($result); value: $result; }
            SCSS,
            Style::COMPRESSED,
            <<<'CSS'
            a{type:number;value:2}
            CSS,
            null,
        ],
        'star-upper-compressed' => [
            /** @lang text */
            <<<'SCSS'
            @use "sass:meta"; @use "sass:string"; @use "sass:math"; @use "sass:math" as *; $result: meta.call("ABS", -2); a { type: meta.type-of($result); value: $result; }
            SCSS,
            Style::COMPRESSED,
            <<<'CSS'
            a{type:string;value:ABS(-2)}
            CSS,
            null,
        ],
        'direct-upper-compressed' => [
            /** @lang text */
            <<<'SCSS'
            @use "sass:meta"; @use "sass:string"; @use "sass:math"; $result: ABS(-2); a { type: meta.type-of($result); value: $result; }
            SCSS,
            Style::COMPRESSED,
            <<<'CSS'
            a{type:number;value:2}
            CSS,
            null,
        ],
        'direct-lower-compressed' => [
            /** @lang text */
            <<<'SCSS'
            @use "sass:meta"; @use "sass:string"; @use "sass:math"; $result: abs(-2); a { type: meta.type-of($result); value: $result; }
            SCSS,
            Style::COMPRESSED,
            <<<'CSS'
            a{type:number;value:2}
            CSS,
            null,
        ],
    ]);
});
