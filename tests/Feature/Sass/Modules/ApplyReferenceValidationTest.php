<?php

declare(strict_types=1);

use Bugo\SCSS\Compiler;
use Bugo\SCSS\CompilerOptions;
use Bugo\SCSS\Exceptions\DuplicateArgumentException;
use Bugo\SCSS\Exceptions\InvalidArgumentTypeException;
use Bugo\SCSS\Exceptions\MissingFunctionArgumentsException;
use Bugo\SCSS\Output\CustomOutputProfile;
use Bugo\SCSS\Output\OutputProfiles;
use Bugo\SCSS\Style;

describe('Meta apply reference validation', function () {
    it('validates the reference and preserves compiler reuse', function (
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
                    '@use "sass:meta"; @mixin m { value: ok; } .recovered { @include meta.apply(meta.get-mixin("m")); }',
                ),
            )
                ->toEqualCss($style === Style::EXPANDED ? $recovered : '.recovered{value:ok}');

            return;
        }

        expect($compiler->compileString($source))->toEqualCss($expected);
    })->with([
        'apply-invalid-quoted' => [
            <<<'SCSS'
            @use "sass:meta"; @mixin m($args...) { @error "body executed"; } .audit { @include meta.apply("m"); value:ok; }
            SCSS,
            InvalidArgumentTypeException::class,
            <<<'RESULT'
            meta.apply() $mixin expects a mixin reference, got string.
            RESULT,
            <<<'RESULT'
            meta.apply() $mixin expects a mixin reference, got string.
            RESULT,
        ],
        'apply-invalid-unquoted' => [
            <<<'SCSS'
            @use "sass:meta"; @mixin m($args...) { @error "body executed"; } .audit { @include meta.apply(m); value:ok; }
            SCSS,
            InvalidArgumentTypeException::class,
            <<<'RESULT'
            meta.apply() $mixin expects a mixin reference, got string.
            RESULT,
            <<<'RESULT'
            meta.apply() $mixin expects a mixin reference, got string.
            RESULT,
        ],
        'apply-invalid-qualified' => [
            <<<'SCSS'
            @use "sass:meta"; @mixin m($args...) { @error "body executed"; } .audit { @include meta.apply("theme.m"); value:ok; }
            SCSS,
            InvalidArgumentTypeException::class,
            <<<'RESULT'
            meta.apply() $mixin expects a mixin reference, got string.
            RESULT,
            <<<'RESULT'
            meta.apply() $mixin expects a mixin reference, got string.
            RESULT,
        ],
        'apply-invalid-empty' => [
            <<<'SCSS'
            @use "sass:meta"; @mixin m($args...) { @error "body executed"; } .audit { @include meta.apply(""); value:ok; }
            SCSS,
            InvalidArgumentTypeException::class,
            <<<'RESULT'
            meta.apply() $mixin expects a mixin reference, got string.
            RESULT,
            <<<'RESULT'
            meta.apply() $mixin expects a mixin reference, got string.
            RESULT,
        ],
        'apply-invalid-number' => [
            <<<'SCSS'
            @use "sass:meta"; @mixin m($args...) { @error "body executed"; } .audit { @include meta.apply(12px); value:ok; }
            SCSS,
            InvalidArgumentTypeException::class,
            <<<'RESULT'
            meta.apply() $mixin expects a mixin reference, got number.
            RESULT,
            <<<'RESULT'
            meta.apply() $mixin expects a mixin reference, got number.
            RESULT,
        ],
        'apply-invalid-zero' => [
            <<<'SCSS'
            @use "sass:meta"; @mixin m($args...) { @error "body executed"; } .audit { @include meta.apply(0); value:ok; }
            SCSS,
            InvalidArgumentTypeException::class,
            <<<'RESULT'
            meta.apply() $mixin expects a mixin reference, got number.
            RESULT,
            <<<'RESULT'
            meta.apply() $mixin expects a mixin reference, got number.
            RESULT,
        ],
        'apply-invalid-false' => [
            <<<'SCSS'
            @use "sass:meta"; @mixin m($args...) { @error "body executed"; } .audit { @include meta.apply(false); value:ok; }
            SCSS,
            InvalidArgumentTypeException::class,
            <<<'RESULT'
            meta.apply() $mixin expects a mixin reference, got bool.
            RESULT,
            <<<'RESULT'
            meta.apply() $mixin expects a mixin reference, got bool.
            RESULT,
        ],
        'apply-invalid-true' => [
            <<<'SCSS'
            @use "sass:meta"; @mixin m($args...) { @error "body executed"; } .audit { @include meta.apply(true); value:ok; }
            SCSS,
            InvalidArgumentTypeException::class,
            <<<'RESULT'
            meta.apply() $mixin expects a mixin reference, got bool.
            RESULT,
            <<<'RESULT'
            meta.apply() $mixin expects a mixin reference, got bool.
            RESULT,
        ],
        'apply-invalid-null' => [
            <<<'SCSS'
            @use "sass:meta"; @mixin m($args...) { @error "body executed"; } .audit { @include meta.apply(null); value:ok; }
            SCSS,
            InvalidArgumentTypeException::class,
            <<<'RESULT'
            meta.apply() $mixin expects a mixin reference, got null.
            RESULT,
            <<<'RESULT'
            meta.apply() $mixin expects a mixin reference, got null.
            RESULT,
        ],
        'apply-invalid-list' => [
            <<<'SCSS'
            @use "sass:meta"; @mixin m($args...) { @error "body executed"; } .audit { @include meta.apply([1,2]); value:ok; }
            SCSS,
            InvalidArgumentTypeException::class,
            <<<'RESULT'
            meta.apply() $mixin expects a mixin reference, got list.
            RESULT,
            <<<'RESULT'
            meta.apply() $mixin expects a mixin reference, got list.
            RESULT,
        ],
        'apply-invalid-map' => [
            <<<'SCSS'
            @use "sass:meta"; @mixin m($args...) { @error "body executed"; } .audit { @include meta.apply((key:1)); value:ok; }
            SCSS,
            InvalidArgumentTypeException::class,
            <<<'RESULT'
            meta.apply() $mixin expects a mixin reference, got map.
            RESULT,
            <<<'RESULT'
            meta.apply() $mixin expects a mixin reference, got map.
            RESULT,
        ],
        'apply-invalid-empty-list' => [
            <<<'SCSS'
            @use "sass:meta"; @mixin m($args...) { @error "body executed"; } .audit { @include meta.apply(()); value:ok; }
            SCSS,
            InvalidArgumentTypeException::class,
            <<<'RESULT'
            meta.apply() $mixin expects a mixin reference, got list.
            RESULT,
            <<<'RESULT'
            meta.apply() $mixin expects a mixin reference, got list.
            RESULT,
        ],
        'apply-invalid-function' => [
            <<<'SCSS'
            @use "sass:meta"; @mixin m($args...) { @error "body executed"; } .audit { @include meta.apply(meta.get-function("inspect",$module:"meta")); value:ok; }
            SCSS,
            InvalidArgumentTypeException::class,
            <<<'RESULT'
            meta.apply() $mixin expects a mixin reference, got function.
            RESULT,
            <<<'RESULT'
            meta.apply() $mixin expects a mixin reference, got function.
            RESULT,
        ],
        'apply-invalid-calculation' => [
            <<<'SCSS'
            @use "sass:meta"; @mixin m($args...) { @error "body executed"; } .audit { @include meta.apply(calc(1px + 1%)); value:ok; }
            SCSS,
            InvalidArgumentTypeException::class,
            <<<'RESULT'
            meta.apply() $mixin expects a mixin reference, got calculation.
            RESULT,
            <<<'RESULT'
            meta.apply() $mixin expects a mixin reference, got calculation.
            RESULT,
        ],
        'apply-invalid-color' => [
            <<<'SCSS'
            @use "sass:meta"; @mixin m($args...) { @error "body executed"; } .audit { @include meta.apply(red); value:ok; }
            SCSS,
            InvalidArgumentTypeException::class,
            <<<'RESULT'
            meta.apply() $mixin expects a mixin reference, got color.
            RESULT,
            <<<'RESULT'
            meta.apply() $mixin expects a mixin reference, got color.
            RESULT,
        ],
        'apply-missing' => [
            <<<'SCSS'
            @use "sass:meta"; @include meta.apply();
            SCSS,
            MissingFunctionArgumentsException::class,
            <<<'RESULT'
            meta.apply() expects required argument '$mixin'.
            RESULT,
            <<<'RESULT'
            meta.apply() expects required argument '$mixin'.
            RESULT,
        ],
        'apply-missing-named' => [
            <<<'SCSS'
            @use "sass:meta"; @include meta.apply($unknown:1);
            SCSS,
            MissingFunctionArgumentsException::class,
            <<<'RESULT'
            meta.apply() expects required argument '$mixin'.
            RESULT,
            <<<'RESULT'
            meta.apply() expects required argument '$mixin'.
            RESULT,
        ],
        'apply-named-invalid' => [
            <<<'SCSS'
            @use "sass:meta"; @include meta.apply($mixin:"m");
            SCSS,
            InvalidArgumentTypeException::class,
            <<<'RESULT'
            meta.apply() $mixin expects a mixin reference, got string.
            RESULT,
            <<<'RESULT'
            meta.apply() $mixin expects a mixin reference, got string.
            RESULT,
        ],
        'apply-spread-invalid' => [
            <<<'SCSS'
            @use "sass:meta"; @include meta.apply((false,)...);
            SCSS,
            InvalidArgumentTypeException::class,
            <<<'RESULT'
            meta.apply() $mixin expects a mixin reference, got bool.
            RESULT,
            <<<'RESULT'
            meta.apply() $mixin expects a mixin reference, got bool.
            RESULT,
        ],
        'apply-map-spread-invalid' => [
            <<<'SCSS'
            @use "sass:meta"; @include meta.apply((mixin:null)...);
            SCSS,
            InvalidArgumentTypeException::class,
            <<<'RESULT'
            meta.apply() $mixin expects a mixin reference, got null.
            RESULT,
            <<<'RESULT'
            meta.apply() $mixin expects a mixin reference, got null.
            RESULT,
        ],
        'apply-saved-invalid' => [
            <<<'SCSS'
            @use "sass:meta"; $apply:meta.get-mixin("apply",$module:"meta"); @include meta.apply($apply,"m");
            SCSS,
            InvalidArgumentTypeException::class,
            <<<'RESULT'
            meta.apply() $mixin expects a mixin reference, got string.
            RESULT,
            <<<'RESULT'
            meta.apply() $mixin expects a mixin reference, got string.
            RESULT,
        ],
        'apply-saved-missing' => [
            <<<'SCSS'
            @use "sass:meta"; $apply:meta.get-mixin("apply",$module:"meta"); @include meta.apply($apply);
            SCSS,
            MissingFunctionArgumentsException::class,
            <<<'RESULT'
            meta.apply() expects required argument '$mixin'.
            RESULT,
            <<<'RESULT'
            meta.apply() expects required argument '$mixin'.
            RESULT,
        ],
        'apply-alias-invalid' => [
            <<<'SCSS'
            @use "sass:meta"; @use "sass:meta" as alias; @include alias.apply("m");
            SCSS,
            InvalidArgumentTypeException::class,
            <<<'RESULT'
            meta.apply() $mixin expects a mixin reference, got string.
            RESULT,
            <<<'RESULT'
            meta.apply() $mixin expects a mixin reference, got string.
            RESULT,
        ],
        'apply-exported-invalid' => [
            <<<'SCSS'
            @use "sass:meta"; $apply:map-get(meta.module-mixins("meta"),"apply"); @include meta.apply($apply,false);
            SCSS,
            InvalidArgumentTypeException::class,
            <<<'RESULT'
            meta.apply() $mixin expects a mixin reference, got bool.
            RESULT,
            <<<'RESULT'
            meta.apply() $mixin expects a mixin reference, got bool.
            RESULT,
        ],
        'apply-conflict-priority' => [
            <<<'SCSS'
            @use "sass:meta"; @mixin m {} @include meta.apply(false,$mixin:meta.get-mixin("m"));
            SCSS,
            DuplicateArgumentException::class,
            <<<'RESULT'
            Argument $mixin was passed both by position and by name.
            RESULT,
            <<<'RESULT'
            Argument $mixin was passed both by position and by name.
            RESULT,
        ],
        'apply-valid-named' => [
            <<<'SCSS'
            @use "sass:meta"; @mixin m($x:1) { value:$x; } .audit { @include meta.apply($mixin:meta.get-mixin("m"),$x:2); }
            SCSS,
            null,
            <<<'RESULT'
            .audit {
              value: 2;
            }
            RESULT,
            <<<'RESULT'
            .audit{value:2}
            RESULT,
        ],
        'apply-valid-spread' => [
            <<<'SCSS'
            @use "sass:meta"; @mixin m($x,$y) { first:$x; second:$y; } .audit { @include meta.apply((meta.get-mixin("m"),false,null)...); }
            SCSS,
            null,
            <<<'RESULT'
            .audit {
              first: false;
            }
            RESULT,
            <<<'RESULT'
            .audit{first:false}
            RESULT,
        ],
        'apply-valid-empty' => [
            <<<'SCSS'
            @use "sass:meta"; @mixin m {} @include meta.apply(meta.get-mixin("m")); .audit { value:ok; }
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
        'apply-valid-rest' => [
            <<<'SCSS'
            @use "sass:meta"; @mixin m($head,$tail...) { value:$head; rest:meta.inspect($tail); } .audit { @include meta.apply(meta.get-mixin("m"),false,null,0,""); }
            SCSS,
            null,
            <<<'RESULT'
            .audit {
              value: false;
              rest: null, 0, "";
            }
            RESULT,
            <<<'RESULT'
            .audit{value:false;rest:null,0,""}
            RESULT,
        ],
        'apply-valid-content' => [
            <<<'SCSS'
            @use "sass:meta"; @mixin m($x) { @content($x); } .audit { @include meta.apply(meta.get-mixin("m"),false) using($value) { value:$value; } }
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
        'apply-valid-saved' => [
            <<<'SCSS'
            @use "sass:meta"; $apply:meta.get-mixin("apply",$module:"meta"); @mixin m($x) { value:$x; } .audit { @include meta.apply($apply,meta.get-mixin("m"),0); }
            SCSS,
            null,
            <<<'RESULT'
            .audit {
              value: 0;
            }
            RESULT,
            <<<'RESULT'
            .audit{value:0}
            RESULT,
        ],
        'apply-valid-nested-named' => [
            <<<'SCSS'
            @use "sass:meta"; $apply:meta.get-mixin("apply",$module:"meta"); @mixin m($x) { value:$x; } .audit { @include meta.apply($apply,$mixin:meta.get-mixin("m"),$x:2); }
            SCSS,
            DuplicateArgumentException::class,
            <<<'RESULT'
            Argument $mixin was passed both by position and by name.
            RESULT,
            <<<'RESULT'
            Argument $mixin was passed both by position and by name.
            RESULT,
        ],
    ])->with([Style::EXPANDED, Style::COMPRESSED]);
});
