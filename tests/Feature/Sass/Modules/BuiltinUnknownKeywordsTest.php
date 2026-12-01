<?php

declare(strict_types=1);

use Bugo\SCSS\Compiler;
use Bugo\SCSS\CompilerOptions;
use Bugo\SCSS\Exceptions\DuplicateArgumentException;
use Bugo\SCSS\Exceptions\TooManyArgumentsException;
use Bugo\SCSS\Exceptions\UndefinedSymbolException;
use Bugo\SCSS\Exceptions\UnknownParameterException;
use Bugo\SCSS\Style;
use Tests\Support\MemoryLoader;

describe('Builtin unknown keyword workflow', function () {
    it('validates keywords and preserves compiler reuse', function (
        string $source,
        array $files,
        string|array|null $exception,
        string $expanded,
        string $compressed,
        Style $style,
    ) {
        $compiler = new Compiler(new CompilerOptions(
            style: $style,
        ), loader: new MemoryLoader($files, '/'));

        $expected  = $style === Style::EXPANDED ? $expanded : $compressed;
        $exception = is_array($exception) ? ($exception[$style->name] ?? null) : $exception;

        if ($exception !== null) {
            expect(fn() => $compiler->compileString($source))->toThrow($exception, $expected);
            expect(
                $compiler->compileString(
                    '@use "sass:math"; .recovered { value:math.abs($number:-2); }',
                ),
            )
                ->toEqualCss(
                    $style === Style::EXPANDED ? ".recovered {\n  value: 2;\n}" : '.recovered{value:2}',
                );

            return;
        }

        expect($compiler->compileString($source))->toEqualCss($expected);
    })->with([
        'builtin-unknown-math-single' => [
            <<<'SCSS'
            @use "sass:meta"; @use "sass:math"; .audit { value:math.abs(-2,$extra:false); }
            SCSS,
            [],
            UnknownParameterException::class,
            <<<'RESULT'
            No parameter named $extra.
            RESULT,
            <<<'RESULT'
            No parameter named $extra.
            RESULT,
        ],
        'builtin-unknown-math-plural' => [
            <<<'SCSS'
            @use "sass:meta"; @use "sass:math"; .audit { value:math.abs(-2,$third:null,$first:false,$second:0); }
            SCSS,
            [],
            UnknownParameterException::class,
            <<<'RESULT'
            No parameters named $third, $first or $second.
            RESULT,
            <<<'RESULT'
            No parameters named $third, $first or $second.
            RESULT,
        ],
        'builtin-unknown-math-leading-zero' => [
            <<<'SCSS'
            @use "sass:meta"; @use "sass:math"; .audit { value:math.abs(-2,("01":false)...); }
            SCSS,
            [],
            UnknownParameterException::class,
            <<<'RESULT'
            No parameter named $01.
            RESULT,
            <<<'RESULT'
            No parameter named $01.
            RESULT,
        ],
        'builtin-unknown-math-mixed' => [
            <<<'SCSS'
            @use "sass:meta"; @use "sass:math"; .audit { value:math.abs(-2,("tail":false,"1":null,"01":0)...); }
            SCSS,
            [],
            UnknownParameterException::class,
            <<<'RESULT'
            No parameters named $tail, $1 or $01.
            RESULT,
            <<<'RESULT'
            No parameters named $tail, $1 or $01.
            RESULT,
        ],
        'builtin-unknown-math-duplicate' => [
            <<<'SCSS'
            @use "sass:meta"; @use "sass:math"; .audit { value:math.abs(-2,$number:-2,$extra:false); }
            SCSS,
            [],
            DuplicateArgumentException::class,
            <<<'RESULT'
            Argument $number was passed both by position and by name.
            RESULT,
            <<<'RESULT'
            Argument $number was passed both by position and by name.
            RESULT,
        ],
        'builtin-unknown-math-valid' => [
            <<<'SCSS'
            @use "sass:meta"; @use "sass:math"; .audit { value:math.abs($number:-2); }
            SCSS,
            [],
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
        'builtin-unknown-string-single' => [
            <<<'SCSS'
            @use "sass:meta"; @use "sass:string"; .audit { value:string.length("abc",$extra:false); }
            SCSS,
            [],
            UnknownParameterException::class,
            <<<'RESULT'
            No parameter named $extra.
            RESULT,
            <<<'RESULT'
            No parameter named $extra.
            RESULT,
        ],
        'builtin-unknown-string-plural' => [
            <<<'SCSS'
            @use "sass:meta"; @use "sass:string"; .audit { value:string.length("abc",$third:null,$first:false,$second:0); }
            SCSS,
            [],
            UnknownParameterException::class,
            <<<'RESULT'
            No parameters named $third, $first or $second.
            RESULT,
            <<<'RESULT'
            No parameters named $third, $first or $second.
            RESULT,
        ],
        'builtin-unknown-string-leading-zero' => [
            <<<'SCSS'
            @use "sass:meta"; @use "sass:string"; .audit { value:string.length("abc",("01":false)...); }
            SCSS,
            [],
            UnknownParameterException::class,
            <<<'RESULT'
            No parameter named $01.
            RESULT,
            <<<'RESULT'
            No parameter named $01.
            RESULT,
        ],
        'builtin-unknown-string-mixed' => [
            <<<'SCSS'
            @use "sass:meta"; @use "sass:string"; .audit { value:string.length("abc",("tail":false,"1":null,"01":0)...); }
            SCSS,
            [],
            UnknownParameterException::class,
            <<<'RESULT'
            No parameters named $tail, $1 or $01.
            RESULT,
            <<<'RESULT'
            No parameters named $tail, $1 or $01.
            RESULT,
        ],
        'builtin-unknown-string-duplicate' => [
            <<<'SCSS'
            @use "sass:meta"; @use "sass:string"; .audit { value:string.length("abc",$string:"abc",$extra:false); }
            SCSS,
            [],
            DuplicateArgumentException::class,
            <<<'RESULT'
            Argument $string was passed both by position and by name.
            RESULT,
            <<<'RESULT'
            Argument $string was passed both by position and by name.
            RESULT,
        ],
        'builtin-unknown-string-valid' => [
            <<<'SCSS'
            @use "sass:meta"; @use "sass:string"; .audit { value:string.length($string:"abc"); }
            SCSS,
            [],
            null,
            <<<'RESULT'
            .audit {
              value: 3;
            }
            RESULT,
            <<<'RESULT'
            .audit{value:3}
            RESULT,
        ],
        'builtin-unknown-list-single' => [
            <<<'SCSS'
            @use "sass:meta"; @use "sass:list"; .audit { value:list.length([1,2],$extra:false); }
            SCSS,
            [],
            UnknownParameterException::class,
            <<<'RESULT'
            No parameter named $extra.
            RESULT,
            <<<'RESULT'
            No parameter named $extra.
            RESULT,
        ],
        'builtin-unknown-list-plural' => [
            <<<'SCSS'
            @use "sass:meta"; @use "sass:list"; .audit { value:list.length([1,2],$third:null,$first:false,$second:0); }
            SCSS,
            [],
            UnknownParameterException::class,
            <<<'RESULT'
            No parameters named $third, $first or $second.
            RESULT,
            <<<'RESULT'
            No parameters named $third, $first or $second.
            RESULT,
        ],
        'builtin-unknown-list-leading-zero' => [
            <<<'SCSS'
            @use "sass:meta"; @use "sass:list"; .audit { value:list.length([1,2],("01":false)...); }
            SCSS,
            [],
            UnknownParameterException::class,
            <<<'RESULT'
            No parameter named $01.
            RESULT,
            <<<'RESULT'
            No parameter named $01.
            RESULT,
        ],
        'builtin-unknown-list-mixed' => [
            <<<'SCSS'
            @use "sass:meta"; @use "sass:list"; .audit { value:list.length([1,2],("tail":false,"1":null,"01":0)...); }
            SCSS,
            [],
            UnknownParameterException::class,
            <<<'RESULT'
            No parameters named $tail, $1 or $01.
            RESULT,
            <<<'RESULT'
            No parameters named $tail, $1 or $01.
            RESULT,
        ],
        'builtin-unknown-list-duplicate' => [
            <<<'SCSS'
            @use "sass:meta"; @use "sass:list"; .audit { value:list.length([1,2],$list:[1,2],$extra:false); }
            SCSS,
            [],
            DuplicateArgumentException::class,
            <<<'RESULT'
            Argument $list was passed both by position and by name.
            RESULT,
            <<<'RESULT'
            Argument $list was passed both by position and by name.
            RESULT,
        ],
        'builtin-unknown-list-valid' => [
            <<<'SCSS'
            @use "sass:meta"; @use "sass:list"; .audit { value:list.length($list:[1,2]); }
            SCSS,
            [],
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
        'builtin-unknown-map-single' => [
            <<<'SCSS'
            @use "sass:meta"; @use "sass:map"; .audit { value:map.keys((a:1),$extra:false); }
            SCSS,
            [],
            UnknownParameterException::class,
            <<<'RESULT'
            No parameter named $extra.
            RESULT,
            <<<'RESULT'
            No parameter named $extra.
            RESULT,
        ],
        'builtin-unknown-map-plural' => [
            <<<'SCSS'
            @use "sass:meta"; @use "sass:map"; .audit { value:map.keys((a:1),$third:null,$first:false,$second:0); }
            SCSS,
            [],
            UnknownParameterException::class,
            <<<'RESULT'
            No parameters named $third, $first or $second.
            RESULT,
            <<<'RESULT'
            No parameters named $third, $first or $second.
            RESULT,
        ],
        'builtin-unknown-map-leading-zero' => [
            <<<'SCSS'
            @use "sass:meta"; @use "sass:map"; .audit { value:map.keys((a:1),("01":false)...); }
            SCSS,
            [],
            UnknownParameterException::class,
            <<<'RESULT'
            No parameter named $01.
            RESULT,
            <<<'RESULT'
            No parameter named $01.
            RESULT,
        ],
        'builtin-unknown-map-mixed' => [
            <<<'SCSS'
            @use "sass:meta"; @use "sass:map"; .audit { value:map.keys((a:1),("tail":false,"1":null,"01":0)...); }
            SCSS,
            [],
            UnknownParameterException::class,
            <<<'RESULT'
            No parameters named $tail, $1 or $01.
            RESULT,
            <<<'RESULT'
            No parameters named $tail, $1 or $01.
            RESULT,
        ],
        'builtin-unknown-map-duplicate' => [
            <<<'SCSS'
            @use "sass:meta"; @use "sass:map"; .audit { value:map.keys((a:1),$map:(a:1),$extra:false); }
            SCSS,
            [],
            DuplicateArgumentException::class,
            <<<'RESULT'
            Argument $map was passed both by position and by name.
            RESULT,
            <<<'RESULT'
            Argument $map was passed both by position and by name.
            RESULT,
        ],
        'builtin-unknown-map-valid' => [
            <<<'SCSS'
            @use "sass:meta"; @use "sass:map"; .audit { value:map.keys($map:(a:1)); }
            SCSS,
            [],
            null,
            <<<'RESULT'
            .audit {
              value: a;
            }
            RESULT,
            <<<'RESULT'
            .audit{value:a}
            RESULT,
        ],
        'builtin-unknown-selector-single' => [
            <<<'SCSS'
            @use "sass:meta"; @use "sass:selector"; .audit { value:selector.parse(".x",$extra:false); }
            SCSS,
            [],
            UnknownParameterException::class,
            <<<'RESULT'
            No parameter named $extra.
            RESULT,
            <<<'RESULT'
            No parameter named $extra.
            RESULT,
        ],
        'builtin-unknown-selector-plural' => [
            <<<'SCSS'
            @use "sass:meta"; @use "sass:selector"; .audit { value:selector.parse(".x",$third:null,$first:false,$second:0); }
            SCSS,
            [],
            UnknownParameterException::class,
            <<<'RESULT'
            No parameters named $third, $first or $second.
            RESULT,
            <<<'RESULT'
            No parameters named $third, $first or $second.
            RESULT,
        ],
        'builtin-unknown-selector-leading-zero' => [
            <<<'SCSS'
            @use "sass:meta"; @use "sass:selector"; .audit { value:selector.parse(".x",("01":false)...); }
            SCSS,
            [],
            UnknownParameterException::class,
            <<<'RESULT'
            No parameter named $01.
            RESULT,
            <<<'RESULT'
            No parameter named $01.
            RESULT,
        ],
        'builtin-unknown-selector-mixed' => [
            <<<'SCSS'
            @use "sass:meta"; @use "sass:selector"; .audit { value:selector.parse(".x",("tail":false,"1":null,"01":0)...); }
            SCSS,
            [],
            UnknownParameterException::class,
            <<<'RESULT'
            No parameters named $tail, $1 or $01.
            RESULT,
            <<<'RESULT'
            No parameters named $tail, $1 or $01.
            RESULT,
        ],
        'builtin-unknown-selector-duplicate' => [
            <<<'SCSS'
            @use "sass:meta"; @use "sass:selector"; .audit { value:selector.parse(".x",$selector:".x",$extra:false); }
            SCSS,
            [],
            DuplicateArgumentException::class,
            <<<'RESULT'
            Argument $selector was passed both by position and by name.
            RESULT,
            <<<'RESULT'
            Argument $selector was passed both by position and by name.
            RESULT,
        ],
        'builtin-unknown-selector-valid' => [
            <<<'SCSS'
            @use "sass:meta"; @use "sass:selector"; .audit { value:selector.parse($selector:".x"); }
            SCSS,
            [],
            null,
            <<<'RESULT'
            .audit {
              value: .x;
            }
            RESULT,
            <<<'RESULT'
            .audit{value:.x}
            RESULT,
        ],
        'builtin-unknown-meta-single' => [
            <<<'SCSS'
            @use "sass:meta"; .audit { value:meta.inspect(false,$extra:false); }
            SCSS,
            [],
            UnknownParameterException::class,
            <<<'RESULT'
            No parameter named $extra.
            RESULT,
            <<<'RESULT'
            No parameter named $extra.
            RESULT,
        ],
        'builtin-unknown-meta-plural' => [
            <<<'SCSS'
            @use "sass:meta"; .audit { value:meta.inspect(false,$third:null,$first:false,$second:0); }
            SCSS,
            [],
            UnknownParameterException::class,
            <<<'RESULT'
            No parameters named $third, $first or $second.
            RESULT,
            <<<'RESULT'
            No parameters named $third, $first or $second.
            RESULT,
        ],
        'builtin-unknown-meta-leading-zero' => [
            <<<'SCSS'
            @use "sass:meta"; .audit { value:meta.inspect(false,("01":false)...); }
            SCSS,
            [],
            UnknownParameterException::class,
            <<<'RESULT'
            No parameter named $01.
            RESULT,
            <<<'RESULT'
            No parameter named $01.
            RESULT,
        ],
        'builtin-unknown-meta-mixed' => [
            <<<'SCSS'
            @use "sass:meta"; .audit { value:meta.inspect(false,("tail":false,"1":null,"01":0)...); }
            SCSS,
            [],
            UnknownParameterException::class,
            <<<'RESULT'
            No parameters named $tail, $1 or $01.
            RESULT,
            <<<'RESULT'
            No parameters named $tail, $1 or $01.
            RESULT,
        ],
        'builtin-unknown-meta-duplicate' => [
            <<<'SCSS'
            @use "sass:meta"; .audit { value:meta.inspect(false,$value:false,$extra:false); }
            SCSS,
            [],
            DuplicateArgumentException::class,
            <<<'RESULT'
            Argument $value was passed both by position and by name.
            RESULT,
            <<<'RESULT'
            Argument $value was passed both by position and by name.
            RESULT,
        ],
        'builtin-unknown-meta-valid' => [
            <<<'SCSS'
            @use "sass:meta"; .audit { value:meta.inspect($value:false); }
            SCSS,
            [],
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
        'builtin-unknown-saved' => [
            <<<'SCSS'
            @use "sass:meta"; @use "sass:math"; $f:meta.get-function("abs",$module:"math"); .audit { value:meta.call($f,-2,$extra:false); }
            SCSS,
            [],
            UnknownParameterException::class,
            <<<'RESULT'
            No parameter named $extra.
            RESULT,
            <<<'RESULT'
            No parameter named $extra.
            RESULT,
        ],
        'builtin-unknown-alias' => [
            <<<'SCSS'
            @use "sass:meta"; @use "sass:math" as numbers; .audit { value:numbers.abs(-2,$extra:false); }
            SCSS,
            [],
            UnknownParameterException::class,
            <<<'RESULT'
            No parameter named $extra.
            RESULT,
            <<<'RESULT'
            No parameter named $extra.
            RESULT,
        ],
        'builtin-unknown-global' => [
            <<<'SCSS'
            @use "sass:meta"; .audit { value:abs(-2,$extra:false); }
            SCSS,
            [],
            UnknownParameterException::class,
            <<<'RESULT'
            No parameter named $extra.
            RESULT,
            <<<'RESULT'
            No parameter named $extra.
            RESULT,
        ],
        'builtin-unknown-forwarded' => [
            <<<'SCSS'
            @use "sass:meta"; @use "forwarded" as f; .audit { value:f.n-abs(-2,$extra:false); }
            SCSS,
            ['/forwarded.scss' => '@forward "sass:math" as n-*;'],
            UnknownParameterException::class,
            <<<'RESULT'
            No parameter named $extra.
            RESULT,
            <<<'RESULT'
            No parameter named $extra.
            RESULT,
        ],
        'builtin-unknown-saved-meta' => [
            <<<'SCSS'
            @use "sass:meta"; $f:meta.get-function("inspect",$module:"meta"); .audit { value:meta.call($f,false,$extra:false); }
            SCSS,
            [],
            UnknownParameterException::class,
            <<<'RESULT'
            No parameter named $extra.
            RESULT,
            <<<'RESULT'
            No parameter named $extra.
            RESULT,
        ],
        'builtin-unknown-rest-math' => [
            <<<'SCSS'
            @use "sass:meta"; @use "sass:math"; .audit { value:math.min(1,2,$extra:false); }
            SCSS,
            [],
            UnknownParameterException::class,
            <<<'RESULT'
            No parameter named $extra.
            RESULT,
            <<<'RESULT'
            No parameter named $extra.
            RESULT,
        ],
        'builtin-unknown-rest-list' => [
            <<<'SCSS'
            @use "sass:meta"; @use "sass:list"; .audit { value:list.zip([1,2],[3,4],$extra:false); }
            SCSS,
            [],
            UnknownParameterException::class,
            <<<'RESULT'
            No parameter named $extra.
            RESULT,
            <<<'RESULT'
            No parameter named $extra.
            RESULT,
        ],
        'builtin-unknown-rest-selector' => [
            <<<'SCSS'
            @use "sass:meta"; @use "sass:selector"; .audit { value:selector.nest(".a",".b",$extra:false); }
            SCSS,
            [],
            UnknownParameterException::class,
            <<<'RESULT'
            No parameter named $extra.
            RESULT,
            <<<'RESULT'
            No parameter named $extra.
            RESULT,
        ],
        'builtin-unknown-rest-map' => [
            <<<'SCSS'
            @use "sass:meta"; @use "sass:map"; .audit { value:map.get((a:1),a,$extra:false); }
            SCSS,
            [],
            UnknownParameterException::class,
            <<<'RESULT'
            No parameter named $extra.
            RESULT,
            <<<'RESULT'
            No parameter named $extra.
            RESULT,
        ],
        'builtin-unknown-zero-head' => [
            <<<'SCSS'
            @use "sass:meta"; @use "sass:string"; .audit { value:string.unique-id($extra:false); }
            SCSS,
            [],
            UnknownParameterException::class,
            <<<'RESULT'
            No parameter named $extra.
            RESULT,
            <<<'RESULT'
            No parameter named $extra.
            RESULT,
        ],
        'builtin-unknown-underscore' => [
            <<<'SCSS'
            @use "sass:meta"; @use "sass:math"; .audit { value:math.abs(-2,$raw_name:false); }
            SCSS,
            [],
            UnknownParameterException::class,
            <<<'RESULT'
            No parameter named $raw-name.
            RESULT,
            <<<'RESULT'
            No parameter named $raw-name.
            RESULT,
        ],
        'builtin-unknown-case-unicode' => [
            <<<'SCSS'
            @use "sass:meta"; @use "sass:math"; .audit { value:math.abs(-2,$Extra:false,$имя:0); }
            SCSS,
            [],
            UnknownParameterException::class,
            <<<'RESULT'
            No parameters named $Extra or $имя.
            RESULT,
            <<<'RESULT'
            No parameters named $Extra or $имя.
            RESULT,
        ],
        'builtin-unknown-raw-error' => [
            <<<'SCSS'
            @use "sass:meta"; @use "sass:math"; .audit { value:math.abs(-2,$extra:$missing); }
            SCSS,
            [],
            UndefinedSymbolException::class,
            <<<'RESULT'
            Undefined variable: $missing
            RESULT,
            <<<'RESULT'
            Undefined variable: $missing
            RESULT,
        ],
        'builtin-unknown-valid-optional' => [
            <<<'SCSS'
            @use "sass:meta"; @use "sass:string"; .audit { value:string.slice("abcd",$start_at:2,$end_at:3); }
            SCSS,
            [],
            null,
            <<<'RESULT'
            .audit {
              value: "bc";
            }
            RESULT,
            <<<'RESULT'
            .audit{value:"bc"}
            RESULT,
        ],
        'builtin-unknown-valid-rest' => [
            <<<'SCSS'
            @use "sass:meta"; @use "sass:list"; @use "sass:math"; .audit { value:list.zip([1,2],[3,4]); min:math.min(1,2,3); }
            SCSS,
            [],
            null,
            <<<'RESULT'
            .audit {
              value: 1 3, 2 4;
              min: 1;
            }
            RESULT,
            <<<'RESULT'
            .audit{value:1 3,2 4;min:1}
            RESULT,
        ],
        'builtin-unknown-valid-proxy' => [
            <<<'SCSS'
            @use "sass:meta"; @function f($rest...) { @return meta.inspect(meta.keywords($rest)); } .audit { value:meta.call(meta.get-function("f"),$extra:false); }
            SCSS,
            [],
            null,
            <<<'RESULT'
            .audit {
              value: (extra: false);
            }
            RESULT,
            <<<'RESULT'
            .audit{value:(extra: false)}
            RESULT,
        ],
        'builtin-unknown-module-keyword' => [
            <<<'SCSS'
            @use "sass:meta"; @use "helpers"; .audit { value:meta.variable-exists("answer",$module:"helpers"); }
            SCSS,
            ['/helpers.scss' => '$answer:42;'],
            ['COMPRESSED' => UnknownParameterException::class],
            <<<'RESULT'
            .audit {
              value: true;
            }
            RESULT,
            'No parameter named $module.',
        ],
        'builtin-unknown-valid-module-keyword' => [
            <<<'SCSS'
            @use "sass:meta"; @use "helpers"; .audit { value:meta.global-variable-exists("answer",$module:"helpers"); }
            SCSS,
            ['/helpers.scss' => '$answer:42;'],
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
        'builtin-unknown-variable-module-is-not-local' => [
            <<<'SCSS'
            @use "sass:meta"; @use "helpers"; .audit { value:meta.variable-exists("answer"); }
            SCSS,
            ['/helpers.scss' => '$answer:42;'],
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
        'builtin-unknown-variable-positional-module' => [
            <<<'SCSS'
            @use "sass:meta"; @use "helpers"; .audit { value:meta.variable-exists("answer","helpers"); }
            SCSS,
            ['/helpers.scss' => '$answer:42;'],
            ['COMPRESSED' => TooManyArgumentsException::class],
            <<<'RESULT'
            .audit {
              value: true;
            }
            RESULT,
            'Only 1 argument allowed, but 2 were passed.',
        ],
        'builtin-unknown-variable-raw-error' => [
            <<<'SCSS'
            @use "sass:meta"; .audit { value:meta.variable-exists("answer",$missing); }
            SCSS,
            [],
            UndefinedSymbolException::class,
            <<<'RESULT'
            Undefined variable: $missing
            RESULT,
            <<<'RESULT'
            Undefined variable: $missing
            RESULT,
        ],
        'builtin-unknown-variable-duplicate' => [
            <<<'SCSS'
            @use "sass:meta"; $answer:42; .audit { value:meta.variable-exists("answer",$name:"answer"); }
            SCSS,
            [],
            DuplicateArgumentException::class,
            <<<'RESULT'
            Argument $name was passed both by position and by name.
            RESULT,
            <<<'RESULT'
            Argument $name was passed both by position and by name.
            RESULT,
        ],
    ])->with([Style::EXPANDED, Style::COMPRESSED]);
});
