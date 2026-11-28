<?php

declare(strict_types=1);

use Bugo\SCSS\Compiler;
use Bugo\SCSS\CompilerOptions;
use Bugo\SCSS\Exceptions\InvalidCssValueException;
use Bugo\SCSS\Style;

describe('CSS reference invocation', function () {
    it(
        'preserves literal CSS invocation semantics through meta call',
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
        'literal-name-expanded' => [
            /** @lang text */
            <<<'SCSS'
            @use "sass:meta"; @use "sass:string"; a { v: meta.call(meta.get-function("custom", $css: true), 1px, "text"); }
            SCSS,
            Style::EXPANDED,
            /** @lang text */
            <<<'CSS'
            a {
              v: custom(1px, "text");
            }
            CSS,
        ],
        'shadowed-user-expanded' => [
            /** @lang text */
            <<<'SCSS'
            @use "sass:meta"; @use "sass:string"; @function custom($x) { @error "must not run"; } a { v: meta.call(meta.get-function("custom", $css: true), 3); }
            SCSS,
            Style::EXPANDED,
            /** @lang text */
            <<<'CSS'
            a {
              v: custom(3);
            }
            CSS,
        ],
        'shadowed-builtin-expanded' => [
            /** @lang text */
            <<<'SCSS'
            @use "sass:meta"; @use "sass:string"; a { v: meta.call(meta.get-function("abs", $css: true), -3); }
            SCSS,
            Style::EXPANDED,
            /** @lang text */
            <<<'CSS'
            a {
              v: abs(-3);
            }
            CSS,
        ],
        'literal-qualified-name-expanded' => [
            /** @lang text */
            <<<'SCSS'
            @use "sass:meta"; @use "sass:string"; a { v: meta.call(meta.get-function("theme.opaque", $css: true), 3); }
            SCSS,
            Style::EXPANDED,
            /** @lang text */
            <<<'CSS'
            a {
              v: theme.opaque(3);
            }
            CSS,
        ],
        'calc-is-plain-css-expanded' => [
            /** @lang text */
            <<<'SCSS'
            @use "sass:meta"; @use "sass:string"; a { v: meta.call(meta.get-function("calc", $css: true), 1px, 2px); }
            SCSS,
            Style::EXPANDED,
            /** @lang text */
            <<<'CSS'
            a {
              v: calc(1px, 2px);
            }
            CSS,
        ],
        'type-of-result-expanded' => [
            /** @lang text */
            <<<'SCSS'
            @use "sass:meta"; @use "sass:string"; a { v: meta.type-of(meta.call(meta.get-function("custom", $css: true), 3)); c: meta.type-of(meta.call(meta.get-function("calc", $css: true), 3)); r: meta.type-of(meta.call(meta.get-function("rgb", $css: true), 1, 2, 3)); }
            SCSS,
            Style::EXPANDED,
            /** @lang text */
            <<<'CSS'
            a {
              v: string;
              c: string;
              r: string;
            }
            CSS,
        ],
        'quoted-literal-expanded' => [
            /** @lang text */
            <<<'SCSS'
            @use "sass:meta"; @use "sass:string"; @function text() { @return "#" + "{$must-not-run}"; } a { v: meta.call(meta.get-function("custom", $css: true), text()); }
            SCSS,
            Style::EXPANDED,
            /** @lang text */
            <<<'CSS'
            a {
              v: custom("#{$must-not-run}");
            }
            CSS,
        ],
        'ready-ampersand-expanded' => [
            /** @lang text */
            <<<'SCSS'
            @use "sass:meta"; @use "sass:string"; a { v: meta.call(meta.get-function("custom", $css: true), string.unquote("&")); }
            SCSS,
            Style::EXPANDED,
            /** @lang text */
            <<<'CSS'
            a {
              v: custom(&);
            }
            CSS,
        ],
        'side-effect-once-expanded' => [
            /** @lang text */
            <<<'SCSS'
            @use "sass:meta"; @use "sass:string"; $calls: 0; @function tick() { $calls: $calls + 1 !global; @return "#" + "{literal}"; } a { v: meta.call(meta.get-function("custom", $css: true), tick()); n: $calls; }
            SCSS,
            Style::EXPANDED,
            /** @lang text */
            <<<'CSS'
            a {
              v: custom("#{literal}");
              n: 1;
            }
            CSS,
        ],
        'nested-call-expanded' => [
            /** @lang text */
            <<<'SCSS'
            @use "sass:meta"; @use "sass:string"; a { v: meta.call(meta.get-function("custom", $css: true), meta.call(meta.get-function("inner", $css: true), 3)); }
            SCSS,
            Style::EXPANDED,
            /** @lang text */
            <<<'CSS'
            a {
              v: custom(inner(3));
            }
            CSS,
        ],
        'ready-color-expanded' => [
            /** @lang text */
            <<<'SCSS'
            @use "sass:meta"; @use "sass:string"; a { v: meta.call(meta.get-function("custom", $css: true), rgba(255, 0, 0, .5)); }
            SCSS,
            Style::EXPANDED,
            /** @lang text */
            <<<'CSS'
            a {
              v: custom(rgba(255, 0, 0, 0.5));
            }
            CSS,
        ],
        'rgb-literal-call-expanded' => [
            /** @lang text */
            <<<'SCSS'
            @use "sass:meta"; @use "sass:string"; a { v: meta.call(meta.get-function("rgb", $css: true), 255, 0, 0); }
            SCSS,
            Style::EXPANDED,
            /** @lang text */
            <<<'CSS'
            a {
              v: rgb(255, 0, 0);
            }
            CSS,
        ],
        'modern-color-name-expanded' => [
            /** @lang text */
            <<<'SCSS'
            @use "sass:meta"; @use "sass:string"; a { v: meta.call(meta.get-function("lab", $css: true), 50%, 1, 2); }
            SCSS,
            Style::EXPANDED,
            /** @lang text */
            <<<'CSS'
            a {
              v: lab(50%, 1, 2);
            }
            CSS,
        ],
        'list-grouping-expanded' => [
            /** @lang text */
            <<<'SCSS'
            @use "sass:meta"; @use "sass:string"; a { v: meta.call(meta.get-function("custom", $css: true), (1, 2), [3, 4]); }
            SCSS,
            Style::EXPANDED,
            /** @lang text */
            <<<'CSS'
            a {
              v: custom(1, 2, [3, 4]);
            }
            CSS,
        ],
        'invalid-map-expanded' => [
            /** @lang text */
            <<<'SCSS'
            @use "sass:meta"; @use "sass:string"; a { v: meta.call(meta.get-function("custom", $css: true), (a: 1)); }
            SCSS,
            Style::EXPANDED,
            null,
        ],
        'invalid-function-expanded' => [
            /** @lang text */
            <<<'SCSS'
            @use "sass:meta"; @use "sass:string"; a { v: meta.call(meta.get-function("custom", $css: true), meta.get-function("abs")); }
            SCSS,
            Style::EXPANDED,
            null,
        ],
        'invalid-mixin-expanded' => [
            /** @lang text */
            <<<'SCSS'
            @use "sass:meta"; @use "sass:string"; @mixin paint {} a { v: meta.call(meta.get-function("custom", $css: true), meta.get-mixin("paint")); }
            SCSS,
            Style::EXPANDED,
            null,
        ],
        'nested-invalid-map-expanded' => [
            /** @lang text */
            <<<'SCSS'
            @use "sass:meta"; @use "sass:string"; a { v: meta.call(meta.get-function("custom", $css: true), [(a: 1)]); }
            SCSS,
            Style::EXPANDED,
            null,
        ],
        'empty-bracketed-list-expanded' => [
            /** @lang text */
            <<<'SCSS'
            @use "sass:meta"; @use "sass:string"; a { v: meta.call(meta.get-function("custom", $css: true), []); }
            SCSS,
            Style::EXPANDED,
            /** @lang text */
            <<<'CSS'
            a {
              v: custom([]);
            }
            CSS,
        ],
        'keyword-false-expanded' => [
            /** @lang text */
            <<<'SCSS'
            @use "sass:meta"; @use "sass:string"; a { v: meta.call(meta.get-function("custom", $css: true), $value: false); }
            SCSS,
            Style::EXPANDED,
            null,
        ],
        'positional-spread-expanded' => [
            /** @lang text */
            <<<'SCSS'
            @use "sass:meta"; @use "sass:string"; a { v: meta.call(meta.get-function("custom", $css: true), (1, 2)...); }
            SCSS,
            Style::EXPANDED,
            /** @lang text */
            <<<'CSS'
            a {
              v: custom(1, 2);
            }
            CSS,
        ],
        'shadowed-user-compressed' => [
            /** @lang text */
            <<<'SCSS'
            @use "sass:meta"; @use "sass:string"; @function custom($x) { @error "must not run"; } a { v: meta.call(meta.get-function("custom", $css: true), 3); }
            SCSS,
            Style::COMPRESSED,
            /** @lang text */
            <<<'CSS'
            a{v:custom(3)}
            CSS,
        ],
        'shadowed-builtin-compressed' => [
            /** @lang text */
            <<<'SCSS'
            @use "sass:meta"; @use "sass:string"; a { v: meta.call(meta.get-function("abs", $css: true), -3); }
            SCSS,
            Style::COMPRESSED,
            /** @lang text */
            <<<'CSS'
            a{v:abs(-3)}
            CSS,
        ],
        'literal-qualified-name-compressed' => [
            /** @lang text */
            <<<'SCSS'
            @use "sass:meta"; @use "sass:string"; a { v: meta.call(meta.get-function("theme.opaque", $css: true), 3); }
            SCSS,
            Style::COMPRESSED,
            /** @lang text */
            <<<'CSS'
            a{v:theme.opaque(3)}
            CSS,
        ],
        'type-of-result-compressed' => [
            /** @lang text */
            <<<'SCSS'
            @use "sass:meta"; @use "sass:string"; a { v: meta.type-of(meta.call(meta.get-function("custom", $css: true), 3)); c: meta.type-of(meta.call(meta.get-function("calc", $css: true), 3)); r: meta.type-of(meta.call(meta.get-function("rgb", $css: true), 1, 2, 3)); }
            SCSS,
            Style::COMPRESSED,
            /** @lang text */
            <<<'CSS'
            a{v:string;c:string;r:string}
            CSS,
        ],
        'quoted-literal-compressed' => [
            /** @lang text */
            <<<'SCSS'
            @use "sass:meta"; @use "sass:string"; @function text() { @return "#" + "{$must-not-run}"; } a { v: meta.call(meta.get-function("custom", $css: true), text()); }
            SCSS,
            Style::COMPRESSED,
            /** @lang text */
            <<<'CSS'
            a{v:custom("#{$must-not-run}")}
            CSS,
        ],
        'ready-ampersand-compressed' => [
            /** @lang text */
            <<<'SCSS'
            @use "sass:meta"; @use "sass:string"; a { v: meta.call(meta.get-function("custom", $css: true), string.unquote("&")); }
            SCSS,
            Style::COMPRESSED,
            /** @lang text */
            <<<'CSS'
            a{v:custom(&)}
            CSS,
        ],
        'side-effect-once-compressed' => [
            /** @lang text */
            <<<'SCSS'
            @use "sass:meta"; @use "sass:string"; $calls: 0; @function tick() { $calls: $calls + 1 !global; @return "#" + "{literal}"; } a { v: meta.call(meta.get-function("custom", $css: true), tick()); n: $calls; }
            SCSS,
            Style::COMPRESSED,
            /** @lang text */
            <<<'CSS'
            a{v:custom("#{literal}");n:1}
            CSS,
        ],
        'nested-call-compressed' => [
            /** @lang text */
            <<<'SCSS'
            @use "sass:meta"; @use "sass:string"; a { v: meta.call(meta.get-function("custom", $css: true), meta.call(meta.get-function("inner", $css: true), 3)); }
            SCSS,
            Style::COMPRESSED,
            /** @lang text */
            <<<'CSS'
            a{v:custom(inner(3))}
            CSS,
        ],
        'invalid-map-compressed' => [
            /** @lang text */
            <<<'SCSS'
            @use "sass:meta"; @use "sass:string"; a { v: meta.call(meta.get-function("custom", $css: true), (a: 1)); }
            SCSS,
            Style::COMPRESSED,
            null,
        ],
        'invalid-function-compressed' => [
            /** @lang text */
            <<<'SCSS'
            @use "sass:meta"; @use "sass:string"; a { v: meta.call(meta.get-function("custom", $css: true), meta.get-function("abs")); }
            SCSS,
            Style::COMPRESSED,
            null,
        ],
        'invalid-mixin-compressed' => [
            /** @lang text */
            <<<'SCSS'
            @use "sass:meta"; @use "sass:string"; @mixin paint {} a { v: meta.call(meta.get-function("custom", $css: true), meta.get-mixin("paint")); }
            SCSS,
            Style::COMPRESSED,
            null,
        ],
        'nested-invalid-map-compressed' => [
            /** @lang text */
            <<<'SCSS'
            @use "sass:meta"; @use "sass:string"; a { v: meta.call(meta.get-function("custom", $css: true), [(a: 1)]); }
            SCSS,
            Style::COMPRESSED,
            null,
        ],
        'empty-bracketed-list-compressed' => [
            /** @lang text */
            <<<'SCSS'
            @use "sass:meta"; @use "sass:string"; a { v: meta.call(meta.get-function("custom", $css: true), []); }
            SCSS,
            Style::COMPRESSED,
            /** @lang text */
            <<<'CSS'
            a{v:custom([])}
            CSS,
        ],
        'keyword-false-compressed' => [
            /** @lang text */
            <<<'SCSS'
            @use "sass:meta"; @use "sass:string"; a { v: meta.call(meta.get-function("custom", $css: true), $value: false); }
            SCSS,
            Style::COMPRESSED,
            null,
        ],
        'null-boolean-expanded' => [
            /** @lang text */
            <<<'SCSS'
            @use "sass:meta"; @use "sass:string"; a { v: meta.call(meta.get-function("custom", $css: true), null, false); }
            SCSS,
            Style::EXPANDED,
            <<<'CSS'
            a {
              v: custom(false);
            }
            CSS,
        ],
        'invalid-empty-list-expanded' => [
            /** @lang text */
            <<<'SCSS'
            @use "sass:meta"; @use "sass:string"; a { v: meta.call(meta.get-function("custom", $css: true), ()); }
            SCSS,
            Style::EXPANDED,
            <<<'CSS'
            a {
              v: custom();
            }
            CSS,
        ],
        'null-boolean-compressed' => [
            /** @lang text */
            <<<'SCSS'
            @use "sass:meta"; @use "sass:string"; a { v: meta.call(meta.get-function("custom", $css: true), null, false); }
            SCSS,
            Style::COMPRESSED,
            <<<'CSS'
            a{v:custom(false)}
            CSS,
        ],
        'invalid-empty-list-compressed' => [
            /** @lang text */
            <<<'SCSS'
            @use "sass:meta"; @use "sass:string"; a { v: meta.call(meta.get-function("custom", $css: true), ()); }
            SCSS,
            Style::COMPRESSED,
            <<<'CSS'
            a{v:custom()}
            CSS,
        ],
        'named-function-head-expanded' => [
            /** @lang text */
            <<<'SCSS'
            @use "sass:meta"; @use "sass:string"; a { v: meta.call($function: meta.get-function("custom", $css: true)); }
            SCSS,
            Style::EXPANDED,
            null,
        ],
        'named-function-head-compressed' => [
            /** @lang text */
            <<<'SCSS'
            @use "sass:meta"; @use "sass:string"; a { v: meta.call($function: meta.get-function("custom", $css: true)); }
            SCSS,
            Style::COMPRESSED,
            null,
        ],
    ]);
});
