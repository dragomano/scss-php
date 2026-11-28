<?php

declare(strict_types=1);

use Bugo\SCSS\Compiler;
use Bugo\SCSS\CompilerOptions;
use Bugo\SCSS\Exceptions\DuplicateArgumentException;
use Bugo\SCSS\Exceptions\InvalidCssValueException;
use Bugo\SCSS\Exceptions\MissingArgumentException;
use Bugo\SCSS\Style;

describe('CSS reference argument validation', function () {
    it(
        'distinguishes absent arguments from omittable values',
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
        'css-positional-zero-expanded' => [
            /** @lang text */
            <<<'SCSS'
            @use "sass:meta"; @use "sass:string"; $empty: (); @function capture($args...) { @return $args; } @function opaque() { @return 7; } a { v: meta.call(meta.get-function("opaque", $css: true)); }
            SCSS,
            Style::EXPANDED,
            null,
            InvalidCssValueException::class,
        ],
        'css-named-zero-expanded' => [
            /** @lang text */
            <<<'SCSS'
            @use "sass:meta"; @use "sass:string"; $empty: (); @function capture($args...) { @return $args; } @function opaque() { @return 7; } a { v: meta.call($function: meta.get-function("opaque", $css: true)); }
            SCSS,
            Style::EXPANDED,
            null,
            InvalidCssValueException::class,
        ],
        'css-empty-spread-expanded' => [
            /** @lang text */
            <<<'SCSS'
            @use "sass:meta"; @use "sass:string"; $empty: (); @function capture($args...) { @return $args; } @function opaque() { @return 7; } a { v: meta.call(meta.get-function("opaque", $css: true), ()...); }
            SCSS,
            Style::EXPANDED,
            null,
            InvalidCssValueException::class,
        ],
        'css-empty-variable-spread-expanded' => [
            /** @lang text */
            <<<'SCSS'
            @use "sass:meta"; @use "sass:string"; $empty: (); @function capture($args...) { @return $args; } @function opaque() { @return 7; } a { v: meta.call(meta.get-function("opaque", $css: true), $empty...); }
            SCSS,
            Style::EXPANDED,
            null,
            InvalidCssValueException::class,
        ],
        'css-empty-arglist-spread-expanded' => [
            /** @lang text */
            <<<'SCSS'
            @use "sass:meta"; @use "sass:string"; $empty: (); @function capture($args...) { @return $args; } @function opaque() { @return 7; } a { v: meta.call(meta.get-function("opaque", $css: true), capture()...); }
            SCSS,
            Style::EXPANDED,
            null,
            InvalidCssValueException::class,
        ],
        'css-null-spread-expanded' => [
            /** @lang text */
            <<<'SCSS'
            @use "sass:meta"; @use "sass:string"; $empty: (); @function capture($args...) { @return $args; } @function opaque() { @return 7; } a { v: meta.call(meta.get-function("opaque", $css: true), null...); }
            SCSS,
            Style::EXPANDED,
            <<<'CSS'
            a {
              v: opaque();
            }
            CSS,
            null,
        ],
        'css-null-value-expanded' => [
            /** @lang text */
            <<<'SCSS'
            @use "sass:meta"; @use "sass:string"; $empty: (); @function capture($args...) { @return $args; } @function opaque() { @return 7; } a { v: meta.call(meta.get-function("opaque", $css: true), null); }
            SCSS,
            Style::EXPANDED,
            <<<'CSS'
            a {
              v: opaque();
            }
            CSS,
            null,
        ],
        'css-empty-value-expanded' => [
            /** @lang text */
            <<<'SCSS'
            @use "sass:meta"; @use "sass:string"; $empty: (); @function capture($args...) { @return $args; } @function opaque() { @return 7; } a { v: meta.call(meta.get-function("opaque", $css: true), ()); }
            SCSS,
            Style::EXPANDED,
            <<<'CSS'
            a {
              v: opaque();
            }
            CSS,
            null,
        ],
        'css-null-list-value-expanded' => [
            /** @lang text */
            <<<'SCSS'
            @use "sass:meta"; @use "sass:string"; $empty: (); @function capture($args...) { @return $args; } @function opaque() { @return 7; } a { v: meta.call(meta.get-function("opaque", $css: true), (null,)); }
            SCSS,
            Style::EXPANDED,
            <<<'CSS'
            a {
              v: opaque();
            }
            CSS,
            null,
        ],
        'css-bracketed-empty-value-expanded' => [
            /** @lang text */
            <<<'SCSS'
            @use "sass:meta"; @use "sass:string"; $empty: (); @function capture($args...) { @return $args; } @function opaque() { @return 7; } a { v: meta.call(meta.get-function("opaque", $css: true), []); }
            SCSS,
            Style::EXPANDED,
            <<<'CSS'
            a {
              v: opaque([]);
            }
            CSS,
            null,
        ],
        'css-false-value-expanded' => [
            /** @lang text */
            <<<'SCSS'
            @use "sass:meta"; @use "sass:string"; $empty: (); @function capture($args...) { @return $args; } @function opaque() { @return 7; } a { v: meta.call(meta.get-function("opaque", $css: true), false); }
            SCSS,
            Style::EXPANDED,
            <<<'CSS'
            a {
              v: opaque(false);
            }
            CSS,
            null,
        ],
        'css-empty-string-value-expanded' => [
            /** @lang text */
            <<<'SCSS'
            @use "sass:meta"; @use "sass:string"; $empty: (); @function capture($args...) { @return $args; } @function opaque() { @return 7; } a { v: meta.call(meta.get-function("opaque", $css: true), string.unquote("")); }
            SCSS,
            Style::EXPANDED,
            <<<'CSS'
            a {
              v: opaque();
            }
            CSS,
            null,
        ],
        'css-named-head-null-value-expanded' => [
            /** @lang text */
            <<<'SCSS'
            @use "sass:meta"; @use "sass:string"; $empty: (); @function capture($args...) { @return $args; } @function opaque() { @return 7; } a { v: meta.call(null, $function: meta.get-function("opaque", $css: true)); }
            SCSS,
            Style::EXPANDED,
            null,
            DuplicateArgumentException::class,
        ],
        'css-rgb-zero-expanded' => [
            /** @lang text */
            <<<'SCSS'
            @use "sass:meta"; @use "sass:string"; $empty: (); @function capture($args...) { @return $args; } @function opaque() { @return 7; } a { v: meta.call(meta.get-function("rgb", $css: true)); }
            SCSS,
            Style::EXPANDED,
            null,
            InvalidCssValueException::class,
        ],
        'css-calc-zero-expanded' => [
            /** @lang text */
            <<<'SCSS'
            @use "sass:meta"; @use "sass:string"; $empty: (); @function capture($args...) { @return $args; } @function opaque() { @return 7; } a { v: meta.call(meta.get-function("calc", $css: true)); }
            SCSS,
            Style::EXPANDED,
            null,
            InvalidCssValueException::class,
        ],
        'css-qualified-zero-expanded' => [
            /** @lang text */
            <<<'SCSS'
            @use "sass:meta"; @use "sass:string"; $empty: (); @function capture($args...) { @return $args; } @function opaque() { @return 7; } a { v: meta.call(meta.get-function("theme.opaque", $css: true)); }
            SCSS,
            Style::EXPANDED,
            null,
            InvalidCssValueException::class,
        ],
        'css-keyword-only-expanded' => [
            /** @lang text */
            <<<'SCSS'
            @use "sass:meta"; @use "sass:string"; $empty: (); @function capture($args...) { @return $args; } @function opaque() { @return 7; } a { v: meta.call(meta.get-function("opaque", $css: true), $value: false); }
            SCSS,
            Style::EXPANDED,
            null,
            InvalidCssValueException::class,
        ],
        'css-null-and-keyword-expanded' => [
            /** @lang text */
            <<<'SCSS'
            @use "sass:meta"; @use "sass:string"; $empty: (); @function capture($args...) { @return $args; } @function opaque() { @return 7; } a { v: meta.call(meta.get-function("opaque", $css: true), null, $value: false); }
            SCSS,
            Style::EXPANDED,
            null,
            InvalidCssValueException::class,
        ],
        'legacy-string-null-expanded' => [
            /** @lang text */
            <<<'SCSS'
            @use "sass:meta"; @use "sass:string"; $empty: (); @function capture($args...) { @return $args; } @function opaque() { @return 7; } a { v: meta.call("unknown", null); }
            SCSS,
            Style::EXPANDED,
            <<<'CSS'
            a {
              v: unknown();
            }
            CSS,
            null,
        ],
        'known-builtin-zero-expanded' => [
            /** @lang text */
            <<<'SCSS'
            @use "sass:meta"; @use "sass:string"; $empty: (); @function capture($args...) { @return $args; } @function opaque() { @return 7; } a { v: meta.call(meta.get-function("abs")); }
            SCSS,
            Style::EXPANDED,
            null,
            MissingArgumentException::class,
        ],
        'known-user-zero-expanded' => [
            /** @lang text */
            <<<'SCSS'
            @use "sass:meta"; @use "sass:string"; $empty: (); @function capture($args...) { @return $args; } @function opaque() { @return 7; } a { v: meta.call(meta.get-function("opaque")); }
            SCSS,
            Style::EXPANDED,
            <<<'CSS'
            a {
              v: 7;
            }
            CSS,
            null,
        ],
        'known-user-named-zero-expanded' => [
            /** @lang text */
            <<<'SCSS'
            @use "sass:meta"; @use "sass:string"; $empty: (); @function capture($args...) { @return $args; } @function opaque() { @return 7; } a { v: meta.call($function: meta.get-function("opaque")); }
            SCSS,
            Style::EXPANDED,
            <<<'CSS'
            a {
              v: 7;
            }
            CSS,
            null,
        ],
        'css-positional-zero-compressed' => [
            /** @lang text */
            <<<'SCSS'
            @use "sass:meta"; @use "sass:string"; $empty: (); @function capture($args...) { @return $args; } @function opaque() { @return 7; } a { v: meta.call(meta.get-function("opaque", $css: true)); }
            SCSS,
            Style::COMPRESSED,
            null,
            InvalidCssValueException::class,
        ],
        'css-named-zero-compressed' => [
            /** @lang text */
            <<<'SCSS'
            @use "sass:meta"; @use "sass:string"; $empty: (); @function capture($args...) { @return $args; } @function opaque() { @return 7; } a { v: meta.call($function: meta.get-function("opaque", $css: true)); }
            SCSS,
            Style::COMPRESSED,
            null,
            InvalidCssValueException::class,
        ],
        'css-empty-spread-compressed' => [
            /** @lang text */
            <<<'SCSS'
            @use "sass:meta"; @use "sass:string"; $empty: (); @function capture($args...) { @return $args; } @function opaque() { @return 7; } a { v: meta.call(meta.get-function("opaque", $css: true), ()...); }
            SCSS,
            Style::COMPRESSED,
            null,
            InvalidCssValueException::class,
        ],
        'css-empty-variable-spread-compressed' => [
            /** @lang text */
            <<<'SCSS'
            @use "sass:meta"; @use "sass:string"; $empty: (); @function capture($args...) { @return $args; } @function opaque() { @return 7; } a { v: meta.call(meta.get-function("opaque", $css: true), $empty...); }
            SCSS,
            Style::COMPRESSED,
            null,
            InvalidCssValueException::class,
        ],
        'css-empty-arglist-spread-compressed' => [
            /** @lang text */
            <<<'SCSS'
            @use "sass:meta"; @use "sass:string"; $empty: (); @function capture($args...) { @return $args; } @function opaque() { @return 7; } a { v: meta.call(meta.get-function("opaque", $css: true), capture()...); }
            SCSS,
            Style::COMPRESSED,
            null,
            InvalidCssValueException::class,
        ],
        'css-null-spread-compressed' => [
            /** @lang text */
            <<<'SCSS'
            @use "sass:meta"; @use "sass:string"; $empty: (); @function capture($args...) { @return $args; } @function opaque() { @return 7; } a { v: meta.call(meta.get-function("opaque", $css: true), null...); }
            SCSS,
            Style::COMPRESSED,
            <<<'CSS'
            a{v:opaque()}
            CSS,
            null,
        ],
        'css-null-value-compressed' => [
            /** @lang text */
            <<<'SCSS'
            @use "sass:meta"; @use "sass:string"; $empty: (); @function capture($args...) { @return $args; } @function opaque() { @return 7; } a { v: meta.call(meta.get-function("opaque", $css: true), null); }
            SCSS,
            Style::COMPRESSED,
            <<<'CSS'
            a{v:opaque()}
            CSS,
            null,
        ],
        'css-empty-value-compressed' => [
            /** @lang text */
            <<<'SCSS'
            @use "sass:meta"; @use "sass:string"; $empty: (); @function capture($args...) { @return $args; } @function opaque() { @return 7; } a { v: meta.call(meta.get-function("opaque", $css: true), ()); }
            SCSS,
            Style::COMPRESSED,
            <<<'CSS'
            a{v:opaque()}
            CSS,
            null,
        ],
        'css-null-list-value-compressed' => [
            /** @lang text */
            <<<'SCSS'
            @use "sass:meta"; @use "sass:string"; $empty: (); @function capture($args...) { @return $args; } @function opaque() { @return 7; } a { v: meta.call(meta.get-function("opaque", $css: true), (null,)); }
            SCSS,
            Style::COMPRESSED,
            <<<'CSS'
            a{v:opaque()}
            CSS,
            null,
        ],
        'css-bracketed-empty-value-compressed' => [
            /** @lang text */
            <<<'SCSS'
            @use "sass:meta"; @use "sass:string"; $empty: (); @function capture($args...) { @return $args; } @function opaque() { @return 7; } a { v: meta.call(meta.get-function("opaque", $css: true), []); }
            SCSS,
            Style::COMPRESSED,
            <<<'CSS'
            a{v:opaque([])}
            CSS,
            null,
        ],
        'css-false-value-compressed' => [
            /** @lang text */
            <<<'SCSS'
            @use "sass:meta"; @use "sass:string"; $empty: (); @function capture($args...) { @return $args; } @function opaque() { @return 7; } a { v: meta.call(meta.get-function("opaque", $css: true), false); }
            SCSS,
            Style::COMPRESSED,
            <<<'CSS'
            a{v:opaque(false)}
            CSS,
            null,
        ],
        'css-empty-string-value-compressed' => [
            /** @lang text */
            <<<'SCSS'
            @use "sass:meta"; @use "sass:string"; $empty: (); @function capture($args...) { @return $args; } @function opaque() { @return 7; } a { v: meta.call(meta.get-function("opaque", $css: true), string.unquote("")); }
            SCSS,
            Style::COMPRESSED,
            <<<'CSS'
            a{v:opaque()}
            CSS,
            null,
        ],
        'css-named-head-null-value-compressed' => [
            /** @lang text */
            <<<'SCSS'
            @use "sass:meta"; @use "sass:string"; $empty: (); @function capture($args...) { @return $args; } @function opaque() { @return 7; } a { v: meta.call(null, $function: meta.get-function("opaque", $css: true)); }
            SCSS,
            Style::COMPRESSED,
            null,
            DuplicateArgumentException::class,
        ],
        'css-rgb-zero-compressed' => [
            /** @lang text */
            <<<'SCSS'
            @use "sass:meta"; @use "sass:string"; $empty: (); @function capture($args...) { @return $args; } @function opaque() { @return 7; } a { v: meta.call(meta.get-function("rgb", $css: true)); }
            SCSS,
            Style::COMPRESSED,
            null,
            InvalidCssValueException::class,
        ],
        'css-calc-zero-compressed' => [
            /** @lang text */
            <<<'SCSS'
            @use "sass:meta"; @use "sass:string"; $empty: (); @function capture($args...) { @return $args; } @function opaque() { @return 7; } a { v: meta.call(meta.get-function("calc", $css: true)); }
            SCSS,
            Style::COMPRESSED,
            null,
            InvalidCssValueException::class,
        ],
        'css-qualified-zero-compressed' => [
            /** @lang text */
            <<<'SCSS'
            @use "sass:meta"; @use "sass:string"; $empty: (); @function capture($args...) { @return $args; } @function opaque() { @return 7; } a { v: meta.call(meta.get-function("theme.opaque", $css: true)); }
            SCSS,
            Style::COMPRESSED,
            null,
            InvalidCssValueException::class,
        ],
        'css-keyword-only-compressed' => [
            /** @lang text */
            <<<'SCSS'
            @use "sass:meta"; @use "sass:string"; $empty: (); @function capture($args...) { @return $args; } @function opaque() { @return 7; } a { v: meta.call(meta.get-function("opaque", $css: true), $value: false); }
            SCSS,
            Style::COMPRESSED,
            null,
            InvalidCssValueException::class,
        ],
        'css-null-and-keyword-compressed' => [
            /** @lang text */
            <<<'SCSS'
            @use "sass:meta"; @use "sass:string"; $empty: (); @function capture($args...) { @return $args; } @function opaque() { @return 7; } a { v: meta.call(meta.get-function("opaque", $css: true), null, $value: false); }
            SCSS,
            Style::COMPRESSED,
            null,
            InvalidCssValueException::class,
        ],
        'legacy-string-null-compressed' => [
            /** @lang text */
            <<<'SCSS'
            @use "sass:meta"; @use "sass:string"; $empty: (); @function capture($args...) { @return $args; } @function opaque() { @return 7; } a { v: meta.call("unknown", null); }
            SCSS,
            Style::COMPRESSED,
            <<<'CSS'
            a{v:unknown()}
            CSS,
            null,
        ],
        'known-builtin-zero-compressed' => [
            /** @lang text */
            <<<'SCSS'
            @use "sass:meta"; @use "sass:string"; $empty: (); @function capture($args...) { @return $args; } @function opaque() { @return 7; } a { v: meta.call(meta.get-function("abs")); }
            SCSS,
            Style::COMPRESSED,
            null,
            MissingArgumentException::class,
        ],
        'known-user-zero-compressed' => [
            /** @lang text */
            <<<'SCSS'
            @use "sass:meta"; @use "sass:string"; $empty: (); @function capture($args...) { @return $args; } @function opaque() { @return 7; } a { v: meta.call(meta.get-function("opaque")); }
            SCSS,
            Style::COMPRESSED,
            <<<'CSS'
            a{v:7}
            CSS,
            null,
        ],
        'known-user-named-zero-compressed' => [
            /** @lang text */
            <<<'SCSS'
            @use "sass:meta"; @use "sass:string"; $empty: (); @function capture($args...) { @return $args; } @function opaque() { @return 7; } a { v: meta.call($function: meta.get-function("opaque")); }
            SCSS,
            Style::COMPRESSED,
            <<<'CSS'
            a{v:7}
            CSS,
            null,
        ],
        'legacy-string-zero-expanded' => [
            /** @lang text */
            <<<'SCSS'
            @use "sass:meta"; @use "sass:string"; $empty: (); @function capture($args...) { @return $args; } @function opaque() { @return 7; } a { v: meta.call("unknown"); }
            SCSS,
            Style::EXPANDED,
            null,
            InvalidCssValueException::class,
        ],
        'legacy-string-empty-value-expanded' => [
            /** @lang text */
            <<<'SCSS'
            @use "sass:meta"; @use "sass:string"; $empty: (); @function capture($args...) { @return $args; } @function opaque() { @return 7; } a { v: meta.call("unknown", ()); }
            SCSS,
            Style::EXPANDED,
            <<<'CSS'
            a {
              v: unknown();
            }
            CSS,
            null,
        ],
        'legacy-string-zero-compressed' => [
            /** @lang text */
            <<<'SCSS'
            @use "sass:meta"; @use "sass:string"; $empty: (); @function capture($args...) { @return $args; } @function opaque() { @return 7; } a { v: meta.call("unknown"); }
            SCSS,
            Style::COMPRESSED,
            null,
            InvalidCssValueException::class,
        ],
        'legacy-string-empty-value-compressed' => [
            /** @lang text */
            <<<'SCSS'
            @use "sass:meta"; @use "sass:string"; $empty: (); @function capture($args...) { @return $args; } @function opaque() { @return 7; } a { v: meta.call("unknown", ()); }
            SCSS,
            Style::COMPRESSED,
            <<<'CSS'
            a{v:unknown()}
            CSS,
            null,
        ],
    ]);
});
