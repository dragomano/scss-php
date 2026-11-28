<?php

declare(strict_types=1);

use Bugo\SCSS\Compiler;
use Bugo\SCSS\CompilerOptions;
use Bugo\SCSS\Exceptions\DuplicateArgumentException;
use Bugo\SCSS\Output\CustomOutputProfile;
use Bugo\SCSS\Output\OutputProfiles;
use Bugo\SCSS\Style;
use Tests\Support\MemoryLoader;

describe('Positional and named argument conflicts', function () {
    it('rejects conflicts and preserves valid calls and compiler reuse', function (
        string $source,
        array $files,
        string $expanded,
        string $compressed,
        bool $conflict,
        Style $style,
    ) {
        $compiler = new Compiler(new CompilerOptions(
            style: $style,
            profiles: new OutputProfiles(compressed: new CustomOutputProfile()),
        ), loader: new MemoryLoader($files, '/'));
        $expected = $style === Style::EXPANDED ? $expanded : $compressed;

        if ($conflict) {
            expect(fn() => $compiler->compileString($source))->toThrow(
                DuplicateArgumentException::class,
                $expected,
            );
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
        'conflict-user-function' => [
            <<<'SCSS'
            @use "sass:meta"; @use "sass:math"; @use "sass:map"; @use "sass:list"; @use "sass:string"; @use "sass:selector"; @function f($x) { @return $x; } .audit { value:f(1,$x:2); }
            SCSS,
            [],
            <<<'RESULT'
            Argument $x was passed both by position and by name.
            RESULT,
            <<<'RESULT'
            Argument $x was passed both by position and by name.
            RESULT,
            true,
        ],
        'conflict-user-mixin' => [
            <<<'SCSS'
            @use "sass:meta"; @use "sass:math"; @use "sass:map"; @use "sass:list"; @use "sass:string"; @use "sass:selector"; @mixin m($x) { value:$x; } .audit { @include m(1,$x:2); }
            SCSS,
            [],
            <<<'RESULT'
            Argument $x was passed both by position and by name.
            RESULT,
            <<<'RESULT'
            Argument $x was passed both by position and by name.
            RESULT,
            true,
        ],
        'conflict-user-function-normalized' => [
            <<<'SCSS'
            @use "sass:meta"; @use "sass:math"; @use "sass:map"; @use "sass:list"; @use "sass:string"; @use "sass:selector"; @function f($foo_bar) { @return $foo_bar; } .audit { value:f(1,$foo-bar:2); }
            SCSS,
            [],
            <<<'RESULT'
            Argument $foo_bar was passed both by position and by name.
            RESULT,
            <<<'RESULT'
            Argument $foo_bar was passed both by position and by name.
            RESULT,
            true,
        ],
        'conflict-user-reference' => [
            <<<'SCSS'
            @use "sass:meta"; @use "sass:math"; @use "sass:map"; @use "sass:list"; @use "sass:string"; @use "sass:selector"; @function f($x) { @return $x; } .audit { value:meta.call(meta.get-function("f"),1,$x:2); }
            SCSS,
            [],
            <<<'RESULT'
            Argument $x was passed both by position and by name.
            RESULT,
            <<<'RESULT'
            Argument $x was passed both by position and by name.
            RESULT,
            true,
        ],
        'conflict-mixin-reference' => [
            <<<'SCSS'
            @use "sass:meta"; @use "sass:math"; @use "sass:map"; @use "sass:list"; @use "sass:string"; @use "sass:selector"; @mixin m($x) { value:$x; } .audit { @include meta.apply(meta.get-mixin("m"),1,$x:2); }
            SCSS,
            [],
            <<<'RESULT'
            Argument $x was passed both by position and by name.
            RESULT,
            <<<'RESULT'
            Argument $x was passed both by position and by name.
            RESULT,
            true,
        ],
        'conflict-math' => [
            <<<'SCSS'
            @use "sass:meta"; @use "sass:math"; @use "sass:map"; @use "sass:list"; @use "sass:string"; @use "sass:selector";  .audit { value:math.round(1,$number:2); }
            SCSS,
            [],
            <<<'RESULT'
            Argument $number was passed both by position and by name.
            RESULT,
            <<<'RESULT'
            Argument $number was passed both by position and by name.
            RESULT,
            true,
        ],
        'conflict-string' => [
            <<<'SCSS'
            @use "sass:meta"; @use "sass:math"; @use "sass:map"; @use "sass:list"; @use "sass:string"; @use "sass:selector"; .audit { value:string.length("one",$string:"two"); }
            SCSS,
            [],
            <<<'RESULT'
            Argument $string was passed both by position and by name.
            RESULT,
            <<<'RESULT'
            Argument $string was passed both by position and by name.
            RESULT,
            true,
        ],
        'conflict-list' => [
            <<<'SCSS'
            @use "sass:meta"; @use "sass:math"; @use "sass:map"; @use "sass:list"; @use "sass:string"; @use "sass:selector"; .audit { value:list.nth((1,2),1,$n:2); }
            SCSS,
            [],
            <<<'RESULT'
            Argument $n was passed both by position and by name.
            RESULT,
            <<<'RESULT'
            Argument $n was passed both by position and by name.
            RESULT,
            true,
        ],
        'conflict-map' => [
            <<<'SCSS'
            @use "sass:meta"; @use "sass:math"; @use "sass:map"; @use "sass:list"; @use "sass:string"; @use "sass:selector"; .audit { value:map.get((a:1),a,$map:(a:2)); }
            SCSS,
            [],
            <<<'RESULT'
            Argument $map was passed both by position and by name.
            RESULT,
            <<<'RESULT'
            Argument $map was passed both by position and by name.
            RESULT,
            true,
        ],
        'conflict-selector' => [
            <<<'SCSS'
            @use "sass:meta"; @use "sass:math"; @use "sass:map"; @use "sass:list"; @use "sass:string"; @use "sass:selector"; .audit { value:selector.is-superselector("a","a",$super:"b"); }
            SCSS,
            [],
            <<<'RESULT'
            Argument $super was passed both by position and by name.
            RESULT,
            <<<'RESULT'
            Argument $super was passed both by position and by name.
            RESULT,
            true,
        ],
        'conflict-meta' => [
            <<<'SCSS'
            @use "sass:meta"; @use "sass:math"; @use "sass:map"; @use "sass:list"; @use "sass:string"; @use "sass:selector"; .audit { value:meta.inspect(1,$value:2); }
            SCSS,
            [],
            <<<'RESULT'
            Argument $value was passed both by position and by name.
            RESULT,
            <<<'RESULT'
            Argument $value was passed both by position and by name.
            RESULT,
            true,
        ],
        'conflict-builtin-reference' => [
            <<<'SCSS'
            @use "sass:meta"; @use "sass:math"; @use "sass:map"; @use "sass:list"; @use "sass:string"; @use "sass:selector"; $f:meta.get-function("round",$module:"math"); .audit { value:meta.call($f,1,$number:2); }
            SCSS,
            [],
            <<<'RESULT'
            Argument $number was passed both by position and by name.
            RESULT,
            <<<'RESULT'
            Argument $number was passed both by position and by name.
            RESULT,
            true,
        ],
        'conflict-apply-mixin' => [
            <<<'SCSS'
            @use "sass:meta"; @use "sass:math"; @use "sass:map"; @use "sass:list"; @use "sass:string"; @use "sass:selector"; $apply:meta.get-mixin("apply",$module:"meta"); @mixin m {} @include meta.apply($apply,$mixin:meta.get-mixin("m"));
            SCSS,
            [],
            <<<'RESULT'
            Argument $mixin was passed both by position and by name.
            RESULT,
            <<<'RESULT'
            Argument $mixin was passed both by position and by name.
            RESULT,
            true,
        ],
        'conflict-load-url' => [
            <<<'SCSS'
            @use "sass:meta"; @use "sass:math"; @use "sass:map"; @use "sass:list"; @use "sass:string"; @use "sass:selector"; @include meta.load-css("theme",$url:"other");
            SCSS,
            ['/theme.scss' => '.theme {value:yes;}', '/other.scss' => '.other {value:yes;}'],
            <<<'RESULT'
            Argument $url was passed both by position and by name.
            RESULT,
            <<<'RESULT'
            Argument $url was passed both by position and by name.
            RESULT,
            true,
        ],
        'conflict-load-with' => [
            <<<'SCSS'
            @use "sass:meta"; @use "sass:math"; @use "sass:map"; @use "sass:list"; @use "sass:string"; @use "sass:selector"; @include meta.load-css("theme",("x":1),$with:("x":2));
            SCSS,
            ['/theme.scss' => '$x:0 !default; .theme {value:$x;}'],
            <<<'RESULT'
            Argument $with was passed both by position and by name.
            RESULT,
            <<<'RESULT'
            Argument $with was passed both by position and by name.
            RESULT,
            true,
        ],
        'conflict-css-module' => [
            <<<'SCSS'
            @use "sass:meta"; @use "sass:math"; @use "sass:map"; @use "sass:list"; @use "sass:string"; @use "sass:selector"; @use "theme"; @include meta.css("theme",$module:"theme");
            SCSS,
            ['/theme.scss' => '.theme {value:yes;}'],
            <<<'RESULT'
            Argument $module was passed both by position and by name.
            RESULT,
            <<<'RESULT'
            Argument $module was passed both by position and by name.
            RESULT,
            true,
        ],
        'conflict-spread-named' => [
            <<<'SCSS'
            @use "sass:meta"; @use "sass:math"; @use "sass:map"; @use "sass:list"; @use "sass:string"; @use "sass:selector"; @function f($x) { @return $x; } .audit { value:f(1,("x":2)...); }
            SCSS,
            [],
            <<<'RESULT'
            Argument $x was passed both by position and by name.
            RESULT,
            <<<'RESULT'
            Argument $x was passed both by position and by name.
            RESULT,
            true,
        ],
        'conflict-spread-positional' => [
            <<<'SCSS'
            @use "sass:meta"; @use "sass:math"; @use "sass:map"; @use "sass:list"; @use "sass:string"; @use "sass:selector"; @function f($x) { @return $x; } .audit { value:f((1,)...,$x:2); }
            SCSS,
            [],
            <<<'RESULT'
            Argument $x was passed both by position and by name.
            RESULT,
            <<<'RESULT'
            Argument $x was passed both by position and by name.
            RESULT,
            true,
        ],
        'valid-user-keyword' => [
            <<<'SCSS'
            @use "sass:meta"; @use "sass:math"; @use "sass:map"; @use "sass:list"; @use "sass:string"; @use "sass:selector"; @function f($x,$y:3) { @return $x + $y; } .audit { value:f(1,$y:2); }
            SCSS,
            [],
            <<<'RESULT'
            .audit {
              value: 3;
            }
            RESULT,
            <<<'RESULT'
            .audit{value:3}
            RESULT,
            false,
        ],
        'valid-mixin-keyword' => [
            <<<'SCSS'
            @use "sass:meta"; @use "sass:math"; @use "sass:map"; @use "sass:list"; @use "sass:string"; @use "sass:selector"; @mixin m($x,$y:3) { value:$x + $y; } .audit { @include m(1,$y:2); }
            SCSS,
            [],
            <<<'RESULT'
            .audit {
              value: 3;
            }
            RESULT,
            <<<'RESULT'
            .audit{value:3}
            RESULT,
            false,
        ],
        'valid-builtin-keyword' => [
            <<<'SCSS'
            @use "sass:meta"; @use "sass:math"; @use "sass:map"; @use "sass:list"; @use "sass:string"; @use "sass:selector"; .audit { value:list.nth((a,b),$n:2); }
            SCSS,
            [],
            <<<'RESULT'
            .audit {
              value: b;
            }
            RESULT,
            <<<'RESULT'
            .audit{value:b}
            RESULT,
            false,
        ],
        'valid-meta-keyword' => [
            <<<'SCSS'
            @use "sass:meta"; @use "sass:math"; @use "sass:map"; @use "sass:list"; @use "sass:string"; @use "sass:selector"; .audit { value:meta.inspect($value:2); }
            SCSS,
            [],
            <<<'RESULT'
            .audit {
              value: 2;
            }
            RESULT,
            <<<'RESULT'
            .audit{value:2}
            RESULT,
            false,
        ],
        'valid-intrinsic-keyword' => [
            <<<'SCSS'
            @use "sass:meta"; @use "sass:math"; @use "sass:map"; @use "sass:list"; @use "sass:string"; @use "sass:selector"; @include meta.load-css($url:"theme",$with:("x":2));
            SCSS,
            ['/theme.scss' => '$x:0 !default; .theme {value:$x;}'],
            <<<'RESULT'
            .theme {
              value: 2;
            }
            RESULT,
            <<<'RESULT'
            .theme{value:2}
            RESULT,
            false,
        ],
        'valid-rest-keywords' => [
            <<<'SCSS'
            @use "sass:meta"; @use "sass:math"; @use "sass:map"; @use "sass:list"; @use "sass:string"; @use "sass:selector"; @function f($x,$args...) { @return meta.inspect(meta.keywords($args)); } .audit { value:f(1,$other:2); }
            SCSS,
            [],
            <<<'RESULT'
            .audit {
              value: (other: 2);
            }
            RESULT,
            <<<'RESULT'
            .audit{value:(other:2)}
            RESULT,
            false,
        ],
        'conflict-content-using' => [
            <<<'SCSS'
            @mixin m { @content(1,$x:2); } .audit { @include m using($x) { value:$x; } }
            SCSS,
            [],
            <<<'RESULT'
            Argument $x was passed both by position and by name.
            RESULT,
            <<<'RESULT'
            Argument $x was passed both by position and by name.
            RESULT,
            true,
        ],
    ])->with([
        'expanded'   => Style::EXPANDED,
        'compressed' => Style::COMPRESSED,
    ]);
});
