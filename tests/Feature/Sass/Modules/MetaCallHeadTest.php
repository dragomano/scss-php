<?php

declare(strict_types=1);

use Bugo\SCSS\Compiler;
use Bugo\SCSS\CompilerOptions;
use Bugo\SCSS\Exceptions\DuplicateArgumentException;
use Bugo\SCSS\Exceptions\InvalidArgumentTypeException;
use Bugo\SCSS\Exceptions\MissingArgumentException;
use Bugo\SCSS\Exceptions\UndefinedSymbolException;
use Bugo\SCSS\Style;

describe('Meta call head workflow', function () {
    it('validates the head and preserves compiler reuse after errors', function (
        string $source,
        ?string $exception,
        string $expanded,
        string $compressed,
        Style $style,
    ) {
        $compiler = new Compiler(new CompilerOptions(style: $style));
        $expected = $style === Style::EXPANDED ? $expanded : $compressed;

        if ($exception !== null) {
            expect(fn() => $compiler->compileString($source))->toThrow($exception, $expected);
            expect(
                $compiler->compileString(
                    '@use "sass:meta"; @function f($x) { @return $x; } .recovered { value:meta.call(meta.get-function("f"),ok); }',
                ),
            )
                ->toEqualCss(
                    $style === Style::EXPANDED ? ".recovered {\n  value: ok;\n}" : '.recovered{value:ok}',
                );

            return;
        }

        expect($compiler->compileString($source))->toEqualCss($expected);
    })->with([
        'call-head-null' => [
            <<<'SCSS'
            @use "sass:meta"; @mixin m {} .audit { value:meta.call(null); }
            SCSS,
            InvalidArgumentTypeException::class,
            <<<'RESULT'
            meta.call() $function expects a function reference or string, got null.
            RESULT,
            <<<'RESULT'
            meta.call() $function expects a function reference or string, got null.
            RESULT,
        ],
        'call-head-null-named' => [
            <<<'SCSS'
            @use "sass:meta"; @mixin m {} .audit { value:meta.call($function:null); }
            SCSS,
            InvalidArgumentTypeException::class,
            <<<'RESULT'
            meta.call() $function expects a function reference or string, got null.
            RESULT,
            <<<'RESULT'
            meta.call() $function expects a function reference or string, got null.
            RESULT,
        ],
        'call-head-false' => [
            <<<'SCSS'
            @use "sass:meta"; @mixin m {} .audit { value:meta.call(false); }
            SCSS,
            InvalidArgumentTypeException::class,
            <<<'RESULT'
            meta.call() $function expects a function reference or string, got bool.
            RESULT,
            <<<'RESULT'
            meta.call() $function expects a function reference or string, got bool.
            RESULT,
        ],
        'call-head-false-named' => [
            <<<'SCSS'
            @use "sass:meta"; @mixin m {} .audit { value:meta.call($function:false); }
            SCSS,
            InvalidArgumentTypeException::class,
            <<<'RESULT'
            meta.call() $function expects a function reference or string, got bool.
            RESULT,
            <<<'RESULT'
            meta.call() $function expects a function reference or string, got bool.
            RESULT,
        ],
        'call-head-number' => [
            <<<'SCSS'
            @use "sass:meta"; @mixin m {} .audit { value:meta.call(12px); }
            SCSS,
            InvalidArgumentTypeException::class,
            <<<'RESULT'
            meta.call() $function expects a function reference or string, got number.
            RESULT,
            <<<'RESULT'
            meta.call() $function expects a function reference or string, got number.
            RESULT,
        ],
        'call-head-number-named' => [
            <<<'SCSS'
            @use "sass:meta"; @mixin m {} .audit { value:meta.call($function:12px); }
            SCSS,
            InvalidArgumentTypeException::class,
            <<<'RESULT'
            meta.call() $function expects a function reference or string, got number.
            RESULT,
            <<<'RESULT'
            meta.call() $function expects a function reference or string, got number.
            RESULT,
        ],
        'call-head-empty-list' => [
            <<<'SCSS'
            @use "sass:meta"; @mixin m {} .audit { value:meta.call(()); }
            SCSS,
            InvalidArgumentTypeException::class,
            <<<'RESULT'
            meta.call() $function expects a function reference or string, got list.
            RESULT,
            <<<'RESULT'
            meta.call() $function expects a function reference or string, got list.
            RESULT,
        ],
        'call-head-empty-list-named' => [
            <<<'SCSS'
            @use "sass:meta"; @mixin m {} .audit { value:meta.call($function:()); }
            SCSS,
            InvalidArgumentTypeException::class,
            <<<'RESULT'
            meta.call() $function expects a function reference or string, got list.
            RESULT,
            <<<'RESULT'
            meta.call() $function expects a function reference or string, got list.
            RESULT,
        ],
        'call-head-list' => [
            <<<'SCSS'
            @use "sass:meta"; @mixin m {} .audit { value:meta.call([1,2]); }
            SCSS,
            InvalidArgumentTypeException::class,
            <<<'RESULT'
            meta.call() $function expects a function reference or string, got list.
            RESULT,
            <<<'RESULT'
            meta.call() $function expects a function reference or string, got list.
            RESULT,
        ],
        'call-head-list-named' => [
            <<<'SCSS'
            @use "sass:meta"; @mixin m {} .audit { value:meta.call($function:[1,2]); }
            SCSS,
            InvalidArgumentTypeException::class,
            <<<'RESULT'
            meta.call() $function expects a function reference or string, got list.
            RESULT,
            <<<'RESULT'
            meta.call() $function expects a function reference or string, got list.
            RESULT,
        ],
        'call-head-map' => [
            <<<'SCSS'
            @use "sass:meta"; @mixin m {} .audit { value:meta.call((key:value)); }
            SCSS,
            InvalidArgumentTypeException::class,
            <<<'RESULT'
            meta.call() $function expects a function reference or string, got map.
            RESULT,
            <<<'RESULT'
            meta.call() $function expects a function reference or string, got map.
            RESULT,
        ],
        'call-head-map-named' => [
            <<<'SCSS'
            @use "sass:meta"; @mixin m {} .audit { value:meta.call($function:(key:value)); }
            SCSS,
            InvalidArgumentTypeException::class,
            <<<'RESULT'
            meta.call() $function expects a function reference or string, got map.
            RESULT,
            <<<'RESULT'
            meta.call() $function expects a function reference or string, got map.
            RESULT,
        ],
        'call-head-calculation' => [
            <<<'SCSS'
            @use "sass:meta"; @mixin m {} .audit { value:meta.call(calc(100% - 1px)); }
            SCSS,
            InvalidArgumentTypeException::class,
            <<<'RESULT'
            meta.call() $function expects a function reference or string, got calculation.
            RESULT,
            <<<'RESULT'
            meta.call() $function expects a function reference or string, got calculation.
            RESULT,
        ],
        'call-head-calculation-named' => [
            <<<'SCSS'
            @use "sass:meta"; @mixin m {} .audit { value:meta.call($function:calc(100% - 1px)); }
            SCSS,
            InvalidArgumentTypeException::class,
            <<<'RESULT'
            meta.call() $function expects a function reference or string, got calculation.
            RESULT,
            <<<'RESULT'
            meta.call() $function expects a function reference or string, got calculation.
            RESULT,
        ],
        'call-head-color' => [
            <<<'SCSS'
            @use "sass:meta"; @mixin m {} .audit { value:meta.call(#123); }
            SCSS,
            InvalidArgumentTypeException::class,
            <<<'RESULT'
            meta.call() $function expects a function reference or string, got color.
            RESULT,
            <<<'RESULT'
            meta.call() $function expects a function reference or string, got color.
            RESULT,
        ],
        'call-head-color-named' => [
            <<<'SCSS'
            @use "sass:meta"; @mixin m {} .audit { value:meta.call($function:#123); }
            SCSS,
            InvalidArgumentTypeException::class,
            <<<'RESULT'
            meta.call() $function expects a function reference or string, got color.
            RESULT,
            <<<'RESULT'
            meta.call() $function expects a function reference or string, got color.
            RESULT,
        ],
        'call-head-mixin' => [
            <<<'SCSS'
            @use "sass:meta"; @mixin m {} .audit { value:meta.call(meta.get-mixin("m")); }
            SCSS,
            InvalidArgumentTypeException::class,
            <<<'RESULT'
            meta.call() $function expects a function reference or string, got mixin.
            RESULT,
            <<<'RESULT'
            meta.call() $function expects a function reference or string, got mixin.
            RESULT,
        ],
        'call-head-mixin-named' => [
            <<<'SCSS'
            @use "sass:meta"; @mixin m {} .audit { value:meta.call($function:meta.get-mixin("m")); }
            SCSS,
            InvalidArgumentTypeException::class,
            <<<'RESULT'
            meta.call() $function expects a function reference or string, got mixin.
            RESULT,
            <<<'RESULT'
            meta.call() $function expects a function reference or string, got mixin.
            RESULT,
        ],
        'call-head-module' => [
            <<<'SCSS'
            @use "sass:meta"; @mixin m {} .audit { value:meta.call(meta.get-module("meta")); }
            SCSS,
            InvalidArgumentTypeException::class,
            <<<'RESULT'
            meta.call() $function expects a function reference or string, got module.
            RESULT,
            <<<'RESULT'
            meta.call() $function expects a function reference or string, got module.
            RESULT,
        ],
        'call-head-module-named' => [
            <<<'SCSS'
            @use "sass:meta"; @mixin m {} .audit { value:meta.call($function:meta.get-module("meta")); }
            SCSS,
            InvalidArgumentTypeException::class,
            <<<'RESULT'
            meta.call() $function expects a function reference or string, got module.
            RESULT,
            <<<'RESULT'
            meta.call() $function expects a function reference or string, got module.
            RESULT,
        ],
        'call-head-missing' => [
            <<<'SCSS'
            @use "sass:meta"; .audit { value:meta.call(); }
            SCSS,
            MissingArgumentException::class,
            <<<'RESULT'
            Missing argument $function.
            RESULT,
            <<<'RESULT'
            Missing argument $function.
            RESULT,
        ],
        'call-head-missing-tail' => [
            <<<'SCSS'
            @use "sass:meta"; .audit { value:meta.call($value:1); }
            SCSS,
            MissingArgumentException::class,
            <<<'RESULT'
            Missing argument $function.
            RESULT,
            <<<'RESULT'
            Missing argument $function.
            RESULT,
        ],
        'call-head-missing-numeric' => [
            <<<'SCSS'
            @use "sass:meta"; .audit { value:meta.call(("1":false)...); }
            SCSS,
            MissingArgumentException::class,
            <<<'RESULT'
            Missing argument $function.
            RESULT,
            <<<'RESULT'
            Missing argument $function.
            RESULT,
        ],
        'call-head-duplicate-null' => [
            <<<'SCSS'
            @use "sass:meta"; .audit { value:meta.call(null,$function:null); }
            SCSS,
            DuplicateArgumentException::class,
            <<<'RESULT'
            Argument $function was passed both by position and by name.
            RESULT,
            <<<'RESULT'
            Argument $function was passed both by position and by name.
            RESULT,
        ],
        'call-head-duplicate-number' => [
            <<<'SCSS'
            @use "sass:meta"; .audit { value:meta.call(1,$function:null); }
            SCSS,
            DuplicateArgumentException::class,
            <<<'RESULT'
            Argument $function was passed both by position and by name.
            RESULT,
            <<<'RESULT'
            Argument $function was passed both by position and by name.
            RESULT,
        ],
        'call-head-alias' => [
            <<<'SCSS'
            @use "sass:meta"; @use "sass:meta" as tools; .audit { value:tools.call($function:false); }
            SCSS,
            InvalidArgumentTypeException::class,
            <<<'RESULT'
            meta.call() $function expects a function reference or string, got bool.
            RESULT,
            <<<'RESULT'
            meta.call() $function expects a function reference or string, got bool.
            RESULT,
        ],
        'call-head-saved' => [
            <<<'SCSS'
            @use "sass:meta"; $call:meta.get-function("call",$module:"meta"); .audit { value:meta.call($call,null); }
            SCSS,
            InvalidArgumentTypeException::class,
            <<<'RESULT'
            meta.call() $function expects a function reference or string, got null.
            RESULT,
            <<<'RESULT'
            meta.call() $function expects a function reference or string, got null.
            RESULT,
        ],
        'call-head-nested' => [
            <<<'SCSS'
            @use "sass:meta"; @function f($fn) { @return meta.call($function:$fn); } .audit { value:meta.call(meta.get-function("f"),null); }
            SCSS,
            InvalidArgumentTypeException::class,
            <<<'RESULT'
            meta.call() $function expects a function reference or string, got null.
            RESULT,
            <<<'RESULT'
            meta.call() $function expects a function reference or string, got null.
            RESULT,
        ],
        'call-head-raw-error' => [
            <<<'SCSS'
            @use "sass:meta"; .audit { value:meta.call($missing); }
            SCSS,
            UndefinedSymbolException::class,
            <<<'RESULT'
            Undefined variable: $missing
            RESULT,
            <<<'RESULT'
            Undefined variable: $missing
            RESULT,
        ],
        'call-head-valid-reference' => [
            <<<'SCSS'
            @use "sass:meta"; @function f($x) { @return $x; } .audit { value:meta.call(meta.get-function("f"),7); }
            SCSS,
            null,
            <<<'RESULT'
            .audit {
              value: 7;
            }
            RESULT,
            <<<'RESULT'
            .audit{value:7}
            RESULT,
        ],
        'call-head-valid-string' => [
            <<<'SCSS'
            @use "sass:meta"; @function f($x) { @return $x; } .audit { value:meta.call("f",7); }
            SCSS,
            null,
            <<<'RESULT'
            .audit {
              value: 7;
            }
            RESULT,
            <<<'RESULT'
            .audit{value:7}
            RESULT,
        ],
        'call-head-valid-unquoted' => [
            <<<'SCSS'
            @use "sass:meta"; @function f($x) { @return $x; } .audit { value:meta.call(f,7); }
            SCSS,
            null,
            <<<'RESULT'
            .audit {
              value: 7;
            }
            RESULT,
            <<<'RESULT'
            .audit{value:7}
            RESULT,
        ],
        'call-head-valid-css-string' => [
            <<<'SCSS'
            @use "sass:meta"; .audit { value:meta.call("unknown",7); }
            SCSS,
            null,
            <<<'RESULT'
            .audit {
              value: unknown(7);
            }
            RESULT,
            <<<'RESULT'
            .audit{value:unknown(7)}
            RESULT,
        ],
        'call-head-valid-css-reference' => [
            <<<'SCSS'
            @use "sass:meta"; .audit { value:meta.call(meta.get-function("unknown",$css:true),7); }
            SCSS,
            null,
            <<<'RESULT'
            .audit {
              value: unknown(7);
            }
            RESULT,
            <<<'RESULT'
            .audit{value:unknown(7)}
            RESULT,
        ],
    ])->with([Style::EXPANDED, Style::COMPRESSED]);
});
