<?php

declare(strict_types=1);

use Bugo\SCSS\Compiler;
use Bugo\SCSS\CompilerOptions;
use Bugo\SCSS\Exceptions\DuplicateArgumentException;
use Bugo\SCSS\Exceptions\MissingArgumentException;
use Bugo\SCSS\Exceptions\UndefinedSymbolException;
use Bugo\SCSS\Style;

describe('Required callable parameters', function () {
    it('validates parameters before defaults and preserves compiler reuse', function (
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
            $recovered = /** @lang text */ <<<'CSS'
            .recovered {
              value: ok;
            }
            CSS;
            expect(
                $compiler->compileString(
                    '@mixin m($value) { value: $value; } .recovered { @include m(ok); }',
                ),
            )
                ->toEqualCss($style === Style::EXPANDED ? $recovered : '.recovered{value:ok}');

            return;
        }

        expect($compiler->compileString($source))->toEqualCss($expected);
    })->with([
        'required-function' => [
            <<<'SCSS'
            @use "sass:meta"; @function f($value) { @return ok; } .audit { value:f(); }
            SCSS,
            MissingArgumentException::class,
            <<<'RESULT'
            Missing argument $value.
            RESULT,
            <<<'RESULT'
            Missing argument $value.
            RESULT,
        ],
        'required-function-reference' => [
            <<<'SCSS'
            @use "sass:meta"; @function f($value) { @return ok; } .audit { value:meta.call(meta.get-function("f")); }
            SCSS,
            MissingArgumentException::class,
            <<<'RESULT'
            Missing argument $value.
            RESULT,
            <<<'RESULT'
            Missing argument $value.
            RESULT,
        ],
        'required-function-spelling' => [
            <<<'SCSS'
            @use "sass:meta"; @function f($FoO_bar) { @return ok; } .audit { value:f(); }
            SCSS,
            MissingArgumentException::class,
            <<<'RESULT'
            Missing argument $FoO_bar.
            RESULT,
            <<<'RESULT'
            Missing argument $FoO_bar.
            RESULT,
        ],
        'required-function-rest' => [
            <<<'SCSS'
            @use "sass:meta"; @function f($value,$rest...) { @return ok; } .audit { value:f(); }
            SCSS,
            MissingArgumentException::class,
            <<<'RESULT'
            Missing argument $value.
            RESULT,
            <<<'RESULT'
            Missing argument $value.
            RESULT,
        ],
        'required-mixin' => [
            <<<'SCSS'
            @use "sass:meta"; @mixin m($value) { value:ok; } .audit { @include m(); }
            SCSS,
            MissingArgumentException::class,
            <<<'RESULT'
            Missing argument $value.
            RESULT,
            <<<'RESULT'
            Missing argument $value.
            RESULT,
        ],
        'required-mixin-reference' => [
            <<<'SCSS'
            @use "sass:meta"; @mixin m($value) { value:ok; } .audit { @include meta.apply(meta.get-mixin("m")); }
            SCSS,
            MissingArgumentException::class,
            <<<'RESULT'
            Missing argument $value.
            RESULT,
            <<<'RESULT'
            Missing argument $value.
            RESULT,
        ],
        'required-mixin-captured' => [
            <<<'SCSS'
            @use "sass:meta"; $value:outer; @mixin m($value) { value:$value; } .audit { @include m(); }
            SCSS,
            MissingArgumentException::class,
            <<<'RESULT'
            Missing argument $value.
            RESULT,
            <<<'RESULT'
            Missing argument $value.
            RESULT,
        ],
        'required-mixin-spelling' => [
            <<<'SCSS'
            @use "sass:meta"; @mixin m($FoO_bar) { value:ok; } .audit { @include m(); }
            SCSS,
            MissingArgumentException::class,
            <<<'RESULT'
            Missing argument $FoO_bar.
            RESULT,
            <<<'RESULT'
            Missing argument $FoO_bar.
            RESULT,
        ],
        'required-mixin-rest' => [
            <<<'SCSS'
            @use "sass:meta"; @mixin m($value,$rest...) { value:ok; } .audit { @include m(); }
            SCSS,
            MissingArgumentException::class,
            <<<'RESULT'
            Missing argument $value.
            RESULT,
            <<<'RESULT'
            Missing argument $value.
            RESULT,
        ],
        'required-content' => [
            <<<'SCSS'
            @use "sass:meta"; @mixin m { @content; } .audit { @include m using($value) { value:ok; } }
            SCSS,
            MissingArgumentException::class,
            <<<'RESULT'
            Missing argument $value.
            RESULT,
            <<<'RESULT'
            Missing argument $value.
            RESULT,
        ],
        'required-content-empty' => [
            <<<'SCSS'
            @use "sass:meta"; @mixin m { @content; } @include m using($value) {}
            SCSS,
            MissingArgumentException::class,
            <<<'RESULT'
            Missing argument $value.
            RESULT,
            <<<'RESULT'
            Missing argument $value.
            RESULT,
        ],
        'required-content-captured' => [
            <<<'SCSS'
            @use "sass:meta"; $value:outer; @mixin m { @content; } .audit { @include m using($value) { value:$value; } }
            SCSS,
            MissingArgumentException::class,
            <<<'RESULT'
            Missing argument $value.
            RESULT,
            <<<'RESULT'
            Missing argument $value.
            RESULT,
        ],
        'required-content-spelling' => [
            <<<'SCSS'
            @use "sass:meta"; @mixin m { @content; } .audit { @include m using($FoO_bar) { value:ok; } }
            SCSS,
            MissingArgumentException::class,
            <<<'RESULT'
            Missing argument $FoO_bar.
            RESULT,
            <<<'RESULT'
            Missing argument $FoO_bar.
            RESULT,
        ],
        'required-content-rest' => [
            <<<'SCSS'
            @use "sass:meta"; @mixin m { @content; } .audit { @include m using($value,$rest...) { value:ok; } }
            SCSS,
            MissingArgumentException::class,
            <<<'RESULT'
            Missing argument $value.
            RESULT,
            <<<'RESULT'
            Missing argument $value.
            RESULT,
        ],
        'required-function-named-later' => [
            <<<'SCSS'
            @use "sass:meta"; @function f($first,$second) { @return ok; } .audit { value:f($second:2); }
            SCSS,
            MissingArgumentException::class,
            <<<'RESULT'
            Missing argument $first.
            RESULT,
            <<<'RESULT'
            Missing argument $first.
            RESULT,
        ],
        'required-mixin-named-later' => [
            <<<'SCSS'
            @use "sass:meta"; @mixin m($first,$second) { value:ok; } .audit { @include m($second:2); }
            SCSS,
            MissingArgumentException::class,
            <<<'RESULT'
            Missing argument $first.
            RESULT,
            <<<'RESULT'
            Missing argument $first.
            RESULT,
        ],
        'required-content-named-later' => [
            <<<'SCSS'
            @use "sass:meta"; @mixin m { @content($second:2); } .audit { @include m using($first,$second) { value:ok; } }
            SCSS,
            MissingArgumentException::class,
            <<<'RESULT'
            Missing argument $first.
            RESULT,
            <<<'RESULT'
            Missing argument $first.
            RESULT,
        ],
        'required-mixin-body-priority' => [
            <<<'SCSS'
            @use "sass:meta"; @mixin m($value) { @error "body executed"; } @include m();
            SCSS,
            MissingArgumentException::class,
            <<<'RESULT'
            Missing argument $value.
            RESULT,
            <<<'RESULT'
            Missing argument $value.
            RESULT,
        ],
        'required-content-body-priority' => [
            <<<'SCSS'
            @use "sass:meta"; @mixin m { @content; } @include m using($value) { @error "body executed"; }
            SCSS,
            MissingArgumentException::class,
            <<<'RESULT'
            Missing argument $value.
            RESULT,
            <<<'RESULT'
            Missing argument $value.
            RESULT,
        ],
        'required-function-body-priority' => [
            <<<'SCSS'
            @use "sass:meta"; @function f($value) { @error "body executed"; } .audit { value:f(); }
            SCSS,
            MissingArgumentException::class,
            <<<'RESULT'
            Missing argument $value.
            RESULT,
            <<<'RESULT'
            Missing argument $value.
            RESULT,
        ],
        'required-mixin-raw-argument-error' => [
            <<<'SCSS'
            @use "sass:meta"; @mixin m($value) {} @include m($other:$missing);
            SCSS,
            UndefinedSymbolException::class,
            <<<'RESULT'
            Undefined variable: $missing
            RESULT,
            <<<'RESULT'
            Undefined variable: $missing
            RESULT,
        ],
        'required-function-default-order' => [
            <<<'SCSS'
            @use "sass:meta"; @function fail() { @error "default evaluated"; } @function f($optional:fail(),$required) { @return ok; } .audit { value:f(); }
            SCSS,
            MissingArgumentException::class,
            <<<'RESULT'
            Missing argument $required.
            RESULT,
            <<<'RESULT'
            Missing argument $required.
            RESULT,
        ],
        'required-mixin-default-order' => [
            <<<'SCSS'
            @use "sass:meta"; @function fail() { @error "default evaluated"; } @mixin m($optional:fail(),$required) { value:ok; } @include m();
            SCSS,
            MissingArgumentException::class,
            <<<'RESULT'
            Missing argument $required.
            RESULT,
            <<<'RESULT'
            Missing argument $required.
            RESULT,
        ],
        'required-content-default-order' => [
            <<<'SCSS'
            @use "sass:meta"; @function fail() { @error "default evaluated"; } @mixin m { @content; } @include m using($optional:fail(),$required) { value:ok; }
            SCSS,
            MissingArgumentException::class,
            <<<'RESULT'
            Missing argument $required.
            RESULT,
            <<<'RESULT'
            Missing argument $required.
            RESULT,
        ],
        'required-valid-null' => [
            <<<'SCSS'
            @use "sass:meta"; @function f($value) { @return meta.type-of($value); } @mixin m($value) { mixin:meta.type-of($value); } @mixin emit { @content(null); } .audit { function:f(null); @include m(null); @include emit using($value) { content:meta.type-of($value); } }
            SCSS,
            null,
            <<<'RESULT'
            .audit {
              function: null;
              mixin: null;
              content: null;
            }
            RESULT,
            <<<'RESULT'
            .audit{function:null;mixin:null;content:null}
            RESULT,
        ],
        'required-valid-falsy' => [
            <<<'SCSS'
            @use "sass:meta"; @function f($value) { @return meta.inspect($value); } @mixin m($value) { mixin:meta.inspect($value); } @mixin emit { @content(""); } .audit { function:f(false); @include m(0); @include emit using($value) { content:meta.inspect($value); } }
            SCSS,
            null,
            <<<'RESULT'
            .audit {
              function: false;
              mixin: 0;
              content: "";
            }
            RESULT,
            <<<'RESULT'
            .audit{function:false;mixin:0;content:""}
            RESULT,
        ],
        'required-valid-default-null' => [
            <<<'SCSS'
            @use "sass:meta"; @function f($value:null) { @return meta.type-of($value); } @mixin m($value:null) { mixin:meta.type-of($value); } @mixin emit { @content; } .audit { function:f(); @include m(); @include emit using($value:null) { content:meta.type-of($value); } }
            SCSS,
            null,
            <<<'RESULT'
            .audit {
              function: null;
              mixin: null;
              content: null;
            }
            RESULT,
            <<<'RESULT'
            .audit{function:null;mixin:null;content:null}
            RESULT,
        ],
        'required-valid-named-normalization' => [
            <<<'SCSS'
            @use "sass:meta"; @function f($foo_bar) { @return $foo_bar; } @mixin m($foo_bar) { mixin:$foo_bar; } @mixin emit { @content($foo-bar:3); } .audit { function:f($foo-bar:1); @include m($foo-bar:2); @include emit using($foo_bar) { content:$foo_bar; } }
            SCSS,
            null,
            <<<'RESULT'
            .audit {
              function: 1;
              mixin: 2;
              content: 3;
            }
            RESULT,
            <<<'RESULT'
            .audit{function:1;mixin:2;content:3}
            RESULT,
        ],
        'required-valid-default-dependency' => [
            <<<'SCSS'
            @use "sass:meta"; @function f($first:2,$second:$first + 1) { @return $second; } @mixin m($first:2,$second:$first + 1) { mixin:$second; } @mixin emit { @content; } .audit { function:f(); @include m(); @include emit using($first:2,$second:$first + 1) { content:$second; } }
            SCSS,
            null,
            <<<'RESULT'
            .audit {
              function: 3;
              mixin: 3;
              content: 3;
            }
            RESULT,
            <<<'RESULT'
            .audit{function:3;mixin:3;content:3}
            RESULT,
        ],
        'required-valid-rest-only' => [
            <<<'SCSS'
            @use "sass:meta"; @function f($rest...) { @return length($rest); } @mixin m($rest...) { mixin:length($rest); } @mixin emit { @content; } .audit { function:f(); @include m(); @include emit using($rest...) { content:length($rest); } }
            SCSS,
            null,
            <<<'RESULT'
            .audit {
              function: 0;
              mixin: 0;
              content: 0;
            }
            RESULT,
            <<<'RESULT'
            .audit{function:0;mixin:0;content:0}
            RESULT,
        ],
        'required-valid-missing-content' => [
            <<<'SCSS'
            @use "sass:meta"; @mixin m { @content; } .audit { @include m(); value:ok; }
            SCSS,
            null,
            <<<'RESULT'
            .audit {
              value: ok;
            }
            RESULT,
            <<<'RESULT'
            .audit{value:ok}
            RESULT,
        ],
        'required-function-conflict-priority' => [
            <<<'SCSS'
            @use "sass:meta"; @function f($first,$second) { @return ok; } .audit { value:f(1,$first:2); }
            SCSS,
            DuplicateArgumentException::class,
            <<<'RESULT'
            Argument $first was passed both by position and by name.
            RESULT,
            <<<'RESULT'
            Argument $first was passed both by position and by name.
            RESULT,
        ],
        'required-mixin-conflict-priority' => [
            <<<'SCSS'
            @use "sass:meta"; @mixin m($first,$second) { value:ok; } @include m(1,$first:2);
            SCSS,
            DuplicateArgumentException::class,
            <<<'RESULT'
            Argument $first was passed both by position and by name.
            RESULT,
            <<<'RESULT'
            Argument $first was passed both by position and by name.
            RESULT,
        ],
        'required-content-conflict-priority' => [
            <<<'SCSS'
            @use "sass:meta"; @mixin m { @content(1,$first:2); } @include m using($first,$second) { value:ok; }
            SCSS,
            DuplicateArgumentException::class,
            <<<'RESULT'
            Argument $first was passed both by position and by name.
            RESULT,
            <<<'RESULT'
            Argument $first was passed both by position and by name.
            RESULT,
        ],
        'required-valid-default-later-bound' => [
            <<<'SCSS'
            @use "sass:meta"; $later:outer; @function f($first:$later,$later:inner) { @return $first; } @mixin m($first:$later,$later:inner) { mixin:$first; } .audit { function:f($later:provided); @include m($later:provided); }
            SCSS,
            null,
            <<<'RESULT'
            .audit {
              function: outer;
              mixin: outer;
            }
            RESULT,
            <<<'RESULT'
            .audit{function:outer;mixin:outer}
            RESULT,
        ],
    ])->with([Style::EXPANDED, Style::COMPRESSED]);
});
