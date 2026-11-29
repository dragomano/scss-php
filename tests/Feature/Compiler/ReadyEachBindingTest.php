<?php

declare(strict_types=1);

use Bugo\SCSS\Compiler;
use Bugo\SCSS\CompilerOptions;
use Bugo\SCSS\Style;

describe('Ready each binding', function () {
    it(
        'preserves ready item results through each consumers',
        function (string $source, Style $style, string $expected) {
            $compiler = new Compiler(new CompilerOptions(style: $style));

            expect($compiler->compileString($source))->toEqualCss($expected);
        },
    )->with([
        'each-binding-null-single-expanded' => [
            '@use "sass:meta"; .a{@each $value in (null,){v:meta.inspect($value);}}',
            Style::EXPANDED,
            <<<'CSS'
            .a {
              v: null;
            }
            CSS,
        ],
        'each-binding-null-single-compressed' => [
            '@use "sass:meta"; .a{@each $value in (null,){v:meta.inspect($value);}}',
            Style::COMPRESSED,
            '.a{v:null}',
        ],
        'each-binding-null-map-expanded' => [
            '@use "sass:meta"; .a{@each $key,$value in (item:null){key:$key;v:meta.inspect($value);}}',
            Style::EXPANDED,
            <<<'CSS'
            .a {
              key: item;
              v: null;
            }
            CSS,
        ],
        'each-binding-null-map-compressed' => [
            '@use "sass:meta"; .a{@each $key,$value in (item:null){key:$key;v:meta.inspect($value);}}',
            Style::COMPRESSED,
            '.a{key:item;v:null}',
        ],
        'each-binding-false-single-expanded' => [
            '@use "sass:meta"; .a{@each $value in (false,){v:meta.inspect($value);}}',
            Style::EXPANDED,
            <<<'CSS'
            .a {
              v: false;
            }
            CSS,
        ],
        'each-binding-false-single-compressed' => [
            '@use "sass:meta"; .a{@each $value in (false,){v:meta.inspect($value);}}',
            Style::COMPRESSED,
            '.a{v:false}',
        ],
        'each-binding-false-map-expanded' => [
            '@use "sass:meta"; .a{@each $key,$value in (item:false){key:$key;v:meta.inspect($value);}}',
            Style::EXPANDED,
            <<<'CSS'
            .a {
              key: item;
              v: false;
            }
            CSS,
        ],
        'each-binding-false-map-compressed' => [
            '@use "sass:meta"; .a{@each $key,$value in (item:false){key:$key;v:meta.inspect($value);}}',
            Style::COMPRESSED,
            '.a{key:item;v:false}',
        ],
        'each-binding-zero-single-expanded' => [
            '@use "sass:meta"; .a{@each $value in (0,){v:meta.inspect($value);}}',
            Style::EXPANDED,
            <<<'CSS'
            .a {
              v: 0;
            }
            CSS,
        ],
        'each-binding-zero-single-compressed' => [
            '@use "sass:meta"; .a{@each $value in (0,){v:meta.inspect($value);}}',
            Style::COMPRESSED,
            '.a{v:0}',
        ],
        'each-binding-zero-map-expanded' => [
            '@use "sass:meta"; .a{@each $key,$value in (item:0){key:$key;v:meta.inspect($value);}}',
            Style::EXPANDED,
            <<<'CSS'
            .a {
              key: item;
              v: 0;
            }
            CSS,
        ],
        'each-binding-zero-map-compressed' => [
            '@use "sass:meta"; .a{@each $key,$value in (item:0){key:$key;v:meta.inspect($value);}}',
            Style::COMPRESSED,
            '.a{key:item;v:0}',
        ],
        'each-binding-empty-single-expanded' => [
            '@use "sass:meta"; .a{@each $value in ("",){v:meta.inspect($value);}}',
            Style::EXPANDED,
            <<<'CSS'
            .a {
              v: "";
            }
            CSS,
        ],
        'each-binding-empty-single-compressed' => [
            '@use "sass:meta"; .a{@each $value in ("",){v:meta.inspect($value);}}',
            Style::COMPRESSED,
            '.a{v:""}',
        ],
        'each-binding-empty-map-expanded' => [
            '@use "sass:meta"; .a{@each $key,$value in (item:""){key:$key;v:meta.inspect($value);}}',
            Style::EXPANDED,
            <<<'CSS'
            .a {
              key: item;
              v: "";
            }
            CSS,
        ],
        'each-binding-empty-map-compressed' => [
            '@use "sass:meta"; .a{@each $key,$value in (item:""){key:$key;v:meta.inspect($value);}}',
            Style::COMPRESSED,
            '.a{key:item;v:""}',
        ],
        'each-binding-quoted-single-expanded' => [
            '@use "sass:meta"; .a{@each $value in ("text",){v:meta.inspect($value);}}',
            Style::EXPANDED,
            <<<'CSS'
            .a {
              v: "text";
            }
            CSS,
        ],
        'each-binding-quoted-single-compressed' => [
            '@use "sass:meta"; .a{@each $value in ("text",){v:meta.inspect($value);}}',
            Style::COMPRESSED,
            '.a{v:"text"}',
        ],
        'each-binding-quoted-map-expanded' => [
            '@use "sass:meta"; .a{@each $key,$value in (item:"text"){key:$key;v:meta.inspect($value);}}',
            Style::EXPANDED,
            <<<'CSS'
            .a {
              key: item;
              v: "text";
            }
            CSS,
        ],
        'each-binding-quoted-map-compressed' => [
            '@use "sass:meta"; .a{@each $key,$value in (item:"text"){key:$key;v:meta.inspect($value);}}',
            Style::COMPRESSED,
            '.a{key:item;v:"text"}',
        ],
        'each-binding-raw-looking-single-expanded' => [
            '@use "sass:meta"; .a{@each $value in ("\\#{text}",){v:meta.inspect($value);}}',
            Style::EXPANDED,
            <<<'CSS'
            .a {
              v: "#{text}";
            }
            CSS,
        ],
        'each-binding-raw-looking-single-compressed' => [
            '@use "sass:meta"; .a{@each $value in ("\\#{text}",){v:meta.inspect($value);}}',
            Style::COMPRESSED,
            '.a{v:"#{text}"}',
        ],
        'each-binding-raw-looking-map-expanded' => [
            '@use "sass:meta"; .a{@each $key,$value in (item:"\\#{text}"){key:$key;v:meta.inspect($value);}}',
            Style::EXPANDED,
            <<<'CSS'
            .a {
              key: item;
              v: "#{text}";
            }
            CSS,
        ],
        'each-binding-raw-looking-map-compressed' => [
            '@use "sass:meta"; .a{@each $key,$value in (item:"\\#{text}"){key:$key;v:meta.inspect($value);}}',
            Style::COMPRESSED,
            '.a{key:item;v:"#{text}"}',
        ],
        'each-binding-nested-list-single-expanded' => [
            '@use "sass:meta"; .a{@each $value in ([a,b],){v:meta.inspect($value);}}',
            Style::EXPANDED,
            <<<'CSS'
            .a {
              v: [a, b];
            }
            CSS,
        ],
        'each-binding-nested-list-map-expanded' => [
            '@use "sass:meta"; .a{@each $key,$value in (item:[a,b]){key:$key;v:meta.inspect($value);}}',
            Style::EXPANDED,
            <<<'CSS'
            .a {
              key: item;
              v: [a, b];
            }
            CSS,
        ],
        'each-binding-slash-single-expanded' => [
            '@use "sass:meta"; .a{@each $value in (1/2,){v:meta.inspect($value);}}',
            Style::EXPANDED,
            <<<'CSS'
            .a {
              v: 0.5;
            }
            CSS,
        ],
        'each-binding-slash-single-compressed' => [
            '@use "sass:meta"; .a{@each $value in (1/2,){v:meta.inspect($value);}}',
            Style::COMPRESSED,
            '.a{v:0.5}',
        ],
        'each-binding-slash-map-expanded' => [
            '@use "sass:meta"; .a{@each $key,$value in (item:1/2){key:$key;v:meta.inspect($value);}}',
            Style::EXPANDED,
            <<<'CSS'
            .a {
              key: item;
              v: 0.5;
            }
            CSS,
        ],
        'each-binding-slash-map-compressed' => [
            '@use "sass:meta"; .a{@each $key,$value in (item:1/2){key:$key;v:meta.inspect($value);}}',
            Style::COMPRESSED,
            '.a{key:item;v:0.5}',
        ],
        'each-binding-calculation-single-expanded' => [
            '@use "sass:meta"; .a{@each $value in (calc(100% - 2px),){v:meta.inspect($value);}}',
            Style::EXPANDED,
            <<<'CSS'
            .a {
              v: calc(100% - 2px);
            }
            CSS,
        ],
        'each-binding-calculation-single-compressed' => [
            '@use "sass:meta"; .a{@each $value in (calc(100% - 2px),){v:meta.inspect($value);}}',
            Style::COMPRESSED,
            '.a{v:calc(100% - 2px)}',
        ],
        'each-binding-calculation-map-expanded' => [
            '@use "sass:meta"; .a{@each $key,$value in (item:calc(100% - 2px)){key:$key;v:meta.inspect($value);}}',
            Style::EXPANDED,
            <<<'CSS'
            .a {
              key: item;
              v: calc(100% - 2px);
            }
            CSS,
        ],
        'each-binding-calculation-map-compressed' => [
            '@use "sass:meta"; .a{@each $key,$value in (item:calc(100% - 2px)){key:$key;v:meta.inspect($value);}}',
            Style::COMPRESSED,
            '.a{key:item;v:calc(100% - 2px)}',
        ],
        'each-binding-css-single-expanded' => [
            '@use "sass:meta"; .a{@each $value in (custom(1px,2px),){v:meta.inspect($value);}}',
            Style::EXPANDED,
            <<<'CSS'
            .a {
              v: custom(1px, 2px);
            }
            CSS,
        ],
        'each-binding-css-map-expanded' => [
            '@use "sass:meta"; .a{@each $key,$value in (item:custom(1px,2px)){key:$key;v:meta.inspect($value);}}',
            Style::EXPANDED,
            <<<'CSS'
            .a {
              key: item;
              v: custom(1px, 2px);
            }
            CSS,
        ],
        'each-binding-color-single-expanded' => [
            '@use "sass:meta"; .a{@each $value in (hsl(200,50%,40%),){v:meta.inspect($value);}}',
            Style::EXPANDED,
            <<<'CSS'
            .a {
              v: hsl(200, 50%, 40%);
            }
            CSS,
        ],
        'each-binding-color-map-expanded' => [
            '@use "sass:meta"; .a{@each $key,$value in (item:hsl(200,50%,40%)){key:$key;v:meta.inspect($value);}}',
            Style::EXPANDED,
            <<<'CSS'
            .a {
              key: item;
              v: hsl(200, 50%, 40%);
            }
            CSS,
        ],
        'each-binding-scalar-expanded' => [
            ' .a{@each $value in 4{v:$value;}}',
            Style::EXPANDED,
            <<<'CSS'
            .a {
              v: 4;
            }
            CSS,
        ],
        'each-binding-scalar-compressed' => [
            ' .a{@each $value in 4{v:$value;}}',
            Style::COMPRESSED,
            '.a{v:4}',
        ],
        'each-binding-destructure-expanded' => [
            '@use "sass:meta"; .a{@each $first,$second,$third in ((1,2),3){v:meta.inspect(($first,$second,$third));}}',
            Style::EXPANDED,
            <<<'CSS'
            .a {
              v: 1, 2, null;
              v: 3, null, null;
            }
            CSS,
        ],
        'each-binding-function-expanded' => [
            '@function first($values){@each $value in $values{@return $value;}@return null;} .a{v:first((1,2));}',
            Style::EXPANDED,
            <<<'CSS'
            .a {
              v: 1;
            }
            CSS,
        ],
        'each-binding-function-compressed' => [
            '@function first($values){@each $value in $values{@return $value;}@return null;} .a{v:first((1,2));}',
            Style::COMPRESSED,
            '.a{v:1}',
        ],
        'each-binding-mixin-expanded' => [
            '@mixin emit($values...){@each $value in $values{v:$value;}} .a{@include emit(1,2,3);}',
            Style::EXPANDED,
            <<<'CSS'
            .a {
              v: 1;
              v: 2;
              v: 3;
            }
            CSS,
        ],
        'each-binding-content-expanded' => [
            '@mixin emit{@content(1,2);} .a{@include emit using($first,$second){@each $value in ($first,$second){v:$value;}}}',
            Style::EXPANDED,
            <<<'CSS'
            .a {
              v: 1;
              v: 2;
            }
            CSS,
        ],
        'each-binding-extend-expanded' => [
            '%base{v:1;} @each $name in (one,two){.#{$name}{@extend %base;}}',
            Style::EXPANDED,
            <<<'CSS'
            .two, .one {
              v: 1;
            }
            CSS,
        ],
        'each-binding-extend-compressed' => [
            '%base{v:1;} @each $name in (one,two){.#{$name}{@extend %base;}}',
            Style::COMPRESSED,
            '.two,.one{v:1}',
        ],
        'each-binding-nested-expanded' => [
            ' .a{@each $first in (1,2){@each $second in (3,4){v:$first + $second;}}}',
            Style::EXPANDED,
            <<<'CSS'
            .a {
              v: 4;
              v: 5;
              v: 5;
              v: 6;
            }
            CSS,
        ],
        'each-binding-nested-compressed' => [
            ' .a{@each $first in (1,2){@each $second in (3,4){v:$first + $second;}}}',
            Style::COMPRESSED,
            '.a{v:4;v:5;v:5;v:6}',
        ],
        'each-binding-once-expanded' => [
            ' $count:0; @function next(){$count:$count + 1 !global;@return $count;} .a{@each $value in (next(),next()){v:$value;}count:$count;}',
            Style::EXPANDED,
            <<<'CSS'
            .a {
              v: 1;
              v: 2;
              count: 2;
            }
            CSS,
        ],
        'each-binding-once-compressed' => [
            ' $count:0; @function next(){$count:$count + 1 !global;@return $count;} .a{@each $value in (next(),next()){v:$value;}count:$count;}',
            Style::COMPRESSED,
            '.a{v:1;v:2;count:2}',
        ],
        'each-binding-scope-expanded' => [
            ' $value:before; .a{@each $value in (one,two){v:$value;}after:$value;}',
            Style::EXPANDED,
            <<<'CSS'
            .a {
              v: one;
              v: two;
              after: before;
            }
            CSS,
        ],
        'each-binding-scope-compressed' => [
            ' $value:before; .a{@each $value in (one,two){v:$value;}after:$value;}',
            Style::COMPRESSED,
            '.a{v:one;v:two;after:before}',
        ],
    ]);
});
