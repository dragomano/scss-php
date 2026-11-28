<?php

declare(strict_types=1);

use axy\sourcemap\SourceMap;
use Bugo\SCSS\Compiler;
use Bugo\SCSS\CompilerOptions;
use Bugo\SCSS\Exceptions\DeferToCssFunctionException;
use Bugo\SCSS\Exceptions\InvalidCssValueException;
use Bugo\SCSS\Style;

use function file_get_contents;
use function is_file;
use function json_decode;
use function sys_get_temp_dir;
use function uniqid;
use function unlink;

describe('Ready CSS invocation fallback', function () {
    it('maps computed CSS strings to their declarations', function (Style $style) {
        /** @lang text */
        $source = <<<'SCSS'
        @use "sass:meta";
        $result: meta.call("custom", 1);
        a {
          type: meta.type-of($result);
          value: $result;
        }
        SCSS;

        $mapFile = sys_get_temp_dir() . '/scss-css-fallback-' . uniqid('', true) . '.map';

        try {
            (new Compiler(new CompilerOptions(
                style: $style,
                sourceMapFile: $mapFile,
            )))->compileString($source);
            $map = new SourceMap(json_decode((string) file_get_contents($mapFile), true));
            $origins = [];

            foreach ($map->find() as $position) {
                $origins[] = [$position->source->line, $position->source->column];
            }

            expect($origins)->toBe([[2, 0], [3, 2], [4, 2]]);
        } finally {
            if (is_file($mapFile)) {
                unlink($mapFile);
            }
        }
    })->with([Style::EXPANDED, Style::COMPRESSED]);

    it(
        'returns CSS text after resolving the callable',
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
        'unknown-zero-expanded' => [
            /** @lang text */
            <<<'SCSS'
            @use "sass:meta"; @use "sass:string"; @use "sass:math"; $result: meta.call("unknown"); a { type: meta.type-of($result); value: $result; }
            SCSS,
            Style::EXPANDED,
            null,
            InvalidCssValueException::class,
        ],
        'unknown-null-expanded' => [
            /** @lang text */
            <<<'SCSS'
            @use "sass:meta"; @use "sass:string"; @use "sass:math"; $result: meta.call("unknown", null); a { type: meta.type-of($result); value: $result; }
            SCSS,
            Style::EXPANDED,
            <<<'CSS'
            a {
              type: string;
              value: unknown();
            }
            CSS,
            null,
        ],
        'unknown-empty-value-expanded' => [
            /** @lang text */
            <<<'SCSS'
            @use "sass:meta"; @use "sass:string"; @use "sass:math"; $result: meta.call("unknown", ()); a { type: meta.type-of($result); value: $result; }
            SCSS,
            Style::EXPANDED,
            <<<'CSS'
            a {
              type: string;
              value: unknown();
            }
            CSS,
            null,
        ],
        'unknown-empty-spread-expanded' => [
            /** @lang text */
            <<<'SCSS'
            @use "sass:meta"; @use "sass:string"; @use "sass:math"; $result: meta.call("unknown", ()...); a { type: meta.type-of($result); value: $result; }
            SCSS,
            Style::EXPANDED,
            null,
            InvalidCssValueException::class,
        ],
        'unknown-mixed-null-expanded' => [
            /** @lang text */
            <<<'SCSS'
            @use "sass:meta"; @use "sass:string"; @use "sass:math"; $result: meta.call("unknown", null, false, ()); a { type: meta.type-of($result); value: $result; }
            SCSS,
            Style::EXPANDED,
            <<<'CSS'
            a {
              type: string;
              value: unknown(false);
            }
            CSS,
            null,
        ],
        'unknown-quoted-empty-expanded' => [
            /** @lang text */
            <<<'SCSS'
            @use "sass:meta"; @use "sass:string"; @use "sass:math"; $result: meta.call("unknown", ""); a { type: meta.type-of($result); value: $result; }
            SCSS,
            Style::EXPANDED,
            <<<'CSS'
            a {
              type: string;
              value: unknown("");
            }
            CSS,
            null,
        ],
        'unknown-literal-null-list-expanded' => [
            /** @lang text */
            <<<'SCSS'
            @use "sass:meta"; @use "sass:string"; @use "sass:math"; $result: meta.call("unknown", (string.unquote("null"), false)); a { type: meta.type-of($result); value: $result; }
            SCSS,
            Style::EXPANDED,
            <<<'CSS'
            a {
              type: string;
              value: unknown(null, false);
            }
            CSS,
            null,
        ],
        'unknown-map-expanded' => [
            /** @lang text */
            <<<'SCSS'
            @use "sass:meta"; @use "sass:string"; @use "sass:math"; $result: meta.call("unknown", (a: 1)); a { type: meta.type-of($result); value: $result; }
            SCSS,
            Style::EXPANDED,
            null,
            InvalidCssValueException::class,
        ],
        'unknown-keyword-expanded' => [
            /** @lang text */
            <<<'SCSS'
            @use "sass:meta"; @use "sass:string"; @use "sass:math"; $result: meta.call("unknown", $value: false); a { type: meta.type-of($result); value: $result; }
            SCSS,
            Style::EXPANDED,
            null,
            InvalidCssValueException::class,
        ],
        'unknown-uppercase-expanded' => [
            /** @lang text */
            <<<'SCSS'
            @use "sass:meta"; @use "sass:string"; @use "sass:math"; $result: meta.call("OPAQUE_name", 1px); a { type: meta.type-of($result); value: $result; }
            SCSS,
            Style::EXPANDED,
            <<<'CSS'
            a {
              type: string;
              value: OPAQUE_name(1px);
            }
            CSS,
            null,
        ],
        'unknown-calc-name-expanded' => [
            /** @lang text */
            <<<'SCSS'
            @use "sass:meta"; @use "sass:string"; @use "sass:math"; $result: meta.call("opaque", calc(1px + 2%)); a { type: meta.type-of($result); value: $result; }
            SCSS,
            Style::EXPANDED,
            <<<'CSS'
            a {
              type: string;
              value: opaque(calc(1px + 2%));
            }
            CSS,
            null,
        ],
        'unknown-url-name-expanded' => [
            /** @lang text */
            <<<'SCSS'
            @use "sass:meta"; @use "sass:string"; @use "sass:math"; $result: meta.call("url", "a b"); a { type: meta.type-of($result); value: $result; }
            SCSS,
            Style::EXPANDED,
            <<<'CSS'
            a {
              type: string;
              value: url("a b");
            }
            CSS,
            null,
        ],
        'rgb-symbolic-string-expanded' => [
            /** @lang text */
            <<<'SCSS'
            @use "sass:meta"; @use "sass:string"; @use "sass:math"; $result: meta.call("rgb", string.unquote("var(--channels)")); a { type: meta.type-of($result); value: $result; }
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
        'rgb-symbolic-reference-expanded' => [
            /** @lang text */
            <<<'SCSS'
            @use "sass:meta"; @use "sass:string"; @use "sass:math"; $result: meta.call(meta.get-function("rgb"), string.unquote("var(--channels)")); a { type: meta.type-of($result); value: $result; }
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
        'rgb-uppercase-expanded' => [
            /** @lang text */
            <<<'SCSS'
            @use "sass:meta"; @use "sass:string"; @use "sass:math"; $result: meta.call("RGB", string.unquote("var(--channels)")); a { type: meta.type-of($result); value: $result; }
            SCSS,
            Style::EXPANDED,
            <<<'CSS'
            a {
              type: string;
              value: RGB(var(--channels));
            }
            CSS,
            null,
        ],
        'rgb-numeric-expanded' => [
            /** @lang text */
            <<<'SCSS'
            @use "sass:meta"; @use "sass:string"; @use "sass:math"; $result: meta.call("rgb", 255, 0, 0); a { type: meta.type-of($result); value: $result; }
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
        'min-numeric-expanded' => [
            /** @lang text */
            <<<'SCSS'
            @use "sass:meta"; @use "sass:string"; @use "sass:math"; $result: meta.call("min", 1px, 2px); a { type: meta.type-of($result); value: $result; }
            SCSS,
            Style::EXPANDED,
            <<<'CSS'
            a {
              type: number;
              value: 1px;
            }
            CSS,
            null,
        ],
        'math-min-incompatible-expanded' => [
            /** @lang text */
            <<<'SCSS'
            @use "sass:meta"; @use "sass:string"; @use "sass:math"; $result: meta.call(meta.get-function("min", $module: "math"), 1px, 2em); a { type: meta.type-of($result); value: $result; }
            SCSS,
            Style::EXPANDED,
            null,
            DeferToCssFunctionException::class,
        ],
        'user-priority-expanded' => [
            /** @lang text */
            <<<'SCSS'
            @use "sass:meta"; @use "sass:string"; @use "sass:math"; @function opaque($value) { @return $value + 1; } $result: meta.call("opaque", 3); a { type: meta.type-of($result); value: $result; }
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
        'unknown-zero-compressed' => [
            /** @lang text */
            <<<'SCSS'
            @use "sass:meta"; @use "sass:string"; @use "sass:math"; $result: meta.call("unknown"); a { type: meta.type-of($result); value: $result; }
            SCSS,
            Style::COMPRESSED,
            null,
            InvalidCssValueException::class,
        ],
        'unknown-null-compressed' => [
            /** @lang text */
            <<<'SCSS'
            @use "sass:meta"; @use "sass:string"; @use "sass:math"; $result: meta.call("unknown", null); a { type: meta.type-of($result); value: $result; }
            SCSS,
            Style::COMPRESSED,
            <<<'CSS'
            a{type:string;value:unknown()}
            CSS,
            null,
        ],
        'unknown-empty-value-compressed' => [
            /** @lang text */
            <<<'SCSS'
            @use "sass:meta"; @use "sass:string"; @use "sass:math"; $result: meta.call("unknown", ()); a { type: meta.type-of($result); value: $result; }
            SCSS,
            Style::COMPRESSED,
            <<<'CSS'
            a{type:string;value:unknown()}
            CSS,
            null,
        ],
        'unknown-empty-spread-compressed' => [
            /** @lang text */
            <<<'SCSS'
            @use "sass:meta"; @use "sass:string"; @use "sass:math"; $result: meta.call("unknown", ()...); a { type: meta.type-of($result); value: $result; }
            SCSS,
            Style::COMPRESSED,
            null,
            InvalidCssValueException::class,
        ],
        'unknown-mixed-null-compressed' => [
            /** @lang text */
            <<<'SCSS'
            @use "sass:meta"; @use "sass:string"; @use "sass:math"; $result: meta.call("unknown", null, false, ()); a { type: meta.type-of($result); value: $result; }
            SCSS,
            Style::COMPRESSED,
            <<<'CSS'
            a{type:string;value:unknown(false)}
            CSS,
            null,
        ],
        'unknown-quoted-empty-compressed' => [
            /** @lang text */
            <<<'SCSS'
            @use "sass:meta"; @use "sass:string"; @use "sass:math"; $result: meta.call("unknown", ""); a { type: meta.type-of($result); value: $result; }
            SCSS,
            Style::COMPRESSED,
            <<<'CSS'
            a{type:string;value:unknown("")}
            CSS,
            null,
        ],
        'unknown-map-compressed' => [
            /** @lang text */
            <<<'SCSS'
            @use "sass:meta"; @use "sass:string"; @use "sass:math"; $result: meta.call("unknown", (a: 1)); a { type: meta.type-of($result); value: $result; }
            SCSS,
            Style::COMPRESSED,
            null,
            InvalidCssValueException::class,
        ],
        'unknown-keyword-compressed' => [
            /** @lang text */
            <<<'SCSS'
            @use "sass:meta"; @use "sass:string"; @use "sass:math"; $result: meta.call("unknown", $value: false); a { type: meta.type-of($result); value: $result; }
            SCSS,
            Style::COMPRESSED,
            null,
            InvalidCssValueException::class,
        ],
        'unknown-uppercase-compressed' => [
            /** @lang text */
            <<<'SCSS'
            @use "sass:meta"; @use "sass:string"; @use "sass:math"; $result: meta.call("OPAQUE_name", 1px); a { type: meta.type-of($result); value: $result; }
            SCSS,
            Style::COMPRESSED,
            <<<'CSS'
            a{type:string;value:OPAQUE_name(1px)}
            CSS,
            null,
        ],
        'unknown-calc-name-compressed' => [
            /** @lang text */
            <<<'SCSS'
            @use "sass:meta"; @use "sass:string"; @use "sass:math"; $result: meta.call("opaque", calc(1px + 2%)); a { type: meta.type-of($result); value: $result; }
            SCSS,
            Style::COMPRESSED,
            <<<'CSS'
            a{type:string;value:opaque(calc(1px + 2%))}
            CSS,
            null,
        ],
        'unknown-url-name-compressed' => [
            /** @lang text */
            <<<'SCSS'
            @use "sass:meta"; @use "sass:string"; @use "sass:math"; $result: meta.call("url", "a b"); a { type: meta.type-of($result); value: $result; }
            SCSS,
            Style::COMPRESSED,
            <<<'CSS'
            a{type:string;value:url("a b")}
            CSS,
            null,
        ],
        'rgb-symbolic-string-compressed' => [
            /** @lang text */
            <<<'SCSS'
            @use "sass:meta"; @use "sass:string"; @use "sass:math"; $result: meta.call("rgb", string.unquote("var(--channels)")); a { type: meta.type-of($result); value: $result; }
            SCSS,
            Style::COMPRESSED,
            <<<'CSS'
            a{type:string;value:rgb(var(--channels))}
            CSS,
            null,
        ],
        'rgb-symbolic-reference-compressed' => [
            /** @lang text */
            <<<'SCSS'
            @use "sass:meta"; @use "sass:string"; @use "sass:math"; $result: meta.call(meta.get-function("rgb"), string.unquote("var(--channels)")); a { type: meta.type-of($result); value: $result; }
            SCSS,
            Style::COMPRESSED,
            <<<'CSS'
            a{type:string;value:rgb(var(--channels))}
            CSS,
            null,
        ],
        'rgb-uppercase-compressed' => [
            /** @lang text */
            <<<'SCSS'
            @use "sass:meta"; @use "sass:string"; @use "sass:math"; $result: meta.call("RGB", string.unquote("var(--channels)")); a { type: meta.type-of($result); value: $result; }
            SCSS,
            Style::COMPRESSED,
            <<<'CSS'
            a{type:string;value:RGB(var(--channels))}
            CSS,
            null,
        ],
        'min-numeric-compressed' => [
            /** @lang text */
            <<<'SCSS'
            @use "sass:meta"; @use "sass:string"; @use "sass:math"; $result: meta.call("min", 1px, 2px); a { type: meta.type-of($result); value: $result; }
            SCSS,
            Style::COMPRESSED,
            <<<'CSS'
            a{type:number;value:1px}
            CSS,
            null,
        ],
        'math-min-incompatible-compressed' => [
            /** @lang text */
            <<<'SCSS'
            @use "sass:meta"; @use "sass:string"; @use "sass:math"; $result: meta.call(meta.get-function("min", $module: "math"), 1px, 2em); a { type: meta.type-of($result); value: $result; }
            SCSS,
            Style::COMPRESSED,
            null,
            DeferToCssFunctionException::class,
        ],
        'user-priority-compressed' => [
            /** @lang text */
            <<<'SCSS'
            @use "sass:meta"; @use "sass:string"; @use "sass:math"; @function opaque($value) { @return $value + 1; } $result: meta.call("opaque", 3); a { type: meta.type-of($result); value: $result; }
            SCSS,
            Style::COMPRESSED,
            <<<'CSS'
            a{type:number;value:4}
            CSS,
            null,
        ],
        'unknown-qualified-expanded' => [
            /** @lang text */
            <<<'SCSS'
            @use "sass:meta"; @use "sass:string"; @use "sass:math"; $result: meta.call("theme.opaque", 1px); a { type: meta.type-of($result); value: $result; }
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
        'unknown-qualified-compressed' => [
            /** @lang text */
            <<<'SCSS'
            @use "sass:meta"; @use "sass:string"; @use "sass:math"; $result: meta.call("theme.opaque", 1px); a { type: meta.type-of($result); value: $result; }
            SCSS,
            Style::COMPRESSED,
            <<<'CSS'
            a{type:string;value:theme.opaque(1px)}
            CSS,
            null,
        ],
    ]);
});
