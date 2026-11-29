<?php

declare(strict_types=1);

use Bugo\SCSS\Compiler;
use Bugo\SCSS\CompilerOptions;
use Bugo\SCSS\Output\CustomOutputProfile;
use Bugo\SCSS\Output\OutputProfiles;
use Bugo\SCSS\Style;
use Tests\Support\MemoryLoader;

describe('Resolved spread arguments', function () {
    it('preserves spread results and compiler reuse', function (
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
        'spread-resolution-null-map' => [
            '@use "sass:meta"; @use "sass:list"; @use "sass:string"; @function f($value){@return $value;} .a{v:meta.inspect(f((value:null)...));type:meta.type-of(f((value:null)...));}',
            [],
            null,
            <<<'RESULT'
            .a {
              v: null;
              type: null;
            }
            RESULT,
            '.a{v:null;type:null}',
        ],
        'spread-resolution-null-list' => [
            '@use "sass:meta"; @use "sass:list"; @use "sass:string"; @function f($value){@return $value;} .a{v:meta.inspect(f((null,)...));type:meta.type-of(f((null,)...));}',
            [],
            null,
            <<<'RESULT'
            .a {
              v: null;
              type: null;
            }
            RESULT,
            '.a{v:null;type:null}',
        ],
        'spread-resolution-false-map' => [
            '@use "sass:meta"; @use "sass:list"; @use "sass:string"; @function f($value){@return $value;} .a{v:meta.inspect(f((value:false)...));type:meta.type-of(f((value:false)...));}',
            [],
            null,
            <<<'RESULT'
            .a {
              v: false;
              type: bool;
            }
            RESULT,
            '.a{v:false;type:bool}',
        ],
        'spread-resolution-false-list' => [
            '@use "sass:meta"; @use "sass:list"; @use "sass:string"; @function f($value){@return $value;} .a{v:meta.inspect(f((false,)...));type:meta.type-of(f((false,)...));}',
            [],
            null,
            <<<'RESULT'
            .a {
              v: false;
              type: bool;
            }
            RESULT,
            '.a{v:false;type:bool}',
        ],
        'spread-resolution-zero-map' => [
            '@use "sass:meta"; @use "sass:list"; @use "sass:string"; @function f($value){@return $value;} .a{v:meta.inspect(f((value:0)...));type:meta.type-of(f((value:0)...));}',
            [],
            null,
            <<<'RESULT'
            .a {
              v: 0;
              type: number;
            }
            RESULT,
            '.a{v:0;type:number}',
        ],
        'spread-resolution-zero-list' => [
            '@use "sass:meta"; @use "sass:list"; @use "sass:string"; @function f($value){@return $value;} .a{v:meta.inspect(f((0,)...));type:meta.type-of(f((0,)...));}',
            [],
            null,
            <<<'RESULT'
            .a {
              v: 0;
              type: number;
            }
            RESULT,
            '.a{v:0;type:number}',
        ],
        'spread-resolution-quoted-map' => [
            '@use "sass:meta"; @use "sass:list"; @use "sass:string"; @function f($value){@return $value;} .a{v:meta.inspect(f((value:"text")...));type:meta.type-of(f((value:"text")...));}',
            [],
            null,
            <<<'RESULT'
            .a {
              v: "text";
              type: string;
            }
            RESULT,
            '.a{v:"text";type:string}',
        ],
        'spread-resolution-quoted-list' => [
            '@use "sass:meta"; @use "sass:list"; @use "sass:string"; @function f($value){@return $value;} .a{v:meta.inspect(f(("text",)...));type:meta.type-of(f(("text",)...));}',
            [],
            null,
            <<<'RESULT'
            .a {
              v: "text";
              type: string;
            }
            RESULT,
            '.a{v:"text";type:string}',
        ],
        'spread-resolution-raw-looking-map' => [
            '@use "sass:meta"; @use "sass:list"; @use "sass:string"; @function f($value){@return $value;} .a{v:meta.inspect(f((value:"\\#{text}")...));type:meta.type-of(f((value:"\\#{text}")...));}',
            [],
            null,
            <<<'RESULT'
            .a {
              v: "#{text}";
              type: string;
            }
            RESULT,
            '.a{v:"#{text}";type:string}',
        ],
        'spread-resolution-raw-looking-list' => [
            '@use "sass:meta"; @use "sass:list"; @use "sass:string"; @function f($value){@return $value;} .a{v:meta.inspect(f(("\\#{text}",)...));type:meta.type-of(f(("\\#{text}",)...));}',
            [],
            null,
            <<<'RESULT'
            .a {
              v: "#{text}";
              type: string;
            }
            RESULT,
            '.a{v:"#{text}";type:string}',
        ],
        'spread-resolution-nested-list-map' => [
            '@use "sass:meta"; @use "sass:list"; @use "sass:string"; @function f($value){@return $value;} .a{v:meta.inspect(f((value:[a,b])...));type:meta.type-of(f((value:[a,b])...));}',
            [],
            null,
            <<<'RESULT'
            .a {
              v: [a, b];
              type: list;
            }
            RESULT,
            '.a{v:[a,b];type:list}',
        ],
        'spread-resolution-nested-list-list' => [
            '@use "sass:meta"; @use "sass:list"; @use "sass:string"; @function f($value){@return $value;} .a{v:meta.inspect(f(([a,b],)...));type:meta.type-of(f(([a,b],)...));}',
            [],
            null,
            <<<'RESULT'
            .a {
              v: [a, b];
              type: list;
            }
            RESULT,
            '.a{v:[a,b];type:list}',
        ],
        'spread-resolution-calculation-map' => [
            '@use "sass:meta"; @use "sass:list"; @use "sass:string"; @function f($value){@return $value;} .a{v:meta.inspect(f((value:calc(100% - 2px))...));type:meta.type-of(f((value:calc(100% - 2px))...));}',
            [],
            null,
            <<<'RESULT'
            .a {
              v: calc(100% - 2px);
              type: calculation;
            }
            RESULT,
            '.a{v:calc(100% - 2px);type:calculation}',
        ],
        'spread-resolution-calculation-list' => [
            '@use "sass:meta"; @use "sass:list"; @use "sass:string"; @function f($value){@return $value;} .a{v:meta.inspect(f((calc(100% - 2px),)...));type:meta.type-of(f((calc(100% - 2px),)...));}',
            [],
            null,
            <<<'RESULT'
            .a {
              v: calc(100% - 2px);
              type: calculation;
            }
            RESULT,
            '.a{v:calc(100% - 2px);type:calculation}',
        ],
        'spread-resolution-slash-map' => [
            '@use "sass:meta"; @use "sass:list"; @use "sass:string"; @function f($value){@return $value;} .a{v:meta.inspect(f((value:10px/2)...));type:meta.type-of(f((value:10px/2)...));}',
            [],
            null,
            <<<'RESULT'
            .a {
              v: 5px;
              type: number;
            }
            RESULT,
            '.a{v:5px;type:number}',
        ],
        'spread-resolution-slash-list' => [
            '@use "sass:meta"; @use "sass:list"; @use "sass:string"; @function f($value){@return $value;} .a{v:meta.inspect(f((10px/2,)...));type:meta.type-of(f((10px/2,)...));}',
            [],
            null,
            <<<'RESULT'
            .a {
              v: 5px;
              type: number;
            }
            RESULT,
            '.a{v:5px;type:number}',
        ],
        'spread-resolution-color-map' => [
            '@use "sass:meta"; @use "sass:list"; @use "sass:string"; @function f($value){@return $value;} .a{v:meta.inspect(f((value:#112233)...));type:meta.type-of(f((value:#112233)...));}',
            [],
            null,
            <<<'RESULT'
            .a {
              v: #112233;
              type: color;
            }
            RESULT,
            '.a{v:#123;type:color}',
        ],
        'spread-resolution-color-list' => [
            '@use "sass:meta"; @use "sass:list"; @use "sass:string"; @function f($value){@return $value;} .a{v:meta.inspect(f((#112233,)...));type:meta.type-of(f((#112233,)...));}',
            [],
            null,
            <<<'RESULT'
            .a {
              v: #112233;
              type: color;
            }
            RESULT,
            '.a{v:#123;type:color}',
        ],
        'spread-resolution-forward' => [
            '@use "sass:meta"; @function target($value){@return $value;} @function forward($args...){@return target($args...);} .a{v:meta.inspect(forward((value:[a,b])...));}',
            [],
            null,
            <<<'RESULT'
            .a {
              v: [a, b];
            }
            RESULT,
            '.a{v:[a,b]}',
        ],
        'spread-resolution-override' => [
            '@function f($value){@return $value;} .a{v:f($value:1,(value:2)...);}',
            [],
            null,
            <<<'RESULT'
            .a {
              v: 2;
            }
            RESULT,
            '.a{v:2}',
        ],
        'spread-resolution-numeric-key' => [
            '@use "sass:meta"; @function f($args...){@return meta.keywords($args);} .a{v:meta.inspect(f(("1":false,"01":null)...));}',
            [],
            null,
            <<<'RESULT'
            .a {
              v: (1: false, 01: null);
            }
            RESULT,
            '.a{v:(1:false,01:null)}',
        ],
        'spread-resolution-literal-keys' => [
            '@use "sass:meta"; @function f($args...){@return meta.keywords($args);} .a{v:meta.inspect(f((some_name:1,some-name:2)...));}',
            [],
            null,
            <<<'RESULT'
            .a {
              v: (some_name: 1, some-name: 2);
            }
            RESULT,
            '.a{v:(some_name:1,some-name:2)}',
        ],
        'spread-resolution-builtin' => [
            '@use "sass:string"; .a{v:string.slice((string:abcd,start-at:2)...);}',
            [],
            null,
            <<<'RESULT'
            .a {
              v: bcd;
            }
            RESULT,
            '.a{v:bcd}',
        ],
        'spread-resolution-saved' => [
            '@use "sass:meta"; @use "sass:string"; $f:meta.get-function(slice,$module:string); .a{v:meta.call($f,(string:abcd,start-at:2)...);}',
            [],
            null,
            <<<'RESULT'
            .a {
              v: bcd;
            }
            RESULT,
            '.a{v:bcd}',
        ],
        'spread-resolution-mixin' => [
            '@mixin f($value){v:$value;} .a{@include f((value:2)...);}',
            [],
            null,
            <<<'RESULT'
            .a {
              v: 2;
            }
            RESULT,
            '.a{v:2}',
        ],
        'spread-resolution-content' => [
            '@mixin f{@content((value:2)...);} .a{@include f using($value){v:$value;}}',
            [],
            null,
            <<<'RESULT'
            .a {
              v: 2;
            }
            RESULT,
            '.a{v:2}',
        ],
        'spread-resolution-empty' => [
            '@function f($value:9){@return $value;} .a{v:f(()...);}',
            [],
            null,
            <<<'RESULT'
            .a {
              v: 9;
            }
            RESULT,
            '.a{v:9}',
        ],
        'spread-resolution-scalar' => [
            '@function f($value){@return $value;} .a{v:f(2...);}',
            [],
            null,
            <<<'RESULT'
            .a {
              v: 2;
            }
            RESULT,
            '.a{v:2}',
        ],
        'spread-resolution-once' => [
            '@use "sass:meta"; $count:0; @function next(){$count:$count + 1 !global;@return $count;} @function f($value){@return $value;} .a{v:f((value:next())...);count:$count;}',
            [],
            null,
            <<<'RESULT'
            .a {
              v: 1;
              count: 1;
            }
            RESULT,
            '.a{v:1;count:1}',
        ],
        'spread-resolution-css-fallback' => [
            ' .a{v:custom((1px,2px)...);}',
            [],
            null,
            <<<'RESULT'
            .a {
              v: custom(1px, 2px);
            }
            RESULT,
            '.a{v:custom(1px,2px)}',
        ],
        'spread-resolution-slash-rest-list' => [
            '@use "sass:list"; c {d:list.join(1/2 3/4...);}',
            [],
            null,
            <<<'RESULT'
            c {
              d: 0.5 0.75;
            }
            RESULT,
            'c{d:.5 .75}',
        ],
        'spread-resolution-slash-rest-map' => [
            '@use "sass:list"; c {d:list.join(("list1":1/2,"list2":3/4)...);}',
            [],
            null,
            <<<'RESULT'
            c {
              d: 0.5 0.75;
            }
            RESULT,
            'c{d:.5 .75}',
        ],
        'spread-resolution-slash-rest-kwargs' => [
            '@use "sass:list"; c {d:list.join(1/2...,("list2":3/4)...);}',
            [],
            null,
            <<<'RESULT'
            c {
              d: 0.5 0.75;
            }
            RESULT,
            'c{d:.5 .75}',
        ],
    ])->with([Style::EXPANDED, Style::COMPRESSED]);
});
