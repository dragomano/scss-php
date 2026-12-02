<?php

declare(strict_types=1);

use Bugo\SCSS\Compiler;
use Bugo\SCSS\CompilerOptions;
use Bugo\SCSS\Exceptions\UnknownParameterException;
use Bugo\SCSS\Style;
use Tests\Support\CompilerStyleCases;

describe('Numeric string keyword names', function () {
    it('preserves numeric names through direct calls and rest forwarding', function (
        string $source,
        ?string $exception,
        string $expected,
        Style $style,
    ) {
        $compiler = new Compiler(new CompilerOptions(
            style: $style,
        ));

        if ($exception !== null) {
            expect(fn() => $compiler->compileString($source))->toThrow($exception, $expected);
            $recovered = /** @lang text */ <<<'CSS'
            .recovered {
              value: ok;
            }
            CSS;
            expect(
                $compiler->compileString(
                    '@mixin m($value) { value: $value; } .recovered { @include m($value:ok); }',
                ),
            )
                ->toEqualCss($style === Style::EXPANDED ? $recovered : '.recovered{value:ok}');

            return;
        }

        expect($compiler->compileString($source))->toEqualCss($expected);
    })->with(CompilerStyleCases::expand([
        'numeric-fixed-zero' => [
            <<<'SCSS'
            @use "sass:meta"; @use "sass:map"; @use "sass:list"; @function f($value:0) { @return ok; } .audit { value:f(("0":null)...); }
            SCSS,
            UnknownParameterException::class,
            <<<'RESULT'
            No parameter named $0.
            RESULT,
            <<<'RESULT'
            No parameter named $0.
            RESULT,
        ],
        'numeric-fixed-positive' => [
            <<<'SCSS'
            @use "sass:meta"; @use "sass:map"; @use "sass:list"; @function f($value:0) { @return ok; } .audit { value:f(("1":null)...); }
            SCSS,
            UnknownParameterException::class,
            <<<'RESULT'
            No parameter named $1.
            RESULT,
            null,
        ],
        'numeric-fixed-negative' => [
            <<<'SCSS'
            @use "sass:meta"; @use "sass:map"; @use "sass:list"; @function f($value:0) { @return ok; } .audit { value:f(("-1":null)...); }
            SCSS,
            UnknownParameterException::class,
            <<<'RESULT'
            No parameter named $-1.
            RESULT,
            null,
        ],
        'numeric-fixed-leading-zero' => [
            <<<'SCSS'
            @use "sass:meta"; @use "sass:map"; @use "sass:list"; @function f($value:0) { @return ok; } .audit { value:f(("01":null)...); }
            SCSS,
            UnknownParameterException::class,
            <<<'RESULT'
            No parameter named $01.
            RESULT,
            null,
        ],
        'numeric-fixed-decimal' => [
            <<<'SCSS'
            @use "sass:meta"; @use "sass:map"; @use "sass:list"; @function f($value:0) { @return ok; } .audit { value:f(("1.0":null)...); }
            SCSS,
            UnknownParameterException::class,
            <<<'RESULT'
            No parameter named $1.0.
            RESULT,
            null,
        ],
        'numeric-fixed-empty' => [
            <<<'SCSS'
            @use "sass:meta"; @use "sass:map"; @use "sass:list"; @function f($value:0) { @return ok; } .audit { value:f(("":null)...); }
            SCSS,
            UnknownParameterException::class,
            <<<'RESULT'
            No parameter named $.
            RESULT,
            null,
        ],
        'numeric-fixed-large' => [
            <<<'SCSS'
            @use "sass:meta"; @use "sass:map"; @use "sass:list"; @function f($value:0) { @return ok; } .audit { value:f(("9223372036854775808":null)...); }
            SCSS,
            UnknownParameterException::class,
            <<<'RESULT'
            No parameter named $9223372036854775808.
            RESULT,
            null,
        ],
        'numeric-fixed-mixin' => [
            <<<'SCSS'
            @use "sass:meta"; @use "sass:map"; @use "sass:list"; @mixin m($value:0) { value:ok; } .audit { @include m(("1":false)...); }
            SCSS,
            UnknownParameterException::class,
            <<<'RESULT'
            No parameter named $1.
            RESULT,
            null,
        ],
        'numeric-fixed-saved-mixin' => [
            <<<'SCSS'
            @use "sass:meta"; @use "sass:map"; @use "sass:list"; @mixin m($value:0) { value:ok; } .audit { @include meta.apply(meta.get-mixin("m"),("1":0)...); }
            SCSS,
            UnknownParameterException::class,
            <<<'RESULT'
            No parameter named $1.
            RESULT,
            null,
        ],
        'numeric-fixed-content' => [
            <<<'SCSS'
            @use "sass:meta"; @use "sass:map"; @use "sass:list"; @mixin m { @content(("1":0)...); } .audit { @include m using($value:0) { value:ok; } }
            SCSS,
            UnknownParameterException::class,
            <<<'RESULT'
            No parameter named $1.
            RESULT,
            null,
        ],
        'numeric-fixed-order' => [
            <<<'SCSS'
            @use "sass:meta"; @use "sass:map"; @use "sass:list"; @function f($value:0) { @return ok; } .audit { value:f(("2":false,"-1":null,"01":0)...); }
            SCSS,
            UnknownParameterException::class,
            <<<'RESULT'
            No parameters named $2, $-1 or $01.
            RESULT,
            null,
        ],
        'numeric-rest-function' => [
            <<<'SCSS'
            @use "sass:meta"; @use "sass:map"; @use "sass:list"; @function f($rest...) { @return meta.inspect(meta.keywords($rest)); } .audit { value:f(("1":false)...); }
            SCSS,
            null,
            <<<'RESULT'
            .audit {
              value: (1: false);
            }
            RESULT,
            <<<'RESULT'
            .audit{value:(1: false)}
            RESULT,
        ],
        'numeric-rest-mixin' => [
            <<<'SCSS'
            @use "sass:meta"; @use "sass:map"; @use "sass:list"; @mixin m($rest...) { value:meta.inspect(meta.keywords($rest)); } .audit { @include m(("0":null,"1":false,"-1":0)...); }
            SCSS,
            null,
            <<<'RESULT'
            .audit {
              value: (0: null, 1: false, -1: 0);
            }
            RESULT,
            <<<'RESULT'
            .audit{value:(0: null, 1: false, -1: 0)}
            RESULT,
        ],
        'numeric-rest-content' => [
            <<<'SCSS'
            @use "sass:meta"; @use "sass:map"; @use "sass:list"; @mixin m { @content(("1":"")...); } .audit { @include m using($rest...) { value:meta.inspect(meta.keywords($rest)); } }
            SCSS,
            null,
            <<<'RESULT'
            .audit {
              value: (1: "");
            }
            RESULT,
            <<<'RESULT'
            .audit{value:(1: "")}
            RESULT,
        ],
        'numeric-rest-saved-mixin' => [
            <<<'SCSS'
            @use "sass:meta"; @use "sass:map"; @use "sass:list"; @mixin m($rest...) { value:meta.inspect(meta.keywords($rest)); } .audit { @include meta.apply(meta.get-mixin("m"),("1":0)...); }
            SCSS,
            null,
            <<<'RESULT'
            .audit {
              value: (1: 0);
            }
            RESULT,
            <<<'RESULT'
            .audit{value:(1: 0)}
            RESULT,
        ],
        'numeric-rest-key-type' => [
            <<<'SCSS'
            @use "sass:meta"; @use "sass:map"; @use "sass:list"; @function f($rest...) { @return meta.type-of(list.nth(map.keys(meta.keywords($rest)),1)); } .audit { value:f(("1":false)...); }
            SCSS,
            null,
            <<<'RESULT'
            .audit {
              value: string;
            }
            RESULT,
            <<<'RESULT'
            .audit{value:string}
            RESULT,
        ],
        'numeric-rest-lookup' => [
            <<<'SCSS'
            @use "sass:meta"; @use "sass:map"; @use "sass:list"; @function f($rest...) { $keys:meta.keywords($rest); @return map.has-key($keys,"1"); } .audit { value:f(("1":false)...); }
            SCSS,
            null,
            <<<'RESULT'
            .audit {
              value: true;
            }
            RESULT,
            <<<'RESULT'
            .audit{value:true}
            RESULT,
        ],
        'numeric-forward-function' => [
            <<<'SCSS'
            @use "sass:meta"; @use "sass:map"; @use "sass:list"; @function target($rest...) { @return meta.inspect(meta.keywords($rest)); } @function forward($rest...) { @return target($rest...); } .audit { value:forward(("1":false)...); }
            SCSS,
            null,
            <<<'RESULT'
            .audit {
              value: (1: false);
            }
            RESULT,
            <<<'RESULT'
            .audit{value:(1: false)}
            RESULT,
        ],
        'numeric-forward-mixin' => [
            <<<'SCSS'
            @use "sass:meta"; @use "sass:map"; @use "sass:list"; @mixin target($rest...) { value:meta.inspect(meta.keywords($rest)); } @mixin forward($rest...) { @include target($rest...); } .audit { @include forward(("1":false)...); }
            SCSS,
            null,
            <<<'RESULT'
            .audit {
              value: (1: false);
            }
            RESULT,
            <<<'RESULT'
            .audit{value:(1: false)}
            RESULT,
        ],
        'numeric-forward-content' => [
            <<<'SCSS'
            @use "sass:meta"; @use "sass:map"; @use "sass:list"; @mixin emit($rest...) { @content($rest...); } .audit { @include emit(("1":false)...) using($rest...) { value:meta.inspect(meta.keywords($rest)); } }
            SCSS,
            null,
            <<<'RESULT'
            .audit {
              value: (1: false);
            }
            RESULT,
            <<<'RESULT'
            .audit{value:(1: false)}
            RESULT,
        ],
        'numeric-forward-fixed' => [
            <<<'SCSS'
            @use "sass:meta"; @use "sass:map"; @use "sass:list"; @function target($value:0) { @return ok; } @function forward($rest...) { @return target($rest...); } .audit { value:forward(("1":false)...); }
            SCSS,
            UnknownParameterException::class,
            <<<'RESULT'
            No parameter named $1.
            RESULT,
            null,
        ],
    ]));
});
