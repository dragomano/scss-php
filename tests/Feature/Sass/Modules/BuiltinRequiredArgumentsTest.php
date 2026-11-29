<?php

declare(strict_types=1);

use Bugo\SCSS\Compiler;
use Bugo\SCSS\CompilerOptions;
use Bugo\SCSS\Exceptions\MissingArgumentException;
use Bugo\SCSS\Exceptions\UnknownParameterException;
use Bugo\SCSS\Output\CustomOutputProfile;
use Bugo\SCSS\Output\OutputProfiles;
use Bugo\SCSS\Style;
use Tests\Support\MemoryLoader;

describe('Builtin required parameter workflow', function () {
    it('validates required parameters and preserves compiler reuse', function (
        string $source,
        array $files,
        ?string $exception,
        string $expanded,
        string $compressed,
        Style $style,
    ) {
        $compiler = new Compiler(new CompilerOptions(
            style: $style,
            profiles: new OutputProfiles(compressed: new CustomOutputProfile()),
        ), loader: new MemoryLoader($files, '/'));
        $expected = $style === Style::EXPANDED ? $expanded : $compressed;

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
        'builtin-required-math-abs-missing' => [
            <<<'SCSS'
            @use "sass:meta"; @use "sass:math"; .audit { value:math.abs(); }
            SCSS,
            [],
            MissingArgumentException::class,
            <<<'RESULT'
            Missing argument $number.
            RESULT,
            <<<'RESULT'
            Missing argument $number.
            RESULT,
        ],
        'builtin-required-math-abs-unknown' => [
            <<<'SCSS'
            @use "sass:meta"; @use "sass:math"; .audit { value:math.abs($extra:false); }
            SCSS,
            [],
            MissingArgumentException::class,
            <<<'RESULT'
            Missing argument $number.
            RESULT,
            <<<'RESULT'
            Missing argument $number.
            RESULT,
        ],
        'builtin-required-math-pow-missing' => [
            <<<'SCSS'
            @use "sass:meta"; @use "sass:math"; .audit { value:math.pow(2); }
            SCSS,
            [],
            MissingArgumentException::class,
            <<<'RESULT'
            Missing argument $exponent.
            RESULT,
            <<<'RESULT'
            Missing argument $exponent.
            RESULT,
        ],
        'builtin-required-math-pow-unknown' => [
            <<<'SCSS'
            @use "sass:meta"; @use "sass:math"; .audit { value:math.pow(2,$extra:false); }
            SCSS,
            [],
            MissingArgumentException::class,
            <<<'RESULT'
            Missing argument $exponent.
            RESULT,
            <<<'RESULT'
            Missing argument $exponent.
            RESULT,
        ],
        'builtin-required-string-length-missing' => [
            <<<'SCSS'
            @use "sass:meta"; @use "sass:string"; .audit { value:string.length(); }
            SCSS,
            [],
            MissingArgumentException::class,
            <<<'RESULT'
            Missing argument $string.
            RESULT,
            <<<'RESULT'
            Missing argument $string.
            RESULT,
        ],
        'builtin-required-string-length-unknown' => [
            <<<'SCSS'
            @use "sass:meta"; @use "sass:string"; .audit { value:string.length($extra:false); }
            SCSS,
            [],
            MissingArgumentException::class,
            <<<'RESULT'
            Missing argument $string.
            RESULT,
            <<<'RESULT'
            Missing argument $string.
            RESULT,
        ],
        'builtin-required-string-insert-missing' => [
            <<<'SCSS'
            @use "sass:meta"; @use "sass:string"; .audit { value:string.insert("a","b"); }
            SCSS,
            [],
            MissingArgumentException::class,
            <<<'RESULT'
            Missing argument $index.
            RESULT,
            <<<'RESULT'
            Missing argument $index.
            RESULT,
        ],
        'builtin-required-string-insert-unknown' => [
            <<<'SCSS'
            @use "sass:meta"; @use "sass:string"; .audit { value:string.insert("a","b",$extra:false); }
            SCSS,
            [],
            MissingArgumentException::class,
            <<<'RESULT'
            Missing argument $index.
            RESULT,
            <<<'RESULT'
            Missing argument $index.
            RESULT,
        ],
        'builtin-required-string-slice-missing' => [
            <<<'SCSS'
            @use "sass:meta"; @use "sass:string"; .audit { value:string.slice("abc"); }
            SCSS,
            [],
            MissingArgumentException::class,
            <<<'RESULT'
            Missing argument $start-at.
            RESULT,
            <<<'RESULT'
            Missing argument $start-at.
            RESULT,
        ],
        'builtin-required-string-slice-unknown' => [
            <<<'SCSS'
            @use "sass:meta"; @use "sass:string"; .audit { value:string.slice("abc",$extra:false); }
            SCSS,
            [],
            MissingArgumentException::class,
            <<<'RESULT'
            Missing argument $start-at.
            RESULT,
            <<<'RESULT'
            Missing argument $start-at.
            RESULT,
        ],
        'builtin-required-string-split-missing' => [
            <<<'SCSS'
            @use "sass:meta"; @use "sass:string"; .audit { value:string.split("abc"); }
            SCSS,
            [],
            MissingArgumentException::class,
            <<<'RESULT'
            Missing argument $separator.
            RESULT,
            <<<'RESULT'
            Missing argument $separator.
            RESULT,
        ],
        'builtin-required-string-split-unknown' => [
            <<<'SCSS'
            @use "sass:meta"; @use "sass:string"; .audit { value:string.split("abc",$extra:false); }
            SCSS,
            [],
            MissingArgumentException::class,
            <<<'RESULT'
            Missing argument $separator.
            RESULT,
            <<<'RESULT'
            Missing argument $separator.
            RESULT,
        ],
        'builtin-required-list-length-missing' => [
            <<<'SCSS'
            @use "sass:meta"; @use "sass:list"; .audit { value:list.length(); }
            SCSS,
            [],
            MissingArgumentException::class,
            <<<'RESULT'
            Missing argument $list.
            RESULT,
            <<<'RESULT'
            Missing argument $list.
            RESULT,
        ],
        'builtin-required-list-length-unknown' => [
            <<<'SCSS'
            @use "sass:meta"; @use "sass:list"; .audit { value:list.length($extra:false); }
            SCSS,
            [],
            MissingArgumentException::class,
            <<<'RESULT'
            Missing argument $list.
            RESULT,
            <<<'RESULT'
            Missing argument $list.
            RESULT,
        ],
        'builtin-required-list-append-missing' => [
            <<<'SCSS'
            @use "sass:meta"; @use "sass:list"; .audit { value:list.append([1]); }
            SCSS,
            [],
            MissingArgumentException::class,
            <<<'RESULT'
            Missing argument $val.
            RESULT,
            <<<'RESULT'
            Missing argument $val.
            RESULT,
        ],
        'builtin-required-list-append-unknown' => [
            <<<'SCSS'
            @use "sass:meta"; @use "sass:list"; .audit { value:list.append([1],$extra:false); }
            SCSS,
            [],
            MissingArgumentException::class,
            <<<'RESULT'
            Missing argument $val.
            RESULT,
            <<<'RESULT'
            Missing argument $val.
            RESULT,
        ],
        'builtin-required-list-join-missing' => [
            <<<'SCSS'
            @use "sass:meta"; @use "sass:list"; .audit { value:list.join([1]); }
            SCSS,
            [],
            MissingArgumentException::class,
            <<<'RESULT'
            Missing argument $list2.
            RESULT,
            <<<'RESULT'
            Missing argument $list2.
            RESULT,
        ],
        'builtin-required-list-join-unknown' => [
            <<<'SCSS'
            @use "sass:meta"; @use "sass:list"; .audit { value:list.join([1],$extra:false); }
            SCSS,
            [],
            MissingArgumentException::class,
            <<<'RESULT'
            Missing argument $list2.
            RESULT,
            <<<'RESULT'
            Missing argument $list2.
            RESULT,
        ],
        'builtin-required-map-keys-missing' => [
            <<<'SCSS'
            @use "sass:meta"; @use "sass:map"; .audit { value:map.keys(); }
            SCSS,
            [],
            MissingArgumentException::class,
            <<<'RESULT'
            Missing argument $map.
            RESULT,
            <<<'RESULT'
            Missing argument $map.
            RESULT,
        ],
        'builtin-required-map-keys-unknown' => [
            <<<'SCSS'
            @use "sass:meta"; @use "sass:map"; .audit { value:map.keys($extra:false); }
            SCSS,
            [],
            MissingArgumentException::class,
            <<<'RESULT'
            Missing argument $map.
            RESULT,
            <<<'RESULT'
            Missing argument $map.
            RESULT,
        ],
        'builtin-required-map-get-missing' => [
            <<<'SCSS'
            @use "sass:meta"; @use "sass:map"; .audit { value:map.get((a:1)); }
            SCSS,
            [],
            MissingArgumentException::class,
            <<<'RESULT'
            Missing argument $key.
            RESULT,
            <<<'RESULT'
            Missing argument $key.
            RESULT,
        ],
        'builtin-required-map-get-unknown' => [
            <<<'SCSS'
            @use "sass:meta"; @use "sass:map"; .audit { value:map.get((a:1),$extra:false); }
            SCSS,
            [],
            MissingArgumentException::class,
            <<<'RESULT'
            Missing argument $key.
            RESULT,
            <<<'RESULT'
            Missing argument $key.
            RESULT,
        ],
        'builtin-required-map-deep-remove-missing' => [
            <<<'SCSS'
            @use "sass:meta"; @use "sass:map"; .audit { value:map.deep-remove((a:1)); }
            SCSS,
            [],
            MissingArgumentException::class,
            <<<'RESULT'
            Missing argument $key.
            RESULT,
            <<<'RESULT'
            Missing argument $key.
            RESULT,
        ],
        'builtin-required-map-deep-remove-unknown' => [
            <<<'SCSS'
            @use "sass:meta"; @use "sass:map"; .audit { value:map.deep-remove((a:1),$extra:false); }
            SCSS,
            [],
            MissingArgumentException::class,
            <<<'RESULT'
            Missing argument $key.
            RESULT,
            <<<'RESULT'
            Missing argument $key.
            RESULT,
        ],
        'builtin-required-map-remove-missing' => [
            <<<'SCSS'
            @use "sass:meta"; @use "sass:map"; .audit { value:map.remove(); }
            SCSS,
            [],
            MissingArgumentException::class,
            <<<'RESULT'
            Missing argument $map.
            RESULT,
            <<<'RESULT'
            Missing argument $map.
            RESULT,
        ],
        'builtin-required-map-remove-unknown' => [
            <<<'SCSS'
            @use "sass:meta"; @use "sass:map"; .audit { value:map.remove($extra:false); }
            SCSS,
            [],
            MissingArgumentException::class,
            <<<'RESULT'
            Missing argument $map.
            RESULT,
            <<<'RESULT'
            Missing argument $map.
            RESULT,
        ],
        'builtin-required-selector-parse-missing' => [
            <<<'SCSS'
            @use "sass:meta"; @use "sass:selector"; .audit { value:selector.parse(); }
            SCSS,
            [],
            MissingArgumentException::class,
            <<<'RESULT'
            Missing argument $selector.
            RESULT,
            <<<'RESULT'
            Missing argument $selector.
            RESULT,
        ],
        'builtin-required-selector-parse-unknown' => [
            <<<'SCSS'
            @use "sass:meta"; @use "sass:selector"; .audit { value:selector.parse($extra:false); }
            SCSS,
            [],
            MissingArgumentException::class,
            <<<'RESULT'
            Missing argument $selector.
            RESULT,
            <<<'RESULT'
            Missing argument $selector.
            RESULT,
        ],
        'builtin-required-selector-extend-missing' => [
            <<<'SCSS'
            @use "sass:meta"; @use "sass:selector"; .audit { value:selector.extend(".a",".b"); }
            SCSS,
            [],
            MissingArgumentException::class,
            <<<'RESULT'
            Missing argument $extender.
            RESULT,
            <<<'RESULT'
            Missing argument $extender.
            RESULT,
        ],
        'builtin-required-selector-extend-unknown' => [
            <<<'SCSS'
            @use "sass:meta"; @use "sass:selector"; .audit { value:selector.extend(".a",".b",$extra:false); }
            SCSS,
            [],
            MissingArgumentException::class,
            <<<'RESULT'
            Missing argument $extender.
            RESULT,
            <<<'RESULT'
            Missing argument $extender.
            RESULT,
        ],
        'builtin-required-meta-inspect-missing' => [
            <<<'SCSS'
            @use "sass:meta"; .audit { value:meta.inspect(); }
            SCSS,
            [],
            MissingArgumentException::class,
            <<<'RESULT'
            Missing argument $value.
            RESULT,
            <<<'RESULT'
            Missing argument $value.
            RESULT,
        ],
        'builtin-required-meta-inspect-unknown' => [
            <<<'SCSS'
            @use "sass:meta"; .audit { value:meta.inspect($extra:false); }
            SCSS,
            [],
            MissingArgumentException::class,
            <<<'RESULT'
            Missing argument $value.
            RESULT,
            <<<'RESULT'
            Missing argument $value.
            RESULT,
        ],
        'builtin-required-meta-get-function-missing' => [
            <<<'SCSS'
            @use "sass:meta"; .audit { value:meta.get-function(); }
            SCSS,
            [],
            MissingArgumentException::class,
            <<<'RESULT'
            Missing argument $name.
            RESULT,
            <<<'RESULT'
            Missing argument $name.
            RESULT,
        ],
        'builtin-required-meta-get-function-unknown' => [
            <<<'SCSS'
            @use "sass:meta"; .audit { value:meta.get-function($extra:false); }
            SCSS,
            [],
            MissingArgumentException::class,
            <<<'RESULT'
            Missing argument $name.
            RESULT,
            <<<'RESULT'
            Missing argument $name.
            RESULT,
        ],
        'builtin-required-meta-function-exists-missing' => [
            <<<'SCSS'
            @use "sass:meta"; .audit { value:meta.function-exists(); }
            SCSS,
            [],
            MissingArgumentException::class,
            <<<'RESULT'
            Missing argument $name.
            RESULT,
            <<<'RESULT'
            Missing argument $name.
            RESULT,
        ],
        'builtin-required-meta-function-exists-unknown' => [
            <<<'SCSS'
            @use "sass:meta"; .audit { value:meta.function-exists($extra:false); }
            SCSS,
            [],
            MissingArgumentException::class,
            <<<'RESULT'
            Missing argument $name.
            RESULT,
            <<<'RESULT'
            Missing argument $name.
            RESULT,
        ],
        'builtin-required-meta-variable-exists-missing' => [
            <<<'SCSS'
            @use "sass:meta"; .audit { value:meta.variable-exists(); }
            SCSS,
            [],
            MissingArgumentException::class,
            <<<'RESULT'
            Missing argument $name.
            RESULT,
            <<<'RESULT'
            Missing argument $name.
            RESULT,
        ],
        'builtin-required-meta-variable-exists-unknown' => [
            <<<'SCSS'
            @use "sass:meta"; .audit { value:meta.variable-exists($extra:false); }
            SCSS,
            [],
            MissingArgumentException::class,
            <<<'RESULT'
            Missing argument $name.
            RESULT,
            <<<'RESULT'
            Missing argument $name.
            RESULT,
        ],
        'builtin-required-missing-before-late-duplicate' => [
            <<<'SCSS'
            @use "sass:meta"; @use "sass:string"; .audit { value:string.insert($insert:"b",$index:1,$string:"a",$extra:false); }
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
        'builtin-required-parameter-order' => [
            <<<'SCSS'
            @use "sass:meta"; @use "sass:string"; .audit { value:string.insert($index:1,$insert:"x"); }
            SCSS,
            [],
            MissingArgumentException::class,
            <<<'RESULT'
            Missing argument $string.
            RESULT,
            <<<'RESULT'
            Missing argument $string.
            RESULT,
        ],
        'builtin-required-early-missing-late-conflict' => [
            <<<'SCSS'
            @use "sass:meta"; @use "sass:string"; .audit { value:string.insert((insert:"b",index:1)...); }
            SCSS,
            [],
            MissingArgumentException::class,
            <<<'RESULT'
            Missing argument $string.
            RESULT,
            <<<'RESULT'
            Missing argument $string.
            RESULT,
        ],
        'builtin-required-map-deep-remove-no-key' => [
            <<<'SCSS'
            @use "sass:meta"; @use "sass:map"; .audit { value:meta.inspect(map.deep-remove((a:1))); }
            SCSS,
            [],
            MissingArgumentException::class,
            <<<'RESULT'
            Missing argument $key.
            RESULT,
            <<<'RESULT'
            Missing argument $key.
            RESULT,
        ],
        'builtin-required-rest-controls' => [
            <<<'SCSS'
            @use "sass:meta"; @use "sass:math"; @use "sass:list"; .audit { min:math.min(1,2); hypot:math.hypot(3,4); zip:meta.inspect(list.zip()); }
            SCSS,
            [],
            null,
            <<<'RESULT'
            .audit {
              min: 1;
              hypot: 5;
              zip: ();
            }
            RESULT,
            <<<'RESULT'
            .audit{min:1;hypot:5;zip:()}
            RESULT,
        ],
        'builtin-required-optional-controls' => [
            <<<'SCSS'
            @use "sass:meta"; @use "sass:string"; @use "sass:math"; @use "sass:list"; .audit { slice:string.slice("abc",2); log:math.log(8,2); append:meta.inspect(list.append([1],false)); }
            SCSS,
            [],
            null,
            <<<'RESULT'
            .audit {
              slice: "bc";
              log: 3;
              append: [1 false];
            }
            RESULT,
            <<<'RESULT'
            .audit{slice:"bc";log:3;append:[1 false]}
            RESULT,
        ],
        'builtin-required-optional-named' => [
            <<<'SCSS'
            @use "sass:meta"; @use "sass:string"; .audit { value:string.slice($string:"abcd",$start_at:2,$end_at:3); }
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
        'builtin-required-falsy-supplied' => [
            <<<'SCSS'
            @use "sass:meta"; @use "sass:list"; .audit { null:meta.type-of(null); false:meta.inspect(false); zero:meta.inspect(0); empty:meta.inspect(""); append:meta.inspect(list.append([],null)); }
            SCSS,
            [],
            null,
            <<<'RESULT'
            .audit {
              null: null;
              false: false;
              zero: 0;
              empty: "";
              append: [null];
            }
            RESULT,
            <<<'RESULT'
            .audit{null:null;false:false;zero:0;empty:"";append:[null]}
            RESULT,
        ],
        'builtin-required-saved' => [
            <<<'SCSS'
            @use "sass:meta"; @use "sass:math"; $f:meta.get-function("pow",$module:"math"); .audit { value:meta.call($f,2,$extra:false); }
            SCSS,
            [],
            MissingArgumentException::class,
            <<<'RESULT'
            Missing argument $exponent.
            RESULT,
            <<<'RESULT'
            Missing argument $exponent.
            RESULT,
        ],
        'builtin-required-alias' => [
            <<<'SCSS'
            @use "sass:meta"; @use "sass:math" as numbers; .audit { value:numbers.pow(2,$extra:false); }
            SCSS,
            [],
            MissingArgumentException::class,
            <<<'RESULT'
            Missing argument $exponent.
            RESULT,
            <<<'RESULT'
            Missing argument $exponent.
            RESULT,
        ],
        'builtin-required-forwarded' => [
            <<<'SCSS'
            @use "sass:meta"; @use "forwarded" as f; .audit { value:f.n-pow(2,$extra:false); }
            SCSS,
            ['/forwarded.scss' => '@forward "sass:math" as n-*;'],
            MissingArgumentException::class,
            <<<'RESULT'
            Missing argument $exponent.
            RESULT,
            <<<'RESULT'
            Missing argument $exponent.
            RESULT,
        ],
        'builtin-required-module-extension' => [
            <<<'SCSS'
            @use "sass:meta"; @use "helpers"; .audit { value:meta.variable-exists($name:"answer",$module:"helpers"); }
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
        'builtin-required-css-clamp-var' => [
            <<<'SCSS'
            @use "sass:meta"; .audit { value:clamp(var(--args)); }
            SCSS,
            [],
            null,
            <<<'RESULT'
            .audit {
              value: clamp(var(--args));
            }
            RESULT,
            <<<'RESULT'
            .audit{value:clamp(var(--args))}
            RESULT,
        ],
        'builtin-required-css-clamp-string' => [
            <<<'SCSS'
            @use "sass:meta"; $x: foo; .audit { value:clamp($x); }
            SCSS,
            [],
            null,
            <<<'RESULT'
            .audit {
              value: clamp(foo);
            }
            RESULT,
            <<<'RESULT'
            .audit{value:clamp(foo)}
            RESULT,
        ],
        'builtin-required-css-clamp-interpolation' => [
            <<<'SCSS'
            @use "sass:meta"; .audit { value:clamp(#{foo}); }
            SCSS,
            [],
            null,
            <<<'RESULT'
            .audit {
              value: clamp(foo);
            }
            RESULT,
            <<<'RESULT'
            .audit{value:clamp(foo)}
            RESULT,
        ],
        'builtin-required-css-clamp-second-opaque' => [
            <<<'SCSS'
            @use "sass:meta"; .audit { value:clamp(1px,var(--args)); }
            SCSS,
            [],
            null,
            <<<'RESULT'
            .audit {
              value: clamp(1px, var(--args));
            }
            RESULT,
            <<<'RESULT'
            .audit{value:clamp(1px,var(--args))}
            RESULT,
        ],
        'builtin-required-css-clamp-first-opaque' => [
            <<<'SCSS'
            @use "sass:meta"; .audit { value:clamp(var(--args),2px); }
            SCSS,
            [],
            null,
            <<<'RESULT'
            .audit {
              value: clamp(var(--args), 2px);
            }
            RESULT,
            <<<'RESULT'
            .audit{value:clamp(var(--args),2px)}
            RESULT,
        ],
        'builtin-required-math-clamp-incomplete' => [
            <<<'SCSS'
            @use "sass:meta"; @use "sass:math"; .audit { value:math.clamp(var(--args)); }
            SCSS,
            [],
            MissingArgumentException::class,
            <<<'RESULT'
            Missing argument $number.
            RESULT,
            <<<'RESULT'
            Missing argument $number.
            RESULT,
        ],
    ])->with([Style::EXPANDED, Style::COMPRESSED]);
});
