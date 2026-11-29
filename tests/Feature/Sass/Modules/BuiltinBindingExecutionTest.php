<?php

declare(strict_types=1);

use Bugo\SCSS\Compiler;
use Bugo\SCSS\CompilerOptions;
use Bugo\SCSS\Style;

describe('Saved builtin function execution', function () {
    it('executes the selected builtin independently of the module alias spelling', function (
        string $source,
        string $expanded,
        string $compressed,
        Style $style,
    ) {
        $compiler = new Compiler(new CompilerOptions(style: $style));

        expect($compiler->compileString($source))->toEqualCss(
            $style === Style::EXPANDED ? $expanded : $compressed,
        );
    })->with([
        'aliased-builtin-module-reference' => [
            <<<'SCSS'
            @use "sass:meta"; @use "sass:map"; @use "sass:list";
            @use "sass:math" as numbers;
            $module: meta.get-module("numbers");
            .audit { type: meta.type-of($module); exists: meta.function-exists("is-unitless", $module); exports: map.has-key(meta.module-functions($module), "is-unitless"); result: meta.call(meta.get-function("is-unitless", $module: $module), 1); }
            SCSS,
            /** @lang text */
            <<<'CSS'
            .audit {
              type: module;
              exists: true;
              exports: true;
              result: true;
            }
            CSS,
            /** @lang text */
            <<<'CSS'
            .audit{type:module;exists:true;exports:true;result:true}
            CSS,
        ],
        'module-handle-call' => [
            <<<'SCSS'
            @use "sass:meta"; @use "sass:map"; @use "sass:math" as numbers; $m: meta.get-module("numbers"); $f: meta.get-function("div", $module: $m); .audit { result: meta.call($f, 6, 2); }
            SCSS,
            /** @lang text */
            <<<'CSS'
            .audit {
              result: 3;
            }
            CSS,
            /** @lang text */
            <<<'CSS'
            .audit{result:3}
            CSS,
        ],
        'module-handle-normalized-call' => [
            <<<'SCSS'
            @use "sass:meta"; @use "sass:map"; @use "sass:math" as numbers; $f: meta.get-function("is_unitless", $module: meta.get-module("numbers")); .audit { result: meta.call($f, 2px); }
            SCSS,
            /** @lang text */
            <<<'CSS'
            .audit {
              result: false;
            }
            CSS,
            /** @lang text */
            <<<'CSS'
            .audit{result:false}
            CSS,
        ],
        'module-handle-exports-call' => [
            <<<'SCSS'
            @use "sass:meta"; @use "sass:map"; @use "sass:string" as text; $f: map.get(meta.module-functions(meta.get-module("text")), "length"); .audit { result: meta.call($f, "Привет"); }
            SCSS,
            /** @lang text */
            <<<'CSS'
            .audit {
              result: 6;
            }
            CSS,
            /** @lang text */
            <<<'CSS'
            .audit{result:6}
            CSS,
        ],
        'module-handle-hypot-percent' => [
            <<<'SCSS'
            @use "sass:meta"; @use "sass:map"; @use "sass:math" as numbers; $f: meta.get-function("hypot", $module: meta.get-module("numbers")); .audit { result: meta.call($f, 3%, 4%); }
            SCSS,
            /** @lang text */
            <<<'CSS'
            .audit {
              result: 5%;
            }
            CSS,
            /** @lang text */
            <<<'CSS'
            .audit{result:5%}
            CSS,
        ],
        'module-alias-named-call' => [
            <<<'SCSS'
            @use "sass:meta"; @use "sass:map"; @use "sass:string" as text; $f: meta.get-function("insert", $module: "text"); .audit { result: meta.call($f, $string: "ab", $insert: "X", $index: 2); }
            SCSS,
            /** @lang text */
            <<<'CSS'
            .audit {
              result: "aXb";
            }
            CSS,
            /** @lang text */
            <<<'CSS'
            .audit{result:"aXb"}
            CSS,
        ],
        'global-round-reference' => [
            <<<'SCSS'
            @use "sass:meta"; @use "sass:map"; $f: meta.get-function("round"); .audit { result: meta.call($f, 1.5); }
            SCSS,
            /** @lang text */
            <<<'CSS'
            .audit {
              result: 2;
            }
            CSS,
            /** @lang text */
            <<<'CSS'
            .audit{result:2}
            CSS,
        ],
        'star-round-reference' => [
            <<<'SCSS'
            @use "sass:meta"; @use "sass:map"; @use "sass:math" as *; $f: meta.get-function("round"); .audit { result: meta.call($f, 1.5); }
            SCSS,
            /** @lang text */
            <<<'CSS'
            .audit {
              result: 2;
            }
            CSS,
            /** @lang text */
            <<<'CSS'
            .audit{result:2}
            CSS,
        ],
        'css-round-reference' => [
            <<<'SCSS'
            @use "sass:meta"; @use "sass:map"; $f: meta.get-function("round", $css: true); .audit { result: meta.call($f, 1.5); }
            SCSS,
            /** @lang text */
            <<<'CSS'
            .audit {
              result: round(1.5);
            }
            CSS,
            /** @lang text */
            <<<'CSS'
            .audit{result:round(1.5)}
            CSS,
        ],
        'nested-call-reference' => [
            <<<'SCSS'
            @use "sass:meta"; @use "sass:map"; @use "sass:math" as numbers; $call: meta.get-function("call", $module: "meta"); $div: meta.get-function("div", $module: "numbers"); .audit { result: meta.call($call, $div, 6, 2); }
            SCSS,
            /** @lang text */
            <<<'CSS'
            .audit {
              result: 3;
            }
            CSS,
            /** @lang text */
            <<<'CSS'
            .audit{result:3}
            CSS,
        ],
    ])->with([
        'expanded'   => Style::EXPANDED,
        'compressed' => Style::COMPRESSED,
    ]);
});
