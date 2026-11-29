<?php

declare(strict_types=1);

use Bugo\SCSS\Compiler;
use Bugo\SCSS\CompilerOptions;
use Bugo\SCSS\Exceptions\DeferToCssFunctionException;
use Bugo\SCSS\Exceptions\MissingFunctionArgumentsException;
use Bugo\SCSS\Exceptions\UndefinedSymbolException;
use Bugo\SCSS\Style;
use Tests\Support\MemoryLoader;

describe('Forwarded builtin binding', function () {
    it('evaluates forwarded arguments once with canonical builtin semantics', function (
        string $source,
        array $files,
        Style $style,
        ?string $error,
        string $expected,
    ) {
        $compiler = new Compiler(new CompilerOptions(style: $style), loader: new MemoryLoader(
            $files,
            '/',
        ));

        if ($error !== null) {
            expect(fn() => $compiler->compileString($source))->toThrow($error, $expected);
            expect($compiler->compileString('.recovered { value: 2; }'))
                ->toEqualCss(
                    $style === Style::EXPANDED ? ".recovered {\n  value: 2;\n}" : '.recovered{value:2}',
                );

            return;
        }

        expect($compiler->compileString($source))->toEqualCss($expected);
        expect($compiler->compileString($source))->toEqualCss($expected);
    })->with([
        'forwarded-binding-variable-expanded' => [
            '@use "fw" as f;$value:-3;.a{v:f.m-abs($value);}',
            ['/fw.scss' => '@forward "sass:math" as m-*;@forward "sass:list" as l-*;@forward "sass:string" as s-*;@forward "sass:color" as c-*;'],
            Style::EXPANDED,
            null,
            <<<'RESULT'
            .a {
              v: 3;
            }
            RESULT,
        ],
        'forwarded-binding-arithmetic-expanded' => [
            '@use "fw" as f;.a{v:f.m-abs(1 - 4);}',
            ['/fw.scss' => '@forward "sass:math" as m-*;@forward "sass:list" as l-*;@forward "sass:string" as s-*;@forward "sass:color" as c-*;'],
            Style::EXPANDED,
            null,
            <<<'RESULT'
            .a {
              v: 3;
            }
            RESULT,
        ],
        'forwarded-binding-nested-expanded' => [
            '@use "fw" as f;.a{v:f.m-abs(f.m-round(-2.5));}',
            ['/fw.scss' => '@forward "sass:math" as m-*;@forward "sass:list" as l-*;@forward "sass:string" as s-*;@forward "sass:color" as c-*;'],
            Style::EXPANDED,
            null,
            <<<'RESULT'
            .a {
              v: 3;
            }
            RESULT,
        ],
        'forwarded-binding-spread-expanded' => [
            '@use "fw" as f;$args:(8,2);.a{v:f.m-div($args...);}',
            ['/fw.scss' => '@forward "sass:math" as m-*;@forward "sass:list" as l-*;@forward "sass:string" as s-*;@forward "sass:color" as c-*;'],
            Style::EXPANDED,
            null,
            <<<'RESULT'
            .a {
              v: 4;
            }
            RESULT,
        ],
        'forwarded-binding-named-expanded' => [
            '@use "fw" as f;.a{v:f.m-div($number1:8,$number2:2);}',
            ['/fw.scss' => '@forward "sass:math" as m-*;@forward "sass:list" as l-*;@forward "sass:string" as s-*;@forward "sass:color" as c-*;'],
            Style::EXPANDED,
            null,
            <<<'RESULT'
            .a {
              v: 4;
            }
            RESULT,
        ],
        'forwarded-binding-map-spread-expanded' => [
            '@use "fw" as f;$args:(number1:8,number2:2);.a{v:f.m-div($args...);}',
            ['/fw.scss' => '@forward "sass:math" as m-*;@forward "sass:list" as l-*;@forward "sass:string" as s-*;@forward "sass:color" as c-*;'],
            Style::EXPANDED,
            null,
            <<<'RESULT'
            .a {
              v: 4;
            }
            RESULT,
        ],
        'forwarded-binding-string-expanded' => [
            '@use "fw" as f;$text:"abc";.a{v:f.s-to-upper-case($text);}',
            ['/fw.scss' => '@forward "sass:math" as m-*;@forward "sass:list" as l-*;@forward "sass:string" as s-*;@forward "sass:color" as c-*;'],
            Style::EXPANDED,
            null,
            <<<'RESULT'
            .a {
              v: "ABC";
            }
            RESULT,
        ],
        'forwarded-binding-list-expanded' => [
            '@use "fw" as f;$value:3px 7px;.a{v:f.l-nth($value,2);}',
            ['/fw.scss' => '@forward "sass:math" as m-*;@forward "sass:list" as l-*;@forward "sass:string" as s-*;@forward "sass:color" as c-*;'],
            Style::EXPANDED,
            null,
            <<<'RESULT'
            .a {
              v: 7px;
            }
            RESULT,
        ],
        'forwarded-binding-normalized-expanded' => [
            '@use "fw" as f;.a{v:f.m-is_unitless(3);}',
            ['/fw.scss' => '@forward "sass:math" as m-*;@forward "sass:list" as l-*;@forward "sass:string" as s-*;@forward "sass:color" as c-*;'],
            Style::EXPANDED,
            null,
            <<<'RESULT'
            .a {
              v: true;
            }
            RESULT,
        ],
        'forwarded-binding-math-reject-expanded' => [
            '@use "fw" as f;.a{v:f.m-abs("pi");}',
            ['/fw.scss' => '@forward "sass:math" as m-*;@forward "sass:list" as l-*;@forward "sass:string" as s-*;@forward "sass:color" as c-*;'],
            Style::EXPANDED,
            DeferToCssFunctionException::class,
            'math.abs expects number, got Bugo\\SCSS\\Nodes\\StringNode.',
        ],
        'forwarded-binding-math-css-reject-expanded' => [
            '@use "fw" as f;.a{v:f.m-abs(var(--x));}',
            ['/fw.scss' => '@forward "sass:math" as m-*;@forward "sass:list" as l-*;@forward "sass:string" as s-*;@forward "sass:color" as c-*;'],
            Style::EXPANDED,
            DeferToCssFunctionException::class,
            'math.abs expects number, got Bugo\\SCSS\\Values\\SassCssFunction.',
        ],
        'forwarded-binding-color-expanded' => [
            '@use "fw" as f;.a{v:f.c-rgb(1,2,3);}',
            ['/fw.scss' => '@forward "sass:math" as m-*;@forward "sass:list" as l-*;@forward "sass:string" as s-*;@forward "sass:color" as c-*;'],
            Style::EXPANDED,
            UndefinedSymbolException::class,
            'Undefined function: f.c-rgb',
        ],
        'forwarded-binding-color-variable-expanded' => [
            '@use "fw" as f;$value:10;.a{v:f.c-rgb($value,2,3);}',
            ['/fw.scss' => '@forward "sass:math" as m-*;@forward "sass:list" as l-*;@forward "sass:string" as s-*;@forward "sass:color" as c-*;'],
            Style::EXPANDED,
            UndefinedSymbolException::class,
            'Undefined function: f.c-rgb',
        ],
        'forwarded-binding-color-alpha-expanded' => [
            '@use "fw" as f;$alpha:.5;.a{v:f.c-rgb(1,2,3,$alpha);}',
            ['/fw.scss' => '@forward "sass:math" as m-*;@forward "sass:list" as l-*;@forward "sass:string" as s-*;@forward "sass:color" as c-*;'],
            Style::EXPANDED,
            UndefinedSymbolException::class,
            'Undefined function: f.c-rgb',
        ],
        'forwarded-binding-once-expanded' => [
            '@use "fw" as f;$count:0;@function next(){$count:$count + 1 !global;@return -3;}.a{v:f.m-abs(next());count:$count;}',
            ['/fw.scss' => '@forward "sass:math" as m-*;@forward "sass:list" as l-*;@forward "sass:string" as s-*;@forward "sass:color" as c-*;'],
            Style::EXPANDED,
            null,
            <<<'RESULT'
            .a {
              v: 3;
              count: 1;
            }
            RESULT,
        ],
        'forwarded-binding-missing-before-args-expanded' => [
            '@use "fw" as f;.a{v:f.m-absent($missing);}',
            ['/fw.scss' => '@forward "sass:math" as m-*;@forward "sass:list" as l-*;@forward "sass:string" as s-*;@forward "sass:color" as c-*;'],
            Style::EXPANDED,
            UndefinedSymbolException::class,
            'Undefined function: f.m-absent',
        ],
        'forwarded-binding-unmatched-prefix-expanded' => [
            '@use "fw" as f;.a{v:f.other($missing);}',
            ['/fw.scss' => '@forward "sass:math" as m-*;@forward "sass:list" as l-*;@forward "sass:string" as s-*;@forward "sass:color" as c-*;'],
            Style::EXPANDED,
            UndefinedSymbolException::class,
            'Undefined function: f.other',
        ],
        'forwarded-binding-multiple-forwards-expanded' => [
            '@use "fw" as f;.a{v:f.s-index("abc","b");}',
            ['/fw.scss' => '@forward "sass:math" as m-*;@forward "sass:list" as l-*;@forward "sass:string" as s-*;@forward "sass:color" as c-*;'],
            Style::EXPANDED,
            null,
            <<<'RESULT'
            .a {
              v: 2;
            }
            RESULT,
        ],
        'forwarded-binding-user-priority-expanded' => [
            '@use "fw" as f;.a{v:f.m-abs(-3);}',
            ['/fw.scss' => '@forward "sass:math" as m-*;@function m-abs($x){@return $x - 1;}'],
            Style::EXPANDED,
            null,
            <<<'RESULT'
            .a {
              v: -4;
            }
            RESULT,
        ],
        'forwarded-binding-unprefixed-expanded' => [
            '@use "fw";.a{v:fw.abs(-3);}',
            ['/fw.scss' => '@forward "sass:math";'],
            Style::EXPANDED,
            null,
            <<<'RESULT'
            .a {
              v: 3;
            }
            RESULT,
        ],
        'forwarded-binding-canonical-module-expanded' => [
            '@use "sass:string" as math;@use "fw" as f;.a{v:f.m-abs(-3);}',
            ['/fw.scss' => '@forward "sass:math" as m-*;@forward "sass:list" as l-*;@forward "sass:string" as s-*;@forward "sass:color" as c-*;'],
            Style::EXPANDED,
            null,
            <<<'RESULT'
            .a {
              v: 3;
            }
            RESULT,
        ],
        'forwarded-binding-color-red-expanded' => [
            '@use "fw" as f;$color:#123456;.a{v:f.c-red($color);}',
            ['/fw.scss' => '@forward "sass:math" as m-*;@forward "sass:list" as l-*;@forward "sass:string" as s-*;@forward "sass:color" as c-*;'],
            Style::EXPANDED,
            null,
            <<<'RESULT'
            .a {
              v: 18;
            }
            RESULT,
        ],
        'forwarded-binding-color-change-expanded' => [
            '@use "fw" as f;$color:#123456;.a{v:f.c-change($color,$red:10);}',
            ['/fw.scss' => '@forward "sass:math" as m-*;@forward "sass:list" as l-*;@forward "sass:string" as s-*;@forward "sass:color" as c-*;'],
            Style::EXPANDED,
            null,
            <<<'RESULT'
            .a {
              v: #0a3456;
            }
            RESULT,
        ],
        'forwarded-binding-color-mix-expanded' => [
            '@use "fw" as f;$color:#123456;.a{v:f.c-mix($color,#abcdef);}',
            ['/fw.scss' => '@forward "sass:math" as m-*;@forward "sass:list" as l-*;@forward "sass:string" as s-*;@forward "sass:color" as c-*;'],
            Style::EXPANDED,
            null,
            <<<'RESULT'
            .a {
              v: rgb(37.0588235294%, 50.3921568627%, 63.7254901961%);
            }
            RESULT,
        ],
        'forwarded-binding-color-filter-number-expanded' => [
            '@use "fw" as f;.a{v:f.c-invert(20%);}',
            ['/fw.scss' => '@forward "sass:math" as m-*;@forward "sass:list" as l-*;@forward "sass:string" as s-*;@forward "sass:color" as c-*;'],
            Style::EXPANDED,
            null,
            <<<'RESULT'
            .a {
              v: invert(20%);
            }
            RESULT,
        ],
        'forwarded-binding-color-filter-var-expanded' => [
            '@use "fw" as f;.a{v:f.c-invert(var(--x));}',
            ['/fw.scss' => '@forward "sass:math" as m-*;@forward "sass:list" as l-*;@forward "sass:string" as s-*;@forward "sass:color" as c-*;'],
            Style::EXPANDED,
            MissingFunctionArgumentsException::class,
            'color.invert() expects color arguments.',
        ],
        'forwarded-binding-color-grayscale-expanded' => [
            '@use "fw" as f;.a{v:f.c-grayscale(20%);}',
            ['/fw.scss' => '@forward "sass:math" as m-*;@forward "sass:list" as l-*;@forward "sass:string" as s-*;@forward "sass:color" as c-*;'],
            Style::EXPANDED,
            null,
            <<<'RESULT'
            .a {
              v: grayscale(20%);
            }
            RESULT,
        ],
        'forwarded-binding-string-function-expanded' => [
            '@use "fw" as f;$text:"abc";@function text(){@return $text;}.a{v:f.s-to-upper-case(text());}',
            ['/fw.scss' => '@forward "sass:math" as m-*;@forward "sass:list" as l-*;@forward "sass:string" as s-*;@forward "sass:color" as c-*;'],
            Style::EXPANDED,
            null,
            <<<'RESULT'
            .a {
              v: "ABC";
            }
            RESULT,
        ],
        'forwarded-binding-variable-compressed' => [
            '@use "fw" as f;$value:-3;.a{v:f.m-abs($value);}',
            ['/fw.scss' => '@forward "sass:math" as m-*;@forward "sass:list" as l-*;@forward "sass:string" as s-*;@forward "sass:color" as c-*;'],
            Style::COMPRESSED,
            null,
            '.a{v:3}',
        ],
        'forwarded-binding-arithmetic-compressed' => [
            '@use "fw" as f;.a{v:f.m-abs(1 - 4);}',
            ['/fw.scss' => '@forward "sass:math" as m-*;@forward "sass:list" as l-*;@forward "sass:string" as s-*;@forward "sass:color" as c-*;'],
            Style::COMPRESSED,
            null,
            '.a{v:3}',
        ],
        'forwarded-binding-nested-compressed' => [
            '@use "fw" as f;.a{v:f.m-abs(f.m-round(-2.5));}',
            ['/fw.scss' => '@forward "sass:math" as m-*;@forward "sass:list" as l-*;@forward "sass:string" as s-*;@forward "sass:color" as c-*;'],
            Style::COMPRESSED,
            null,
            '.a{v:3}',
        ],
        'forwarded-binding-spread-compressed' => [
            '@use "fw" as f;$args:(8,2);.a{v:f.m-div($args...);}',
            ['/fw.scss' => '@forward "sass:math" as m-*;@forward "sass:list" as l-*;@forward "sass:string" as s-*;@forward "sass:color" as c-*;'],
            Style::COMPRESSED,
            null,
            '.a{v:4}',
        ],
        'forwarded-binding-named-compressed' => [
            '@use "fw" as f;.a{v:f.m-div($number1:8,$number2:2);}',
            ['/fw.scss' => '@forward "sass:math" as m-*;@forward "sass:list" as l-*;@forward "sass:string" as s-*;@forward "sass:color" as c-*;'],
            Style::COMPRESSED,
            null,
            '.a{v:4}',
        ],
        'forwarded-binding-map-spread-compressed' => [
            '@use "fw" as f;$args:(number1:8,number2:2);.a{v:f.m-div($args...);}',
            ['/fw.scss' => '@forward "sass:math" as m-*;@forward "sass:list" as l-*;@forward "sass:string" as s-*;@forward "sass:color" as c-*;'],
            Style::COMPRESSED,
            null,
            '.a{v:4}',
        ],
        'forwarded-binding-string-compressed' => [
            '@use "fw" as f;$text:"abc";.a{v:f.s-to-upper-case($text);}',
            ['/fw.scss' => '@forward "sass:math" as m-*;@forward "sass:list" as l-*;@forward "sass:string" as s-*;@forward "sass:color" as c-*;'],
            Style::COMPRESSED,
            null,
            '.a{v:"ABC"}',
        ],
        'forwarded-binding-list-compressed' => [
            '@use "fw" as f;$value:3px 7px;.a{v:f.l-nth($value,2);}',
            ['/fw.scss' => '@forward "sass:math" as m-*;@forward "sass:list" as l-*;@forward "sass:string" as s-*;@forward "sass:color" as c-*;'],
            Style::COMPRESSED,
            null,
            '.a{v:7px}',
        ],
        'forwarded-binding-normalized-compressed' => [
            '@use "fw" as f;.a{v:f.m-is_unitless(3);}',
            ['/fw.scss' => '@forward "sass:math" as m-*;@forward "sass:list" as l-*;@forward "sass:string" as s-*;@forward "sass:color" as c-*;'],
            Style::COMPRESSED,
            null,
            '.a{v:true}',
        ],
        'forwarded-binding-math-reject-compressed' => [
            '@use "fw" as f;.a{v:f.m-abs("pi");}',
            ['/fw.scss' => '@forward "sass:math" as m-*;@forward "sass:list" as l-*;@forward "sass:string" as s-*;@forward "sass:color" as c-*;'],
            Style::COMPRESSED,
            DeferToCssFunctionException::class,
            'math.abs expects number, got Bugo\\SCSS\\Nodes\\StringNode.',
        ],
        'forwarded-binding-math-css-reject-compressed' => [
            '@use "fw" as f;.a{v:f.m-abs(var(--x));}',
            ['/fw.scss' => '@forward "sass:math" as m-*;@forward "sass:list" as l-*;@forward "sass:string" as s-*;@forward "sass:color" as c-*;'],
            Style::COMPRESSED,
            DeferToCssFunctionException::class,
            'math.abs expects number, got Bugo\\SCSS\\Values\\SassCssFunction.',
        ],
        'forwarded-binding-color-compressed' => [
            '@use "fw" as f;.a{v:f.c-rgb(1,2,3);}',
            ['/fw.scss' => '@forward "sass:math" as m-*;@forward "sass:list" as l-*;@forward "sass:string" as s-*;@forward "sass:color" as c-*;'],
            Style::COMPRESSED,
            UndefinedSymbolException::class,
            'Undefined function: f.c-rgb',
        ],
        'forwarded-binding-color-variable-compressed' => [
            '@use "fw" as f;$value:10;.a{v:f.c-rgb($value,2,3);}',
            ['/fw.scss' => '@forward "sass:math" as m-*;@forward "sass:list" as l-*;@forward "sass:string" as s-*;@forward "sass:color" as c-*;'],
            Style::COMPRESSED,
            UndefinedSymbolException::class,
            'Undefined function: f.c-rgb',
        ],
        'forwarded-binding-color-alpha-compressed' => [
            '@use "fw" as f;$alpha:.5;.a{v:f.c-rgb(1,2,3,$alpha);}',
            ['/fw.scss' => '@forward "sass:math" as m-*;@forward "sass:list" as l-*;@forward "sass:string" as s-*;@forward "sass:color" as c-*;'],
            Style::COMPRESSED,
            UndefinedSymbolException::class,
            'Undefined function: f.c-rgb',
        ],
        'forwarded-binding-once-compressed' => [
            '@use "fw" as f;$count:0;@function next(){$count:$count + 1 !global;@return -3;}.a{v:f.m-abs(next());count:$count;}',
            ['/fw.scss' => '@forward "sass:math" as m-*;@forward "sass:list" as l-*;@forward "sass:string" as s-*;@forward "sass:color" as c-*;'],
            Style::COMPRESSED,
            null,
            '.a{v:3;count:1}',
        ],
        'forwarded-binding-missing-before-args-compressed' => [
            '@use "fw" as f;.a{v:f.m-absent($missing);}',
            ['/fw.scss' => '@forward "sass:math" as m-*;@forward "sass:list" as l-*;@forward "sass:string" as s-*;@forward "sass:color" as c-*;'],
            Style::COMPRESSED,
            UndefinedSymbolException::class,
            'Undefined function: f.m-absent',
        ],
        'forwarded-binding-unmatched-prefix-compressed' => [
            '@use "fw" as f;.a{v:f.other($missing);}',
            ['/fw.scss' => '@forward "sass:math" as m-*;@forward "sass:list" as l-*;@forward "sass:string" as s-*;@forward "sass:color" as c-*;'],
            Style::COMPRESSED,
            UndefinedSymbolException::class,
            'Undefined function: f.other',
        ],
        'forwarded-binding-multiple-forwards-compressed' => [
            '@use "fw" as f;.a{v:f.s-index("abc","b");}',
            ['/fw.scss' => '@forward "sass:math" as m-*;@forward "sass:list" as l-*;@forward "sass:string" as s-*;@forward "sass:color" as c-*;'],
            Style::COMPRESSED,
            null,
            '.a{v:2}',
        ],
        'forwarded-binding-user-priority-compressed' => [
            '@use "fw" as f;.a{v:f.m-abs(-3);}',
            ['/fw.scss' => '@forward "sass:math" as m-*;@function m-abs($x){@return $x - 1;}'],
            Style::COMPRESSED,
            null,
            '.a{v:-4}',
        ],
        'forwarded-binding-unprefixed-compressed' => [
            '@use "fw";.a{v:fw.abs(-3);}',
            ['/fw.scss' => '@forward "sass:math";'],
            Style::COMPRESSED,
            null,
            '.a{v:3}',
        ],
        'forwarded-binding-canonical-module-compressed' => [
            '@use "sass:string" as math;@use "fw" as f;.a{v:f.m-abs(-3);}',
            ['/fw.scss' => '@forward "sass:math" as m-*;@forward "sass:list" as l-*;@forward "sass:string" as s-*;@forward "sass:color" as c-*;'],
            Style::COMPRESSED,
            null,
            '.a{v:3}',
        ],
        'forwarded-binding-color-red-compressed' => [
            '@use "fw" as f;$color:#123456;.a{v:f.c-red($color);}',
            ['/fw.scss' => '@forward "sass:math" as m-*;@forward "sass:list" as l-*;@forward "sass:string" as s-*;@forward "sass:color" as c-*;'],
            Style::COMPRESSED,
            null,
            '.a{v:18}',
        ],
        'forwarded-binding-color-change-compressed' => [
            '@use "fw" as f;$color:#123456;.a{v:f.c-change($color,$red:10);}',
            ['/fw.scss' => '@forward "sass:math" as m-*;@forward "sass:list" as l-*;@forward "sass:string" as s-*;@forward "sass:color" as c-*;'],
            Style::COMPRESSED,
            null,
            '.a{v:#0a3456}',
        ],
        'forwarded-binding-color-filter-number-compressed' => [
            '@use "fw" as f;.a{v:f.c-invert(20%);}',
            ['/fw.scss' => '@forward "sass:math" as m-*;@forward "sass:list" as l-*;@forward "sass:string" as s-*;@forward "sass:color" as c-*;'],
            Style::COMPRESSED,
            null,
            '.a{v:invert(20%)}',
        ],
        'forwarded-binding-color-filter-var-compressed' => [
            '@use "fw" as f;.a{v:f.c-invert(var(--x));}',
            ['/fw.scss' => '@forward "sass:math" as m-*;@forward "sass:list" as l-*;@forward "sass:string" as s-*;@forward "sass:color" as c-*;'],
            Style::COMPRESSED,
            MissingFunctionArgumentsException::class,
            'color.invert() expects color arguments.',
        ],
        'forwarded-binding-color-grayscale-compressed' => [
            '@use "fw" as f;.a{v:f.c-grayscale(20%);}',
            ['/fw.scss' => '@forward "sass:math" as m-*;@forward "sass:list" as l-*;@forward "sass:string" as s-*;@forward "sass:color" as c-*;'],
            Style::COMPRESSED,
            null,
            '.a{v:grayscale(20%)}',
        ],
        'forwarded-binding-string-function-compressed' => [
            '@use "fw" as f;$text:"abc";@function text(){@return $text;}.a{v:f.s-to-upper-case(text());}',
            ['/fw.scss' => '@forward "sass:math" as m-*;@forward "sass:list" as l-*;@forward "sass:string" as s-*;@forward "sass:color" as c-*;'],
            Style::COMPRESSED,
            null,
            '.a{v:"ABC"}',
        ],
    ]);
});
