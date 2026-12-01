<?php

declare(strict_types=1);

use Bugo\SCSS\Compiler;
use Bugo\SCSS\CompilerOptions;
use Bugo\SCSS\Exceptions\DuplicateArgumentException;
use Bugo\SCSS\Exceptions\TooManyArgumentsException;
use Bugo\SCSS\Exceptions\UnknownParameterException;
use Bugo\SCSS\Style;
use Tests\Support\MemoryLoader;

describe('Builtin positional argument limits', function () {
    it('validates finite signatures and preserves variadic calls and compiler reuse', function (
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
                    '@use "sass:string"; .recovered { value:string.slice(abc,2); }',
                ),
            )
                ->toEqualCss(
                    $style === Style::EXPANDED ? ".recovered {\n  value: bc;\n}" : '.recovered{value:bc}',
                );

            return;
        }

        expect($compiler->compileString($source))->toEqualCss($expected);
    })->with([
        'builtin-maximum-string-length' => [
            '@use "sass:string"; .a {v:string.length("abc", false);}',
            [],
            TooManyArgumentsException::class,
            'Only 1 argument allowed, but 2 were passed.',
            'Only 1 argument allowed, but 2 were passed.',
        ],
        'builtin-maximum-string-length-unknown' => [
            '@use "sass:string"; .a {v:string.length("abc", false,$extra:false);}',
            [],
            TooManyArgumentsException::class,
            'Only 1 positional argument allowed, but 2 were passed.',
            'Only 1 positional argument allowed, but 2 were passed.',
        ],
        'builtin-maximum-string-length-conflict' => [
            '@use "sass:string"; .a {v:string.length("abc", false,$string:null);}',
            [],
            DuplicateArgumentException::class,
            'Argument $string was passed both by position and by name.',
            'Argument $string was passed both by position and by name.',
        ],
        'builtin-maximum-list-length' => [
            '@use "sass:list"; .a {v:list.length([1], false);}',
            [],
            TooManyArgumentsException::class,
            'Only 1 argument allowed, but 2 were passed.',
            'Only 1 argument allowed, but 2 were passed.',
        ],
        'builtin-maximum-list-length-unknown' => [
            '@use "sass:list"; .a {v:list.length([1], false,$extra:false);}',
            [],
            TooManyArgumentsException::class,
            'Only 1 positional argument allowed, but 2 were passed.',
            'Only 1 positional argument allowed, but 2 were passed.',
        ],
        'builtin-maximum-list-length-conflict' => [
            '@use "sass:list"; .a {v:list.length([1], false,$list:null);}',
            [],
            DuplicateArgumentException::class,
            'Argument $list was passed both by position and by name.',
            'Argument $list was passed both by position and by name.',
        ],
        'builtin-maximum-map-keys' => [
            '@use "sass:map"; .a {v:map.keys((a:1),false);}',
            [],
            TooManyArgumentsException::class,
            'Only 1 argument allowed, but 2 were passed.',
            'Only 1 argument allowed, but 2 were passed.',
        ],
        'builtin-maximum-map-keys-unknown' => [
            '@use "sass:map"; .a {v:map.keys((a:1),false,$extra:false);}',
            [],
            TooManyArgumentsException::class,
            'Only 1 positional argument allowed, but 2 were passed.',
            'Only 1 positional argument allowed, but 2 were passed.',
        ],
        'builtin-maximum-map-keys-conflict' => [
            '@use "sass:map"; .a {v:map.keys((a:1),false,$map:null);}',
            [],
            DuplicateArgumentException::class,
            'Argument $map was passed both by position and by name.',
            'Argument $map was passed both by position and by name.',
        ],
        'builtin-maximum-selector-parse' => [
            '@use "sass:selector"; .a {v:selector.parse(".a",false);}',
            [],
            TooManyArgumentsException::class,
            'Only 1 argument allowed, but 2 were passed.',
            'Only 1 argument allowed, but 2 were passed.',
        ],
        'builtin-maximum-selector-parse-unknown' => [
            '@use "sass:selector"; .a {v:selector.parse(".a",false,$extra:false);}',
            [],
            TooManyArgumentsException::class,
            'Only 1 positional argument allowed, but 2 were passed.',
            'Only 1 positional argument allowed, but 2 were passed.',
        ],
        'builtin-maximum-selector-parse-conflict' => [
            '@use "sass:selector"; .a {v:selector.parse(".a",false,$selector:null);}',
            [],
            DuplicateArgumentException::class,
            'Argument $selector was passed both by position and by name.',
            'Argument $selector was passed both by position and by name.',
        ],
        'builtin-maximum-math-abs' => [
            '@use "sass:math"; .a {v:math.abs(1,false);}',
            [],
            TooManyArgumentsException::class,
            'Only 1 argument allowed, but 2 were passed.',
            'Only 1 argument allowed, but 2 were passed.',
        ],
        'builtin-maximum-math-abs-unknown' => [
            '@use "sass:math"; .a {v:math.abs(1,false,$extra:false);}',
            [],
            TooManyArgumentsException::class,
            'Only 1 positional argument allowed, but 2 were passed.',
            'Only 1 positional argument allowed, but 2 were passed.',
        ],
        'builtin-maximum-math-abs-conflict' => [
            '@use "sass:math"; .a {v:math.abs(1,false,$number:null);}',
            [],
            DuplicateArgumentException::class,
            'Argument $number was passed both by position and by name.',
            'Argument $number was passed both by position and by name.',
        ],
        'builtin-maximum-meta-type-of' => [
            '@use "sass:meta"; .a {v:meta.type-of(1,false);}',
            [],
            TooManyArgumentsException::class,
            'Only 1 argument allowed, but 2 were passed.',
            'Only 1 argument allowed, but 2 were passed.',
        ],
        'builtin-maximum-meta-type-of-unknown' => [
            '@use "sass:meta"; .a {v:meta.type-of(1,false,$extra:false);}',
            [],
            TooManyArgumentsException::class,
            'Only 1 positional argument allowed, but 2 were passed.',
            'Only 1 positional argument allowed, but 2 were passed.',
        ],
        'builtin-maximum-meta-type-of-conflict' => [
            '@use "sass:meta"; .a {v:meta.type-of(1,false,$value:null);}',
            [],
            DuplicateArgumentException::class,
            'Argument $value was passed both by position and by name.',
            'Argument $value was passed both by position and by name.',
        ],
        'builtin-maximum-string-unique-id' => [
            '@use "sass:string"; .a {v:string.unique-id(false);}',
            [],
            TooManyArgumentsException::class,
            'Only 0 arguments allowed, but 1 was passed.',
            'Only 0 arguments allowed, but 1 was passed.',
        ],
        'builtin-maximum-string-unique-id-unknown' => [
            '@use "sass:string"; .a {v:string.unique-id(false,$extra:false);}',
            [],
            TooManyArgumentsException::class,
            'Only 0 positional arguments allowed, but 1 was passed.',
            'Only 0 positional arguments allowed, but 1 was passed.',
        ],
        'builtin-maximum-meta-content-exists' => [
            '@use "sass:meta"; .a {v:meta.content-exists(false);}',
            [],
            TooManyArgumentsException::class,
            'Only 0 arguments allowed, but 1 was passed.',
            'Only 0 arguments allowed, but 1 was passed.',
        ],
        'builtin-maximum-meta-content-exists-unknown' => [
            '@use "sass:meta"; .a {v:meta.content-exists(false,$extra:false);}',
            [],
            TooManyArgumentsException::class,
            'Only 0 positional arguments allowed, but 1 was passed.',
            'Only 0 positional arguments allowed, but 1 was passed.',
        ],
        'builtin-maximum-global-round-22' => [
            '.a {v:round(nearest, 15px, 10px);}',
            [],
            null,
            <<<'RESULT'
            .a {
              v: 20px;
            }
            RESULT,
            '.a{v:20px}',
        ],
        'builtin-maximum-qualified-round-23' => [
            '@use "sass:math"; .a {v:math.round(nearest, 15px, 10px);}',
            [],
            TooManyArgumentsException::class,
            'Only 1 argument allowed, but 3 were passed.',
            'Only 1 argument allowed, but 3 were passed.',
        ],
        'builtin-maximum-global-round-24' => [
            '.a {v:round(15px,10px);}',
            [],
            null,
            <<<'RESULT'
            .a {
              v: 20px;
            }
            RESULT,
            '.a{v:20px}',
        ],
        'builtin-maximum-qualified-round-25' => [
            '@use "sass:math"; .a {v:math.round(15px,10px);}',
            [],
            TooManyArgumentsException::class,
            'Only 1 argument allowed, but 2 were passed.',
            'Only 1 argument allowed, but 2 were passed.',
        ],
        'builtin-maximum-global-round-26' => [
            '.a {v:round(1,2,3,4);}',
            [],
            TooManyArgumentsException::class,
            'Only 3 arguments allowed, but 4 were passed.',
            'Only 3 arguments allowed, but 4 were passed.',
        ],
        'builtin-maximum-qualified-round-27' => [
            '@use "sass:math"; .a {v:math.round(1,2,3,4);}',
            [],
            TooManyArgumentsException::class,
            'Only 1 argument allowed, but 4 were passed.',
            'Only 1 argument allowed, but 4 were passed.',
        ],
        'builtin-maximum-global-clamp-28' => [
            '.a {v:clamp(var(--args),1,2,3);}',
            [],
            TooManyArgumentsException::class,
            'Only 3 arguments allowed, but 4 were passed.',
            'Only 3 arguments allowed, but 4 were passed.',
        ],
        'builtin-maximum-qualified-clamp-29' => [
            '@use "sass:math"; .a {v:math.clamp(var(--args),1,2,3);}',
            [],
            TooManyArgumentsException::class,
            'Only 3 arguments allowed, but 4 were passed.',
            'Only 3 arguments allowed, but 4 were passed.',
        ],
        'builtin-maximum-global-clamp-30' => [
            '.a {v:clamp(1,2,3,4);}',
            [],
            TooManyArgumentsException::class,
            'Only 3 arguments allowed, but 4 were passed.',
            'Only 3 arguments allowed, but 4 were passed.',
        ],
        'builtin-maximum-qualified-clamp-31' => [
            '@use "sass:math"; .a {v:math.clamp(1,2,3,4);}',
            [],
            TooManyArgumentsException::class,
            'Only 3 arguments allowed, but 4 were passed.',
            'Only 3 arguments allowed, but 4 were passed.',
        ],
        'builtin-maximum-global-abs-32' => [
            '.a {v:abs(var(--x),false);}',
            [],
            TooManyArgumentsException::class,
            'Only 1 argument allowed, but 2 were passed.',
            'Only 1 argument allowed, but 2 were passed.',
        ],
        'builtin-maximum-qualified-abs-33' => [
            '@use "sass:math"; .a {v:math.abs(var(--x),false);}',
            [],
            TooManyArgumentsException::class,
            'Only 1 argument allowed, but 2 were passed.',
            'Only 1 argument allowed, but 2 were passed.',
        ],
        'builtin-maximum-global-min-34' => [
            '.a {v:min(1,2,3,4);}',
            [],
            null,
            <<<'RESULT'
            .a {
              v: 1;
            }
            RESULT,
            '.a{v:1}',
        ],
        'builtin-maximum-qualified-min-35' => [
            '@use "sass:math"; .a {v:math.min(1,2,3,4);}',
            [],
            null,
            <<<'RESULT'
            .a {
              v: 1;
            }
            RESULT,
            '.a{v:1}',
        ],
        'builtin-maximum-list-zip-rest' => [
            '@use "sass:meta"; @use "sass:list"; .a {v:meta.inspect(list.zip());}',
            [],
            null,
            <<<'RESULT'
            .a {
              v: ();
            }
            RESULT,
            '.a{v:()}',
        ],
        'builtin-maximum-map-get-rest' => [
            '@use "sass:meta"; @use "sass:map"; .a {v:meta.inspect(map.get((a:(b:2)),a,b));}',
            [],
            null,
            <<<'RESULT'
            .a {
              v: 2;
            }
            RESULT,
            '.a{v:2}',
        ],
        'builtin-maximum-map-merge-rest' => [
            '@use "sass:meta"; @use "sass:map"; .a {v:meta.inspect(map.merge((a:(b:2)),a,(c:3)));}',
            [],
            null,
            <<<'RESULT'
            .a {
              v: (a: (b: 2, c: 3));
            }
            RESULT,
            '.a{v:(a: (b: 2, c: 3))}',
        ],
        'builtin-maximum-map-set-rest' => [
            '@use "sass:meta"; @use "sass:map"; .a {v:meta.inspect(map.set((),a,b,c,3));}',
            [],
            null,
            <<<'RESULT'
            .a {
              v: (a: (b: (c: 3)));
            }
            RESULT,
            '.a{v:(a: (b: (c: 3)))}',
        ],
        'builtin-maximum-map-remove-rest' => [
            '@use "sass:meta"; @use "sass:map"; .a {v:meta.inspect(map.remove((a:1,b:2),a,b));}',
            [],
            null,
            <<<'RESULT'
            .a {
              v: ();
            }
            RESULT,
            '.a{v:()}',
        ],
        'builtin-maximum-fixed-math-abs' => [
            '@use "sass:math"; .audit {value:math.abs(null,null);}',
            [],
            TooManyArgumentsException::class,
            'Only 1 argument allowed, but 2 were passed.',
            'Only 1 argument allowed, but 2 were passed.',
        ],
        'builtin-maximum-fixed-math-abs-keywords' => [
            '@use "sass:math"; .audit {value:math.abs(null,null,$extra:false);}',
            [],
            TooManyArgumentsException::class,
            'Only 1 positional argument allowed, but 2 were passed.',
            'Only 1 positional argument allowed, but 2 were passed.',
        ],
        'builtin-maximum-fixed-math-acos' => [
            '@use "sass:math"; .audit {value:math.acos(null,null);}',
            [],
            TooManyArgumentsException::class,
            'Only 1 argument allowed, but 2 were passed.',
            'Only 1 argument allowed, but 2 were passed.',
        ],
        'builtin-maximum-fixed-math-acos-keywords' => [
            '@use "sass:math"; .audit {value:math.acos(null,null,$extra:false);}',
            [],
            TooManyArgumentsException::class,
            'Only 1 positional argument allowed, but 2 were passed.',
            'Only 1 positional argument allowed, but 2 were passed.',
        ],
        'builtin-maximum-fixed-math-asin' => [
            '@use "sass:math"; .audit {value:math.asin(null,null);}',
            [],
            TooManyArgumentsException::class,
            'Only 1 argument allowed, but 2 were passed.',
            'Only 1 argument allowed, but 2 were passed.',
        ],
        'builtin-maximum-fixed-math-asin-keywords' => [
            '@use "sass:math"; .audit {value:math.asin(null,null,$extra:false);}',
            [],
            TooManyArgumentsException::class,
            'Only 1 positional argument allowed, but 2 were passed.',
            'Only 1 positional argument allowed, but 2 were passed.',
        ],
        'builtin-maximum-fixed-math-atan' => [
            '@use "sass:math"; .audit {value:math.atan(null,null);}',
            [],
            TooManyArgumentsException::class,
            'Only 1 argument allowed, but 2 were passed.',
            'Only 1 argument allowed, but 2 were passed.',
        ],
        'builtin-maximum-fixed-math-atan-keywords' => [
            '@use "sass:math"; .audit {value:math.atan(null,null,$extra:false);}',
            [],
            TooManyArgumentsException::class,
            'Only 1 positional argument allowed, but 2 were passed.',
            'Only 1 positional argument allowed, but 2 were passed.',
        ],
        'builtin-maximum-fixed-math-atan2' => [
            '@use "sass:math"; .audit {value:math.atan2(null,null,null);}',
            [],
            TooManyArgumentsException::class,
            'Only 2 arguments allowed, but 3 were passed.',
            'Only 2 arguments allowed, but 3 were passed.',
        ],
        'builtin-maximum-fixed-math-atan2-keywords' => [
            '@use "sass:math"; .audit {value:math.atan2(null,null,null,$extra:false);}',
            [],
            TooManyArgumentsException::class,
            'Only 2 positional arguments allowed, but 3 were passed.',
            'Only 2 positional arguments allowed, but 3 were passed.',
        ],
        'builtin-maximum-fixed-math-ceil' => [
            '@use "sass:math"; .audit {value:math.ceil(null,null);}',
            [],
            TooManyArgumentsException::class,
            'Only 1 argument allowed, but 2 were passed.',
            'Only 1 argument allowed, but 2 were passed.',
        ],
        'builtin-maximum-fixed-math-ceil-keywords' => [
            '@use "sass:math"; .audit {value:math.ceil(null,null,$extra:false);}',
            [],
            TooManyArgumentsException::class,
            'Only 1 positional argument allowed, but 2 were passed.',
            'Only 1 positional argument allowed, but 2 were passed.',
        ],
        'builtin-maximum-fixed-math-clamp' => [
            '@use "sass:math"; .audit {value:math.clamp(null,null,null,null);}',
            [],
            TooManyArgumentsException::class,
            'Only 3 arguments allowed, but 4 were passed.',
            'Only 3 arguments allowed, but 4 were passed.',
        ],
        'builtin-maximum-fixed-math-clamp-keywords' => [
            '@use "sass:math"; .audit {value:math.clamp(null,null,null,null,$extra:false);}',
            [],
            TooManyArgumentsException::class,
            'Only 3 positional arguments allowed, but 4 were passed.',
            'Only 3 positional arguments allowed, but 4 were passed.',
        ],
        'builtin-maximum-fixed-math-compatible' => [
            '@use "sass:math"; .audit {value:math.compatible(null,null,null);}',
            [],
            TooManyArgumentsException::class,
            'Only 2 arguments allowed, but 3 were passed.',
            'Only 2 arguments allowed, but 3 were passed.',
        ],
        'builtin-maximum-fixed-math-compatible-keywords' => [
            '@use "sass:math"; .audit {value:math.compatible(null,null,null,$extra:false);}',
            [],
            TooManyArgumentsException::class,
            'Only 2 positional arguments allowed, but 3 were passed.',
            'Only 2 positional arguments allowed, but 3 were passed.',
        ],
        'builtin-maximum-fixed-math-cos' => [
            '@use "sass:math"; .audit {value:math.cos(null,null);}',
            [],
            TooManyArgumentsException::class,
            'Only 1 argument allowed, but 2 were passed.',
            'Only 1 argument allowed, but 2 were passed.',
        ],
        'builtin-maximum-fixed-math-cos-keywords' => [
            '@use "sass:math"; .audit {value:math.cos(null,null,$extra:false);}',
            [],
            TooManyArgumentsException::class,
            'Only 1 positional argument allowed, but 2 were passed.',
            'Only 1 positional argument allowed, but 2 were passed.',
        ],
        'builtin-maximum-fixed-math-div' => [
            '@use "sass:math"; .audit {value:math.div(null,null,null);}',
            [],
            TooManyArgumentsException::class,
            'Only 2 arguments allowed, but 3 were passed.',
            'Only 2 arguments allowed, but 3 were passed.',
        ],
        'builtin-maximum-fixed-math-div-keywords' => [
            '@use "sass:math"; .audit {value:math.div(null,null,null,$extra:false);}',
            [],
            TooManyArgumentsException::class,
            'Only 2 positional arguments allowed, but 3 were passed.',
            'Only 2 positional arguments allowed, but 3 were passed.',
        ],
        'builtin-maximum-fixed-math-floor' => [
            '@use "sass:math"; .audit {value:math.floor(null,null);}',
            [],
            TooManyArgumentsException::class,
            'Only 1 argument allowed, but 2 were passed.',
            'Only 1 argument allowed, but 2 were passed.',
        ],
        'builtin-maximum-fixed-math-floor-keywords' => [
            '@use "sass:math"; .audit {value:math.floor(null,null,$extra:false);}',
            [],
            TooManyArgumentsException::class,
            'Only 1 positional argument allowed, but 2 were passed.',
            'Only 1 positional argument allowed, but 2 were passed.',
        ],
        'builtin-maximum-fixed-math-is-unitless' => [
            '@use "sass:math"; .audit {value:math.is-unitless(null,null);}',
            [],
            TooManyArgumentsException::class,
            'Only 1 argument allowed, but 2 were passed.',
            'Only 1 argument allowed, but 2 were passed.',
        ],
        'builtin-maximum-fixed-math-is-unitless-keywords' => [
            '@use "sass:math"; .audit {value:math.is-unitless(null,null,$extra:false);}',
            [],
            TooManyArgumentsException::class,
            'Only 1 positional argument allowed, but 2 were passed.',
            'Only 1 positional argument allowed, but 2 were passed.',
        ],
        'builtin-maximum-fixed-math-log' => [
            '@use "sass:math"; .audit {value:math.log(null,null,null);}',
            [],
            TooManyArgumentsException::class,
            'Only 2 arguments allowed, but 3 were passed.',
            'Only 2 arguments allowed, but 3 were passed.',
        ],
        'builtin-maximum-fixed-math-log-keywords' => [
            '@use "sass:math"; .audit {value:math.log(null,null,null,$extra:false);}',
            [],
            TooManyArgumentsException::class,
            'Only 2 positional arguments allowed, but 3 were passed.',
            'Only 2 positional arguments allowed, but 3 were passed.',
        ],
        'builtin-maximum-fixed-math-percentage' => [
            '@use "sass:math"; .audit {value:math.percentage(null,null);}',
            [],
            TooManyArgumentsException::class,
            'Only 1 argument allowed, but 2 were passed.',
            'Only 1 argument allowed, but 2 were passed.',
        ],
        'builtin-maximum-fixed-math-percentage-keywords' => [
            '@use "sass:math"; .audit {value:math.percentage(null,null,$extra:false);}',
            [],
            TooManyArgumentsException::class,
            'Only 1 positional argument allowed, but 2 were passed.',
            'Only 1 positional argument allowed, but 2 were passed.',
        ],
        'builtin-maximum-fixed-math-pow' => [
            '@use "sass:math"; .audit {value:math.pow(null,null,null);}',
            [],
            TooManyArgumentsException::class,
            'Only 2 arguments allowed, but 3 were passed.',
            'Only 2 arguments allowed, but 3 were passed.',
        ],
        'builtin-maximum-fixed-math-pow-keywords' => [
            '@use "sass:math"; .audit {value:math.pow(null,null,null,$extra:false);}',
            [],
            TooManyArgumentsException::class,
            'Only 2 positional arguments allowed, but 3 were passed.',
            'Only 2 positional arguments allowed, but 3 were passed.',
        ],
        'builtin-maximum-fixed-math-random' => [
            '@use "sass:math"; .audit {value:math.random(null,null);}',
            [],
            TooManyArgumentsException::class,
            'Only 1 argument allowed, but 2 were passed.',
            'Only 1 argument allowed, but 2 were passed.',
        ],
        'builtin-maximum-fixed-math-random-keywords' => [
            '@use "sass:math"; .audit {value:math.random(null,null,$extra:false);}',
            [],
            TooManyArgumentsException::class,
            'Only 1 positional argument allowed, but 2 were passed.',
            'Only 1 positional argument allowed, but 2 were passed.',
        ],
        'builtin-maximum-fixed-math-round' => [
            '@use "sass:math"; .audit {value:math.round(null,null);}',
            [],
            TooManyArgumentsException::class,
            'Only 1 argument allowed, but 2 were passed.',
            'Only 1 argument allowed, but 2 were passed.',
        ],
        'builtin-maximum-fixed-math-round-keywords' => [
            '@use "sass:math"; .audit {value:math.round(null,null,$extra:false);}',
            [],
            TooManyArgumentsException::class,
            'Only 1 positional argument allowed, but 2 were passed.',
            'Only 1 positional argument allowed, but 2 were passed.',
        ],
        'builtin-maximum-fixed-math-sin' => [
            '@use "sass:math"; .audit {value:math.sin(null,null);}',
            [],
            TooManyArgumentsException::class,
            'Only 1 argument allowed, but 2 were passed.',
            'Only 1 argument allowed, but 2 were passed.',
        ],
        'builtin-maximum-fixed-math-sin-keywords' => [
            '@use "sass:math"; .audit {value:math.sin(null,null,$extra:false);}',
            [],
            TooManyArgumentsException::class,
            'Only 1 positional argument allowed, but 2 were passed.',
            'Only 1 positional argument allowed, but 2 were passed.',
        ],
        'builtin-maximum-fixed-math-sqrt' => [
            '@use "sass:math"; .audit {value:math.sqrt(null,null);}',
            [],
            TooManyArgumentsException::class,
            'Only 1 argument allowed, but 2 were passed.',
            'Only 1 argument allowed, but 2 were passed.',
        ],
        'builtin-maximum-fixed-math-sqrt-keywords' => [
            '@use "sass:math"; .audit {value:math.sqrt(null,null,$extra:false);}',
            [],
            TooManyArgumentsException::class,
            'Only 1 positional argument allowed, but 2 were passed.',
            'Only 1 positional argument allowed, but 2 were passed.',
        ],
        'builtin-maximum-fixed-math-tan' => [
            '@use "sass:math"; .audit {value:math.tan(null,null);}',
            [],
            TooManyArgumentsException::class,
            'Only 1 argument allowed, but 2 were passed.',
            'Only 1 argument allowed, but 2 were passed.',
        ],
        'builtin-maximum-fixed-math-tan-keywords' => [
            '@use "sass:math"; .audit {value:math.tan(null,null,$extra:false);}',
            [],
            TooManyArgumentsException::class,
            'Only 1 positional argument allowed, but 2 were passed.',
            'Only 1 positional argument allowed, but 2 were passed.',
        ],
        'builtin-maximum-fixed-math-unit' => [
            '@use "sass:math"; .audit {value:math.unit(null,null);}',
            [],
            TooManyArgumentsException::class,
            'Only 1 argument allowed, but 2 were passed.',
            'Only 1 argument allowed, but 2 were passed.',
        ],
        'builtin-maximum-fixed-math-unit-keywords' => [
            '@use "sass:math"; .audit {value:math.unit(null,null,$extra:false);}',
            [],
            TooManyArgumentsException::class,
            'Only 1 positional argument allowed, but 2 were passed.',
            'Only 1 positional argument allowed, but 2 were passed.',
        ],
        'builtin-maximum-fixed-string-index' => [
            '@use "sass:string"; .audit {value:string.index(null,null,null);}',
            [],
            TooManyArgumentsException::class,
            'Only 2 arguments allowed, but 3 were passed.',
            'Only 2 arguments allowed, but 3 were passed.',
        ],
        'builtin-maximum-fixed-string-index-keywords' => [
            '@use "sass:string"; .audit {value:string.index(null,null,null,$extra:false);}',
            [],
            TooManyArgumentsException::class,
            'Only 2 positional arguments allowed, but 3 were passed.',
            'Only 2 positional arguments allowed, but 3 were passed.',
        ],
        'builtin-maximum-fixed-string-insert' => [
            '@use "sass:string"; .audit {value:string.insert(null,null,null,null);}',
            [],
            TooManyArgumentsException::class,
            'Only 3 arguments allowed, but 4 were passed.',
            'Only 3 arguments allowed, but 4 were passed.',
        ],
        'builtin-maximum-fixed-string-insert-keywords' => [
            '@use "sass:string"; .audit {value:string.insert(null,null,null,null,$extra:false);}',
            [],
            TooManyArgumentsException::class,
            'Only 3 positional arguments allowed, but 4 were passed.',
            'Only 3 positional arguments allowed, but 4 were passed.',
        ],
        'builtin-maximum-fixed-string-length' => [
            '@use "sass:string"; .audit {value:string.length(null,null);}',
            [],
            TooManyArgumentsException::class,
            'Only 1 argument allowed, but 2 were passed.',
            'Only 1 argument allowed, but 2 were passed.',
        ],
        'builtin-maximum-fixed-string-length-keywords' => [
            '@use "sass:string"; .audit {value:string.length(null,null,$extra:false);}',
            [],
            TooManyArgumentsException::class,
            'Only 1 positional argument allowed, but 2 were passed.',
            'Only 1 positional argument allowed, but 2 were passed.',
        ],
        'builtin-maximum-fixed-string-quote' => [
            '@use "sass:string"; .audit {value:string.quote(null,null);}',
            [],
            TooManyArgumentsException::class,
            'Only 1 argument allowed, but 2 were passed.',
            'Only 1 argument allowed, but 2 were passed.',
        ],
        'builtin-maximum-fixed-string-quote-keywords' => [
            '@use "sass:string"; .audit {value:string.quote(null,null,$extra:false);}',
            [],
            TooManyArgumentsException::class,
            'Only 1 positional argument allowed, but 2 were passed.',
            'Only 1 positional argument allowed, but 2 were passed.',
        ],
        'builtin-maximum-fixed-string-slice' => [
            '@use "sass:string"; .audit {value:string.slice(null,null,null,null);}',
            [],
            TooManyArgumentsException::class,
            'Only 3 arguments allowed, but 4 were passed.',
            'Only 3 arguments allowed, but 4 were passed.',
        ],
        'builtin-maximum-fixed-string-slice-keywords' => [
            '@use "sass:string"; .audit {value:string.slice(null,null,null,null,$extra:false);}',
            [],
            TooManyArgumentsException::class,
            'Only 3 positional arguments allowed, but 4 were passed.',
            'Only 3 positional arguments allowed, but 4 were passed.',
        ],
        'builtin-maximum-fixed-string-split' => [
            '@use "sass:string"; .audit {value:string.split(null,null,null,null);}',
            [],
            TooManyArgumentsException::class,
            'Only 3 arguments allowed, but 4 were passed.',
            'Only 3 arguments allowed, but 4 were passed.',
        ],
        'builtin-maximum-fixed-string-split-keywords' => [
            '@use "sass:string"; .audit {value:string.split(null,null,null,null,$extra:false);}',
            [],
            TooManyArgumentsException::class,
            'Only 3 positional arguments allowed, but 4 were passed.',
            'Only 3 positional arguments allowed, but 4 were passed.',
        ],
        'builtin-maximum-fixed-string-to-lower-case' => [
            '@use "sass:string"; .audit {value:string.to-lower-case(null,null);}',
            [],
            TooManyArgumentsException::class,
            'Only 1 argument allowed, but 2 were passed.',
            'Only 1 argument allowed, but 2 were passed.',
        ],
        'builtin-maximum-fixed-string-to-lower-case-keywords' => [
            '@use "sass:string"; .audit {value:string.to-lower-case(null,null,$extra:false);}',
            [],
            TooManyArgumentsException::class,
            'Only 1 positional argument allowed, but 2 were passed.',
            'Only 1 positional argument allowed, but 2 were passed.',
        ],
        'builtin-maximum-fixed-string-to-upper-case' => [
            '@use "sass:string"; .audit {value:string.to-upper-case(null,null);}',
            [],
            TooManyArgumentsException::class,
            'Only 1 argument allowed, but 2 were passed.',
            'Only 1 argument allowed, but 2 were passed.',
        ],
        'builtin-maximum-fixed-string-to-upper-case-keywords' => [
            '@use "sass:string"; .audit {value:string.to-upper-case(null,null,$extra:false);}',
            [],
            TooManyArgumentsException::class,
            'Only 1 positional argument allowed, but 2 were passed.',
            'Only 1 positional argument allowed, but 2 were passed.',
        ],
        'builtin-maximum-fixed-string-unique-id' => [
            '@use "sass:string"; .audit {value:string.unique-id(null);}',
            [],
            TooManyArgumentsException::class,
            'Only 0 arguments allowed, but 1 was passed.',
            'Only 0 arguments allowed, but 1 was passed.',
        ],
        'builtin-maximum-fixed-string-unique-id-keywords' => [
            '@use "sass:string"; .audit {value:string.unique-id(null,$extra:false);}',
            [],
            TooManyArgumentsException::class,
            'Only 0 positional arguments allowed, but 1 was passed.',
            'Only 0 positional arguments allowed, but 1 was passed.',
        ],
        'builtin-maximum-fixed-string-unquote' => [
            '@use "sass:string"; .audit {value:string.unquote(null,null);}',
            [],
            TooManyArgumentsException::class,
            'Only 1 argument allowed, but 2 were passed.',
            'Only 1 argument allowed, but 2 were passed.',
        ],
        'builtin-maximum-fixed-string-unquote-keywords' => [
            '@use "sass:string"; .audit {value:string.unquote(null,null,$extra:false);}',
            [],
            TooManyArgumentsException::class,
            'Only 1 positional argument allowed, but 2 were passed.',
            'Only 1 positional argument allowed, but 2 were passed.',
        ],
        'builtin-maximum-fixed-list-append' => [
            '@use "sass:list"; .audit {value:list.append(null,null,null,null,null);}',
            [],
            TooManyArgumentsException::class,
            'Only 4 arguments allowed, but 5 were passed.',
            'Only 4 arguments allowed, but 5 were passed.',
        ],
        'builtin-maximum-fixed-list-append-keywords' => [
            '@use "sass:list"; .audit {value:list.append(null,null,null,null,null,$extra:false);}',
            [],
            TooManyArgumentsException::class,
            'Only 4 positional arguments allowed, but 5 were passed.',
            'Only 4 positional arguments allowed, but 5 were passed.',
        ],
        'builtin-maximum-fixed-list-index' => [
            '@use "sass:list"; .audit {value:list.index(null,null,null);}',
            [],
            TooManyArgumentsException::class,
            'Only 2 arguments allowed, but 3 were passed.',
            'Only 2 arguments allowed, but 3 were passed.',
        ],
        'builtin-maximum-fixed-list-index-keywords' => [
            '@use "sass:list"; .audit {value:list.index(null,null,null,$extra:false);}',
            [],
            TooManyArgumentsException::class,
            'Only 2 positional arguments allowed, but 3 were passed.',
            'Only 2 positional arguments allowed, but 3 were passed.',
        ],
        'builtin-maximum-fixed-list-is-bracketed' => [
            '@use "sass:list"; .audit {value:list.is-bracketed(null,null);}',
            [],
            TooManyArgumentsException::class,
            'Only 1 argument allowed, but 2 were passed.',
            'Only 1 argument allowed, but 2 were passed.',
        ],
        'builtin-maximum-fixed-list-is-bracketed-keywords' => [
            '@use "sass:list"; .audit {value:list.is-bracketed(null,null,$extra:false);}',
            [],
            TooManyArgumentsException::class,
            'Only 1 positional argument allowed, but 2 were passed.',
            'Only 1 positional argument allowed, but 2 were passed.',
        ],
        'builtin-maximum-fixed-list-join' => [
            '@use "sass:list"; .audit {value:list.join(null,null,null,null,null);}',
            [],
            TooManyArgumentsException::class,
            'Only 4 arguments allowed, but 5 were passed.',
            'Only 4 arguments allowed, but 5 were passed.',
        ],
        'builtin-maximum-fixed-list-join-keywords' => [
            '@use "sass:list"; .audit {value:list.join(null,null,null,null,null,$extra:false);}',
            [],
            TooManyArgumentsException::class,
            'Only 4 positional arguments allowed, but 5 were passed.',
            'Only 4 positional arguments allowed, but 5 were passed.',
        ],
        'builtin-maximum-fixed-list-length' => [
            '@use "sass:list"; .audit {value:list.length(null,null);}',
            [],
            TooManyArgumentsException::class,
            'Only 1 argument allowed, but 2 were passed.',
            'Only 1 argument allowed, but 2 were passed.',
        ],
        'builtin-maximum-fixed-list-length-keywords' => [
            '@use "sass:list"; .audit {value:list.length(null,null,$extra:false);}',
            [],
            TooManyArgumentsException::class,
            'Only 1 positional argument allowed, but 2 were passed.',
            'Only 1 positional argument allowed, but 2 were passed.',
        ],
        'builtin-maximum-fixed-list-nth' => [
            '@use "sass:list"; .audit {value:list.nth(null,null,null);}',
            [],
            TooManyArgumentsException::class,
            'Only 2 arguments allowed, but 3 were passed.',
            'Only 2 arguments allowed, but 3 were passed.',
        ],
        'builtin-maximum-fixed-list-nth-keywords' => [
            '@use "sass:list"; .audit {value:list.nth(null,null,null,$extra:false);}',
            [],
            TooManyArgumentsException::class,
            'Only 2 positional arguments allowed, but 3 were passed.',
            'Only 2 positional arguments allowed, but 3 were passed.',
        ],
        'builtin-maximum-fixed-list-separator' => [
            '@use "sass:list"; .audit {value:list.separator(null,null);}',
            [],
            TooManyArgumentsException::class,
            'Only 1 argument allowed, but 2 were passed.',
            'Only 1 argument allowed, but 2 were passed.',
        ],
        'builtin-maximum-fixed-list-separator-keywords' => [
            '@use "sass:list"; .audit {value:list.separator(null,null,$extra:false);}',
            [],
            TooManyArgumentsException::class,
            'Only 1 positional argument allowed, but 2 were passed.',
            'Only 1 positional argument allowed, but 2 were passed.',
        ],
        'builtin-maximum-fixed-list-set-nth' => [
            '@use "sass:list"; .audit {value:list.set-nth(null,null,null,null);}',
            [],
            TooManyArgumentsException::class,
            'Only 3 arguments allowed, but 4 were passed.',
            'Only 3 arguments allowed, but 4 were passed.',
        ],
        'builtin-maximum-fixed-list-set-nth-keywords' => [
            '@use "sass:list"; .audit {value:list.set-nth(null,null,null,null,$extra:false);}',
            [],
            TooManyArgumentsException::class,
            'Only 3 positional arguments allowed, but 4 were passed.',
            'Only 3 positional arguments allowed, but 4 were passed.',
        ],
        'builtin-maximum-fixed-map-deep-merge' => [
            '@use "sass:map"; .audit {value:map.deep-merge(null,null,null);}',
            [],
            TooManyArgumentsException::class,
            'Only 2 arguments allowed, but 3 were passed.',
            'Only 2 arguments allowed, but 3 were passed.',
        ],
        'builtin-maximum-fixed-map-deep-merge-keywords' => [
            '@use "sass:map"; .audit {value:map.deep-merge(null,null,null,$extra:false);}',
            [],
            TooManyArgumentsException::class,
            'Only 2 positional arguments allowed, but 3 were passed.',
            'Only 2 positional arguments allowed, but 3 were passed.',
        ],
        'builtin-maximum-fixed-map-keys' => [
            '@use "sass:map"; .audit {value:map.keys(null,null);}',
            [],
            TooManyArgumentsException::class,
            'Only 1 argument allowed, but 2 were passed.',
            'Only 1 argument allowed, but 2 were passed.',
        ],
        'builtin-maximum-fixed-map-keys-keywords' => [
            '@use "sass:map"; .audit {value:map.keys(null,null,$extra:false);}',
            [],
            TooManyArgumentsException::class,
            'Only 1 positional argument allowed, but 2 were passed.',
            'Only 1 positional argument allowed, but 2 were passed.',
        ],
        'builtin-maximum-fixed-map-values' => [
            '@use "sass:map"; .audit {value:map.values(null,null);}',
            [],
            TooManyArgumentsException::class,
            'Only 1 argument allowed, but 2 were passed.',
            'Only 1 argument allowed, but 2 were passed.',
        ],
        'builtin-maximum-fixed-map-values-keywords' => [
            '@use "sass:map"; .audit {value:map.values(null,null,$extra:false);}',
            [],
            TooManyArgumentsException::class,
            'Only 1 positional argument allowed, but 2 were passed.',
            'Only 1 positional argument allowed, but 2 were passed.',
        ],
        'builtin-maximum-fixed-selector-extend' => [
            '@use "sass:selector"; .audit {value:selector.extend(null,null,null,null);}',
            [],
            TooManyArgumentsException::class,
            'Only 3 arguments allowed, but 4 were passed.',
            'Only 3 arguments allowed, but 4 were passed.',
        ],
        'builtin-maximum-fixed-selector-extend-keywords' => [
            '@use "sass:selector"; .audit {value:selector.extend(null,null,null,null,$extra:false);}',
            [],
            TooManyArgumentsException::class,
            'Only 3 positional arguments allowed, but 4 were passed.',
            'Only 3 positional arguments allowed, but 4 were passed.',
        ],
        'builtin-maximum-fixed-selector-is-superselector' => [
            '@use "sass:selector"; .audit {value:selector.is-superselector(null,null,null);}',
            [],
            TooManyArgumentsException::class,
            'Only 2 arguments allowed, but 3 were passed.',
            'Only 2 arguments allowed, but 3 were passed.',
        ],
        'builtin-maximum-fixed-selector-is-superselector-keywords' => [
            '@use "sass:selector"; .audit {value:selector.is-superselector(null,null,null,$extra:false);}',
            [],
            TooManyArgumentsException::class,
            'Only 2 positional arguments allowed, but 3 were passed.',
            'Only 2 positional arguments allowed, but 3 were passed.',
        ],
        'builtin-maximum-fixed-selector-parse' => [
            '@use "sass:selector"; .audit {value:selector.parse(null,null);}',
            [],
            TooManyArgumentsException::class,
            'Only 1 argument allowed, but 2 were passed.',
            'Only 1 argument allowed, but 2 were passed.',
        ],
        'builtin-maximum-fixed-selector-parse-keywords' => [
            '@use "sass:selector"; .audit {value:selector.parse(null,null,$extra:false);}',
            [],
            TooManyArgumentsException::class,
            'Only 1 positional argument allowed, but 2 were passed.',
            'Only 1 positional argument allowed, but 2 were passed.',
        ],
        'builtin-maximum-fixed-selector-replace' => [
            '@use "sass:selector"; .audit {value:selector.replace(null,null,null,null);}',
            [],
            TooManyArgumentsException::class,
            'Only 3 arguments allowed, but 4 were passed.',
            'Only 3 arguments allowed, but 4 were passed.',
        ],
        'builtin-maximum-fixed-selector-replace-keywords' => [
            '@use "sass:selector"; .audit {value:selector.replace(null,null,null,null,$extra:false);}',
            [],
            TooManyArgumentsException::class,
            'Only 3 positional arguments allowed, but 4 were passed.',
            'Only 3 positional arguments allowed, but 4 were passed.',
        ],
        'builtin-maximum-fixed-selector-simple-selectors' => [
            '@use "sass:selector"; .audit {value:selector.simple-selectors(null,null);}',
            [],
            TooManyArgumentsException::class,
            'Only 1 argument allowed, but 2 were passed.',
            'Only 1 argument allowed, but 2 were passed.',
        ],
        'builtin-maximum-fixed-selector-simple-selectors-keywords' => [
            '@use "sass:selector"; .audit {value:selector.simple-selectors(null,null,$extra:false);}',
            [],
            TooManyArgumentsException::class,
            'Only 1 positional argument allowed, but 2 were passed.',
            'Only 1 positional argument allowed, but 2 were passed.',
        ],
        'builtin-maximum-fixed-selector-unify' => [
            '@use "sass:selector"; .audit {value:selector.unify(null,null,null);}',
            [],
            TooManyArgumentsException::class,
            'Only 2 arguments allowed, but 3 were passed.',
            'Only 2 arguments allowed, but 3 were passed.',
        ],
        'builtin-maximum-fixed-selector-unify-keywords' => [
            '@use "sass:selector"; .audit {value:selector.unify(null,null,null,$extra:false);}',
            [],
            TooManyArgumentsException::class,
            'Only 2 positional arguments allowed, but 3 were passed.',
            'Only 2 positional arguments allowed, but 3 were passed.',
        ],
        'builtin-maximum-fixed-meta-accepts-content' => [
            '@use "sass:meta"; .audit {value:meta.accepts-content(null,null);}',
            [],
            TooManyArgumentsException::class,
            'Only 1 argument allowed, but 2 were passed.',
            'Only 1 argument allowed, but 2 were passed.',
        ],
        'builtin-maximum-fixed-meta-accepts-content-keywords' => [
            '@use "sass:meta"; .audit {value:meta.accepts-content(null,null,$extra:false);}',
            [],
            TooManyArgumentsException::class,
            'Only 1 positional argument allowed, but 2 were passed.',
            'Only 1 positional argument allowed, but 2 were passed.',
        ],
        'builtin-maximum-fixed-meta-calc-args' => [
            '@use "sass:meta"; .audit {value:meta.calc-args(null,null);}',
            [],
            TooManyArgumentsException::class,
            'Only 1 argument allowed, but 2 were passed.',
            'Only 1 argument allowed, but 2 were passed.',
        ],
        'builtin-maximum-fixed-meta-calc-args-keywords' => [
            '@use "sass:meta"; .audit {value:meta.calc-args(null,null,$extra:false);}',
            [],
            TooManyArgumentsException::class,
            'Only 1 positional argument allowed, but 2 were passed.',
            'Only 1 positional argument allowed, but 2 were passed.',
        ],
        'builtin-maximum-fixed-meta-calc-name' => [
            '@use "sass:meta"; .audit {value:meta.calc-name(null,null);}',
            [],
            TooManyArgumentsException::class,
            'Only 1 argument allowed, but 2 were passed.',
            'Only 1 argument allowed, but 2 were passed.',
        ],
        'builtin-maximum-fixed-meta-calc-name-keywords' => [
            '@use "sass:meta"; .audit {value:meta.calc-name(null,null,$extra:false);}',
            [],
            TooManyArgumentsException::class,
            'Only 1 positional argument allowed, but 2 were passed.',
            'Only 1 positional argument allowed, but 2 were passed.',
        ],
        'builtin-maximum-fixed-meta-content-exists' => [
            '@use "sass:meta"; .audit {value:meta.content-exists(null);}',
            [],
            TooManyArgumentsException::class,
            'Only 0 arguments allowed, but 1 was passed.',
            'Only 0 arguments allowed, but 1 was passed.',
        ],
        'builtin-maximum-fixed-meta-content-exists-keywords' => [
            '@use "sass:meta"; .audit {value:meta.content-exists(null,$extra:false);}',
            [],
            TooManyArgumentsException::class,
            'Only 0 positional arguments allowed, but 1 was passed.',
            'Only 0 positional arguments allowed, but 1 was passed.',
        ],
        'builtin-maximum-fixed-meta-feature-exists' => [
            '@use "sass:meta"; .audit {value:meta.feature-exists(null,null);}',
            [],
            TooManyArgumentsException::class,
            'Only 1 argument allowed, but 2 were passed.',
            'Only 1 argument allowed, but 2 were passed.',
        ],
        'builtin-maximum-fixed-meta-feature-exists-keywords' => [
            '@use "sass:meta"; .audit {value:meta.feature-exists(null,null,$extra:false);}',
            [],
            TooManyArgumentsException::class,
            'Only 1 positional argument allowed, but 2 were passed.',
            'Only 1 positional argument allowed, but 2 were passed.',
        ],
        'builtin-maximum-fixed-meta-function-exists' => [
            '@use "sass:meta"; .audit {value:meta.function-exists(null,null,null);}',
            [],
            TooManyArgumentsException::class,
            'Only 2 arguments allowed, but 3 were passed.',
            'Only 2 arguments allowed, but 3 were passed.',
        ],
        'builtin-maximum-fixed-meta-function-exists-keywords' => [
            '@use "sass:meta"; .audit {value:meta.function-exists(null,null,null,$extra:false);}',
            [],
            TooManyArgumentsException::class,
            'Only 2 positional arguments allowed, but 3 were passed.',
            'Only 2 positional arguments allowed, but 3 were passed.',
        ],
        'builtin-maximum-fixed-meta-get-function' => [
            '@use "sass:meta"; .audit {value:meta.get-function(null,null,null,null);}',
            [],
            TooManyArgumentsException::class,
            'Only 3 arguments allowed, but 4 were passed.',
            'Only 3 arguments allowed, but 4 were passed.',
        ],
        'builtin-maximum-fixed-meta-get-function-keywords' => [
            '@use "sass:meta"; .audit {value:meta.get-function(null,null,null,null,$extra:false);}',
            [],
            TooManyArgumentsException::class,
            'Only 3 positional arguments allowed, but 4 were passed.',
            'Only 3 positional arguments allowed, but 4 were passed.',
        ],
        'builtin-maximum-fixed-meta-get-mixin' => [
            '@use "sass:meta"; .audit {value:meta.get-mixin(null,null,null);}',
            [],
            TooManyArgumentsException::class,
            'Only 2 arguments allowed, but 3 were passed.',
            'Only 2 arguments allowed, but 3 were passed.',
        ],
        'builtin-maximum-fixed-meta-get-mixin-keywords' => [
            '@use "sass:meta"; .audit {value:meta.get-mixin(null,null,null,$extra:false);}',
            [],
            TooManyArgumentsException::class,
            'Only 2 positional arguments allowed, but 3 were passed.',
            'Only 2 positional arguments allowed, but 3 were passed.',
        ],
        'builtin-maximum-fixed-meta-get-module' => [
            '@use "sass:meta"; .audit {value:meta.get-module(null,null);}',
            [],
            TooManyArgumentsException::class,
            'Only 1 argument allowed, but 2 were passed.',
            'Only 1 argument allowed, but 2 were passed.',
        ],
        'builtin-maximum-fixed-meta-get-module-keywords' => [
            '@use "sass:meta"; .audit {value:meta.get-module(null,null,$extra:false);}',
            [],
            TooManyArgumentsException::class,
            'Only 1 positional argument allowed, but 2 were passed.',
            'Only 1 positional argument allowed, but 2 were passed.',
        ],
        'builtin-maximum-fixed-meta-global-variable-exists' => [
            '@use "sass:meta"; .audit {value:meta.global-variable-exists(null,null,null);}',
            [],
            TooManyArgumentsException::class,
            'Only 2 arguments allowed, but 3 were passed.',
            'Only 2 arguments allowed, but 3 were passed.',
        ],
        'builtin-maximum-fixed-meta-global-variable-exists-keywords' => [
            '@use "sass:meta"; .audit {value:meta.global-variable-exists(null,null,null,$extra:false);}',
            [],
            TooManyArgumentsException::class,
            'Only 2 positional arguments allowed, but 3 were passed.',
            'Only 2 positional arguments allowed, but 3 were passed.',
        ],
        'builtin-maximum-fixed-meta-inspect' => [
            '@use "sass:meta"; .audit {value:meta.inspect(null,null);}',
            [],
            TooManyArgumentsException::class,
            'Only 1 argument allowed, but 2 were passed.',
            'Only 1 argument allowed, but 2 were passed.',
        ],
        'builtin-maximum-fixed-meta-inspect-keywords' => [
            '@use "sass:meta"; .audit {value:meta.inspect(null,null,$extra:false);}',
            [],
            TooManyArgumentsException::class,
            'Only 1 positional argument allowed, but 2 were passed.',
            'Only 1 positional argument allowed, but 2 were passed.',
        ],
        'builtin-maximum-fixed-meta-keywords' => [
            '@use "sass:meta"; .audit {value:meta.keywords(null,null);}',
            [],
            TooManyArgumentsException::class,
            'Only 1 argument allowed, but 2 were passed.',
            'Only 1 argument allowed, but 2 were passed.',
        ],
        'builtin-maximum-fixed-meta-keywords-keywords' => [
            '@use "sass:meta"; .audit {value:meta.keywords(null,null,$extra:false);}',
            [],
            TooManyArgumentsException::class,
            'Only 1 positional argument allowed, but 2 were passed.',
            'Only 1 positional argument allowed, but 2 were passed.',
        ],
        'builtin-maximum-fixed-meta-mixin-exists' => [
            '@use "sass:meta"; .audit {value:meta.mixin-exists(null,null,null);}',
            [],
            TooManyArgumentsException::class,
            'Only 2 arguments allowed, but 3 were passed.',
            'Only 2 arguments allowed, but 3 were passed.',
        ],
        'builtin-maximum-fixed-meta-mixin-exists-keywords' => [
            '@use "sass:meta"; .audit {value:meta.mixin-exists(null,null,null,$extra:false);}',
            [],
            TooManyArgumentsException::class,
            'Only 2 positional arguments allowed, but 3 were passed.',
            'Only 2 positional arguments allowed, but 3 were passed.',
        ],
        'builtin-maximum-fixed-meta-module-functions' => [
            '@use "sass:meta"; .audit {value:meta.module-functions(null,null);}',
            [],
            TooManyArgumentsException::class,
            'Only 1 argument allowed, but 2 were passed.',
            'Only 1 argument allowed, but 2 were passed.',
        ],
        'builtin-maximum-fixed-meta-module-functions-keywords' => [
            '@use "sass:meta"; .audit {value:meta.module-functions(null,null,$extra:false);}',
            [],
            TooManyArgumentsException::class,
            'Only 1 positional argument allowed, but 2 were passed.',
            'Only 1 positional argument allowed, but 2 were passed.',
        ],
        'builtin-maximum-fixed-meta-module-mixins' => [
            '@use "sass:meta"; .audit {value:meta.module-mixins(null,null);}',
            [],
            TooManyArgumentsException::class,
            'Only 1 argument allowed, but 2 were passed.',
            'Only 1 argument allowed, but 2 were passed.',
        ],
        'builtin-maximum-fixed-meta-module-mixins-keywords' => [
            '@use "sass:meta"; .audit {value:meta.module-mixins(null,null,$extra:false);}',
            [],
            TooManyArgumentsException::class,
            'Only 1 positional argument allowed, but 2 were passed.',
            'Only 1 positional argument allowed, but 2 were passed.',
        ],
        'builtin-maximum-fixed-meta-module-variables' => [
            '@use "sass:meta"; .audit {value:meta.module-variables(null,null);}',
            [],
            TooManyArgumentsException::class,
            'Only 1 argument allowed, but 2 were passed.',
            'Only 1 argument allowed, but 2 were passed.',
        ],
        'builtin-maximum-fixed-meta-module-variables-keywords' => [
            '@use "sass:meta"; .audit {value:meta.module-variables(null,null,$extra:false);}',
            [],
            TooManyArgumentsException::class,
            'Only 1 positional argument allowed, but 2 were passed.',
            'Only 1 positional argument allowed, but 2 were passed.',
        ],
        'builtin-maximum-fixed-meta-type-of' => [
            '@use "sass:meta"; .audit {value:meta.type-of(null,null);}',
            [],
            TooManyArgumentsException::class,
            'Only 1 argument allowed, but 2 were passed.',
            'Only 1 argument allowed, but 2 were passed.',
        ],
        'builtin-maximum-fixed-meta-type-of-keywords' => [
            '@use "sass:meta"; .audit {value:meta.type-of(null,null,$extra:false);}',
            [],
            TooManyArgumentsException::class,
            'Only 1 positional argument allowed, but 2 were passed.',
            'Only 1 positional argument allowed, but 2 were passed.',
        ],
        'builtin-maximum-fixed-meta-variable-exists' => [
            '@use "sass:meta"; .audit {value:meta.variable-exists(null,null,null);}',
            [],
            TooManyArgumentsException::class,
            'Only 2 arguments allowed, but 3 were passed.',
            'Only 1 argument allowed, but 3 were passed.',
        ],
        'builtin-maximum-fixed-meta-variable-exists-keywords' => [
            '@use "sass:meta"; .audit {value:meta.variable-exists(null,null,null,$extra:false);}',
            [],
            TooManyArgumentsException::class,
            'Only 2 positional arguments allowed, but 3 were passed.',
            'Only 1 positional argument allowed, but 3 were passed.',
        ],
        'builtin-maximum-optional-sparse' => [
            '@use "sass:list"; @use "sass:meta"; @use "sass:string"; .a {v:meta.inspect(list.append($list:[1],$val:false,$bracketed:true)); s:string.slice($string:abcd,$end_at:3,$start_at:2);}',
            [],
            null,
            <<<'RESULT'
            .a {
              v: [1 false];
              s: bc;
            }
            RESULT,
            '.a{v:[1 false];s:bc}',
        ],
        'builtin-maximum-named-reordered' => [
            '@use "sass:string"; .a {v:string.insert($index:1,$insert:x,$string:ab);}',
            [],
            null,
            <<<'RESULT'
            .a {
              v: xab;
            }
            RESULT,
            '.a{v:xab}',
        ],
        'builtin-maximum-saved' => [
            '@use "sass:math"; @use "sass:meta"; $f:meta.get-function("abs",$module:"math"); .a {v:meta.call($f,1,2);}',
            [],
            TooManyArgumentsException::class,
            'Only 1 argument allowed, but 2 were passed.',
            'Only 1 argument allowed, but 2 were passed.',
        ],
        'builtin-maximum-export' => [
            '@use "sass:math"; @use "sass:meta"; @use "sass:map"; $f:map.get(meta.module-functions("math"),"abs"); .a {v:meta.call($f,1,2);}',
            [],
            TooManyArgumentsException::class,
            'Only 1 argument allowed, but 2 were passed.',
            'Only 1 argument allowed, but 2 were passed.',
        ],
        'builtin-maximum-alias' => [
            '@use "sass:string" as text; .a {v:text.length(abc,false);}',
            [],
            TooManyArgumentsException::class,
            'Only 1 argument allowed, but 2 were passed.',
            'Only 1 argument allowed, but 2 were passed.',
        ],
        'builtin-maximum-forwarded' => [
            '@use "forwarded" as f; .a {v:f.n-length(abc,false);}',
            ['/forwarded.scss' => '@forward "sass:string" as n-*;'],
            TooManyArgumentsException::class,
            'Only 1 argument allowed, but 2 were passed.',
            'Only 1 argument allowed, but 2 were passed.',
        ],
        'builtin-maximum-global-alias' => [
            '.a {v:str-length(abc,false);}',
            [],
            TooManyArgumentsException::class,
            'Only 1 argument allowed, but 2 were passed.',
            'Only 1 argument allowed, but 2 were passed.',
        ],
        'builtin-maximum-spread' => [
            '@use "sass:list"; .a {v:list.length(([1],false)...);}',
            [],
            TooManyArgumentsException::class,
            'Only 1 argument allowed, but 2 were passed.',
            'Only 1 argument allowed, but 2 were passed.',
        ],
        'builtin-maximum-rest-many' => [
            '@use "sass:meta"; @use "sass:math"; @use "sass:list"; @use "sass:selector"; .a {min:math.min(4,3,2,1); max:math.max(1,2,3,4); hypot:math.hypot(1,2,2); zip:meta.inspect(list.zip((a,b),(1,2),(false,true))); slash:meta.inspect(list.slash(1,2,3)); append:selector.append(".a","-b","-c"); nest:selector.nest(".a",".b",".c");}',
            [],
            null,
            <<<'RESULT'
            .a {
              min: 1;
              max: 4;
              hypot: 3;
              zip: a 1 false, b 2 true;
              slash: 1 / 2 / 3;
              append: .a-b-c;
              nest: .a .b .c;
            }
            RESULT,
            '.a{min:1;max:4;hypot:3;zip:a 1 false, b 2 true;slash:1 / 2 / 3;append:.a-b-c;nest:.a .b .c}',
        ],
        'builtin-maximum-map-paths' => [
            '@use "sass:meta"; @use "sass:map"; .a {has:map.has-key((a:(b:2)),a,b); get:map.get((a:(b:2)),a,b); remove:meta.inspect(map.deep-remove((a:(b:2,c:3)),a,b)); merge:meta.inspect(map.merge((a:(b:2)),a,(c:3))); set:meta.inspect(map.set((),a,b,c,3));}',
            [],
            null,
            <<<'RESULT'
            .a {
              has: true;
              get: 2;
              remove: (a: (c: 3));
              merge: (a: (b: 2, c: 3));
              set: (a: (b: (c: 3)));
            }
            RESULT,
            '.a{has:true;get:2;remove:(a: (c: 3));merge:(a: (b: 2, c: 3));set:(a: (b: (c: 3)))}',
        ],
        'builtin-maximum-call-rest' => [
            '@use "sass:meta"; @function f($first,$tail...){@return meta.inspect($tail);} .a {v:meta.call(meta.get-function("f"),1,2,3,4);}',
            [],
            null,
            <<<'RESULT'
            .a {
              v: 2, 3, 4;
            }
            RESULT,
            '.a{v:2, 3, 4}',
        ],
        'builtin-maximum-module-extension' => [
            '@use "sass:meta"; @use "helpers"; .a {named:meta.variable-exists($name:answer,$module:helpers); positional:meta.variable-exists(answer,helpers);}',
            ['/helpers.scss' => '$answer:42;'],
            ['COMPRESSED' => UnknownParameterException::class],
            <<<'RESULT'
            .a {
              named: true;
              positional: true;
            }
            RESULT,
            'No parameter named $module.',
        ],
    ])->with([Style::EXPANDED, Style::COMPRESSED]);
});
