<?php

declare(strict_types=1);

use Bugo\SCSS\Compiler;
use Bugo\SCSS\CompilerOptions;
use Bugo\SCSS\Exceptions\UndefinedSymbolException;
use Bugo\SCSS\Style;
use Tests\Support\MemoryLoader;

describe('Prescan environment isolation', function () {
    it(
        'keeps execution variables independent of the extends scan and preserves reuse',
        function (
            string $source,
            array $files,
            Style $style,
            ?string $error,
            string $expected,
        ) {
            $compiler = new Compiler(new CompilerOptions(
                style: $style,
            ), loader: new MemoryLoader(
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
        },
    )->with([
        'prescan-environment-false-expanded' => [
            '@use "sass:meta"; $value:false !default; .early{v:meta.inspect($value);@extend %base;} $value:later; %base{p:1;} .late{v:$value;}',
            [],
            Style::EXPANDED,
            null,
            <<<'RESULT'
            .early {
              v: false;
            }
            
            .early {
              p: 1;
            }
            
            .late {
              v: later;
            }
            RESULT,
        ],
        'prescan-environment-false-compressed' => [
            '@use "sass:meta"; $value:false !default; .early{v:meta.inspect($value);@extend %base;} $value:later; %base{p:1;} .late{v:$value;}',
            [],
            Style::COMPRESSED,
            null,
            '.early{v:false}.early{p:1}.late{v:later}',
        ],
        'prescan-environment-null-expanded' => [
            '@use "sass:meta"; $value:null !default; .early{v:meta.inspect($value);@extend %base;} $value:later; %base{p:1;} .late{v:$value;}',
            [],
            Style::EXPANDED,
            null,
            <<<'RESULT'
            .early {
              v: null;
            }
            
            .early {
              p: 1;
            }
            
            .late {
              v: later;
            }
            RESULT,
        ],
        'prescan-environment-null-compressed' => [
            '@use "sass:meta"; $value:null !default; .early{v:meta.inspect($value);@extend %base;} $value:later; %base{p:1;} .late{v:$value;}',
            [],
            Style::COMPRESSED,
            null,
            '.early{v:null}.early{p:1}.late{v:later}',
        ],
        'prescan-environment-zero-expanded' => [
            '@use "sass:meta"; $value:0 !default; .early{v:meta.inspect($value);@extend %base;} $value:later; %base{p:1;} .late{v:$value;}',
            [],
            Style::EXPANDED,
            null,
            <<<'RESULT'
            .early {
              v: 0;
            }
            
            .early {
              p: 1;
            }
            
            .late {
              v: later;
            }
            RESULT,
        ],
        'prescan-environment-zero-compressed' => [
            '@use "sass:meta"; $value:0 !default; .early{v:meta.inspect($value);@extend %base;} $value:later; %base{p:1;} .late{v:$value;}',
            [],
            Style::COMPRESSED,
            null,
            '.early{v:0}.early{p:1}.late{v:later}',
        ],
        'prescan-environment-empty-expanded' => [
            '@use "sass:meta"; $value:"" !default; .early{v:meta.inspect($value);@extend %base;} $value:later; %base{p:1;} .late{v:$value;}',
            [],
            Style::EXPANDED,
            null,
            <<<'RESULT'
            .early {
              v: "";
            }
            
            .early {
              p: 1;
            }
            
            .late {
              v: later;
            }
            RESULT,
        ],
        'prescan-environment-empty-compressed' => [
            '@use "sass:meta"; $value:"" !default; .early{v:meta.inspect($value);@extend %base;} $value:later; %base{p:1;} .late{v:$value;}',
            [],
            Style::COMPRESSED,
            null,
            '.early{v:""}.early{p:1}.late{v:later}',
        ],
        'prescan-environment-list-expanded' => [
            '@use "sass:meta"; $value:[a,b] !default; .early{v:meta.inspect($value);@extend %base;} $value:later; %base{p:1;} .late{v:$value;}',
            [],
            Style::EXPANDED,
            null,
            <<<'RESULT'
            .early {
              v: [a, b];
            }
            
            .early {
              p: 1;
            }
            
            .late {
              v: later;
            }
            RESULT,
        ],
        'prescan-environment-map-expanded' => [
            '@use "sass:meta"; $value:(a:1) !default; .early{v:meta.inspect($value);@extend %base;} $value:later; %base{p:1;} .late{v:$value;}',
            [],
            Style::EXPANDED,
            null,
            <<<'RESULT'
            .early {
              v: (a: 1);
            }
            
            .early {
              p: 1;
            }
            
            .late {
              v: later;
            }
            RESULT,
        ],
        'prescan-environment-string-expanded' => [
            '@use "sass:meta"; $value:red !default; .early{v:meta.inspect($value);@extend %base;} $value:later; %base{p:1;} .late{v:$value;}',
            [],
            Style::EXPANDED,
            null,
            <<<'RESULT'
            .early {
              v: red;
            }
            
            .early {
              p: 1;
            }
            
            .late {
              v: later;
            }
            RESULT,
        ],
        'prescan-environment-future-read-expanded' => [
            ' .early{v:$later;@extend %base;} $later:1; %base{p:1;}',
            [],
            Style::EXPANDED,
            UndefinedSymbolException::class,
            'Undefined variable: $later',
        ],
        'prescan-environment-future-read-compressed' => [
            ' .early{v:$later;@extend %base;} $later:1; %base{p:1;}',
            [],
            Style::COMPRESSED,
            UndefinedSymbolException::class,
            'Undefined variable: $later',
        ],
        'prescan-environment-future-default-reference-expanded' => [
            ' $value:$later !default; $later:1; .a{v:$value;@extend %base;} %base{p:1;}',
            [],
            Style::EXPANDED,
            UndefinedSymbolException::class,
            'Undefined variable: $later',
        ],
        'prescan-environment-future-default-reference-compressed' => [
            ' $value:$later !default; $later:1; .a{v:$value;@extend %base;} %base{p:1;}',
            [],
            Style::COMPRESSED,
            UndefinedSymbolException::class,
            'Undefined variable: $later',
        ],
        'prescan-environment-future-default-expanded' => [
            '@use "sass:meta"; $value:null !default; .early{v:meta.inspect($value);@extend %base;} $value:2 !default; %base{p:1;}',
            [],
            Style::EXPANDED,
            null,
            <<<'RESULT'
            .early {
              v: null;
            }
            
            .early {
              p: 1;
            }
            RESULT,
        ],
        'prescan-environment-future-default-compressed' => [
            '@use "sass:meta"; $value:null !default; .early{v:meta.inspect($value);@extend %base;} $value:2 !default; %base{p:1;}',
            [],
            Style::COMPRESSED,
            null,
            '.early{v:null}.early{p:1}',
        ],
        'prescan-environment-repeated-default-expanded' => [
            ' $value:1 !default; .early{v:$value;@extend %base;} $value:2 !default; %base{p:1;} .late{v:$value;}',
            [],
            Style::EXPANDED,
            null,
            <<<'RESULT'
            .early {
              v: 1;
            }
            
            .early {
              p: 1;
            }
            
            .late {
              v: 1;
            }
            RESULT,
        ],
        'prescan-environment-repeated-default-compressed' => [
            ' $value:1 !default; .early{v:$value;@extend %base;} $value:2 !default; %base{p:1;} .late{v:$value;}',
            [],
            Style::COMPRESSED,
            null,
            '.early{v:1}.early{p:1}.late{v:1}',
        ],
        'prescan-environment-ordinary-expanded' => [
            ' $value:1; .early{v:$value;@extend %base;} $value:2; %base{p:1;} .late{v:$value;}',
            [],
            Style::EXPANDED,
            null,
            <<<'RESULT'
            .early {
              v: 1;
            }
            
            .early {
              p: 1;
            }
            
            .late {
              v: 2;
            }
            RESULT,
        ],
        'prescan-environment-ordinary-compressed' => [
            ' $value:1; .early{v:$value;@extend %base;} $value:2; %base{p:1;} .late{v:$value;}',
            [],
            Style::COMPRESSED,
            null,
            '.early{v:1}.early{p:1}.late{v:2}',
        ],
        'prescan-environment-each-global-expanded' => [
            ' $count:0 !default; @each $item in (one,two){$count:$count + 1 !global;} .a{v:$count;@extend %base;} %base{p:1;}',
            [],
            Style::EXPANDED,
            null,
            <<<'RESULT'
            .a {
              v: 2;
            }
            
            .a {
              p: 1;
            }
            RESULT,
        ],
        'prescan-environment-each-global-compressed' => [
            ' $count:0 !default; @each $item in (one,two){$count:$count + 1 !global;} .a{v:$count;@extend %base;} %base{p:1;}',
            [],
            Style::COMPRESSED,
            null,
            '.a{v:2}.a{p:1}',
        ],
        'prescan-environment-for-global-expanded' => [
            ' $count:0 !default; @for $i from 1 through 2{$count:$count + 1 !global;} .a{v:$count;@extend %base;} %base{p:1;}',
            [],
            Style::EXPANDED,
            null,
            <<<'RESULT'
            .a {
              v: 2;
            }
            
            .a {
              p: 1;
            }
            RESULT,
        ],
        'prescan-environment-for-global-compressed' => [
            ' $count:0 !default; @for $i from 1 through 2{$count:$count + 1 !global;} .a{v:$count;@extend %base;} %base{p:1;}',
            [],
            Style::COMPRESSED,
            null,
            '.a{v:2}.a{p:1}',
        ],
        'prescan-environment-if-global-expanded' => [
            ' $count:0 !default; @if true{$count:$count + 1 !global;} .a{v:$count;@extend %base;} %base{p:1;}',
            [],
            Style::EXPANDED,
            null,
            <<<'RESULT'
            .a {
              v: 1;
            }
            
            .a {
              p: 1;
            }
            RESULT,
        ],
        'prescan-environment-if-global-compressed' => [
            ' $count:0 !default; @if true{$count:$count + 1 !global;} .a{v:$count;@extend %base;} %base{p:1;}',
            [],
            Style::COMPRESSED,
            null,
            '.a{v:1}.a{p:1}',
        ],
        'prescan-environment-while-global-expanded' => [
            ' $count:0 !default; @while $count < 2{$count:$count + 1 !global; .n#{$count}{v:$count;@extend %base;}} %base{p:1;}',
            [],
            Style::EXPANDED,
            null,
            <<<'RESULT'
            .n1 {
              v: 1;
            }
            
            .n2 {
              v: 2;
            }
            
            .n1, .n2 {
              p: 1;
            }
            RESULT,
        ],
        'prescan-environment-while-global-compressed' => [
            ' $count:0 !default; @while $count < 2{$count:$count + 1 !global; .n#{$count}{v:$count;@extend %base;}} %base{p:1;}',
            [],
            Style::COMPRESSED,
            null,
            '.n1{v:1}.n2{v:2}.n1,.n2{p:1}',
        ],
        'prescan-environment-rule-global-expanded' => [
            ' $value:1 !default; .a{$value:2 !global;v:$value;@extend %base;} .b{v:$value;} %base{p:1;}',
            [],
            Style::EXPANDED,
            null,
            <<<'RESULT'
            .a {
              v: 2;
            }
            
            .b {
              v: 2;
            }
            
            .a {
              p: 1;
            }
            RESULT,
        ],
        'prescan-environment-rule-global-compressed' => [
            ' $value:1 !default; .a{$value:2 !global;v:$value;@extend %base;} .b{v:$value;} %base{p:1;}',
            [],
            Style::COMPRESSED,
            null,
            '.a{v:2}.b{v:2}.a{p:1}',
        ],
        'prescan-environment-local-expanded' => [
            ' $value:1 !default; .a{$value:2;v:$value;@extend %base;} .b{v:$value;} %base{p:1;}',
            [],
            Style::EXPANDED,
            null,
            <<<'RESULT'
            .a {
              v: 2;
            }
            
            .b {
              v: 1;
            }
            
            .a {
              p: 1;
            }
            RESULT,
        ],
        'prescan-environment-local-compressed' => [
            ' $value:1 !default; .a{$value:2;v:$value;@extend %base;} .b{v:$value;} %base{p:1;}',
            [],
            Style::COMPRESSED,
            null,
            '.a{v:2}.b{v:1}.a{p:1}',
        ],
        'prescan-environment-unrelated-extend-expanded' => [
            ' $value:red !default; .early{v:$value;} $value:blue; .a{@extend %base;} %base{p:1;}',
            [],
            Style::EXPANDED,
            null,
            <<<'RESULT'
            .early {
              v: red;
            }
            
            .a {
              p: 1;
            }
            RESULT,
        ],
        'prescan-environment-comment-trigger-expanded' => [
            ' /* @extend marker */ $value:red !default; .early{v:$value;} $value:blue; .late{v:$value;}',
            [],
            Style::EXPANDED,
            null,
            <<<'RESULT'
            /* @extend marker */
            .early {
              v: red;
            }
            
            .late {
              v: blue;
            }
            RESULT,
        ],
        'prescan-environment-literal-trigger-expanded' => [
            ' $value:red !default; .early{v:$value;marker:"@extend";} $value:blue; .late{v:$value;}',
            [],
            Style::EXPANDED,
            null,
            <<<'RESULT'
            .early {
              v: red;
              marker: "@extend";
            }
            
            .late {
              v: blue;
            }
            RESULT,
        ],
        'prescan-environment-no-prescan-control-expanded' => [
            ' $value:red !default; .early{v:$value;} $value:blue; .late{v:$value;}',
            [],
            Style::EXPANDED,
            null,
            <<<'RESULT'
            .early {
              v: red;
            }
            
            .late {
              v: blue;
            }
            RESULT,
        ],
        'prescan-environment-escaped-value-expanded' => [
            ' $value:"\\#{literal}" !default; .early{v:$value;@extend %base;} $value:later; %base{p:1;}',
            [],
            Style::EXPANDED,
            null,
            <<<'RESULT'
            .early {
              v: "#{literal}";
            }
            
            .early {
              p: 1;
            }
            RESULT,
        ],
        'prescan-environment-escaped-value-compressed' => [
            ' $value:"\\#{literal}" !default; .early{v:$value;@extend %base;} $value:later; %base{p:1;}',
            [],
            Style::COMPRESSED,
            null,
            '.early{v:"#{literal}"}.early{p:1}',
        ],
        'prescan-environment-undefined-after-prescan-expanded' => [
            ' $initial:1; .a{v:$missing;@extend %base;} %base{p:1;}',
            [],
            Style::EXPANDED,
            UndefinedSymbolException::class,
            'Undefined variable: $missing',
        ],
        'prescan-environment-undefined-after-prescan-compressed' => [
            ' $initial:1; .a{v:$missing;@extend %base;} %base{p:1;}',
            [],
            Style::COMPRESSED,
            UndefinedSymbolException::class,
            'Undefined variable: $missing',
        ],
        'prescan-environment-module-expanded' => [
            '@use "theme"; $value:red !default; .early{v:$value;t:theme.$tone;@extend %base;} $value:blue; %base{p:1;}',
            ['/theme.scss' => '$tone:green !default;'],
            Style::EXPANDED,
            null,
            <<<'RESULT'
            .early {
              v: red;
              t: green;
            }
            
            .early {
              p: 1;
            }
            RESULT,
        ],
        'prescan-environment-module-configuration-expanded' => [
            '@use "theme" with($tone:$late); $late:red; .a{v:theme.$tone;@extend %base;} %base{p:1;}',
            ['/theme.scss' => '$tone:green !default;'],
            Style::EXPANDED,
            UndefinedSymbolException::class,
            'Undefined variable: $late',
        ],
        'prescan-environment-module-configuration-compressed' => [
            '@use "theme" with($tone:$late); $late:red; .a{v:theme.$tone;@extend %base;} %base{p:1;}',
            ['/theme.scss' => '$tone:green !default;'],
            Style::COMPRESSED,
            UndefinedSymbolException::class,
            'Undefined variable: $late',
        ],
        'prescan-environment-import-expanded' => [
            ' $value:red !default; @import "theme"; $value:blue; %base{p:1;}',
            ['/theme.scss' => '.early{v:$value;@extend %base;}'],
            Style::EXPANDED,
            null,
            <<<'RESULT'
            .early {
              v: red;
            }
            
            .early {
              p: 1;
            }
            RESULT,
        ],
        'prescan-environment-mixin-expanded' => [
            ' $value:red !default; @mixin emit{v:$value;} .early{@include emit;@extend %base;} $value:blue; %base{p:1;}',
            [],
            Style::EXPANDED,
            null,
            <<<'RESULT'
            .early {
              v: red;
            }
            
            .early {
              p: 1;
            }
            RESULT,
        ],
        'prescan-environment-function-expanded' => [
            ' $value:red !default; @function read(){@return $value;} .early{v:read();@extend %base;} $value:blue; %base{p:1;}',
            [],
            Style::EXPANDED,
            null,
            <<<'RESULT'
            .early {
              v: red;
            }
            
            .early {
              p: 1;
            }
            RESULT,
        ],
    ]);
});
