<?php

declare(strict_types=1);

use Bugo\SCSS\Compiler;
use Bugo\SCSS\CompilerOptions;
use Bugo\SCSS\Exceptions\UndefinedSymbolException;
use Bugo\SCSS\Style;
use Tests\Support\MemoryLoader;

describe('Raw and computed variable bindings', function () {
    it('preserves declaration effects, errors and compiler reuse', function (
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
        'variable-bindings-null-expanded' => [
            '@use "sass:meta"; $value:null; .a{v:meta.inspect($value);same:$value == $value;}',
            [],
            Style::EXPANDED,
            null,
            <<<'RESULT'
            .a {
              v: null;
              same: true;
            }
            RESULT,
        ],
        'variable-bindings-false-expanded' => [
            '@use "sass:meta"; $value:false; .a{v:meta.inspect($value);same:$value == $value;}',
            [],
            Style::EXPANDED,
            null,
            <<<'RESULT'
            .a {
              v: false;
              same: true;
            }
            RESULT,
        ],
        'variable-bindings-zero-expanded' => [
            '@use "sass:meta"; $value:0; .a{v:meta.inspect($value);same:$value == $value;}',
            [],
            Style::EXPANDED,
            null,
            <<<'RESULT'
            .a {
              v: 0;
              same: true;
            }
            RESULT,
        ],
        'variable-bindings-empty-expanded' => [
            '@use "sass:meta"; $value:""; .a{v:meta.inspect($value);same:$value == $value;}',
            [],
            Style::EXPANDED,
            null,
            <<<'RESULT'
            .a {
              v: "";
              same: true;
            }
            RESULT,
        ],
        'variable-bindings-slash-expanded' => [
            '@use "sass:meta"; $value:1/2; .a{v:meta.inspect($value);same:$value == $value;}',
            [],
            Style::EXPANDED,
            null,
            <<<'RESULT'
            .a {
              v: 0.5;
              same: true;
            }
            RESULT,
        ],
        'variable-bindings-list-expanded' => [
            '@use "sass:meta"; $value:[a,b]; .a{v:meta.inspect($value);same:$value == $value;}',
            [],
            Style::EXPANDED,
            null,
            <<<'RESULT'
            .a {
              v: [a, b];
              same: true;
            }
            RESULT,
        ],
        'variable-bindings-map-expanded' => [
            '@use "sass:meta"; $value:(a:1); .a{v:meta.inspect($value);same:$value == $value;}',
            [],
            Style::EXPANDED,
            null,
            <<<'RESULT'
            .a {
              v: (a: 1);
              same: true;
            }
            RESULT,
        ],
        'variable-bindings-calculation-expanded' => [
            '@use "sass:meta"; $value:calc(100% - 2px); .a{v:meta.inspect($value);same:$value == $value;}',
            [],
            Style::EXPANDED,
            null,
            <<<'RESULT'
            .a {
              v: calc(100% - 2px);
              same: true;
            }
            RESULT,
        ],
        'variable-bindings-color-expanded' => [
            '@use "sass:meta"; $value:color(display-p3 1 0 0); .a{v:meta.inspect($value);same:$value == $value;}',
            [],
            Style::EXPANDED,
            null,
            <<<'RESULT'
            .a {
              v: color(display-p3 1 0 0);
              same: true;
            }
            RESULT,
        ],
        'variable-bindings-capture-expanded' => [
            '$source:1;$saved:$source;$source:2;.a{v:$saved;}',
            [],
            Style::EXPANDED,
            null,
            <<<'RESULT'
            .a {
              v: 1;
            }
            RESULT,
        ],
        'variable-bindings-function-once-expanded' => [
            '$count:0;@function next(){$count:$count + 1 !global;@return $count;}$saved:next();.a{a:$saved;b:$saved;count:$count;}',
            [],
            Style::EXPANDED,
            null,
            <<<'RESULT'
            .a {
              a: 1;
              b: 1;
              count: 1;
            }
            RESULT,
        ],
        'variable-bindings-interpolation-expanded' => [
            '$word:one;$saved:"#{$word}";$word:two;.a{a:$saved;b:$saved;}',
            [],
            Style::EXPANDED,
            null,
            <<<'RESULT'
            .a {
              a: "one";
              b: "one";
            }
            RESULT,
        ],
        'variable-bindings-selector-value-expanded' => [
            '.parent{$saved:&;.child{v:$saved;}}',
            [],
            Style::EXPANDED,
            null,
            <<<'RESULT'
            .parent .child {
              v: .parent;
            }
            RESULT,
        ],
        'variable-bindings-prescan-direct-expanded' => [
            '$name:target;.a{@extend .#{$name};}.target{v:1;}',
            [],
            Style::EXPANDED,
            null,
            <<<'RESULT'
            .target, .a {
              v: 1;
            }
            RESULT,
        ],
        'variable-bindings-prescan-alias-expanded' => [
            '$base:target;$name:$base;.a{@extend .#{$name};}.target{v:1;}',
            [],
            Style::EXPANDED,
            null,
            <<<'RESULT'
            .target, .a {
              v: 1;
            }
            RESULT,
        ],
        'variable-bindings-prescan-loop-expanded' => [
            '$names:(one,two);@each $name in $names{.a-#{$name}{@extend .target;}}.target{v:1;}',
            [],
            Style::EXPANDED,
            null,
            <<<'RESULT'
            .target, .a-one, .a-two {
              v: 1;
            }
            RESULT,
        ],
        'variable-bindings-prescan-default-expanded' => [
            '$name:target !default;$name:other !default;.a{@extend .#{$name};}.target{v:1;}',
            [],
            Style::EXPANDED,
            null,
            <<<'RESULT'
            .target, .a {
              v: 1;
            }
            RESULT,
        ],
        'variable-bindings-prescan-required-expanded' => [
            '$name:$missing;.a{@extend .#{$name};}.target{v:1;}',
            [],
            Style::EXPANDED,
            UndefinedSymbolException::class,
            'Undefined variable: $missing',
        ],
        'variable-bindings-forward-value-expanded' => [
            '@use "wrap"; @use "inner";inner.$value:9;.a{v:wrap.$value;}',
            ['/wrap.scss' => '@forward "inner";', '/inner.scss' => '$value:7;'],
            Style::EXPANDED,
            null,
            <<<'RESULT'
            .a {
              v: 9;
            }
            RESULT,
        ],
        'variable-bindings-null-compressed' => [
            '@use "sass:meta"; $value:null; .a{v:meta.inspect($value);same:$value == $value;}',
            [],
            Style::COMPRESSED,
            null,
            '.a{v:null;same:true}',
        ],
        'variable-bindings-false-compressed' => [
            '@use "sass:meta"; $value:false; .a{v:meta.inspect($value);same:$value == $value;}',
            [],
            Style::COMPRESSED,
            null,
            '.a{v:false;same:true}',
        ],
        'variable-bindings-zero-compressed' => [
            '@use "sass:meta"; $value:0; .a{v:meta.inspect($value);same:$value == $value;}',
            [],
            Style::COMPRESSED,
            null,
            '.a{v:0;same:true}',
        ],
        'variable-bindings-empty-compressed' => [
            '@use "sass:meta"; $value:""; .a{v:meta.inspect($value);same:$value == $value;}',
            [],
            Style::COMPRESSED,
            null,
            '.a{v:"";same:true}',
        ],
        'variable-bindings-slash-compressed' => [
            '@use "sass:meta"; $value:1/2; .a{v:meta.inspect($value);same:$value == $value;}',
            [],
            Style::COMPRESSED,
            null,
            '.a{v:0.5;same:true}',
        ],
        'variable-bindings-calculation-compressed' => [
            '@use "sass:meta"; $value:calc(100% - 2px); .a{v:meta.inspect($value);same:$value == $value;}',
            [],
            Style::COMPRESSED,
            null,
            '.a{v:calc(100% - 2px);same:true}',
        ],
        'variable-bindings-color-compressed' => [
            '@use "sass:meta"; $value:color(display-p3 1 0 0); .a{v:meta.inspect($value);same:$value == $value;}',
            [],
            Style::COMPRESSED,
            null,
            '.a{v:color(display-p3 1 0 0);same:true}',
        ],
        'variable-bindings-capture-compressed' => [
            '$source:1;$saved:$source;$source:2;.a{v:$saved;}',
            [],
            Style::COMPRESSED,
            null,
            '.a{v:1}',
        ],
        'variable-bindings-function-once-compressed' => [
            '$count:0;@function next(){$count:$count + 1 !global;@return $count;}$saved:next();.a{a:$saved;b:$saved;count:$count;}',
            [],
            Style::COMPRESSED,
            null,
            '.a{a:1;b:1;count:1}',
        ],
        'variable-bindings-interpolation-compressed' => [
            '$word:one;$saved:"#{$word}";$word:two;.a{a:$saved;b:$saved;}',
            [],
            Style::COMPRESSED,
            null,
            '.a{a:"one";b:"one"}',
        ],
        'variable-bindings-selector-value-compressed' => [
            '.parent{$saved:&;.child{v:$saved;}}',
            [],
            Style::COMPRESSED,
            null,
            '.parent .child{v:.parent}',
        ],
        'variable-bindings-prescan-direct-compressed' => [
            '$name:target;.a{@extend .#{$name};}.target{v:1;}',
            [],
            Style::COMPRESSED,
            null,
            '.target,.a{v:1}',
        ],
        'variable-bindings-prescan-alias-compressed' => [
            '$base:target;$name:$base;.a{@extend .#{$name};}.target{v:1;}',
            [],
            Style::COMPRESSED,
            null,
            '.target,.a{v:1}',
        ],
        'variable-bindings-prescan-loop-compressed' => [
            '$names:(one,two);@each $name in $names{.a-#{$name}{@extend .target;}}.target{v:1;}',
            [],
            Style::COMPRESSED,
            null,
            '.target,.a-one,.a-two{v:1}',
        ],
        'variable-bindings-prescan-default-compressed' => [
            '$name:target !default;$name:other !default;.a{@extend .#{$name};}.target{v:1;}',
            [],
            Style::COMPRESSED,
            null,
            '.target,.a{v:1}',
        ],
        'variable-bindings-prescan-required-compressed' => [
            '$name:$missing;.a{@extend .#{$name};}.target{v:1;}',
            [],
            Style::COMPRESSED,
            UndefinedSymbolException::class,
            'Undefined variable: $missing',
        ],
        'variable-bindings-forward-value-compressed' => [
            '@use "wrap"; @use "inner";inner.$value:9;.a{v:wrap.$value;}',
            ['/wrap.scss' => '@forward "inner";', '/inner.scss' => '$value:7;'],
            Style::COMPRESSED,
            null,
            '.a{v:9}',
        ],
    ]);
});
