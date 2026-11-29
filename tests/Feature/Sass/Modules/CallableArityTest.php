<?php

declare(strict_types=1);

use Bugo\SCSS\Compiler;
use Bugo\SCSS\CompilerOptions;
use Bugo\SCSS\Output\CustomOutputProfile;
use Bugo\SCSS\Output\OutputProfiles;
use Bugo\SCSS\Style;

describe('Callable positional limits', function () {
    it('validates fixed signatures and preserves legal calls and compiler reuse', function (
        string $source,
        string $expanded,
        string $compressed,
        ?string $exception,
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
            expect($compiler->compileString('.recovered { value: ok; }'))
                ->toEqualCss($style === Style::EXPANDED ? $recovered : '.recovered{value:ok}');

            return;
        }

        expect($compiler->compileString($source))->toEqualCss($expected);
    })->with([
        'arity-function-zero' => [
            <<<'SCSS'
            @use "sass:meta"; @function f() { @return ok; } .audit { value:f(1); }
            SCSS,
            <<<'RESULT'
            Only 0 arguments allowed, but 1 was passed.
            RESULT,
            <<<'RESULT'
            Only 0 arguments allowed, but 1 was passed.
            RESULT,
            \Bugo\SCSS\Exceptions\TooManyArgumentsException::class,
        ],
        'arity-function-one' => [
            <<<'SCSS'
            @use "sass:meta"; @function f($x) { @return $x; } .audit { value:f(1,2); }
            SCSS,
            <<<'RESULT'
            Only 1 argument allowed, but 2 were passed.
            RESULT,
            <<<'RESULT'
            Only 1 argument allowed, but 2 were passed.
            RESULT,
            \Bugo\SCSS\Exceptions\TooManyArgumentsException::class,
        ],
        'arity-function-default' => [
            <<<'SCSS'
            @use "sass:meta"; @function f($x:0,$y:0) { @return $x + $y; } .audit { value:f(1,2,3); }
            SCSS,
            <<<'RESULT'
            Only 2 arguments allowed, but 3 were passed.
            RESULT,
            <<<'RESULT'
            Only 2 arguments allowed, but 3 were passed.
            RESULT,
            \Bugo\SCSS\Exceptions\TooManyArgumentsException::class,
        ],
        'arity-function-spread' => [
            <<<'SCSS'
            @use "sass:meta"; @function f($x) { @return $x; } .audit { value:f((1,2)...); }
            SCSS,
            <<<'RESULT'
            Only 1 argument allowed, but 2 were passed.
            RESULT,
            <<<'RESULT'
            Only 1 argument allowed, but 2 were passed.
            RESULT,
            \Bugo\SCSS\Exceptions\TooManyArgumentsException::class,
        ],
        'arity-function-reference' => [
            <<<'SCSS'
            @use "sass:meta"; @function f($x) { @return $x; } .audit { value:meta.call(meta.get-function("f"),1,2); }
            SCSS,
            <<<'RESULT'
            Only 1 argument allowed, but 2 were passed.
            RESULT,
            <<<'RESULT'
            Only 1 argument allowed, but 2 were passed.
            RESULT,
            \Bugo\SCSS\Exceptions\TooManyArgumentsException::class,
        ],
        'arity-mixin-zero' => [
            <<<'SCSS'
            @use "sass:meta"; @mixin m { value:ok; } .audit { @include m(1); }
            SCSS,
            <<<'RESULT'
            Only 0 arguments allowed, but 1 was passed.
            RESULT,
            <<<'RESULT'
            Only 0 arguments allowed, but 1 was passed.
            RESULT,
            \Bugo\SCSS\Exceptions\TooManyArgumentsException::class,
        ],
        'arity-mixin-one' => [
            <<<'SCSS'
            @use "sass:meta"; @mixin m($x) { value:$x; } .audit { @include m(1,2); }
            SCSS,
            <<<'RESULT'
            Only 1 argument allowed, but 2 were passed.
            RESULT,
            <<<'RESULT'
            Only 1 argument allowed, but 2 were passed.
            RESULT,
            \Bugo\SCSS\Exceptions\TooManyArgumentsException::class,
        ],
        'arity-mixin-default' => [
            <<<'SCSS'
            @use "sass:meta"; @mixin m($x:0,$y:0) { value:$x + $y; } .audit { @include m(1,2,3); }
            SCSS,
            <<<'RESULT'
            Only 2 arguments allowed, but 3 were passed.
            RESULT,
            <<<'RESULT'
            Only 2 arguments allowed, but 3 were passed.
            RESULT,
            \Bugo\SCSS\Exceptions\TooManyArgumentsException::class,
        ],
        'arity-mixin-reference' => [
            <<<'SCSS'
            @use "sass:meta"; @mixin m($x) { value:$x; } .audit { @include meta.apply(meta.get-mixin("m"),1,2); }
            SCSS,
            <<<'RESULT'
            Only 1 argument allowed, but 2 were passed.
            RESULT,
            <<<'RESULT'
            Only 1 argument allowed, but 2 were passed.
            RESULT,
            \Bugo\SCSS\Exceptions\TooManyArgumentsException::class,
        ],
        'arity-content-one' => [
            <<<'SCSS'
            @use "sass:meta"; @mixin m { @content(1,2); } .audit { @include m using($x) { value:$x; } }
            SCSS,
            <<<'RESULT'
            Only 1 argument allowed, but 2 were passed.
            RESULT,
            <<<'RESULT'
            Only 1 argument allowed, but 2 were passed.
            RESULT,
            \Bugo\SCSS\Exceptions\TooManyArgumentsException::class,
        ],
        'arity-content-zero' => [
            <<<'SCSS'
            @use "sass:meta"; @mixin m { @content(1); } .audit { @include m { value:ok; } }
            SCSS,
            <<<'RESULT'
            Only 0 arguments allowed, but 1 was passed.
            RESULT,
            <<<'RESULT'
            Only 0 arguments allowed, but 1 was passed.
            RESULT,
            \Bugo\SCSS\Exceptions\TooManyArgumentsException::class,
        ],
        'arity-content-empty' => [
            <<<'SCSS'
            @use "sass:meta"; @mixin m { @content(1); } @include m {}
            SCSS,
            <<<'RESULT'
            Only 0 arguments allowed, but 1 was passed.
            RESULT,
            <<<'RESULT'
            Only 0 arguments allowed, but 1 was passed.
            RESULT,
            \Bugo\SCSS\Exceptions\TooManyArgumentsException::class,
        ],
        'arity-content-default' => [
            <<<'SCSS'
            @use "sass:meta"; @mixin m { @content(1,2,3); } .audit { @include m using($x:0,$y:0) { value:$x + $y; } }
            SCSS,
            <<<'RESULT'
            Only 2 arguments allowed, but 3 were passed.
            RESULT,
            <<<'RESULT'
            Only 2 arguments allowed, but 3 were passed.
            RESULT,
            \Bugo\SCSS\Exceptions\TooManyArgumentsException::class,
        ],
        'arity-priority-duplicate' => [
            <<<'SCSS'
            @use "sass:meta"; @function f($x) { @return $x; } .audit { value:f(1,2,$x:3); }
            SCSS,
            <<<'RESULT'
            Argument $x was passed both by position and by name.
            RESULT,
            <<<'RESULT'
            Argument $x was passed both by position and by name.
            RESULT,
            \Bugo\SCSS\Exceptions\DuplicateArgumentException::class,
        ],
        'arity-priority-unknown' => [
            <<<'SCSS'
            @use "sass:meta"; @function f($x) { @return $x; } .audit { value:f(1,2,$unknown:3); }
            SCSS,
            <<<'RESULT'
            Only 1 positional argument allowed, but 2 were passed.
            RESULT,
            <<<'RESULT'
            Only 1 positional argument allowed, but 2 were passed.
            RESULT,
            \Bugo\SCSS\Exceptions\TooManyArgumentsException::class,
        ],
        'arity-mixin-body-priority' => [
            <<<'SCSS'
            @use "sass:meta"; @mixin m($x) { @error "body executed"; } .audit { @include m(1,2); }
            SCSS,
            <<<'RESULT'
            Only 1 argument allowed, but 2 were passed.
            RESULT,
            <<<'RESULT'
            Only 1 argument allowed, but 2 were passed.
            RESULT,
            \Bugo\SCSS\Exceptions\TooManyArgumentsException::class,
        ],
        'arity-function-body-priority' => [
            <<<'SCSS'
            @use "sass:meta"; @function f($x) { @error "body executed"; } .audit { value:f(1,2); }
            SCSS,
            <<<'RESULT'
            Only 1 argument allowed, but 2 were passed.
            RESULT,
            <<<'RESULT'
            Only 1 argument allowed, but 2 were passed.
            RESULT,
            \Bugo\SCSS\Exceptions\TooManyArgumentsException::class,
        ],
        'arity-content-body-priority' => [
            <<<'SCSS'
            @use "sass:meta"; @mixin m { @content(1,2); } .audit { @include m using($x) { @error "body executed"; } }
            SCSS,
            <<<'RESULT'
            Only 1 argument allowed, but 2 were passed.
            RESULT,
            <<<'RESULT'
            Only 1 argument allowed, but 2 were passed.
            RESULT,
            \Bugo\SCSS\Exceptions\TooManyArgumentsException::class,
        ],
        'arity-valid-rest' => [
            <<<'SCSS'
            @use "sass:meta"; @function f($x,$args...) { @return meta.inspect($args); } .audit { value:f(1,2,3); }
            SCSS,
            <<<'RESULT'
            .audit {
              value: 2, 3;
            }
            RESULT,
            <<<'RESULT'
            .audit{value:2,3}
            RESULT,
            null,
        ],
        'arity-valid-mixin-rest' => [
            <<<'SCSS'
            @use "sass:meta"; @mixin m($x,$args...) { value:meta.inspect($args); } .audit { @include m(1,2,3); }
            SCSS,
            <<<'RESULT'
            .audit {
              value: 2, 3;
            }
            RESULT,
            <<<'RESULT'
            .audit{value:2,3}
            RESULT,
            null,
        ],
        'arity-valid-content-rest' => [
            <<<'SCSS'
            @use "sass:meta"; @mixin m { @content(1,2,3); } .audit { @include m using($x,$args...) { value:meta.inspect($args); } }
            SCSS,
            <<<'RESULT'
            .audit {
              value: 2, 3;
            }
            RESULT,
            <<<'RESULT'
            .audit{value:2,3}
            RESULT,
            null,
        ],
        'arity-valid-fixed' => [
            <<<'SCSS'
            @use "sass:meta"; @function f($x:1,$y:2) { @return $x + $y; } .audit { value:f(3,$y:4); }
            SCSS,
            <<<'RESULT'
            .audit {
              value: 7;
            }
            RESULT,
            <<<'RESULT'
            .audit{value:7}
            RESULT,
            null,
        ],
        'arity-valid-no-content' => [
            <<<'SCSS'
            @use "sass:meta"; @mixin m { @content(1,2); } .audit { @include m; value:ok; }
            SCSS,
            <<<'RESULT'
            .audit {
              value: ok;
            }
            RESULT,
            <<<'RESULT'
            .audit{value:ok}
            RESULT,
            null,
        ],
    ])->with([
        'expanded'   => Style::EXPANDED,
        'compressed' => Style::COMPRESSED,
    ]);
});
