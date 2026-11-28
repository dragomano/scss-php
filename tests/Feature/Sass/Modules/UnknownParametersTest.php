<?php

declare(strict_types=1);

use Bugo\SCSS\Compiler;
use Bugo\SCSS\CompilerOptions;
use Bugo\SCSS\Exceptions\DuplicateArgumentException;
use Bugo\SCSS\Exceptions\MissingArgumentException;
use Bugo\SCSS\Exceptions\TooManyArgumentsException;
use Bugo\SCSS\Exceptions\UndefinedSymbolException;
use Bugo\SCSS\Exceptions\UnknownParameterException;
use Bugo\SCSS\Output\CustomOutputProfile;
use Bugo\SCSS\Output\OutputProfiles;
use Bugo\SCSS\Style;

describe('Unknown callable keyword parameters', function () {
    it('validates fixed signatures and preserves rest and compiler reuse', function (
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
                    '@mixin m($value) { value: $value; } .recovered { @include m($value:ok); }',
                ),
            )
                ->toEqualCss($style === Style::EXPANDED ? $recovered : '.recovered{value:ok}');

            return;
        }

        expect($compiler->compileString($source))->toEqualCss($expected);
    })->with([
        'unknown-function' => [
            <<<'SCSS'
            @use "sass:meta"; @function f($value:0) { @return ok; } .audit { value:f($extra:1); }
            SCSS,
            UnknownParameterException::class,
            <<<'RESULT'
            No parameter named $extra.
            RESULT,
            <<<'RESULT'
            No parameter named $extra.
            RESULT,
        ],
        'unknown-function-reference' => [
            <<<'SCSS'
            @use "sass:meta"; @function f($value:0) { @return ok; } .audit { value:meta.call(meta.get-function("f"),$extra:1); }
            SCSS,
            UnknownParameterException::class,
            <<<'RESULT'
            No parameter named $extra.
            RESULT,
            <<<'RESULT'
            No parameter named $extra.
            RESULT,
        ],
        'unknown-function-zero' => [
            <<<'SCSS'
            @use "sass:meta"; @function f() { @return ok; } .audit { value:f($extra:1); }
            SCSS,
            UnknownParameterException::class,
            <<<'RESULT'
            No parameter named $extra.
            RESULT,
            <<<'RESULT'
            No parameter named $extra.
            RESULT,
        ],
        'unknown-mixin' => [
            <<<'SCSS'
            @use "sass:meta"; @mixin m($value:0) { value:ok; } .audit { @include m($extra:1); }
            SCSS,
            UnknownParameterException::class,
            <<<'RESULT'
            No parameter named $extra.
            RESULT,
            <<<'RESULT'
            No parameter named $extra.
            RESULT,
        ],
        'unknown-mixin-reference' => [
            <<<'SCSS'
            @use "sass:meta"; @mixin m($value:0) { value:ok; } .audit { @include meta.apply(meta.get-mixin("m"),$extra:1); }
            SCSS,
            UnknownParameterException::class,
            <<<'RESULT'
            No parameter named $extra.
            RESULT,
            <<<'RESULT'
            No parameter named $extra.
            RESULT,
        ],
        'unknown-mixin-zero' => [
            <<<'SCSS'
            @use "sass:meta"; @mixin m { value:ok; } .audit { @include m($extra:1); }
            SCSS,
            UnknownParameterException::class,
            <<<'RESULT'
            No parameter named $extra.
            RESULT,
            <<<'RESULT'
            No parameter named $extra.
            RESULT,
        ],
        'unknown-content' => [
            <<<'SCSS'
            @use "sass:meta"; @mixin m { @content($extra:1); } .audit { @include m using($value:0) { value:ok; } }
            SCSS,
            UnknownParameterException::class,
            <<<'RESULT'
            No parameter named $extra.
            RESULT,
            <<<'RESULT'
            No parameter named $extra.
            RESULT,
        ],
        'unknown-content-empty' => [
            <<<'SCSS'
            @use "sass:meta"; @mixin m { @content($extra:1); } @include m using($value:0) {}
            SCSS,
            UnknownParameterException::class,
            <<<'RESULT'
            No parameter named $extra.
            RESULT,
            <<<'RESULT'
            No parameter named $extra.
            RESULT,
        ],
        'unknown-content-zero' => [
            <<<'SCSS'
            @use "sass:meta"; @mixin m { @content($extra:1); } .audit { @include m { value:ok; } }
            SCSS,
            UnknownParameterException::class,
            <<<'RESULT'
            No parameter named $extra.
            RESULT,
            <<<'RESULT'
            No parameter named $extra.
            RESULT,
        ],
        'unknown-two' => [
            <<<'SCSS'
            @use "sass:meta"; @function f($value:0) { @return ok; } .audit { value:f($second:2,$first:1); }
            SCSS,
            UnknownParameterException::class,
            <<<'RESULT'
            No parameters named $second or $first.
            RESULT,
            <<<'RESULT'
            No parameters named $second or $first.
            RESULT,
        ],
        'unknown-three' => [
            <<<'SCSS'
            @use "sass:meta"; @function f($value:0) { @return ok; } .audit { value:f($third:3,$first:1,$second:2); }
            SCSS,
            UnknownParameterException::class,
            <<<'RESULT'
            No parameters named $third, $first or $second.
            RESULT,
            <<<'RESULT'
            No parameters named $third, $first or $second.
            RESULT,
        ],
        'unknown-spelling' => [
            <<<'SCSS'
            @use "sass:meta"; @function f($value:0) { @return ok; } .audit { value:f($FoO_bar:1); }
            SCSS,
            UnknownParameterException::class,
            <<<'RESULT'
            No parameter named $FoO-bar.
            RESULT,
            <<<'RESULT'
            No parameter named $FoO-bar.
            RESULT,
        ],
        'unknown-unicode' => [
            <<<'SCSS'
            @use "sass:meta"; @mixin m($value:0) { value:ok; } .audit { @include m($имя_параметра:1); }
            SCSS,
            UnknownParameterException::class,
            <<<'RESULT'
            No parameter named $имя-параметра.
            RESULT,
            <<<'RESULT'
            No parameter named $имя-параметра.
            RESULT,
        ],
        'unknown-map-spread' => [
            <<<'SCSS'
            @use "sass:meta"; @mixin m($value:0) { value:ok; } .audit { @include m((extra:1)...); }
            SCSS,
            UnknownParameterException::class,
            <<<'RESULT'
            No parameter named $extra.
            RESULT,
            <<<'RESULT'
            No parameter named $extra.
            RESULT,
        ],
        'unknown-map-spelling' => [
            <<<'SCSS'
            @use "sass:meta"; @function f($value:0) { @return ok; } .audit { value:f(("foo_bar":1)...); }
            SCSS,
            UnknownParameterException::class,
            <<<'RESULT'
            No parameter named $
            RESULT,
            <<<'RESULT'
            No parameter named $
            RESULT,
        ],
        'unknown-null' => [
            <<<'SCSS'
            @use "sass:meta"; @function f($value:0) { @return ok; } .audit { value:f($extra:null); }
            SCSS,
            UnknownParameterException::class,
            <<<'RESULT'
            No parameter named $extra.
            RESULT,
            <<<'RESULT'
            No parameter named $extra.
            RESULT,
        ],
        'unknown-false' => [
            <<<'SCSS'
            @use "sass:meta"; @mixin m($value:0) { value:ok; } .audit { @include m($extra:false); }
            SCSS,
            UnknownParameterException::class,
            <<<'RESULT'
            No parameter named $extra.
            RESULT,
            <<<'RESULT'
            No parameter named $extra.
            RESULT,
        ],
        'unknown-zero-value' => [
            <<<'SCSS'
            @use "sass:meta"; @mixin m($value:0) { value:ok; } .audit { @include m($extra:0); }
            SCSS,
            UnknownParameterException::class,
            <<<'RESULT'
            No parameter named $extra.
            RESULT,
            <<<'RESULT'
            No parameter named $extra.
            RESULT,
        ],
        'unknown-empty-value' => [
            <<<'SCSS'
            @use "sass:meta"; @mixin m($value:0) { value:ok; } .audit { @include m($extra:""); }
            SCSS,
            UnknownParameterException::class,
            <<<'RESULT'
            No parameter named $extra.
            RESULT,
            <<<'RESULT'
            No parameter named $extra.
            RESULT,
        ],
        'unknown-missing-priority' => [
            <<<'SCSS'
            @use "sass:meta"; @function f($value) { @return ok; } .audit { value:f($extra:1); }
            SCSS,
            MissingArgumentException::class,
            <<<'RESULT'
            Missing argument $value.
            RESULT,
            <<<'RESULT'
            Missing argument $value.
            RESULT,
        ],
        'unknown-duplicate-priority' => [
            <<<'SCSS'
            @use "sass:meta"; @function f($value) { @return ok; } .audit { value:f(1,$value:2,$extra:3); }
            SCSS,
            DuplicateArgumentException::class,
            <<<'RESULT'
            Argument $value was passed both by position and by name.
            RESULT,
            <<<'RESULT'
            Argument $value was passed both by position and by name.
            RESULT,
        ],
        'unknown-maximum-priority' => [
            <<<'SCSS'
            @use "sass:meta"; @function f($value:0) { @return ok; } .audit { value:f(1,2,$extra:3); }
            SCSS,
            TooManyArgumentsException::class,
            <<<'RESULT'
            Only 1 positional argument allowed, but 2 were passed.
            RESULT,
            <<<'RESULT'
            Only 1 positional argument allowed, but 2 were passed.
            RESULT,
        ],
        'unknown-default-priority' => [
            <<<'SCSS'
            @use "sass:meta"; @function fail() { @error "default evaluated"; } @function f($value:fail()) { @return ok; } .audit { value:f($extra:1); }
            SCSS,
            UnknownParameterException::class,
            <<<'RESULT'
            No parameter named $extra.
            RESULT,
            <<<'RESULT'
            No parameter named $extra.
            RESULT,
        ],
        'unknown-mixin-body-priority' => [
            <<<'SCSS'
            @use "sass:meta"; @mixin m($value:0) { @error "body executed"; } @include m($extra:1);
            SCSS,
            UnknownParameterException::class,
            <<<'RESULT'
            No parameter named $extra.
            RESULT,
            <<<'RESULT'
            No parameter named $extra.
            RESULT,
        ],
        'unknown-content-body-priority' => [
            <<<'SCSS'
            @use "sass:meta"; @mixin m { @content($extra:1); } @include m using($value:0) { @error "body executed"; }
            SCSS,
            UnknownParameterException::class,
            <<<'RESULT'
            No parameter named $extra.
            RESULT,
            <<<'RESULT'
            No parameter named $extra.
            RESULT,
        ],
        'unknown-raw-error-priority' => [
            <<<'SCSS'
            @use "sass:meta"; @mixin m($value:0) {} @include m($extra:$missing);
            SCSS,
            UndefinedSymbolException::class,
            <<<'RESULT'
            Undefined variable: $missing
            RESULT,
            <<<'RESULT'
            Undefined variable: $missing
            RESULT,
        ],
        'unknown-valid-fixed' => [
            <<<'SCSS'
            @use "sass:meta"; @function f($foo_bar:1) { @return $foo_bar; } @mixin m($foo_bar:1) { mixin:$foo_bar; } @mixin emit { @content($foo-bar:3); } .audit { function:f($foo-bar:2); @include m($foo-bar:4); @include emit using($foo_bar:1) { content:$foo_bar; } }
            SCSS,
            null,
            <<<'RESULT'
            .audit {
              function: 2;
              mixin: 4;
              content: 3;
            }
            RESULT,
            <<<'RESULT'
            .audit{function:2;mixin:4;content:3}
            RESULT,
        ],
        'unknown-valid-rest-keywords' => [
            <<<'SCSS'
            @use "sass:meta"; @function f($value:0,$rest...) { @return meta.inspect(meta.keywords($rest)); } @mixin m($value:0,$rest...) { mixin:meta.inspect(meta.keywords($rest)); } @mixin emit { @content($extra:3); } .audit { function:f($extra:1); @include m($extra:2); @include emit using($value:0,$rest...) { content:meta.inspect(meta.keywords($rest)); } }
            SCSS,
            null,
            <<<'RESULT'
            .audit {
              function: (extra: 1);
              mixin: (extra: 2);
              content: (extra: 3);
            }
            RESULT,
            <<<'RESULT'
            .audit{function:(extra:1);mixin:(extra:2);content:(extra:3)}
            RESULT,
        ],
        'unknown-valid-rest-forward' => [
            <<<'SCSS'
            @use "sass:meta"; @mixin target($value) { value:$value; } @mixin forward($rest...) { @include target($rest...); } .audit { @include forward($value:7); }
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
        'unknown-valid-no-content' => [
            <<<'SCSS'
            @use "sass:meta"; @mixin m { @content($extra:1); } .audit { @include m; value:ok; }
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
    ])->with([Style::EXPANDED, Style::COMPRESSED]);
});
