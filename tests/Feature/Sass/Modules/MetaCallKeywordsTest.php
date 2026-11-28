<?php

declare(strict_types=1);

use Bugo\SCSS\Compiler;
use Bugo\SCSS\CompilerOptions;
use Bugo\SCSS\Exceptions\DuplicateArgumentException;
use Bugo\SCSS\Exceptions\InvalidArgumentTypeException;
use Bugo\SCSS\Exceptions\InvalidCssValueException;
use Bugo\SCSS\Exceptions\MissingArgumentException;
use Bugo\SCSS\Exceptions\UndefinedSymbolException;
use Bugo\SCSS\Exceptions\UnknownParameterException;
use Bugo\SCSS\Output\CustomOutputProfile;
use Bugo\SCSS\Output\OutputProfiles;
use Bugo\SCSS\Style;

describe('Meta call keyword forwarding', function () {
    it('binds the function head separately and preserves compiler reuse', function (
        string $source,
        ?string $exception,
        string $expanded,
        string $compressed,
        Style $style,
    ) {
        $compiler = new Compiler(new CompilerOptions(
            style: $style,
            profiles: new OutputProfiles(compressed: new CustomOutputProfile()),
        ));
        $expected = $style === Style::EXPANDED ? $expanded : $compressed;

        if ($exception !== null) {
            expect(fn() => $compiler->compileString($source))->toThrow($exception, $expected);
            $recovered = /** @lang text */ <<<'CSS'
            .recovered {
              value: ok;
            }
            CSS;
            expect(
                $compiler->compileString(
                    '@use "sass:meta"; @function f($x) { @return $x; } .recovered { value:meta.call(meta.get-function("f"),ok); }',
                ),
            )
                ->toEqualCss($style === Style::EXPANDED ? $recovered : '.recovered{value:ok}');

            return;
        }

        expect($compiler->compileString($source))->toEqualCss($expected);
    })->with([
        'call-keyword-zero' => [
            <<<'SCSS'
            @use "sass:meta"; @use "sass:map"; @function f($rest...) { @return map.get(meta.keywords($rest),"0"); } .audit { value:meta.call(meta.get-function("f"),("0":false)...); }
            SCSS,
            null,
            <<<'RESULT'
            .audit {
              value: false;
            }
            RESULT,
            <<<'RESULT'
            .audit{value:false}
            RESULT,
        ],
        'call-keyword-positive' => [
            <<<'SCSS'
            @use "sass:meta"; @use "sass:map"; @function f($rest...) { @return map.get(meta.keywords($rest),"1"); } .audit { value:meta.call(meta.get-function("f"),("1":false)...); }
            SCSS,
            null,
            <<<'RESULT'
            .audit {
              value: false;
            }
            RESULT,
            <<<'RESULT'
            .audit{value:false}
            RESULT,
        ],
        'call-keyword-negative' => [
            <<<'SCSS'
            @use "sass:meta"; @use "sass:map"; @function f($rest...) { @return map.get(meta.keywords($rest),"-1"); } .audit { value:meta.call(meta.get-function("f"),("-1":false)...); }
            SCSS,
            null,
            <<<'RESULT'
            .audit {
              value: false;
            }
            RESULT,
            <<<'RESULT'
            .audit{value:false}
            RESULT,
        ],
        'call-keyword-leading-zero' => [
            <<<'SCSS'
            @use "sass:meta"; @use "sass:map"; @function f($rest...) { @return map.get(meta.keywords($rest),"01"); } .audit { value:meta.call(meta.get-function("f"),("01":false)...); }
            SCSS,
            null,
            <<<'RESULT'
            .audit {
              value: false;
            }
            RESULT,
            <<<'RESULT'
            .audit{value:false}
            RESULT,
        ],
        'call-keyword-fixed' => [
            <<<'SCSS'
            @use "sass:meta"; @use "sass:map"; @function f($value:0) { @return ok; } .audit { value:meta.call(meta.get-function("f"),("1":false)...); }
            SCSS,
            UnknownParameterException::class,
            <<<'RESULT'
            No parameter named $1.
            RESULT,
            <<<'RESULT'
            No parameter named $1.
            RESULT,
        ],
        'call-keyword-order' => [
            <<<'SCSS'
            @use "sass:meta"; @use "sass:map"; @function f($value:0) { @return ok; } .audit { value:meta.call(meta.get-function("f"),("2":false,"-1":null,"01":0)...); }
            SCSS,
            UnknownParameterException::class,
            <<<'RESULT'
            No parameters named $2, $-1 or $01.
            RESULT,
            <<<'RESULT'
            No parameters named $2, $-1 or $01.
            RESULT,
        ],
        'call-keyword-named-head' => [
            <<<'SCSS'
            @use "sass:meta"; @use "sass:map"; @function f($rest...) { @return map.get(meta.keywords($rest),"1"); } .audit { value:meta.call((function:meta.get-function("f"),"1":false)...); }
            SCSS,
            null,
            <<<'RESULT'
            .audit {
              value: false;
            }
            RESULT,
            <<<'RESULT'
            .audit{value:false}
            RESULT,
        ],
        'call-keyword-alias' => [
            <<<'SCSS'
            @use "sass:meta"; @use "sass:map"; @use "sass:meta" as tools; @function f($rest...) { @return map.get(meta.keywords($rest),"1"); } .audit { value:tools.call(tools.get-function("f"),("1":false)...); }
            SCSS,
            null,
            <<<'RESULT'
            .audit {
              value: false;
            }
            RESULT,
            <<<'RESULT'
            .audit{value:false}
            RESULT,
        ],
        'call-keyword-saved-call' => [
            <<<'SCSS'
            @use "sass:meta"; @use "sass:map"; $call:meta.get-function("call",$module:"meta"); @function f($rest...) { @return map.get(meta.keywords($rest),"1"); } .audit { value:meta.call($call,meta.get-function("f"),("1":false)...); }
            SCSS,
            null,
            <<<'RESULT'
            .audit {
              value: false;
            }
            RESULT,
            <<<'RESULT'
            .audit{value:false}
            RESULT,
        ],
        'call-keyword-nested' => [
            <<<'SCSS'
            @use "sass:meta"; @use "sass:map"; @function target($rest...) { @return map.get(meta.keywords($rest),"1"); } @function forward($rest...) { @return meta.call(meta.get-function("target"),$rest...); } .audit { value:meta.call(meta.get-function("forward"),("1":false)...); }
            SCSS,
            null,
            <<<'RESULT'
            .audit {
              value: false;
            }
            RESULT,
            <<<'RESULT'
            .audit{value:false}
            RESULT,
        ],
        'call-keyword-string-user' => [
            <<<'SCSS'
            @use "sass:meta"; @use "sass:map"; @function f($rest...) { @return map.get(meta.keywords($rest),"1"); } .audit { value:meta.call("f",("1":false)...); }
            SCSS,
            null,
            <<<'RESULT'
            .audit {
              value: false;
            }
            RESULT,
            <<<'RESULT'
            .audit{value:false}
            RESULT,
        ],
        'call-keyword-string-css' => [
            <<<'SCSS'
            @use "sass:meta"; @use "sass:map"; .audit { value:meta.call("unknown",("1":false)...); }
            SCSS,
            InvalidCssValueException::class,
            <<<'RESULT'
            Plain CSS functions don't support keyword arguments.
            RESULT,
            <<<'RESULT'
            Plain CSS functions don't support keyword arguments.
            RESULT,
        ],
        'call-keyword-css-ref' => [
            <<<'SCSS'
            @use "sass:meta"; @use "sass:map"; .audit { value:meta.call(meta.get-function("unknown",$css:true),("1":false)...); }
            SCSS,
            InvalidCssValueException::class,
            <<<'RESULT'
            Plain CSS functions don't support keyword arguments.
            RESULT,
            <<<'RESULT'
            Plain CSS functions don't support keyword arguments.
            RESULT,
        ],
        'call-keyword-css-string-name' => [
            <<<'SCSS'
            @use "sass:meta"; @use "sass:map"; .audit { value:meta.call(meta.get-function("unknown",$css:true),$extra:1); }
            SCSS,
            InvalidCssValueException::class,
            <<<'RESULT'
            Plain CSS functions don't support keyword arguments.
            RESULT,
            <<<'RESULT'
            Plain CSS functions don't support keyword arguments.
            RESULT,
        ],
        'call-keyword-math' => [
            <<<'SCSS'
            @use "sass:meta"; @use "sass:map"; @use "sass:math"; .audit { value:meta.call(meta.get-function("abs",$module:"math"),-2,("1":false)...); }
            SCSS,
            UnknownParameterException::class,
            <<<'RESULT'
            No parameter named $1.
            RESULT,
            <<<'RESULT'
            No parameter named $1.
            RESULT,
        ],
        'call-keyword-color' => [
            <<<'SCSS'
            @use "sass:meta"; @use "sass:map"; @use "sass:color"; .audit { value:meta.call(meta.get-function("red",$module:"color"),red,("1":false)...); }
            SCSS,
            UnknownParameterException::class,
            <<<'RESULT'
            No parameter named $1.
            RESULT,
            <<<'RESULT'
            No parameter named $1.
            RESULT,
        ],
        'call-keyword-head-conflict' => [
            <<<'SCSS'
            @use "sass:meta"; @use "sass:map"; @function f($rest...) { @return ok; } $f:meta.get-function("f"); .audit { value:meta.call($f,$function:$f,("1":false)...); }
            SCSS,
            DuplicateArgumentException::class,
            <<<'RESULT'
            Argument $function was passed both by position and by name.
            RESULT,
            <<<'RESULT'
            Argument $function was passed both by position and by name.
            RESULT,
        ],
        'call-keyword-named-head-control' => [
            <<<'SCSS'
            @use "sass:meta"; @use "sass:map"; @function f($value:0) { @return $value; } .audit { value:meta.call($function:meta.get-function("f"),$value:7); }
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
        'call-keyword-ordinary-control' => [
            <<<'SCSS'
            @use "sass:meta"; @use "sass:map"; @function f($value) { @return $value; } .audit { value:meta.call(meta.get-function("f"),7); }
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
        'call-keyword-missing-head' => [
            <<<'SCSS'
            @use "sass:meta"; @use "sass:map"; .audit { value:meta.call(("1":false)...); }
            SCSS,
            MissingArgumentException::class,
            <<<'RESULT'
            Missing argument $function.
            RESULT,
            <<<'RESULT'
            Missing argument $function.
            RESULT,
        ],
        'call-keyword-null-head' => [
            <<<'SCSS'
            @use "sass:meta"; @use "sass:map"; .audit { value:meta.call($function:null); }
            SCSS,
            InvalidArgumentTypeException::class,
            <<<'RESULT'
            meta.call() $function expects a function reference or string, got null.
            RESULT,
            <<<'RESULT'
            meta.call() $function expects a function reference or string, got null.
            RESULT,
        ],
        'call-keyword-falsy-tail' => [
            <<<'SCSS'
            @use "sass:meta"; @use "sass:map"; @function f($rest...) { $k:meta.keywords($rest); @return meta.type-of(map.get($k,"0")); } .audit { value:meta.call(meta.get-function("f"),("0":null,"1":false,"-1":0)...); }
            SCSS,
            null,
            <<<'RESULT'
            .audit {
              value: null;
            }
            RESULT,
            <<<'RESULT'
            .audit{value:null}
            RESULT,
        ],
        'call-keyword-raw-error' => [
            <<<'SCSS'
            @use "sass:meta"; @use "sass:map"; @function f($rest...) { @return ok; } .audit { value:meta.call(meta.get-function("f"),("1":$missing)...); }
            SCSS,
            UndefinedSymbolException::class,
            <<<'RESULT'
            Undefined variable: $missing
            RESULT,
            <<<'RESULT'
            Undefined variable: $missing
            RESULT,
        ],
        'call-keyword-rest-forward' => [
            <<<'SCSS'
            @use "sass:meta"; @use "sass:map"; @mixin wrap($rest...) { value:meta.call(meta.get-function("f"),$rest...); } @function f($rest...) { @return map.get(meta.keywords($rest),"1"); } .audit { @include wrap(("1":false)...); }
            SCSS,
            null,
            <<<'RESULT'
            .audit {
              value: false;
            }
            RESULT,
            <<<'RESULT'
            .audit{value:false}
            RESULT,
        ],
        'call-keyword-plain-css' => [
            <<<'SCSS'
            @use "sass:meta"; @use "sass:map"; .audit { value:unknown($extra:1); }
            SCSS,
            InvalidCssValueException::class,
            <<<'RESULT'
            Plain CSS functions don't support keyword arguments.
            RESULT,
            <<<'RESULT'
            Plain CSS functions don't support keyword arguments.
            RESULT,
        ],
        'call-keyword-valid-css' => [
            <<<'SCSS'
            @use "sass:meta"; @use "sass:map"; .audit { value:meta.call(meta.get-function("unknown",$css:true),false,0); }
            SCSS,
            null,
            <<<'RESULT'
            .audit {
              value: unknown(false, 0);
            }
            RESULT,
            <<<'RESULT'
            .audit{value:unknown(false,0)}
            RESULT,
        ],
        'call-keyword-valid-color' => [
            <<<'SCSS'
            @use "sass:meta"; @use "sass:map"; .audit { value:rgb($red:var(--red),$green:0,$blue:0); }
            SCSS,
            null,
            <<<'RESULT'
            .audit {
              value: rgb(var(--red), 0, 0);
            }
            RESULT,
            <<<'RESULT'
            .audit{value:#000}
            RESULT,
        ],
        'call-keyword-builtin-conflict' => [
            <<<'SCSS'
            @use "sass:meta"; @use "sass:map"; @use "sass:math"; .audit { value:meta.call(meta.get-function("abs",$module:"math"),-2,$number:-3,("1":false)...); }
            SCSS,
            DuplicateArgumentException::class,
            <<<'RESULT'
            Argument $number was passed both by position and by name.
            RESULT,
            <<<'RESULT'
            Argument $number was passed both by position and by name.
            RESULT,
        ],
        'call-keyword-builtin-order' => [
            <<<'SCSS'
            @use "sass:meta"; @use "sass:map"; @use "sass:math"; .audit { value:math.abs(-2,("2":false,"-1":null)...); }
            SCSS,
            UnknownParameterException::class,
            <<<'RESULT'
            No parameters named $2 or $-1.
            RESULT,
            <<<'RESULT'
            No parameters named $2 or $-1.
            RESULT,
        ],
    ])->with([Style::EXPANDED, Style::COMPRESSED]);
});
