<?php

declare(strict_types=1);

use Bugo\SCSS\Compiler;
use Bugo\SCSS\CompilerOptions;
use Bugo\SCSS\Exceptions\InvalidCssValueException;
use Bugo\SCSS\Style;

describe('Meta string invocation', function () {
    it(
        'invokes a string name with evaluated arguments',
        function (string $source, Style $style, ?string $expectedCss) {
            $compiler = new Compiler(new CompilerOptions(style: $style));

            if ($expectedCss === null) {
                expect(fn() => $compiler->compileString($source))
                    ->toThrow(
                        InvalidCssValueException::class,
                        "Plain CSS functions don't support keyword arguments.",
                    );

                return;
            }

            expect($compiler->compileString($source))->toEqualCss($expectedCss);
        },
    )->with([
        'user-before-global-expanded' => [
            /** @lang text */
            <<<'SCSS'
            @use "sass:meta"; @function abs($x) { @return $x + 10; } a { v: meta.call("abs", -3); }
            SCSS,
            Style::EXPANDED,
            /** @lang text */
            <<<'CSS'
            a {
              v: 7;
            }
            CSS,
        ],
        'css-keyword-error-expanded' => [
            /** @lang text */
            <<<'SCSS'
            @use "sass:meta"; a { v: meta.call("custom", $value: false); }
            SCSS,
            Style::EXPANDED,
            null,
        ],
        'builtin-success-expanded' => [
            /** @lang text */
            <<<'SCSS'
            @use "sass:meta"; a { v: meta.call("length", a b); }
            SCSS,
            Style::EXPANDED,
            /** @lang text */
            <<<'CSS'
            a {
              v: 2;
            }
            CSS,
        ],
        'builtin-units-expanded' => [
            /** @lang text */
            <<<'SCSS'
            @use "sass:meta"; a { v: meta.call("round", 2.4px); }
            SCSS,
            Style::EXPANDED,
            /** @lang text */
            <<<'CSS'
            a {
              v: 2px;
            }
            CSS,
        ],
        'nested-calls-expanded' => [
            /** @lang text */
            <<<'SCSS'
            @use "sass:meta"; @function twice($x) { @return $x * 2; } a { v: meta.call("twice", meta.call("twice", 3)); }
            SCSS,
            Style::EXPANDED,
            /** @lang text */
            <<<'CSS'
            a {
              v: 12;
            }
            CSS,
        ],
        'ready-calculation-expanded' => [
            /** @lang text */
            <<<'SCSS'
            @use "sass:meta"; a { v: meta.call("custom", calc(1px + 2%)); }
            SCSS,
            Style::EXPANDED,
            /** @lang text */
            <<<'CSS'
            a {
              v: custom(calc(1px + 2%));
            }
            CSS,
        ],
        'ready-color-expanded' => [
            /** @lang text */
            <<<'SCSS'
            @use "sass:meta"; a { v: meta.call("custom", rgba(255, 0, 0, .5)); }
            SCSS,
            Style::EXPANDED,
            /** @lang text */
            <<<'CSS'
            a {
              v: custom(rgba(255, 0, 0, 0.5));
            }
            CSS,
        ],
        'string-css-name-expanded' => [
            /** @lang text */
            <<<'SCSS'
            @use "sass:meta"; a { v: meta.call("custom-name", 3px); }
            SCSS,
            Style::EXPANDED,
            /** @lang text */
            <<<'CSS'
            a {
              v: custom-name(3px);
            }
            CSS,
        ],
        'unquoted-string-name-expanded' => [
            /** @lang text */
            <<<'SCSS'
            @use "sass:meta"; @function twice($x) { @return $x * 2; } a { v: meta.call(twice, 3); }
            SCSS,
            Style::EXPANDED,
            /** @lang text */
            <<<'CSS'
            a {
              v: 6;
            }
            CSS,
        ],
        'user-before-global-compressed' => [
            /** @lang text */
            <<<'SCSS'
            @use "sass:meta"; @function abs($x) { @return $x + 10; } a { v: meta.call("abs", -3); }
            SCSS,
            Style::COMPRESSED,
            /** @lang text */
            <<<'CSS'
            a{v:7}
            CSS,
        ],
        'css-keyword-error-compressed' => [
            /** @lang text */
            <<<'SCSS'
            @use "sass:meta"; a { v: meta.call("custom", $value: false); }
            SCSS,
            Style::COMPRESSED,
            null,
        ],
        'builtin-success-compressed' => [
            /** @lang text */
            <<<'SCSS'
            @use "sass:meta"; a { v: meta.call("length", a b); }
            SCSS,
            Style::COMPRESSED,
            /** @lang text */
            <<<'CSS'
            a{v:2}
            CSS,
        ],
        'builtin-units-compressed' => [
            /** @lang text */
            <<<'SCSS'
            @use "sass:meta"; a { v: meta.call("round", 2.4px); }
            SCSS,
            Style::COMPRESSED,
            /** @lang text */
            <<<'CSS'
            a{v:2px}
            CSS,
        ],
        'nested-calls-compressed' => [
            /** @lang text */
            <<<'SCSS'
            @use "sass:meta"; @function twice($x) { @return $x * 2; } a { v: meta.call("twice", meta.call("twice", 3)); }
            SCSS,
            Style::COMPRESSED,
            /** @lang text */
            <<<'CSS'
            a{v:12}
            CSS,
        ],
        'ready-calculation-compressed' => [
            /** @lang text */
            <<<'SCSS'
            @use "sass:meta"; a { v: meta.call("custom", calc(1px + 2%)); }
            SCSS,
            Style::COMPRESSED,
            /** @lang text */
            <<<'CSS'
            a{v:custom(calc(1px + 2%))}
            CSS,
        ],
        'string-css-name-compressed' => [
            /** @lang text */
            <<<'SCSS'
            @use "sass:meta"; a { v: meta.call("custom-name", 3px); }
            SCSS,
            Style::COMPRESSED,
            /** @lang text */
            <<<'CSS'
            a{v:custom-name(3px)}
            CSS,
        ],
        'unquoted-string-name-compressed' => [
            /** @lang text */
            <<<'SCSS'
            @use "sass:meta"; @function twice($x) { @return $x * 2; } a { v: meta.call(twice, 3); }
            SCSS,
            Style::COMPRESSED,
            /** @lang text */
            <<<'CSS'
            a{v:6}
            CSS,
        ],
        'user-positional-literal-expanded' => [
            /** @lang text */
            <<<'SCSS'
            @use "sass:meta"; @function text() { @return "#" + "{literal}"; } @function echo($value) { @return $value; } a { v: meta.call("echo", text()); }
            SCSS,
            Style::EXPANDED,
            /** @lang text */
            <<<'CSS'
            a {
              v: "#{literal}";
            }
            CSS,
        ],
        'user-named-literal-expanded' => [
            /** @lang text */
            <<<'SCSS'
            @use "sass:meta"; @function text() { @return "#" + "{literal}"; } @function echo($value) { @return $value; } a { v: meta.call($function: "echo", $value: text()); }
            SCSS,
            Style::EXPANDED,
            /** @lang text */
            <<<'CSS'
            a {
              v: "#{literal}";
            }
            CSS,
        ],
        'css-positional-literal-expanded' => [
            /** @lang text */
            <<<'SCSS'
            @use "sass:meta"; @function text() { @return "#" + "{literal}"; } a { v: meta.call("custom", text()); }
            SCSS,
            Style::EXPANDED,
            /** @lang text */
            <<<'CSS'
            a {
              v: custom("#{literal}");
            }
            CSS,
        ],
        'user-positional-literal-compressed' => [
            /** @lang text */
            <<<'SCSS'
            @use "sass:meta"; @function text() { @return "#" + "{literal}"; } @function echo($value) { @return $value; } a { v: meta.call("echo", text()); }
            SCSS,
            Style::COMPRESSED,
            /** @lang text */
            <<<'CSS'
            a{v:"#{literal}"}
            CSS,
        ],
        'user-named-literal-compressed' => [
            /** @lang text */
            <<<'SCSS'
            @use "sass:meta"; @function text() { @return "#" + "{literal}"; } @function echo($value) { @return $value; } a { v: meta.call($function: "echo", $value: text()); }
            SCSS,
            Style::COMPRESSED,
            /** @lang text */
            <<<'CSS'
            a{v:"#{literal}"}
            CSS,
        ],
        'css-positional-literal-compressed' => [
            /** @lang text */
            <<<'SCSS'
            @use "sass:meta"; @function text() { @return "#" + "{literal}"; } a { v: meta.call("custom", text()); }
            SCSS,
            Style::COMPRESSED,
            /** @lang text */
            <<<'CSS'
            a{v:custom("#{literal}")}
            CSS,
        ],
    ]);
});
